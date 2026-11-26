<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\WidgetProduct;
use App\Repository\WidgetProductRepository;
use Override;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Проверка состава виджета по БД: активная запись не должна переполнять виджет
 * (max записей типа) и повторять товар, уже показанный в активном виджете этого типа.
 *
 * Значение поля — тип виджета (string); сущность берётся из контекста, потому что
 * лимит считается по товару и статусу записи.
 */
final class WidgetLimitValidator extends ConstraintValidator
{
    public function __construct(
        private readonly WidgetProductRepository $widgetProductRepository,
    ) {
    }

    #[Override]
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof WidgetLimit) {
            throw new UnexpectedTypeException($constraint, WidgetLimit::class);
        }

        if ($value === null || $value === '') {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        $widget = $this->context->getObject();

        // Ограничение применяется только к активной записи с выбранным товаром.
        if (!$widget instanceof WidgetProduct || !$widget->isStatus() || null === $widget->getProduct()) {
            return;
        }

        // Один товар — не более одного раза в активном виджете своего типа.
        if (0 < $this->widgetProductRepository->countActiveByProduct($value, $widget->getProduct(), $widget)) {
            $this->context->buildViolation($constraint->duplicateMessage)
                ->setParameter('{{ type }}', $widget->typeLabel())
                ->atPath('product')
                ->addViolation();

            return;
        }

        // Лимит MAX_ACTIVE активных записей одного типа.
        $count = $this->widgetProductRepository->countActiveExcluding($value, $widget);

        if ($count >= $constraint->max) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ type }}', $widget->typeLabel())
                ->setParameter('{{ count }}', (string) $count)
                ->setParameter('{{ max }}', (string) $constraint->max)
                ->addViolation();
        }
    }
}
