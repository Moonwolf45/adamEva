<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Dto\SeoData;
use App\Service\SeoMetaBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class SeoMetaBuilderTest extends TestCase
{
    /** RequestStack с текущим Request — нужен для canonical и абсолютных URL. */
    private function requestStack(): RequestStack
    {
        $stack = new RequestStack();
        $stack->push(Request::create('https://example.com/product/kurtka'));

        return $stack;
    }

    public function testBuildReturnsOgTags(): void
    {
        $seo = new SeoData(title: 'Test', description: 'Desc', image: '/img.png');
        $builder = new SeoMetaBuilder($this->requestStack(), 'Test Site', 'ru_RU', 'RUB', 'new');

        $meta = $builder->build($seo);

        self::assertSame('Test', $meta['og:title']);
        self::assertStringContainsString('/img.png', $meta['og:image']);
        self::assertArrayHasKey('twitter:card', $meta);
    }

    public function testEmptyKeywordsAreFiltered(): void
    {
        $seo = new SeoData(title: 'T', description: 'D', keywords: '');
        $meta = new SeoMetaBuilder($this->requestStack(), 'Test Site', 'ru_RU', 'RUB', 'new')->build($seo);

        self::assertArrayNotHasKey('keywords', $meta);
    }

    public function testProductTagsForProductType(): void
    {
        $seo = SeoData::fromProduct(
            title: 'Куртка',
            metaDescription: 'Тёплая куртка',
            metaKeywords: null,
            image: '/kurtka.png',
            priceCents: 1299000,   // 12990.00 RUB
            inStock: true,
        );

        $meta = new SeoMetaBuilder($this->requestStack(), 'Адам & Ева', 'ru_RU', 'RUB', 'new')->build($seo);

        self::assertSame('12990.00', $meta['product:price:amount']);
        self::assertSame('RUB', $meta['product:price:currency']);
        self::assertSame('in stock', $meta['product:availability']);
        self::assertSame('new', $meta['product:condition']);
        self::assertSame('product', $meta['og:type']);
    }

    public function testCategoryHasNoProductTags(): void
    {
        $seo = SeoData::fromCategory(title: 'Одежда', metaDescription: 'Вся одежда', metaKeywords: null,  image: '/kurtka.png');

        $meta = new SeoMetaBuilder($this->requestStack(), 'Test Site', 'ru_RU', 'RUB', 'new')->build($seo);

        // Категория не должна получать товарную структуру — нет выдуманных данных.
        foreach (array_keys($meta) as $key) {
            self::assertStringNotContainsString('product:', $key);
        }
    }

    public function testZeroPriceSkipsPricePair(): void
    {
        // amount и currency рендерятся строго парой; price=0 → структура без цены.
        $seo = SeoData::fromProduct(title: 'T', metaDescription: null, metaKeywords: null, image: null, priceCents: 0, inStock: true);

        $meta = new SeoMetaBuilder($this->requestStack(), 'Test Site', 'ru_RU', 'RUB', 'new')->build($seo);

        self::assertArrayNotHasKey('product:price:amount', $meta);
        self::assertArrayNotHasKey('product:price:currency', $meta);
        self::assertSame('in stock', $meta['product:availability']);
    }

    public function testConstructorDefaultsApplyWhenConfigOmitted(): void
    {
        // В unit-тестах builder создаётся без контейнера — дефолты RUB/new из конструктора.
        $seo = SeoData::fromProduct(title: 'T', metaDescription: null, metaKeywords: null, image: null, priceCents: 100, inStock: false);

        $meta = new SeoMetaBuilder($this->requestStack(), 'Site', 'ru_RU')->build($seo);

        self::assertSame('RUB', $meta['product:price:currency']);
        self::assertSame('new', $meta['product:condition']);
        self::assertSame('1.00', $meta['product:price:amount']);
        self::assertSame('out of stock', $meta['product:availability']);
    }

    public function testUnconfiguredHomePageRendersMinimalMeta(): void
    {
        // Дефолт description пустой ('') — array_filter его отсекает; выдуманного описания нет.
        $seo = SeoData::forStatic(title: 'Адам & Ева', description: '');

        $meta = new SeoMetaBuilder($this->requestStack(), 'Адам & Ева', 'ru_RU', 'RUB', 'new')->build($seo);

        self::assertSame('Адам & Ева', $meta['og:title']);
        self::assertArrayNotHasKey('description', $meta);
        self::assertArrayNotHasKey('keywords', $meta);
        self::assertArrayNotHasKey('og:image', $meta);
        self::assertSame('summary', $meta['twitter:card']);
    }

    public function testHomePageFromEnvRendersKeywordsAndImage(): void
    {
        $seo = SeoData::forStatic(
            title: 'Адам & Ева — интернет-магазин одежды',
            description: 'Красивая одежда для Адама и Евы.',
            keywords: 'одежда, интернет-магазин',
            image: '/images/og/og-default.png',
        );

        $meta = new SeoMetaBuilder($this->requestStack(), 'Адам & Ева', 'ru_RU', 'RUB', 'new')->build($seo);

        self::assertSame('одежда, интернет-магазин', $meta['keywords']);
        self::assertStringContainsString('/images/og/og-default.png', $meta['og:image']);
        self::assertSame('summary_large_image', $meta['twitter:card']);
        self::assertSame('Адам & Ева', $meta['og:site_name']);
    }
}
