<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WidgetProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;

/**
 * Товар виджета главной страницы: «Новинка», «Хит продаж» или «Акция».
 *
 * Админка задаёт состав виджета (не более MAX_ACTIVE активных записей одного типа),
 * витрина показывает кэшированный снимок WidgetProductRepository::activeSnapshot().
 */
#[ORM\Entity(repositoryClass: WidgetProductRepository::class)]
#[ORM\Table(name: 'widget_products')]
#[ORM\Index(name: 'idx_widget_products_type_status', columns: ['type', 'status'])]
class WidgetProduct
{
    /** Виджет «Новинка». */
    public const string TYPE_NEW = 'new';

    /** Виджет «Хит продаж». */
    public const string TYPE_BESTSELLER = 'bestseller';

    /** Виджет «Акция». */
    public const string TYPE_PROMO = 'promo';

    /** Все типы виджетов главной. @var list<string> */
    public const array TYPES = [self::TYPE_NEW, self::TYPE_BESTSELLER, self::TYPE_PROMO];

    /** Тип виджета => подпись для формы и админских списков. @var array<string, string> */
    public const array TYPE_LABELS = [
        self::TYPE_NEW => 'Новинка',
        self::TYPE_BESTSELLER => 'Хит продаж',
        self::TYPE_PROMO => 'Акция',
    ];

    /** Максимум активных записей одного типа в виджете главной. */
    public const int MAX_ACTIVE = 10;

    /** Позиция по умолчанию: запись в конце виджета. */
    public const int DEFAULT_POSITION = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(length: 16, options: ['default' => self::TYPE_NEW])]
    private string $type = self::TYPE_NEW;

    /**
     * Товар виджета. SET NULL при удалении товара: запись виджета остаётся в БД,
     * снимок витрины (activeSnapshot) отсеивает её по product_id IS NULL,
     * витрина никогда не показывает «пустой» товар.
     */
    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'widget_product_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Product $product = null;

    /**
     * Порядок показа внутри виджета: меньшее значение — раньше.
     * Снимок витрины сортирует активные записи по position, колонка проиндексирована.
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => self::DEFAULT_POSITION], index: true)]
    private int $position = self::DEFAULT_POSITION;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $status = true;

    /**
     * Дата создания. Снимок витрины и админские списки сортируют по created_at,
     * колонка проиндексирована (совместный индекс type + status).
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, index: true)]
    #[Gedmo\Timestampable(on: 'create')]
    private ?\DateTimeImmutable $created_at = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Gedmo\Timestampable(on: 'update')]
    private ?\DateTimeImmutable $updated_at = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    /** Подпись типа виджета; неизвестное значение даёт «Unknown». */
    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? 'Unknown';
    }

    /** Тип виджета «Новинка». */
    public function isNew(): bool
    {
        return self::TYPE_NEW === $this->type;
    }

    /** Тип виджета «Хит продаж». */
    public function isBestseller(): bool
    {
        return self::TYPE_BESTSELLER === $this->type;
    }

    /** Тип виджета «Акция». */
    public function isPromo(): bool
    {
        return self::TYPE_PROMO === $this->type;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): static
    {
        $this->product = $product;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function isStatus(): bool
    {
        return $this->status;
    }

    public function setStatus(bool $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->created_at;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updated_at;
    }
}
