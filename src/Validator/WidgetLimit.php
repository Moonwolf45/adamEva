<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Ограничение состава виджета главной страницы:
 *  - не более max активных записей одного типа;
 *  - один товар не показывается в активном виджете дважды.
 *
 * Проверка считается по БД (WidgetProductRepository), потому что активный состав
 * виджета складывается из уже сохранённых записей админки.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class WidgetLimit extends Constraint
{
    /**
     * @param int $max максимально допустимое количество активных товаров виджета
     * @param string $message сообщение о переполнении виджета
     * @param string $duplicateMessage сообщение о повторе товара в виджете
     * @param string[]|null $groups
     */
    public function __construct(
        public int $max = 10,
        public string $message = 'В активном виджете «{{ type }}» уже {{ count }} товаров — лимит {{ max }}.',
        public string $duplicateMessage = 'Этот товар уже добавлен в активный виджет «{{ type }}».',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct([], $groups, $payload);
    }
}
