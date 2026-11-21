<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\BannerFilter;
use App\Dto\Admin\BannerPage;
use App\Dto\Admin\FormResult;
use App\Entity\Banner;
use App\Entity\BannerImage;
use App\Enum\ImageType;
use App\Form\BannerType;
use App\Repository\BannerRepository;
use App\Repository\CategoryRepository;
use App\Service\ImageProcessor;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\InvalidArgumentException;
use Random\RandomException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

final class BannerService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
        private readonly BannerRepository $bannerRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly ImageProcessor $imageProcessor,
        private readonly TagAwareCacheInterface $tagAwareRedisPool,
    ) {
    }

    /**
     * Список баннеров с фильтрацией, сортировкой и постраничной навигацией.
     */
    public function list(int $page, int $limit, BannerFilter $filter): BannerPage
    {
        $result = $this->bannerRepository->findPaginatedWithFilter($filter, $page, $limit);

        return new BannerPage(
            items: $result['items'],
            total: (int) $result['total'],
            page: $page,
            limit: $limit,
            filter: $filter,
        );
    }

    /**
     * Список категорий для select2 (фильтр и форма).
     *
     * @return array<int, array{id: int, title: string, depth: int}>
     *
     * @throws InvalidArgumentException
     */
    public function categoryChoices(): array
    {
        return $this->categoryRepository->findChoicesForFilter();
    }

    /**
     * @throws InvalidArgumentException
     * @throws RandomException
     */
    public function create(Request $request): FormResult
    {
        $banner = new Banner();
        $form = $this->createForm($banner);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Картинкам нужен id баннера (каталог uploads/banners/{id}),
            // поэтому flush выполняется до обработки файлов.
            $this->syncPlacement($banner);

            // Новые строки снимается с коллекции: cascade persist вставил бы их
            // в первой flush, а колонка image NOT NULL и файл ещё не обработан.
            $this->detachNewImages($banner->getImages());

            $this->entityManager->persist($banner);
            $this->entityManager->flush();

            $this->processImages($banner, $form);
            $this->entityManager->flush();

            $this->invalidateActiveCache();

            return new FormResult($form, true);
        }

        return new FormResult($form, false);
    }

    /**
     * @throws InvalidArgumentException
     * @throws RandomException
     */
    public function update(Request $request, Banner $banner): FormResult
    {
        $form = $this->createForm($banner);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->processImages($banner, $form);
            $this->syncPlacement($banner);

            $this->entityManager->flush();

            $this->invalidateActiveCache();

            return new FormResult($form, true);
        }

        return new FormResult($form, false);
    }

    /**
     * Полное удаление баннера: записи картинок уходят каскадом,
     * файлы баннера удаляются с диска (каталог uploads/banners/{id}).
     */
    public function delete(Banner $banner): void
    {
        $id = (int) $banner->getId();

        $this->entityManager->remove($banner);
        $this->entityManager->flush();

        $this->imageProcessor->deleteEntityFiles(ImageType::Banner, $id);

        $this->invalidateActiveCache();
    }

    /**
     * Снимает с коллекции строки картинок, которых ещё нет в БД (id = null).
     * Они будут добавлены обратно в processImages() после получения id баннера.
     *
     * @param Collection<int, BannerImage> $images
     */
    private function detachNewImages(Collection $images): void
    {
        foreach ($images->toArray() as $image) {
            if (null === $image->getId()) {
                $images->removeElement($image);
            }
        }
    }

    /**
     * Размещение «Главная страница» не имеет категории: привязку сбрасываем,
     * чтобы фронт не видел лишнюю категорию у баннера главной.
     */
    private function syncPlacement(Banner $banner): void
    {
        if ($banner->isHome()) {
            $banner->setCategory(null);
        }
    }

    /**
     * Картинки баннера: новые файлы — на диск, помеченные delete — файл + запись удаляются.
     * Замена файла существующей записи вытесняет старый файл на диске.
     * Новая строка без выбранного файла выбрасывается: поле image NOT NULL.
     *
     * @throws RandomException
     */
    private function processImages(Banner $banner, FormInterface $form): void
    {
        if (null === $banner->getId()) {
            return;
        }

        foreach ($form->get('images') as $entry) {
            /** @var BannerImage $image */
            $image = $entry->getData();
            $delete = (bool) $entry->get('delete')->getData();

            /** @var UploadedFile|null $file */
            $file = $entry->get('image')->getData();
            $hasFile = $file instanceof UploadedFile && $file->isValid() && $file->getSize() > 0;

            if ($delete) {
                if (null !== $image->getId()) {
                    $this->imageProcessor->delete((string) $image->getImage());
                    $banner->removeBannerImage($image);
                    $this->entityManager->remove($image);
                }

                continue;
            }

            if ($hasFile) {
                $oldPath = $image->getImage();

                $image->setImage(
                    $this->imageProcessor->upload($file, ImageType::Banner, (int) $banner->getId()),
                );

                $banner->addBannerImage($image);
                $this->entityManager->persist($image);

                // Замена файла в существующей записи — старый файл с диска.
                if (null !== $oldPath && $oldPath !== $image->getImage()) {
                    $this->imageProcessor->delete($oldPath);
                }

                continue;
            }

            // Новая строка без выбранного файла — выкидываем,
            // чтобы не создавать запись с пустым не-null-полем image.
            if (null === $image->getId()) {
                $banner->removeBannerImage($image);
            }
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function createForm(Banner $banner): FormInterface
    {
        return $this->formFactory->create(BannerType::class, $banner, [
            'category_choices' => $this->categoryChoices(),
        ]);
    }

    /** Инвалидация снимка активных баннеров витрины. */
    private function invalidateActiveCache(): void
    {
        $this->tagAwareRedisPool->invalidateTags([BannerRepository::TAG_ACTIVE]);
    }
}
