<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260712200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add banned_at to users for admin bans';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD banned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP banned_at');
    }
}
