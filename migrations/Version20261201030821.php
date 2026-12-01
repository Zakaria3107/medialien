<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201030821 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Circulation : prêts, réservations (file par œuvre), transferts entre sites, pénalités';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE fine (
                id INT AUTO_INCREMENT NOT NULL,
                type VARCHAR(16) NOT NULL,
                amount_cents INT NOT NULL,
                status VARCHAR(16) NOT NULL,
                created_at DATETIME NOT NULL,
                settled_at DATETIME DEFAULT NULL,
                member_id INT NOT NULL,
                loan_id INT DEFAULT NULL,
                INDEX idx_fine_member_status (member_id, status),
                INDEX IDX_BEA954927597D3FE (member_id),
                INDEX IDX_BEA95492CE73868F (loan_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE loan (
                id INT AUTO_INCREMENT NOT NULL,
                loaned_at DATETIME NOT NULL,
                due_at DATETIME NOT NULL,
                returned_at DATETIME DEFAULT NULL,
                renew_count SMALLINT NOT NULL,
                copy_id INT NOT NULL,
                member_id INT NOT NULL,
                loan_site_id INT NOT NULL,
                return_site_id INT DEFAULT NULL,
                INDEX idx_loan_member_open (member_id, returned_at),
                INDEX idx_loan_copy_open (copy_id, returned_at),
                INDEX idx_loan_due (due_at),
                INDEX IDX_C5D30D03A8752772 (copy_id),
                INDEX IDX_C5D30D037597D3FE (member_id),
                INDEX IDX_C5D30D03D8F29832 (loan_site_id),
                INDEX IDX_C5D30D03E0950499 (return_site_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE reservation (
                id INT AUTO_INCREMENT NOT NULL,
                status VARCHAR(16) NOT NULL,
                created_at DATETIME NOT NULL,
                ready_at DATETIME DEFAULT NULL,
                hold_until DATETIME DEFAULT NULL,
                closed_at DATETIME DEFAULT NULL,
                work_id INT NOT NULL,
                member_id INT NOT NULL,
                pickup_site_id INT NOT NULL,
                assigned_copy_id INT DEFAULT NULL,
                INDEX idx_reservation_queue (work_id, status, created_at),
                INDEX idx_reservation_member (member_id, status),
                INDEX IDX_42C84955BB3453DB (work_id),
                INDEX IDX_42C849557597D3FE (member_id),
                INDEX IDX_42C84955999F10EB (pickup_site_id),
                INDEX IDX_42C84955A2ED9FFD (assigned_copy_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE transfer (
                id INT AUTO_INCREMENT NOT NULL,
                reason VARCHAR(16) NOT NULL,
                status VARCHAR(16) NOT NULL,
                sent_at DATETIME NOT NULL,
                received_at DATETIME DEFAULT NULL,
                copy_id INT NOT NULL,
                from_site_id INT NOT NULL,
                to_site_id INT NOT NULL,
                reservation_id INT DEFAULT NULL,
                INDEX idx_transfer_status (status, to_site_id),
                INDEX IDX_4034A3C0A8752772 (copy_id),
                INDEX IDX_4034A3C070E3F5E9 (from_site_id),
                INDEX IDX_4034A3C078252BB3 (to_site_id),
                INDEX IDX_4034A3C0B83297E7 (reservation_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                fine
            ADD
                CONSTRAINT FK_BEA954927597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)
        SQL);
        $this->addSql('ALTER TABLE fine ADD CONSTRAINT FK_BEA95492CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id)');
        $this->addSql(<<<'SQL'
            ALTER TABLE
                loan
            ADD
                CONSTRAINT FK_C5D30D037597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                loan
            ADD
                CONSTRAINT FK_C5D30D03D8F29832 FOREIGN KEY (loan_site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                loan
            ADD
                CONSTRAINT FK_C5D30D03E0950499 FOREIGN KEY (return_site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                reservation
            ADD
                CONSTRAINT FK_42C84955BB3453DB FOREIGN KEY (work_id) REFERENCES work (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                reservation
            ADD
                CONSTRAINT FK_42C849557597D3FE FOREIGN KEY (member_id) REFERENCES `member` (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                reservation
            ADD
                CONSTRAINT FK_42C84955999F10EB FOREIGN KEY (pickup_site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                reservation
            ADD
                CONSTRAINT FK_42C84955A2ED9FFD FOREIGN KEY (assigned_copy_id) REFERENCES copy (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                transfer
            ADD
                CONSTRAINT FK_4034A3C0A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                transfer
            ADD
                CONSTRAINT FK_4034A3C070E3F5E9 FOREIGN KEY (from_site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                transfer
            ADD
                CONSTRAINT FK_4034A3C078252BB3 FOREIGN KEY (to_site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                transfer
            ADD
                CONSTRAINT FK_4034A3C0B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE fine DROP FOREIGN KEY FK_BEA954927597D3FE');
        $this->addSql('ALTER TABLE fine DROP FOREIGN KEY FK_BEA95492CE73868F');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03A8752772');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D037597D3FE');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03D8F29832');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03E0950499');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955BB3453DB');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849557597D3FE');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955999F10EB');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955A2ED9FFD');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0A8752772');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C070E3F5E9');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C078252BB3');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0B83297E7');
        $this->addSql('DROP TABLE fine');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE transfer');
    }
}
