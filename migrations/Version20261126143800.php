<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261126143800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE banner_images (
              id BIGINT AUTO_INCREMENT NOT NULL,
              image VARCHAR(255) NOT NULL,
              description VARCHAR(255) DEFAULT NULL,
              link VARCHAR(255) DEFAULT NULL,
              banner_id BIGINT NOT NULL,
              INDEX IDX_6361549C684EC833 (banner_id),
              PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE banners (
              id BIGINT AUTO_INCREMENT NOT NULL,
              title VARCHAR(255) NOT NULL,
              placement VARCHAR(16) DEFAULT 'home' NOT NULL,
              status TINYINT DEFAULT 1 NOT NULL,
              created_at DATETIME NOT NULL,
              updated_at DATETIME NOT NULL,
              banner_category_id BIGINT DEFAULT NULL,
              INDEX IDX_250F25688B8E8428 (created_at),
              INDEX IDX_250F256822311791 (banner_category_id),
              PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE testimonials (
              id BIGINT AUTO_INCREMENT NOT NULL,
              name VARCHAR(255) NOT NULL,
              content LONGTEXT NOT NULL,
              rating SMALLINT DEFAULT 5 NOT NULL,
              status TINYINT DEFAULT 1 NOT NULL,
              created_at DATETIME NOT NULL,
              updated_at DATETIME NOT NULL,
              customer_id BIGINT DEFAULT NULL,
              INDEX IDX_383115799395C3F3 (customer_id),
              PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE widget_products (
              id BIGINT AUTO_INCREMENT NOT NULL,
              type VARCHAR(16) DEFAULT 'new' NOT NULL,
              position INT DEFAULT 100 NOT NULL,
              status TINYINT DEFAULT 1 NOT NULL,
              created_at DATETIME NOT NULL,
              updated_at DATETIME NOT NULL,
              widget_product_id BIGINT DEFAULT NULL,
              INDEX IDX_5FD7877B462CE4F5 (position),
              INDEX IDX_5FD7877B8B8E8428 (created_at),
              INDEX idx_widget_products_type_status (type, status),
              INDEX IDX_5FD7877B317931BD (widget_product_id),
              PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              banner_images
            ADD
              CONSTRAINT FK_6361549C684EC833 FOREIGN KEY (banner_id) REFERENCES banners (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              banners
            ADD
              CONSTRAINT FK_250F256822311791 FOREIGN KEY (banner_category_id) REFERENCES categories (id) ON DELETE
            SET
              NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              testimonials
            ADD
              CONSTRAINT FK_383115799395C3F3 FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE
            SET
              NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              widget_products
            ADD
              CONSTRAINT FK_5FD7877B317931BD FOREIGN KEY (widget_product_id) REFERENCES products (id) ON DELETE
            SET
              NULL
        SQL);
        $this->addSql('ALTER TABLE categories ADD description LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE customers ADD created_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_62534E218B8E8428 ON customers (created_at)');
        $this->addSql('ALTER TABLE deliveries ADD description LONGTEXT NOT NULL, ADD price BIGINT DEFAULT 0 NOT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              order_items
            CHANGE
              quantity quantity INT DEFAULT 1 NOT NULL,
            CHANGE
              price price BIGINT DEFAULT 0 NOT NULL,
            CHANGE
              total total BIGINT DEFAULT 0 NOT NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              orders
            CHANGE
              delivery_price delivery_price BIGINT DEFAULT 0 NOT NULL,
            CHANGE
              delivery_total delivery_total BIGINT DEFAULT 0 NOT NULL,
            CHANGE
              items_total items_total BIGINT DEFAULT 0 NOT NULL,
            CHANGE
              discount_total discount_total BIGINT DEFAULT 0 NOT NULL,
            CHANGE
              total total BIGINT DEFAULT 0 NOT NULL
        SQL);
        $this->addSql('CREATE INDEX IDX_E52FFDEE8B8E8428 ON orders (created_at)');
        $this->addSql('ALTER TABLE products CHANGE description description LONGTEXT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_B3BA5A5A8B8E8428 ON products (created_at)');
        $this->addSql('ALTER TABLE promotions CHANGE type type VARCHAR(16) DEFAULT \'percent\' NOT NULL');
        $this->addSql('CREATE INDEX IDX_7B74A43F8B8E8428 ON visitors (created_at)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE banner_images DROP FOREIGN KEY FK_6361549C684EC833');
        $this->addSql('ALTER TABLE banners DROP FOREIGN KEY FK_250F256822311791');
        $this->addSql('ALTER TABLE testimonials DROP FOREIGN KEY FK_383115799395C3F3');
        $this->addSql('ALTER TABLE widget_products DROP FOREIGN KEY FK_5FD7877B317931BD');
        $this->addSql('DROP TABLE banner_images');
        $this->addSql('DROP TABLE banners');
        $this->addSql('DROP TABLE testimonials');
        $this->addSql('DROP TABLE widget_products');
        $this->addSql('ALTER TABLE categories DROP description');
        $this->addSql('DROP INDEX IDX_62534E218B8E8428 ON customers');
        $this->addSql('ALTER TABLE customers DROP created_at');
        $this->addSql('ALTER TABLE deliveries DROP description, DROP price');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              order_items
            CHANGE
              quantity quantity INT NOT NULL,
            CHANGE
              price price BIGINT NOT NULL,
            CHANGE
              total total BIGINT NOT NULL
        SQL);
        $this->addSql('DROP INDEX IDX_E52FFDEE8B8E8428 ON orders');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              orders
            CHANGE
              delivery_price delivery_price BIGINT NOT NULL,
            CHANGE
              items_total items_total BIGINT NOT NULL,
            CHANGE
              discount_total discount_total BIGINT NOT NULL,
            CHANGE
              delivery_total delivery_total BIGINT NOT NULL,
            CHANGE
              total total BIGINT NOT NULL
        SQL);
        $this->addSql('DROP INDEX IDX_B3BA5A5A8B8E8428 ON products');
        $this->addSql('ALTER TABLE products CHANGE description description LONGTEXT NOT NULL');
        $this->addSql('ALTER TABLE promotions CHANGE type type VARCHAR(16) NOT NULL');
        $this->addSql('DROP INDEX IDX_7B74A43F8B8E8428 ON visitors');
    }
}
