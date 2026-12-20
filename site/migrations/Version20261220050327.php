<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220050327 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let the owner pick articles for the home page block.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE publication_post ADD show_on_home BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE publication_post DROP show_on_home');
    }
}
