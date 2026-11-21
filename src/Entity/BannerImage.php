<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BannerImageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Картинка баннера: файл, необязательное описание и необязательная ссылка.
 *
 * Ссылка может быть внутренней (путь сайта, «/products/…») или внешней
 * (http(s)://…). Пустая ссылка — картинка показывается без <a href>.
 */
#[ORM\Entity(repositoryClass: BannerImageRepository::class)]
#[ORM\Table(name: 'banner_images')]
#[Assert\Callback('validateLink')]
class BannerImage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'images')]
    #[ORM\JoinColumn(name: 'banner_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?Banner $banner = null;

    /** Путь относительно public/, например "uploads/banners/1/a1b2c3d4.jpg". */
    #[ORM\Column(length: 255)]
    private ?string $image = null;

    #[ORM\Column(length: 255, nullable: true, options: ['default' => null])]
    #[Assert\Length(max: 255, maxMessage: 'Описание не может превышать {{ limit }} символов')]
    private ?string $description = null;

    #[ORM\Column(length: 255, nullable: true, options: ['default' => null])]
    #[Assert\Length(max: 255, maxMessage: 'Ссылка не может превышать {{ limit }} символов')]
    private ?string $link = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBanner(): ?Banner
    {
        return $this->banner;
    }

    public function setBanner(?Banner $banner): static
    {
        $this->banner = $banner;

        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(string $image): static
    {
        $this->image = $image;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = null === $description || trim($description) === '' ? null : trim($description);

        return $this;
    }

    /** Ссылка, к которой ведёт картинка; null — ссылки нет. */
    public function getLink(): ?string
    {
        return $this->link;
    }

    public function setLink(?string $link): static
    {
        $normalized = null === $link || trim($link) === '' ? null : trim($link);

        // Относительный путь приводим к каноничному виду «/products/…»,
        // чтобы шаблоны не строили href из значений вида "products/1".
        // Значение со схемой («javascript:…», «data:…») канонизуем ОСТОРОЖНО:
        // превращение его в путь («/javascript:…» ) спрятало бы нарушение,
        // которое validateLink ловит только по отсутствию ведущего «/».
        if (null !== $normalized
            && !preg_match('#^https?://#i', $normalized)
            && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $normalized)
        ) {
            $normalized = '/' . ltrim($normalized, '/');
        }

        $this->link = $normalized;

        return $this;
    }

    /** Есть ли у картинки ссылка. */
    public function hasLink(): bool
    {
        return null !== $this->link && $this->link !== '';
    }

    /** Ссылка внешняя — шаблон добавит target="_blank" и rel="noopener nofollow". */
    public function isExternalLink(): bool
    {
        return str_starts_with((string) $this->link, 'http://') || str_starts_with((string) $this->link, 'https://');
    }

    /**
     * Ссылка допускает только внутренний путь сайта или http(s)-URL.
     * javascript: и data: запрещены — их значение попало бы в атрибут href.
     */
    /**
     * Сигнатура по требованию CallbackValidator: (объект, контекст, payload).
     */
    public function validateLink(self $object, ExecutionContextInterface $context, mixed $payload): void
    {
        if (!$this->hasLink()) {
            return;
        }

        $link = (string) $this->link;

        if ($this->isExternalLink()) {
            if (false === filter_var($link, FILTER_VALIDATE_URL)) {
                $context->buildViolation('Ссылка некорректна')
                    ->atPath('link')
                    ->addViolation();

                return;
            }

            return;
        }

        if (!str_starts_with($link, '/')) {
            $context->buildViolation('Ссылка должна быть путём сайта (начинается с «/») или полным http(s)-адресом')
                ->atPath('link')
                ->addViolation();

            return;
        }

        if (str_contains($link, "\r") || str_contains($link, "\n") || str_contains($link, '"')) {
            $context->buildViolation('Ссылка содержит недопустимые символы')
                ->atPath('link')
                ->addViolation();
        }
    }
}
