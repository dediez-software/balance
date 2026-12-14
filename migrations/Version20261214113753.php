<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214113753 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE assistant_usage_entry (
                id VARCHAR(36) NOT NULL COMMENT '(DC2Type:assistant_usage_entry_id)',
                user_id VARCHAR(36) NOT NULL COMMENT '(DC2Type:user_id)',
                source VARCHAR(10) NOT NULL,
                source_id VARCHAR(36) NOT NULL,
                occurred_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                model VARCHAR(64) DEFAULT NULL,
                input_tokens INT NOT NULL,
                output_tokens INT NOT NULL,
                cache_read_tokens INT NOT NULL,
                cache_creation_tokens INT NOT NULL,
                cost_usd NUMERIC(10, 6) NOT NULL,
                duration_ms INT NOT NULL,
                INDEX idx_assistant_usage_entry_user (user_id, occurred_at),
                INDEX idx_assistant_usage_entry_occurred (occurred_at),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                signature_envelope_signers
            ADD
                acceptance_text VARCHAR(255) DEFAULT NULL,
            ADD
                acceptance_locale VARCHAR(255) DEFAULT NULL COMMENT '(DC2Type:locale)'
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO assistant_usage_entry
                (id, user_id, source, source_id, occurred_at, model, input_tokens, output_tokens, cache_read_tokens, cache_creation_tokens, cost_usd, duration_ms)
            SELECT UUID(), c.user_id, 'answer', m.id, m.created_at, m.model, m.input_tokens, m.output_tokens, m.cache_read_tokens, m.cache_creation_tokens, m.cost_usd, m.duration_ms
            FROM assistant_message m
            JOIN assistant_conversation c ON c.id = m.conversation_id
            WHERE m.role = 'assistant' AND (m.cost_usd > 0 OR m.input_tokens > 0 OR m.output_tokens > 0)
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO assistant_usage_entry
                (id, user_id, source, source_id, occurred_at, model, input_tokens, output_tokens, cache_read_tokens, cache_creation_tokens, cost_usd, duration_ms)
            SELECT UUID(), p.user_id, 'execution', p.id, COALESCE(p.finished_at, p.started_at, p.proposed_at), p.model, p.input_tokens, p.output_tokens, p.cache_read_tokens, p.cache_creation_tokens, p.cost_usd, p.duration_ms
            FROM assistant_action_plan p
            WHERE p.cost_usd > 0 OR p.input_tokens > 0 OR p.output_tokens > 0
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE assistant_usage_entry');
        $this->addSql('ALTER TABLE signature_envelope_signers DROP acceptance_text, DROP acceptance_locale');
    }
}
