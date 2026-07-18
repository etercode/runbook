<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260718160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add ai_settings singleton for editable Ask-help system prompt';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ai_settings (id INT NOT NULL, ask_help_system_prompt TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        $now = (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $this->addSql("INSERT INTO ai_settings (id, ask_help_system_prompt, created_at, updated_at, deleted_at) VALUES (1, NULL, '{$now}', '{$now}', NULL)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ai_settings');
    }
}
