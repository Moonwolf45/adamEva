<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\DeliveryFilter;
use App\Dto\Admin\DeliveryPage;
use App\Dto\Admin\FormResult;
use App\Entity\Delivery;
use App\Form\DeliveryType;
use App\Repository\DeliveryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

final class DeliveryService
{

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
        private readonly DeliveryRepository $deliveryRepository
    ) {
    }

    public function list(
        int $page,
        int $limit,
        DeliveryFilter $filter
    ): DeliveryPage {
        $result = $this->deliveryRepository->findPaginatedWithFilter(
            $filter,
            $page,
            $limit
        );

        return new DeliveryPage(
            items: $result['items'],
            total: (int) $result['total'],
            page: $page,
            limit: $limit,
            filter: $filter
        );
    }

    public function create(Request $request): FormResult
    {
        $delivery = new Delivery();
        $form = $this->formFactory->create(DeliveryType::class, $delivery);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($delivery);
            $this->entityManager->flush();

            return new FormResult($form, true);
        }

        return new FormResult($form, false);
    }

    public function update(Request $request, Delivery $delivery): FormResult
    {
        $form = $this->formFactory->create(DeliveryType::class, $delivery);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            return new FormResult($form, true);
        }

        return new FormResult($form, false);
    }

    /**
     * Удаление доставки.
     *
     * Order.has RESTRICT-ограничение на delivery_id,
     * поэтому удаление используемой доставки невозможно — возвращаем false.
     */
    public function delete(Delivery $delivery): bool
    {
        $this->entityManager->remove($delivery);

        try {
            $this->entityManager->flush();
        } catch (Throwable) {
            $this->entityManager->clear();

            return false;
        }

        return true;
    }
}
