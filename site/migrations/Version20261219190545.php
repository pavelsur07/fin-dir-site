<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219190545 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store editorial AI command receipts and pending snapshots for recovery.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE publication_post_ai_command (key VARCHAR(36) NOT NULL, parent_id VARCHAR(36) DEFAULT NULL, payload JSON NOT NULL, fingerprint VARCHAR(64) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, body_hash VARCHAR(64) NOT NULL, article_version INT NOT NULL, title VARCHAR(200) NOT NULL, rubric VARCHAR(200) NOT NULL, resource_id VARCHAR(36) DEFAULT NULL, post_id INT NOT NULL, PRIMARY KEY (key))');
        $this->addSql('CREATE INDEX IDX_8209935A4B89032C ON publication_post_ai_command (post_id)');
        $this->addSql('CREATE INDEX publication_post_ai_history_idx ON publication_post_ai_command (post_id, created_at)');
        $this->addSql('CREATE INDEX publication_post_ai_resource_idx ON publication_post_ai_command (resource_id)');
        $this->addSql('ALTER TABLE publication_post_ai_command ADD CONSTRAINT FK_8209935A4B89032C FOREIGN KEY (post_id) REFERENCES publication_post (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE publication_post_ai_command DROP CONSTRAINT FK_8209935A4B89032C');
        $this->addSql('DROP TABLE publication_post_ai_command');
    }
}
