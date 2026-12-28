<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228153731 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée un schéma par contexte : catalogue, panier, commande et stock';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE SCHEMA cart');
        $this->addSql('CREATE SCHEMA catalog');
        $this->addSql('CREATE SCHEMA ordering');
        $this->addSql('CREATE SCHEMA stock');
        $this->addSql('CREATE TABLE cart.cart (id UUID NOT NULL, code VARCHAR(20) DEFAULT NULL, version INT NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE cart.cart_line (ref VARCHAR(20) NOT NULL, quantity INT NOT NULL, position INT NOT NULL, cart_id UUID NOT NULL, PRIMARY KEY (cart_id, ref))');
        // Les clés primaires suffiraient : cet index et celui de purchase_line viennent des clés étrangères, et Doctrine les redemanderait.
        $this->addSql('CREATE INDEX IDX_FD847DF61AD5CDBF ON cart.cart_line (cart_id)');
        $this->addSql('CREATE TABLE catalog.product (ref VARCHAR(20) NOT NULL, name VARCHAR(80) NOT NULL, cents INT NOT NULL, PRIMARY KEY (ref))');
        $this->addSql('CREATE TABLE cart.promo_code (code VARCHAR(20) NOT NULL, percentage NUMERIC(4, 2) NOT NULL, minimum_cents INT NOT NULL, last_day DATE NOT NULL, PRIMARY KEY (code))');
        $this->addSql('CREATE TABLE ordering.purchase (id UUID NOT NULL, reference VARCHAR(18) NOT NULL, cart_id UUID NOT NULL, placed_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, discount_label VARCHAR(80) DEFAULT NULL, discount_cents INT DEFAULT NULL, total_cents INT NOT NULL, status VARCHAR(10) NOT NULL, shortages JSON NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_F4BEA8DAAEA34913 ON ordering.purchase (reference)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_F4BEA8DA1AD5CDBF ON ordering.purchase (cart_id)');
        $this->addSql('CREATE TABLE ordering.purchase_line (ref VARCHAR(20) NOT NULL, name VARCHAR(80) NOT NULL, cents INT NOT NULL, quantity INT NOT NULL, position INT NOT NULL, order_id UUID NOT NULL, PRIMARY KEY (order_id, ref))');
        $this->addSql('CREATE INDEX IDX_78BB655C8D9F6D38 ON ordering.purchase_line (order_id)');
        $this->addSql('CREATE TABLE stock.reservation (order_id UUID NOT NULL, quantities JSON NOT NULL, status VARCHAR(10) NOT NULL, shortages JSON NOT NULL, PRIMARY KEY (order_id))');
        $this->addSql('CREATE TABLE stock.stock_item (ref VARCHAR(20) NOT NULL, available INT NOT NULL, PRIMARY KEY (ref))');
        $this->addSql('CREATE TABLE cart.three_for_two (id INT NOT NULL, refs JSON NOT NULL, PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE cart.cart_line ADD CONSTRAINT FK_FD847DF61AD5CDBF FOREIGN KEY (cart_id) REFERENCES cart.cart (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE ordering.purchase_line ADD CONSTRAINT FK_78BB655C8D9F6D38 FOREIGN KEY (order_id) REFERENCES ordering.purchase (id) NOT DEFERRABLE');

        // Doctrine ne génère ni ne compare les CHECK. Ils arrêtent une écriture qui ne passerait pas par le métier.
        $this->addSql('ALTER TABLE catalog.product ADD CONSTRAINT product_cents CHECK (cents BETWEEN 1 AND 1000000)');
        $this->addSql('ALTER TABLE cart.cart ADD CONSTRAINT cart_version CHECK (version >= 1)');
        $this->addSql('ALTER TABLE cart.cart_line ADD CONSTRAINT cart_line_quantity CHECK (quantity BETWEEN 1 AND 10)');
        $this->addSql('ALTER TABLE cart.promo_code ADD CONSTRAINT promo_code_percentage CHECK (percentage BETWEEN 1 AND 50)');
        $this->addSql('ALTER TABLE cart.promo_code ADD CONSTRAINT promo_code_minimum CHECK (minimum_cents >= 0)');
        $this->addSql('ALTER TABLE cart.three_for_two ADD CONSTRAINT three_for_two_only_one CHECK (id = 1)');
        $this->addSql('ALTER TABLE ordering.purchase ADD CONSTRAINT purchase_total CHECK (total_cents >= 0)');
        // Un CHECK accepte ce qui vaut NULL : le libellé et le montant vont ensemble.
        $this->addSql('ALTER TABLE ordering.purchase ADD CONSTRAINT purchase_discount CHECK (discount_cents >= 1 AND (discount_label IS NULL) = (discount_cents IS NULL))');
        $this->addSql('ALTER TABLE ordering.purchase_line ADD CONSTRAINT purchase_line_cents CHECK (cents >= 1)');
        $this->addSql('ALTER TABLE ordering.purchase_line ADD CONSTRAINT purchase_line_quantity CHECK (quantity BETWEEN 1 AND 10)');
        $this->addSql('ALTER TABLE stock.stock_item ADD CONSTRAINT stock_item_available CHECK (available >= 0)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cart.cart_line DROP CONSTRAINT FK_FD847DF61AD5CDBF');
        $this->addSql('ALTER TABLE ordering.purchase_line DROP CONSTRAINT FK_78BB655C8D9F6D38');
        $this->addSql('DROP TABLE cart.cart');
        $this->addSql('DROP TABLE cart.cart_line');
        $this->addSql('DROP TABLE catalog.product');
        $this->addSql('DROP TABLE cart.promo_code');
        $this->addSql('DROP TABLE ordering.purchase');
        $this->addSql('DROP TABLE ordering.purchase_line');
        $this->addSql('DROP TABLE stock.reservation');
        $this->addSql('DROP TABLE stock.stock_item');
        $this->addSql('DROP TABLE cart.three_for_two');
        // Ajouté à la main : sans cela, revenir en arrière puis avancer échoue, car les schémas existent encore.
        $this->addSql('DROP SCHEMA cart');
        $this->addSql('DROP SCHEMA catalog');
        $this->addSql('DROP SCHEMA ordering');
        $this->addSql('DROP SCHEMA stock');
    }
}
