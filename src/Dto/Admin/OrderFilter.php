<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use Symfony\Component\HttpFoundation\Request;

final readonly class OrderFilter
{
    public function __construct(
        public ?int $id,
        public ?string $number,
        /** Значение OrderStatus; null — все статусы заказа. */
        public ?string $status,
        /** Значение PaymentStatus; null — все статусы оплаты. */
        public ?string $paymentStatus,
        public ?string $email,
        public ?string $phone,
        public string $sortBy,
        public string $sortDir,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $query = $request->query;

        return new self(
            id: self::positiveIntOrNull($query->getString('id')),
            number: trim($query->getString('number')) ?: null,
            status: self::statusOrNull($query->getString('status')),
            paymentStatus: self::paymentStatusOrNull($query->getString('payment_status')),
            email: trim($query->getString('email')) ?: null,
            phone: trim($query->getString('phone')) ?: null,
            // getAlpha() вырезает не-буквенные символы, поле «payment_status» превращается
            // в «paymentstatus». Поле сортировки проверяется whitelist'ом SORT_COLUMNS
            // в репозитории, поэтому произвольное значение безопасно.
            sortBy: $query->getString('sort') ?: 'id',
            sortDir: strtolower($query->getString('dir')) === 'asc' ? 'asc' : 'desc',
        );
    }

    private static function positiveIntOrNull(string $value): ?int
    {
        $value = trim($value);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** Статус заказа проходит только если значение совпадает с enum; произвольная строка отбрасывается. */
    private static function statusOrNull(string $value): ?string
    {
        return OrderStatus::tryFrom(trim($value))?->value;
    }

    private static function paymentStatusOrNull(string $value): ?string
    {
        return PaymentStatus::tryFrom(trim($value))?->value;
    }
}
