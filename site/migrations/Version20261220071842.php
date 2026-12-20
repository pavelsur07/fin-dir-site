<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220071842 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Images uploaded into the text of a post.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE publication_post_image (id VARCHAR(32) NOT NULL, width INT NOT NULL, height INT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, post_id INT NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_3C51CD514B89032C ON publication_post_image (post_id)');
        $this->addSql('CREATE INDEX publication_post_image_order_idx ON publication_post_image (post_id, created_at, id)');
        $this->addSql('ALTER TABLE publication_post_image ADD CONSTRAINT FK_3C51CD514B89032C FOREIGN KEY (post_id) REFERENCES publication_post (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE publication_post_image DROP CONSTRAINT FK_3C51CD514B89032C');
        $this->addSql('DROP TABLE publication_post_image');
    }
}
