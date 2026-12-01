<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201030557 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalogue : sites, œuvres, éditions, contributeurs (rôles + position), exemplaires (+ table Messenger du pack webapp)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE contributor (
                id INT AUTO_INCREMENT NOT NULL,
                full_name VARCHAR(255) NOT NULL,
                INDEX idx_contributor_name (full_name),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE copy (
                id INT AUTO_INCREMENT NOT NULL,
                barcode VARCHAR(32) NOT NULL,
                status VARCHAR(16) NOT NULL,
                edition_id INT NOT NULL,
                home_site_id INT NOT NULL,
                current_site_id INT NOT NULL,
                INDEX idx_copy_status (status),
                UNIQUE INDEX uniq_copy_barcode (barcode),
                INDEX IDX_4DBABB8274281A5E (edition_id),
                INDEX IDX_4DBABB82439DDD1E (home_site_id),
                INDEX IDX_4DBABB825CB093C3 (current_site_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE edition (
                id INT AUTO_INCREMENT NOT NULL,
                isbn VARCHAR(13) DEFAULT NULL,
                publisher VARCHAR(255) DEFAULT NULL,
                year SMALLINT DEFAULT NULL,
                language VARCHAR(8) DEFAULT NULL,
                page_count INT DEFAULT NULL,
                duration_minutes INT DEFAULT NULL,
                cover_url VARCHAR(500) DEFAULT NULL,
                replacement_price_cents INT NOT NULL,
                source VARCHAR(16) NOT NULL,
                imported_at DATETIME DEFAULT NULL,
                incomplete TINYINT NOT NULL,
                work_id INT NOT NULL,
                INDEX idx_edition_incomplete (incomplete),
                UNIQUE INDEX uniq_edition_isbn (isbn),
                INDEX IDX_A891181FBB3453DB (work_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE edition_contributor (
                id INT AUTO_INCREMENT NOT NULL,
                role VARCHAR(16) NOT NULL,
                position SMALLINT NOT NULL,
                edition_id INT NOT NULL,
                contributor_id INT NOT NULL,
                UNIQUE INDEX uniq_edition_contributor_role (edition_id, contributor_id, role),
                INDEX IDX_9F7EB14D74281A5E (edition_id),
                INDEX IDX_9F7EB14D7A19A357 (contributor_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE site (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(100) NOT NULL,
                address VARCHAR(255) NOT NULL,
                UNIQUE INDEX uniq_site_name (name),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE work (
                id INT AUTO_INCREMENT NOT NULL,
                original_language VARCHAR(8) DEFAULT NULL,
                year SMALLINT DEFAULT NULL,
                summary LONGTEXT DEFAULT NULL,
                title VARCHAR(255) NOT NULL,
                type VARCHAR(16) NOT NULL,
                INDEX idx_work_title (title),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE work_contributor (
                id INT AUTO_INCREMENT NOT NULL,
                role VARCHAR(16) NOT NULL,
                position SMALLINT NOT NULL,
                work_id INT NOT NULL,
                contributor_id INT NOT NULL,
                UNIQUE INDEX uniq_work_contributor_role (work_id, contributor_id, role),
                INDEX IDX_C5AE7750BB3453DB (work_id),
                INDEX IDX_C5AE77507A19A357 (contributor_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
                id BIGINT AUTO_INCREMENT NOT NULL,
                body LONGTEXT NOT NULL,
                headers LONGTEXT NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL,
                available_at DATETIME NOT NULL,
                delivered_at DATETIME DEFAULT NULL,
                INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (
                    queue_name, available_at, delivered_at,
                    id
                ),
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                copy
            ADD
                CONSTRAINT FK_4DBABB8274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                copy
            ADD
                CONSTRAINT FK_4DBABB82439DDD1E FOREIGN KEY (home_site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                copy
            ADD
                CONSTRAINT FK_4DBABB825CB093C3 FOREIGN KEY (current_site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                edition
            ADD
                CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES work (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                edition_contributor
            ADD
                CONSTRAINT FK_9F7EB14D74281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                edition_contributor
            ADD
                CONSTRAINT FK_9F7EB14D7A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                work_contributor
            ADD
                CONSTRAINT FK_C5AE7750BB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                work_contributor
            ADD
                CONSTRAINT FK_C5AE77507A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id)
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB8274281A5E');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB82439DDD1E');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB825CB093C3');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181FBB3453DB');
        $this->addSql('ALTER TABLE edition_contributor DROP FOREIGN KEY FK_9F7EB14D74281A5E');
        $this->addSql('ALTER TABLE edition_contributor DROP FOREIGN KEY FK_9F7EB14D7A19A357');
        $this->addSql('ALTER TABLE work_contributor DROP FOREIGN KEY FK_C5AE7750BB3453DB');
        $this->addSql('ALTER TABLE work_contributor DROP FOREIGN KEY FK_C5AE77507A19A357');
        $this->addSql('DROP TABLE contributor');
        $this->addSql('DROP TABLE copy');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE edition_contributor');
        $this->addSql('DROP TABLE site');
        $this->addSql('DROP TABLE work');
        $this->addSql('DROP TABLE work_contributor');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
