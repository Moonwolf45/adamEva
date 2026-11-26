<?php
declare(strict_types=1);

namespace App\Dto;

final class SeoData
{
    public function __construct(
        public readonly string $title,
        public readonly ?string $description = null,
        public readonly ?string $keywords = null,
        public readonly ?string $canonicalUrl = null,
        public readonly ?string $image = null,
        public readonly string $type = 'website',       // website | product
        public readonly int $priceCents = 0,           // копейки из Product::getPrice()
        public readonly ?bool $inStock = null,
    ) {}

    /**
     * Фабрика из Product entity.
     * priceCents = Product::getPrice() (копейки), inStock = Product::isStatus().
     */
    public static function fromProduct(
        string $title,
        ?string $metaDescription,
        ?string $metaKeywords,
        ?string $image,
        int $priceCents,
        bool $inStock,
    ): self {
        return new self(
            title: $title,
            description: $metaDescription ?? self::truncate($title),
            keywords: $metaKeywords,
            image: $image,
            type: 'product',
            priceCents: $priceCents,
            inStock: $inStock,
        );
    }

    /** Фабрика из Category entity. */
    public static function fromCategory(
        string $title,
        ?string $metaDescription,
        ?string $metaKeywords,
        ?string $image
    ): self {
        return new self(
            title: $title,
            description: $metaDescription ?? self::truncate($title),
            keywords: $metaKeywords,
            image: $image,
        );
    }

    /**
     * Фабрика для статичных/системных страниц (главная, контакты и т.п.).
     * Значения приходят из env (см. раздел 4) — контроллер их только передаёт.
     */
    public static function forStatic(
        string $title,
        string $description,
        ?string $keywords = null,
        ?string $image = null,
    ): self {
        return new self(
            title: $title,
            description: $description,
            keywords: $keywords,
            image: $image,
        );
    }

    private static function truncate(string $text, int $max = 155): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
