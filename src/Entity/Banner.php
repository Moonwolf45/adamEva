<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BannerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Баннер: включённый/отключённый блок картинок, показываемый
 * на главной странице или на странице выбранной категории.
 */
#[ORM\Entity(repositoryClass: BannerRepository::class)]
#[ORM\Table(name: 'banners')]
#[Assert\Callback('validatePlacement')]
class Banner
{
    /** Баннер показывается на главной странице. */
    public const string PLACEMENT_HOME = 'home';

    /** Баннер показывается на странице категории. */
    public const string PLACEMENT_CATEGORY = 'category';

    /** Размещение => подпись для формы и админских списков. @var array<string, string> */
    public const array PLACEMENT_LABELS = [
        self::PLACEMENT_HOME => 'Главная страница',
        self::PLACEMENT_CATEGORY => 'Страница категории',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Название не может быть пустым')]
    private ?string $title = null;

    #[ORM\Column(length: 16, options: ['default' => self::PLACEMENT_HOME])]
    #[Assert\Choice(
        choices: [self::PLACEMENT_HOME, self::PLACEMENT_CATEGORY],
        message: 'Выберите размещение баннера',
    )]
    private string $placement = self::PLACEMENT_HOME;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(name: 'banner_category_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Category $category = null;

    /**
     * Картинки баннера. cascade persist нужен сервису админки: новые BannerImage
     * создаются построчно в форме и сохраняются вместе с баннером одним flush.
     * orphanRemoval — удалённые в форме строки исчезают и в БД.
     *
     * @var Collection<int, BannerImage>
     */
    #[ORM\OneToMany(
        targetEntity: BannerImage::class,
        mappedBy: 'banner',
        cascade: ['persist'],
        orphanRemoval: true,
    )]
    private Collection $images;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $status = true;

    /**
     * Дата создания. Фронт (BannerRepository::findActiveForHome/…Category) сортирует
     * активные баннеры по created_at, поэтому колонка проиндексирована.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, index: true)]
    #[Gedmo\Timestampable(on: 'create')]
    private ?\DateTimeImmutable $created_at = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Gedmo\Timestampable(on: 'update')]
    private ?\DateTimeImmutable $updated_at = null;

    public function __construct()
    {
        $this->images = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getPlacement(): string
    {
        return $this->placement;
    }

    public function setPlacement(string $placement): static
    {
        $this->placement = $placement;

        return $this;
    }

    /** Размещение — главная страница. */
    public function isHome(): bool
    {
        return self::PLACEMENT_HOME === $this->placement;
    }

    /** Размещение — страница категории. */
    public function isCategory(): bool
    {
        return self::PLACEMENT_CATEGORY === $this->placement;
    }

    /** Подпись размещения; неизвестное значение даёт «Unknown». */
    public function placementLabel(): string
    {
        return self::PLACEMENT_LABELS[$this->placement] ?? 'Unknown';
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    /** @return Collection<int, BannerImage> */
    public function getImages(): Collection
    {
        return $this->images;
    }

    public function addBannerImage(BannerImage $bannerImage): static
    {
        if (!$this->images->contains($bannerImage)) {
            $this->images->add($bannerImage);
            $bannerImage->setBanner($this);
        }

        return $this;
    }

    public function removeBannerImage(BannerImage $bannerImage): static
    {
        if ($this->images->removeElement($bannerImage)) {
            if ($bannerImage->getBanner() === $this) {
                $bannerImage->setBanner(null);
            }
        }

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

    /**
     * Размещение «Страница категории» обязывает выбранную категорию.
     * Категория баннера на главной сбрасывается сервисом (BannerService::syncPlacement),
     * здесь только запрет — валидация не изменяет сущность.
     */
    /**
     * Сигнатура по требованию CallbackValidator: (объект, контекст, payload).
     */
    public function validatePlacement(self $object, ExecutionContextInterface $context, mixed $payload): void
    {
        if ($this->isCategory() && null === $this->category) {
            $context->buildViolation('Для размещения «Страница категории» нужно выбрать категорию')
                ->atPath('category')
                ->addViolation();
        }
    }
}
