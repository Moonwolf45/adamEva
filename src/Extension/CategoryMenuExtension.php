<?php
declare(strict_types=1);

namespace App\Extension;

use App\Model\CategoryMenuItem;
use App\Service\CategoryMenuBuilder;
use Override;
use Psr\Cache\InvalidArgumentException;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Виджет меню категорий витрины (list-group).
 *
 * render_category_menu() — готовый HTML partial-шаблона; category_menu_items() — плоский
 * список пунктов для инклюла шаблона с переменными. Активный пункт определяется из
 * текущего Request (страница категории app_category_show).
 */
final class CategoryMenuExtension extends AbstractExtension
{
    /** Partial виджета: list-group/list-group-item без правок стилей. */
    private const string MENU_TEMPLATE = 'categories/_menu.html.twig';

    public function __construct(
        private readonly CategoryMenuBuilder $categoryMenuBuilder,
    ) {
    }

    /** @return list<TwigFunction> */
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('render_category_menu', [$this, 'renderMenu'], [
                'is_safe' => ['html'],
                'needs_environment' => true,
            ]),
            new TwigFunction('category_menu_items', [$this, 'items']),
        ];
    }

    /**
     * @throws InvalidArgumentException
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function renderMenu(Environment $twig, string $template = self::MENU_TEMPLATE): string
    {
        return $twig->render($template, [
            'items' => $this->categoryMenuBuilder->build(),
        ]);
    }

    /**
     * @return list<CategoryMenuItem>
     *
     * @throws InvalidArgumentException
     */
    public function items(): array
    {
        return $this->categoryMenuBuilder->build();
    }
}
