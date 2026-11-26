<?php

declare(strict_types=1);

namespace App\Extension;

use App\Dto\SeoData;
use App\Service\SeoMetaBuilder;
use Override;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class SeoExtension extends AbstractExtension
{
    public function __construct(
        private readonly SeoMetaBuilder $seoMetaBuilder,
    ) {}

    /** @return list<TwigFunction> */
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('seo_meta', [$this, 'renderMeta'], ['is_safe' => ['html']]),
            new TwigFunction('seo_canonical', [$this, 'renderCanonical'], ['is_safe' => ['html']]),
        ];
    }

    public function renderMeta(SeoData $seo): string
    {
        $meta = $this->seoMetaBuilder->build($seo);
        $parts = [];

        foreach ($meta as $key => $value) {
            // og:/twitter:/product: — структурные namespace OG, они требуют property=.
            // Facebook не принимает <meta name="product:price:amount">, нужен property.
            if (str_starts_with($key, 'og:') || str_starts_with($key, 'twitter:') || str_starts_with($key, 'product:')) {
                $parts[] = sprintf('<meta property="%s" content="%s">', $key, htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE));
            } else {
                $parts[] = sprintf('<meta name="%s" content="%s">', $key, htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE));
            }
        }

        return implode("\n    ", $parts);
    }

    public function renderCanonical(SeoData $seo): string
    {
        $canonical = $this->seoMetaBuilder->resolveCanonical($seo);

        return sprintf('<link rel="canonical" href="%s">', htmlspecialchars($canonical, ENT_QUOTES | ENT_SUBSTITUTE));
    }
}
