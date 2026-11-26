<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Entity\WidgetProduct;
use Symfony\Component\HttpFoundation\Request;

final readonly class WidgetFilter
{
    public function __construct(
        public ?int $id,
        /** Тип виджета: WidgetProduct::TYPE_* ; null — все типы. */
        public ?string $type,
        public ?int $product,
        public ?bool $status,
        public string $sortBy,
        public string $sortDir,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $query = $request->query;

        return new self(
            id: self::positiveIntOrNull($query->getString('id')),
            type: self::typeOrNull($query->getString('type')),
            product: self::positiveIntOrNull($query->getString('product')),
            status: match (trim($query->getString('status'))) {
                '0' => false,
                '1' => true,
                default => null,
            },
            sortBy: $query->getAlpha('sort') ?: 'id',
            sortDir: strtolower($query->getAlpha('dir')) === 'asc' ? 'asc' : 'desc',
        );
    }

    private static function positiveIntOrNull(string $value): ?int
    {
        $value = trim($value);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** Значение типа проходит только если оно совпадает с константами сущности. */
    private static function typeOrNull(string $value): ?string
    {
        $value = trim($value);

        return in_array($value, WidgetProduct::TYPES, true) ? $value : null;
    }
}
