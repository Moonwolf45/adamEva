<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Entity\Product;
use App\Service\TextNormalizer;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Doctrine\ORM\Events;
use Doctrine\Persistence\Event\LifecycleEventArgs;

#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: 'postSoftDelete')]
class ProductSearchListener
{
    private Connection $manticoreConnection;
    private TextNormalizer $textNormalizer;

    /**
     * Флаг для массовых операций (импорт): построчная индексация отключается,
     * индекс пересобирается оптом командой app:manticore:reindex.
     */
    private bool $enabled = true;

    public function __construct(
        #[Target('manticoreConnection')]
        Connection $manticoreConnection,
        TextNormalizer $textNormalizer
    )
    {
        $this->manticoreConnection = $manticoreConnection;
        $this->textNormalizer = $textNormalizer;
    }

    public function disable(): void
    {
        $this->enabled = false;
    }

    public function enable(): void
    {
        $this->enabled = true;
    }

    public function postPersist(LifecycleEventArgs $args): void
    {
        if (!$this->enabled) {
            return;
        }

        $entity = $args->getObject();

        if (!$entity instanceof Product) {
            return;
        }

        $this->indexProduct($entity);
    }

    public function postUpdate(LifecycleEventArgs $args): void
    {
        if (!$this->enabled) {
            return;
        }

        $entity = $args->getObject();

        if (!$entity instanceof Product) {
            return;
        }

        $this->indexProduct($entity);
    }

    public function postRemove(LifecycleEventArgs $args): void
    {
        $this->removeFromIndex($args);
    }

    /**
     * Мягкое удаление (Gedmo SoftDeleteable) не срабатывает как postRemove/postUpdate,
     * поэтому удаляем товар из индекса по собственному событию Gedmo.
     */
    public function postSoftDelete(LifecycleEventArgs $args): void
    {
        $this->removeFromIndex($args);
    }

    private function removeFromIndex(LifecycleEventArgs $args): void
    {
        if (!$this->enabled) {
            return;
        }

        $entity = $args->getObject();

        if (!$entity instanceof Product) {
            return;
        }

        $this->manticoreConnection->executeStatement(
            'DELETE FROM products WHERE external_id = ?',
            [$entity->getId()]
        );
    }

    private function indexProduct(Product $product): void
    {
        // Manticore не принимает NULL в атрибутах — приводим к строке.
        $this->manticoreConnection->executeStatement(
            'REPLACE INTO products (
                id, 
                external_id, 
                title, 
                description, 
                model, 
                article, 
                status
            ) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $product->getId(),
                $product->getId(),
                $this->textNormalizer->toPlainText($product->getTitle()),
                $this->textNormalizer->toPlainText($product->getDescription()),
                $this->textNormalizer->toPlainText($product->getModel()),
                $this->textNormalizer->toPlainText($product->getArticle()),
                (int) $product->isStatus(),
            ]
        );
    }
}
