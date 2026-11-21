<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\HttpFoundation\Request;

final readonly class CartFilter
{
    public function __construct(
        public ?int $id,
        /** UUID корзины; пустой ввод — «все корзины». */
        public ?string $uuid,
        /** true — только пустые корзины; false — только непустые; null — все. */
        public ?bool $empty,
        public string $sortBy,
        public string $sortDir,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $query = $request->query;

        return new self(
            id: self::positiveIntOrNull($query->getString('id')),
            uuid: trim($query->getString('uuid')) ?: null,
            // Параметр отсутствует полностью — раздел показывает пустые корзины;
            // явный «0» даёт непустые, явный «1» — пустые.
            empty: $query->has('empty') ? self::boolOrNull($query->getString('empty')) : true,
            sortBy: $query->getAlpha('sort') ?: 'created_at',
            sortDir: strtolower($query->getAlpha('dir')) === 'asc' ? 'asc' : 'desc',
        );
    }

    private static function positiveIntOrNull(string $value): ?int
    {
        $value = trim($value);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function boolOrNull(string $value): ?bool
    {
        return match (trim($value)) {
            '0' => false,
            '1' => true,
            default => null,
        };
    }
}
