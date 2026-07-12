<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Restore/add pg_trgm GIN indexes so title/summary/body search stays fast.
 */
final class Version20260712180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recreate pg_trgm GIN indexes on posts title, summary, and body';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_posts_title_trgm ON posts USING gin (title gin_trgm_ops)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_posts_summary_trgm ON posts USING gin (summary gin_trgm_ops)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_posts_body_trgm ON posts USING gin (body gin_trgm_ops)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_posts_body_trgm');
        $this->addSql('DROP INDEX IF EXISTS idx_posts_summary_trgm');
        $this->addSql('DROP INDEX IF EXISTS idx_posts_title_trgm');
    }
}
