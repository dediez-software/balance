<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214155820 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE property_managers (
                id INT AUTO_INCREMENT NOT NULL,
                property_id VARCHAR(36) NOT NULL COMMENT '(DC2Type:property_id)',
                user_id VARCHAR(36) NOT NULL COMMENT '(DC2Type:user_id)',
                assigned_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                INDEX idx_property_manager_user (user_id),
                UNIQUE INDEX uq_property_manager_property_user (property_id, user_id),
                INDEX IDX_F7CED442549213EC (property_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                property_managers
            ADD
                CONSTRAINT FK_F7CED442549213EC FOREIGN KEY (property_id) REFERENCES properties (id) ON DELETE CASCADE
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE property_managers DROP FOREIGN KEY FK_F7CED442549213EC');
        $this->addSql('DROP TABLE property_managers');
    }
}
