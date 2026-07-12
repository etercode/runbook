<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Allow comments to reply to another comment on the same post.
 */
final class Version20260712120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add parent_id to comments for threaded replies';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE comments ADD parent_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE comments ADD CONSTRAINT FK_5F9E962A727ACA70 FOREIGN KEY (parent_id) REFERENCES comments (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_5F9E962A727ACA70 ON comments (parent_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE comments DROP CONSTRAINT FK_5F9E962A727ACA70');
        $this->addSql('DROP INDEX IDX_5F9E962A727ACA70');
        $this->addSql('ALTER TABLE comments DROP parent_id');
    }
}
