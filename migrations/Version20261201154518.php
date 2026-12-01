<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201154518 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalogue : sites, oeuvres, editions, exemplaires, contributeurs';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE contributor (id INT AUTO_INCREMENT NOT NULL, full_name VARCHAR(255) NOT NULL, INDEX idx_contributor_full_name (full_name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE copy (id INT AUTO_INCREMENT NOT NULL, barcode VARCHAR(32) NOT NULL, status VARCHAR(20) NOT NULL, replacement_price_cents INT UNSIGNED NOT NULL, acquired_at DATE NOT NULL, edition_id INT NOT NULL, site_id INT NOT NULL, INDEX idx_copy_status (status), INDEX idx_copy_edition_status (edition_id, status), UNIQUE INDEX uniq_copy_barcode (barcode), INDEX IDX_4DBABB8274281A5E (edition_id), INDEX IDX_4DBABB82F6BD1646 (site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id INT AUTO_INCREMENT NOT NULL, isbn VARCHAR(13) DEFAULT NULL, publisher VARCHAR(255) DEFAULT NULL, year SMALLINT UNSIGNED DEFAULT NULL, language VARCHAR(10) NOT NULL, cover_url VARCHAR(255) DEFAULT NULL, olid VARCHAR(32) DEFAULT NULL, data_status VARCHAR(20) NOT NULL, work_id INT NOT NULL, INDEX idx_edition_data_status (data_status), UNIQUE INDEX uniq_edition_isbn (isbn), INDEX IDX_A891181FBB3453DB (work_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition_contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(20) NOT NULL, position SMALLINT UNSIGNED NOT NULL, edition_id INT NOT NULL, contributor_id INT NOT NULL, UNIQUE INDEX uniq_edition_contribution (edition_id, contributor_id, role), INDEX IDX_8B1BF0E074281A5E (edition_id), INDEX IDX_8B1BF0E07A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE site (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, address VARCHAR(255) NOT NULL, UNIQUE INDEX uniq_site_name (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, type VARCHAR(10) NOT NULL, summary LONGTEXT DEFAULT NULL, INDEX idx_work_title (title), INDEX idx_work_type (type), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work_contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(20) NOT NULL, position SMALLINT UNSIGNED NOT NULL, work_id INT NOT NULL, contributor_id INT NOT NULL, UNIQUE INDEX uniq_work_contribution (work_id, contributor_id, role), INDEX IDX_E8474CFFBB3453DB (work_id), INDEX IDX_E8474CFF7A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB8274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB82F6BD1646 FOREIGN KEY (site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES work (id)');
        $this->addSql('ALTER TABLE edition_contribution ADD CONSTRAINT FK_8B1BF0E074281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE edition_contribution ADD CONSTRAINT FK_8B1BF0E07A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id)');
        $this->addSql('ALTER TABLE work_contribution ADD CONSTRAINT FK_E8474CFFBB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE work_contribution ADD CONSTRAINT FK_E8474CFF7A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB8274281A5E');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB82F6BD1646');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181FBB3453DB');
        $this->addSql('ALTER TABLE edition_contribution DROP FOREIGN KEY FK_8B1BF0E074281A5E');
        $this->addSql('ALTER TABLE edition_contribution DROP FOREIGN KEY FK_8B1BF0E07A19A357');
        $this->addSql('ALTER TABLE work_contribution DROP FOREIGN KEY FK_E8474CFFBB3453DB');
        $this->addSql('ALTER TABLE work_contribution DROP FOREIGN KEY FK_E8474CFF7A19A357');
        $this->addSql('DROP TABLE contributor');
        $this->addSql('DROP TABLE copy');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE edition_contribution');
        $this->addSql('DROP TABLE site');
        $this->addSql('DROP TABLE work');
        $this->addSql('DROP TABLE work_contribution');
    }
}
