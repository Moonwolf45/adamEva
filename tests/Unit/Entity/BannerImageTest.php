<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Banner;
use App\Entity\BannerImage;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;

final class BannerImageTest extends TestCase
{
    private BannerImage $image;

    protected function setUp(): void
    {
        $this->image = new BannerImage();
    }

    public function testDefaultsForNewBannerImage(): void
    {
        self::assertNull($this->image->getId());
        self::assertNull($this->image->getBanner());
        self::assertNull($this->image->getImage());
        self::assertNull($this->image->getDescription());
        self::assertNull($this->image->getLink());
        self::assertFalse($this->image->hasLink());
    }

    public function testImageGetterAndSetter(): void
    {
        $this->image->setImage('uploads/banners/1/a.jpg');

        self::assertSame('uploads/banners/1/a.jpg', $this->image->getImage());
        self::assertSame($this->image, $this->image->setImage('uploads/banners/1/b.jpg'));
    }

    /** Поле image NOT NULL: единственный легальный путь публичного API — запись строки. */
    public function testImageCannotBeSetToNullViaPublicApi(): void
    {
        $this->image->setImage('uploads/banners/1/a.jpg');

        $this->image->setImage('uploads/banners/1/b.jpg');

        self::assertNotSame('uploads/banners/1/a.jpg', $this->image->getImage());
    }

    public function testBannerGetterAndSetterAllowsNullForDetaching(): void
    {
        $banner = new Banner();

        $this->image->setBanner($banner);
        self::assertSame($banner, $this->image->getBanner());

        self::assertSame($this->image, $this->image->setBanner(null));
        self::assertNull($this->image->getBanner());
    }

    /**
     * @return list<array{?string, ?string}>
     */
    public static function descriptionProvider(): array
    {
        return [
            'valid' => ['Описание акции', 'Описание акции'],
            'trimmed' => ['  описание ', 'описание'],
            'null' => [null, null],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
        ];
    }

    #[DataProvider('descriptionProvider')]
    public function testDescriptionIsTrimmedAndBlankBecomesNull(?string $value, ?string $expected): void
    {
        $this->image->setDescription($value);

        self::assertSame($expected, $this->image->getDescription());
    }

    /**
     * @return list<array{?string, ?string}>
     */
    public static function linkProvider(): array
    {
        return [
            'null' => [null, null],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
            // Внутренний путь уже каноничный.
            ['/', '/'],
            ['/products/1', '/products/1'],
            // Относительный путь без ведущего слеша канонизуется.
            ['products/1', '/products/1'],
            // Внешние адреса сохраняются как есть.
            ['http://example.com/promo', 'http://example.com/promo'],
            ['https://example.com/promo', 'https://example.com/promo'],
            // Значение со схемой («javascript:…», «data:…») НЕ превращается в путь:
            // «/javascript:…» выглядело бы как внутренний путь и прошло бы проверку.
            ['javascript:alert(1)', 'javascript:alert(1)'],
            ['data:text/html;base64,x', 'data:text/html;base64,x'],
        ];
    }

    #[DataProvider('linkProvider')]
    public function testLinkNormalization(?string $value, ?string $expected): void
    {
        $this->image->setLink($value);

        self::assertSame($expected, $this->image->getLink());
    }

    /** Пустая ссылка — hasLink() false; непустая — true. */
    public function testHasLinkFollowsNormalization(): void
    {
        $this->image->setLink(null);

        self::assertFalse($this->image->hasLink());

        $this->image->setLink('/products/1');

        self::assertTrue($this->image->hasLink());
    }

    /** Внешняя ссылка определяется по схеме http(s). */
    public function testIsExternalLinkByScheme(): void
    {
        self::assertFalse($this->image->isExternalLink());

        $this->image->setLink('/products/1');
        self::assertFalse($this->image->isExternalLink());

        $this->image->setLink('https://example.com/promo');
        self::assertTrue($this->image->isExternalLink());

        $this->image->setLink('http://example.com/promo');
        self::assertTrue($this->image->isExternalLink());
    }

    /** Внутренний путь и http(s)-URL проходят валидацию без нарушений. */
    public function testValidLinksHaveNoViolations(): void
    {
        foreach (['/products/1', 'https://example.com/promo', null] as $link) {
            $image = new BannerImage();
            $image->setImage('uploads/banners/1/a.jpg');
            $image->setLink($link);

            self::assertCount(0, self::validate($image), sprintf('Ссылка "%s" должна быть валидна.', (string) $link));
        }
    }

    /** javascript: и data: не попадают в href — значение нарушает валидацию. */
    public function testSchemeLinksAreRejected(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html;base64,x'] as $link) {
            $image = new BannerImage();
            $image->setImage('uploads/banners/1/a.jpg');
            $image->setLink($link);

            $violations = self::validate($image);

            self::assertCount(1, $violations, sprintf('Ссылка "%s" должна нарушать валидацию.', $link));

            $violation = iterator_to_array($violations)[0];

            self::assertSame('link', $violation->getPropertyPath());

            self::assertSame(
                'Ссылка должна быть путём сайта (начинается с «/») или полным http(s)-адресом',
                $violation->getMessage(),
            );
        }
    }

    /** Ссылка со знаком кавычки нарушает валидацию: значение пойдёт в атрибут href. */
    public function testLinkWithQuoteIsRejected(): void
    {
        $image = new BannerImage();
        $image->setImage('uploads/banners/1/a.jpg');

        $image->setLink('/products/1" onmouseover="alert(1)');

        $violations = self::validate($image);

        self::assertCount(1, $violations);

        $violation = iterator_to_array($violations)[0];

        self::assertSame('link', $violation->getPropertyPath());

        self::assertSame('Ссылка содержит недопустимые символы', $violation->getMessage());
    }

    /** id назначает Doctrine при persist/flush — публичного сеттера нет. */
    public function testIdIsNotWritableViaPublicApi(): void
    {
        $this->image->setImage('uploads/banners/1/a.jpg');
        $this->image->setBanner(new Banner());

        self::assertNull($this->image->getId());
    }

    /**
     * @throws \ReflectionException
     */
    public function testIdIsReadableAfterReflectionAssignment(): void
    {
        $reflection = (new ReflectionObject($this->image))->getProperty('id');
        $reflection->setValue($this->image, 42);

        self::assertSame(42, $this->image->getId());
    }

    /**
     * Валидация через симфоновский валидатор с attribute-маппингом:
     * атрибуты полей + class-level Assert\Callback.
     */
    private static function validate(BannerImage $image): ConstraintViolationListInterface
    {
        return Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator()
            ->validate($image);
    }

    #[Override]
    protected function tearDown(): void
    {
        unset($this->image);
    }
}
