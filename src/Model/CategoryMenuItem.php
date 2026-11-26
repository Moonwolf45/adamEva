<?php
declare(strict_types=1);

namespace App\Model;

/**
 * Один пункт меню категорий витрины (list-group).
 *
 * url = null — категория без slug, рендерится без ссылки.
 * depth = 0 для корневой категории, 1..n для подкатегорий (отступ в шаблоне).
 * active = true только у текущей категории страницы.
 */
readonly class CategoryMenuItem
{
    public function __construct(
        private string  $label,
        private ?string $url = null,
        private int     $depth = 0,
        private bool    $active = false,
    ) {
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getDepth(): int
    {
        return $this->depth;
    }

    public function isActive(): bool
    {
        return $this->active;
    }
}
