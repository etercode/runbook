<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260712210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track last_seen_at and current_path on access tokens for live monitoring';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE access_tokens ADD last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE access_tokens ADD current_path VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE access_tokens ADD device_label VARCHAR(120) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_access_token_last_seen ON access_tokens (last_seen_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_access_token_last_seen');
        $this->addSql('ALTER TABLE access_tokens DROP device_label');
        $this->addSql('ALTER TABLE access_tokens DROP current_path');
        $this->addSql('ALTER TABLE access_tokens DROP last_seen_at');
    }
}
