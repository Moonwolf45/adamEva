<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Admin;

use App\Dto\Admin\TestimonialFilter;
use App\Dto\Admin\TestimonialPage;
use App\Entity\Customer;
use App\Entity\Testimonial;
use App\Form\TestimonialType;
use App\Repository\CustomerRepository;
use App\Repository\TestimonialRepository;
use App\Service\Admin\TestimonialService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

final class TestimonialServiceTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private FormFactoryInterface $formFactory;
    private TestimonialRepository $testimonialRepository;
    private CustomerRepository $customerRepository;
    private TestimonialService $service;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->formFactory = $this->createMock(FormFactoryInterface::class);
        $this->testimonialRepository = $this->createMock(TestimonialRepository::class);
        $this->customerRepository = $this->createMock(CustomerRepository::class);

        $this->service = new TestimonialService(
            $this->entityManager,
            $this->formFactory,
            $this->testimonialRepository,
            $this->customerRepository,
        );
    }

    // ===== list / customerChoices =====

    public function testListBuildsTestimonialPage(): void
    {
        $filter = new TestimonialFilter(
            id: null,
            name: 'иван',
            rating: 4,
            customer: null,
            status: true,
            sortBy: 'rating',
            sortDir: 'desc',
        );

        $items = [['id' => 1, 'name' => 'Иван', 'rating' => 4]];

        $this->testimonialRepository
            ->expects($this->once())
            ->method('findPaginatedWithFilter')
            ->with($this->identicalTo($filter), 2, 20)
            ->willReturn(['items' => $items, 'total' => 25]);

        $page = $this->service->list(2, 20, $filter);

        self::assertInstanceOf(TestimonialPage::class, $page);
        self::assertSame($items, $page->items);
        self::assertSame(25, $page->total);
        self::assertSame(2, $page->page);
        self::assertSame(20, $page->limit);
        self::assertSame($filter, $page->filter);
        self::assertSame(2, $page->maxPages); // ceil(25 / 20)
    }

    public function testListWithEmptyTotalYieldsZeroMaxPages(): void
    {
        $filter = new TestimonialFilter(null, null, null, null, null, 'id', 'desc');

        $this->testimonialRepository
            ->method('findPaginatedWithFilter')
            ->willReturn(['items' => [], 'total' => 0]);

        $page = $this->service->list(1, 10, $filter);

        self::assertSame([], $page->items);
        self::assertSame(0, $page->total);
        self::assertSame(0, $page->maxPages);
    }

    public function testCustomerChoicesDelegatesToRepository(): void
    {
        $choices = [['id' => 7, 'label' => 'Иван Петров <ivan@example.com>']];

        $this->customerRepository
            ->expects($this->once())
            ->method('findChoicesForFilter')
            ->willReturn($choices);

        self::assertSame($choices, $this->service->customerChoices());
    }

    // ===== create =====

    public function testCreateSuccessPersistsTestimonial(): void
    {
        $request = Request::create('/admin/testimonials/new', 'POST');
        $choices = [['id' => 7, 'label' => 'Иван']];
        $customer = new Customer();
        self::setProperty($customer, 'id', 7);

        $form = $this->mockForm(submitted: true, valid: true, request: $request);

        $this->customerRepository->method('findChoicesForFilter')->willReturn($choices);

        $this->formFactory
            ->expects($this->once())
            ->method('create')
            ->with(TestimonialType::class, $this->isInstanceOf(Testimonial::class), ['customer_choices' => $choices])
            ->willReturnCallback(
                static function (string $type, Testimonial $testimonial, array $options) use ($form, $customer): FormInterface {
                    // Эмуляция связывания формы с моделью.
                    $testimonial->setName('Иван');
                    $testimonial->setContent('Отличный товар');
                    $testimonial->setRating(5);
                    $testimonial->setCustomer($customer);

                    return $form;
                }
            );

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(
                static fn(Testimonial $t): bool => $t->getName() === 'Иван' && $t->getCustomer() === $customer
            ));
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->create($request);

        self::assertTrue($result->saved);
        self::assertSame($form, $result->form);
    }

    public function testCreateInvalidFormDoesNotPersist(): void
    {
        $request = Request::create('/admin/testimonials/new', 'POST');
        $form = $this->mockForm(submitted: true, valid: false, request: $request);

        $this->customerRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $result = $this->service->create($request);

        self::assertFalse($result->saved);
        self::assertSame($form, $result->form);
    }

    // ===== update =====

    public function testUpdateSuccessFlushesWithoutPersist(): void
    {
        $testimonial = $this->testimonialWithId(1);
        $testimonial->setName('Старое имя');

        $request = Request::create('/admin/testimonials/1/edit', 'POST');
        $form = $this->mockForm(submitted: true, valid: true, request: $request);

        $this->customerRepository->method('findChoicesForFilter')->willReturn([]);

        $this->formFactory
            ->expects($this->once())
            ->method('create')
            ->with(TestimonialType::class, $this->identicalTo($testimonial), ['customer_choices' => []])
            ->willReturnCallback(
                static function (string $type, Testimonial $model, array $options) use ($form): FormInterface {
                    $model->setName('Новое имя')->setRating(3);

                    return $form;
                }
            );

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->update($request, $testimonial);

        self::assertTrue($result->saved);
        self::assertSame('Новое имя', $testimonial->getName());
        self::assertSame(3, $testimonial->getRating());
    }

    public function testUpdateInvalidFormDoesNotFlush(): void
    {
        $testimonial = $this->testimonialWithId(1);
        $testimonial->setName('Старое имя');

        $request = Request::create('/admin/testimonials/1/edit', 'POST');
        $form = $this->mockForm(submitted: true, valid: false, request: $request);

        $this->customerRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->entityManager->expects($this->never())->method('flush');

        $result = $this->service->update($request, $testimonial);

        self::assertFalse($result->saved);
        self::assertSame($form, $result->form);
        self::assertSame('Старое имя', $testimonial->getName());
    }

    // ===== delete =====

    public function testDeleteRemovesTestimonialAndFlushes(): void
    {
        $testimonial = $this->testimonialWithId(1);

        $this->entityManager
            ->expects($this->once())
            ->method('remove')
            ->with($this->identicalTo($testimonial));
        $this->entityManager->expects($this->once())->method('flush');

        self::assertTrue($this->service->delete($testimonial));
    }

    // ===== helpers =====

    private function mockForm(bool $submitted, bool $valid, Request $request): FormInterface
    {
        $form = $this->createMock(FormInterface::class);
        $form->expects($this->once())->method('handleRequest')->with($this->identicalTo($request))->willReturnSelf();
        $form->method('isSubmitted')->willReturn($submitted);
        $form->method('isValid')->willReturn($valid);

        return $form;
    }

    private function testimonialWithId(int $id): Testimonial
    {
        $testimonial = new Testimonial();
        self::setProperty($testimonial, 'id', $id);

        return $testimonial;
    }

    /**
     * @throws \ReflectionException
     */
    private static function setProperty(object $object, string $property, mixed $value): void
    {
        $reflection = new ReflectionObject($object)->getProperty($property);
        $reflection->setValue($object, $value);
    }
}
