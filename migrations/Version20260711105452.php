<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Enable the pg_trgm extension and add GIN trigram indexes on post title and
 * summary so search can be typo-tolerant (similarity / ILIKE) and fast.
 */
final class Version20260711105452 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Enable pg_trgm + trigram indexes on posts(title, summary) for fuzzy search';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_posts_title_trgm ON posts USING gin (title gin_trgm_ops)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_posts_summary_trgm ON posts USING gin (summary gin_trgm_ops)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_posts_title_trgm');
        $this->addSql('DROP INDEX IF EXISTS idx_posts_summary_trgm');
        // Leave the pg_trgm extension in place; other objects may rely on it.
    }
}
