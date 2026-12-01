<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201030707 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adhérents : formules, comptes utilisateurs (app_user), fiches adhérent';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE app_user (
                id INT AUTO_INCREMENT NOT NULL,
                email VARCHAR(180) NOT NULL,
                roles JSON NOT NULL,
                password VARCHAR(255) NOT NULL,
                first_name VARCHAR(100) NOT NULL,
                last_name VARCHAR(100) NOT NULL,
                site_id INT DEFAULT NULL,
                UNIQUE INDEX uniq_user_email (email),
                INDEX IDX_88BDF3E9F6BD1646 (site_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE `member` (
                id INT AUTO_INCREMENT NOT NULL,
                card_number VARCHAR(20) NOT NULL,
                subscription_start DATE NOT NULL,
                subscription_end DATE NOT NULL,
                user_id INT NOT NULL,
                home_site_id INT NOT NULL,
                plan_id INT NOT NULL,
                UNIQUE INDEX UNIQ_70E4FA78A76ED395 (user_id),
                UNIQUE INDEX uniq_member_card (card_number),
                INDEX IDX_70E4FA78439DDD1E (home_site_id),
                INDEX IDX_70E4FA78E899029B (plan_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE plan (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(50) NOT NULL,
                max_loans SMALLINT NOT NULL,
                loan_days SMALLINT NOT NULL,
                max_renewals SMALLINT NOT NULL,
                max_reservations SMALLINT NOT NULL,
                annual_price_cents INT NOT NULL,
                daily_fine_cents INT NOT NULL,
                UNIQUE INDEX uniq_plan_name (name),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                app_user
            ADD
                CONSTRAINT FK_88BDF3E9F6BD1646 FOREIGN KEY (site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                `member`
            ADD
                CONSTRAINT FK_70E4FA78A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                `member`
            ADD
                CONSTRAINT FK_70E4FA78439DDD1E FOREIGN KEY (home_site_id) REFERENCES site (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                `member`
            ADD
                CONSTRAINT FK_70E4FA78E899029B FOREIGN KEY (plan_id) REFERENCES plan (id)
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_user DROP FOREIGN KEY FK_88BDF3E9F6BD1646');
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78A76ED395');
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78439DDD1E');
        $this->addSql('ALTER TABLE `member` DROP FOREIGN KEY FK_70E4FA78E899029B');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE `member`');
        $this->addSql('DROP TABLE plan');
    }
}
