<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201154745 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Circulation : prets, reservations, transferts, penalites';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE loan (id INT AUTO_INCREMENT NOT NULL, loaned_at DATETIME NOT NULL, due_at DATETIME NOT NULL, returned_at DATETIME DEFAULT NULL, renewal_count SMALLINT UNSIGNED NOT NULL, member_id INT NOT NULL, copy_id INT NOT NULL, active_copy_id INT DEFAULT NULL, INDEX idx_loan_member_returned (member_id, returned_at), INDEX idx_loan_due_at (due_at), INDEX idx_loan_returned_at (returned_at), INDEX idx_loan_loaned_at (loaned_at), UNIQUE INDEX uniq_loan_active_copy (active_copy_id), INDEX IDX_C5D30D037597D3FE (member_id), INDEX IDX_C5D30D03A8752772 (copy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE penalty (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, amount_cents INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, paid_at DATETIME DEFAULT NULL, member_id INT NOT NULL, loan_id INT DEFAULT NULL, INDEX idx_penalty_member_paid (member_id, paid_at), INDEX idx_penalty_created_at (created_at), INDEX IDX_AFE28FD87597D3FE (member_id), INDEX IDX_AFE28FD8CE73868F (loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, ready_at DATETIME DEFAULT NULL, hold_until DATETIME DEFAULT NULL, active_key VARCHAR(32) DEFAULT NULL, member_id INT NOT NULL, edition_id INT NOT NULL, pickup_site_id INT NOT NULL, assigned_copy_id INT DEFAULT NULL, INDEX idx_reservation_queue (edition_id, status, created_at), INDEX idx_reservation_status (status), INDEX idx_reservation_hold_until (hold_until), UNIQUE INDEX uniq_reservation_active_key (active_key), INDEX IDX_42C849557597D3FE (member_id), INDEX IDX_42C8495574281A5E (edition_id), INDEX IDX_42C84955999F10EB (pickup_site_id), INDEX IDX_42C84955A2ED9FFD (assigned_copy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE transfer (id INT AUTO_INCREMENT NOT NULL, reason VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, sent_at DATETIME NOT NULL, received_at DATETIME DEFAULT NULL, copy_id INT NOT NULL, reservation_id INT DEFAULT NULL, from_site_id INT NOT NULL, to_site_id INT NOT NULL, INDEX idx_transfer_status (status), INDEX idx_transfer_sent_at (sent_at), INDEX IDX_4034A3C0A8752772 (copy_id), INDEX IDX_4034A3C0B83297E7 (reservation_id), INDEX IDX_4034A3C070E3F5E9 (from_site_id), INDEX IDX_4034A3C078252BB3 (to_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D037597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D032B399B6C FOREIGN KEY (active_copy_id) REFERENCES copy (id)');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD87597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD8CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849557597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955999F10EB FOREIGN KEY (pickup_site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955A2ED9FFD FOREIGN KEY (assigned_copy_id) REFERENCES copy (id)');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id)');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C070E3F5E9 FOREIGN KEY (from_site_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C078252BB3 FOREIGN KEY (to_site_id) REFERENCES site (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D037597D3FE');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03A8752772');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D032B399B6C');
        $this->addSql('ALTER TABLE penalty DROP FOREIGN KEY FK_AFE28FD87597D3FE');
        $this->addSql('ALTER TABLE penalty DROP FOREIGN KEY FK_AFE28FD8CE73868F');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849557597D3FE');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495574281A5E');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955999F10EB');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955A2ED9FFD');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0A8752772');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0B83297E7');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C070E3F5E9');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C078252BB3');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE penalty');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE transfer');
    }
}
