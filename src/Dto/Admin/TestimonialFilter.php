<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\HttpFoundation\Request;

final readonly class TestimonialFilter
{
    public function __construct(
        public ?int $id,
        public ?string $name,
        public ?int $rating,
        public ?int $customer,
        public ?bool $status,
        public string $sortBy,
        public string $sortDir,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $query = $request->query;

        return new self(
            id: self::positiveIntOrNull($query->getString('id')),
            name: trim($query->getString('name')) ?: null,
            rating: self::ratingOrNull($query->getString('rating')),
            customer: self::positiveIntOrNull($query->getString('customer')),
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

    /**
     * Оценка допускается только в диапазоне 1–5.
     */
    private static function ratingOrNull(string $value): ?int
    {
        $value = trim($value);

        if (!ctype_digit($value)) {
            return null;
        }

        $rating = (int) $value;

        return $rating >= 1 && $rating <= 5 ? $rating : null;
    }
}
