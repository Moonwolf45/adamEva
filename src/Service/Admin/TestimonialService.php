<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\FormResult;
use App\Dto\Admin\TestimonialFilter;
use App\Dto\Admin\TestimonialPage;
use App\Entity\Testimonial;
use App\Form\TestimonialType;
use App\Repository\CustomerRepository;
use App\Repository\TestimonialRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

final class TestimonialService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
        private readonly TestimonialRepository $testimonialRepository,
        private readonly CustomerRepository $customerRepository,
    ) {
    }

    /**
     * Список отзывов с фильтрацией, сортировкой и постраничной навигацией.
     */
    public function list(
        int $page,
        int $limit,
        TestimonialFilter $filter
    ): TestimonialPage {
        $result = $this->testimonialRepository->findPaginatedWithFilter(
            $filter,
            $page,
            $limit
        );

        return new TestimonialPage(
            items: $result['items'],
            total: (int) $result['total'],
            page: $page,
            limit: $limit,
            filter: $filter
        );
    }

    /**
     * Список покупателей для выбора в форме.
     *
     * @return list<array{id: int, label: string}>
     */
    public function customerChoices(): array
    {
        return $this->customerRepository->findChoicesForFilter();
    }

    public function create(Request $request): FormResult
    {
        $testimonial = new Testimonial();
        $form = $this->createForm($testimonial);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($testimonial);
            $this->entityManager->flush();

            return new FormResult($form, true);
        }

        return new FormResult($form, false);
    }

    public function update(Request $request, Testimonial $testimonial): FormResult
    {
        $form = $this->createForm($testimonial);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            return new FormResult($form, true);
        }

        return new FormResult($form, false);
    }

    public function delete(Testimonial $testimonial): bool
    {
        $this->entityManager->remove($testimonial);
        $this->entityManager->flush();

        return true;
    }

    /**
     * @return FormInterface<Testimonial>
     */
    private function createForm(Testimonial $testimonial): FormInterface
    {
        return $this->formFactory->create(TestimonialType::class, $testimonial, [
            'customer_choices' => $this->customerChoices(),
        ]);
    }
}
