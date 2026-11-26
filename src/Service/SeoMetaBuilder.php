<?php
declare(strict_types=1);

namespace App\Service;

use App\Dto\SeoData;
use Symfony\Component\HttpFoundation\RequestStack;

final class SeoMetaBuilder
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly string $siteName,
        private readonly string $defaultLocale,
        private readonly string $currency = 'RUB',
        private readonly string $condition = 'new',
    ) {}

    /**
     * @return array<string, string> key => value для meta-тегов
     */
    public function build(SeoData $seo): array
    {
        $canonical = $this->resolveCanonical($seo);

        $meta = [];

        // --- Standard meta ---
        $meta['description'] = $seo->description;
        if ($seo->keywords !== null && $seo->keywords !== '') {
            $meta['keywords'] = $seo->keywords;
        }

        // --- OpenGraph ---
        $meta['og:title']       = $seo->title;
        $meta['og:type']        = $this->mapOgType($seo->type);
        $meta['og:url']         = $canonical;
        $meta['og:site_name']   = $this->siteName;
        $meta['og:description'] = $seo->description;
        $meta['og:locale']      = $this->defaultLocale;

        if ($seo->image !== null) {
            $meta['og:image'] = $this->absoluteUrl($seo->image);
        }

        // --- Twitter Card ---
        $meta['twitter:card']        = $seo->image !== null ? 'summary_large_image' : 'summary';
        $meta['twitter:title']       = $seo->title;
        $meta['twitter:description'] = $seo->description;

        if ($seo->image !== null) {
            $meta['twitter:image'] = $this->absoluteUrl($seo->image);
        }

        // --- Product structure (Facebook требует amount + currency парой для og:type=product) ---
        if ($seo->type === 'product') {
            $meta['product:condition'] = $this->condition;
            $meta['product:brand'] = $this->siteName;

            // Цена в Product хранится в копейках; OG ожидает строку вида "12990.00".
            // amount и currency записываются строго парой, иначе структура product невалидна.
            if ($seo->priceCents > 0) {
                $meta['product:price:amount'] = number_format($seo->priceCents / 100, 2, '.', '');
                $meta['product:price:currency'] = $this->currency;
            }

            if ($seo->inStock !== null) {
                $meta['product:availability'] = $seo->inStock ? 'in stock' : 'out of stock';
            }
        }

        // Значения могут быть null (напр. description), поэтому фильтр принимает ?string и отсекает null/пустые.
        return array_filter($meta, static fn(?string $v): bool => $v !== null && $v !== '');
    }

    /** Canonical URL: явный canonical из DTO, иначе абсолютный URL текущего Request. Публичный — используется и extension. */
    public function resolveCanonical(SeoData $seo): string
    {
        if ($seo->canonicalUrl !== null) {
            return $seo->canonicalUrl;
        }

        $request = $this->requestStack->getCurrentRequest();

        return $request?->getUri() ?? '/';
    }

    private function absoluteUrl(string $path): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $request = $this->requestStack->getCurrentRequest();

        if ($request === null) {
            return $path;
        }

        return $request->getSchemeAndHttpHost() . '/' . ltrim($path, '/');
    }

    private function mapOgType(string $type): string
    {
        return match ($type) {
            'product' => 'product',
            'article' => 'article',
            default   => 'website',
        };
    }
}
