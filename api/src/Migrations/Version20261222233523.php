<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261222233523 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert users.id from VARCHAR(36) to native PostgreSQL UUID';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ALTER id TYPE UUID USING id::uuid');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE users ALTER id TYPE VARCHAR(36)');
    }
}
