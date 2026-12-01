<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201154617 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adherents : formules, comptes utilisateurs, adherents';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE `member` (id INT AUTO_INCREMENT NOT NULL, card_number VARCHAR(20) NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, membership_ends_at DATE NOT NULL, status VARCHAR(20) NOT NULL, user_id INT NOT NULL, plan_id INT NOT NULL, home_site_id INT NOT NULL, UNIQUE INDEX UNIQ_70E4FA78A76ED395 (user_id), INDEX idx_member_status (status), INDEX idx_member_membership_ends_at (membership_ends_at), INDEX idx_member_last_name (last_name, first_name), UNIQUE INDEX uniq_member_card_number (card_number), INDEX IDX_70E4FA78E899029B (plan_id), INDEX IDX_70E4FA78439DDD1E (home_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE membership_plan (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(50) NOT NULL, max_loans SMALLINT UNSIGNED NOT NULL, loan_days SMALLINT UNSIGNED NOT NULL, max_renewals SMALLINT UNSIGNED NOT NULL, max_reservations SMALLINT UNSIGNED NOT NULL, daily_fine_cents INT UNSIGNED NOT NULL, annual_fee_cents INT UNSIGNED NOT NULL, UNIQUE INDEX uniq_membership_plan_name (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX uniq_user_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE `member` ADD CONSTRAINT FK_70E4FA78A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE `member` ADD CONSTRAINT FK_70E4FA78E899029B FOREIGN KEY (plan_id) REFERENCES membership_plan (id)');
        $this->addSql('ALTER TABLE `member` ADD CONSTRAINT FK_70E4FA78439DDD1E FOREIGN KEY (home_site_id) REFERENCES site (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78A76ED395');
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78E899029B');
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78439DDD1E');
        $this->addSql('DROP TABLE `member`');
        $this->addSql('DROP TABLE membership_plan');
        $this->addSql('DROP TABLE `user`');
    }
}
