<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228220101 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create question_themes and questions tables for QuestionCatalog bounded context';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE question_themes (id UUID NOT NULL, name VARCHAR(120) NOT NULL, normalized_name VARCHAR(255) NOT NULL, status VARCHAR(20) NOT NULL, display_order INT NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_question_themes_order ON question_themes (display_order, id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_question_themes_normalized_name ON question_themes (normalized_name)');
        $this->addSql('CREATE TABLE questions (id UUID NOT NULL, label VARCHAR(500) NOT NULL, role_target VARCHAR(20) NOT NULL, required BOOLEAN NOT NULL, display_order INT NOT NULL, status VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, theme_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_questions_theme_id ON questions (theme_id)');
        $this->addSql('CREATE INDEX idx_questions_role_status ON questions (role_target, status)');
        $this->addSql('CREATE INDEX idx_questions_order ON questions (display_order, id)');
        $this->addSql('ALTER TABLE questions ADD CONSTRAINT FK_8ADC54D559027487 FOREIGN KEY (theme_id) REFERENCES question_themes (id) ON DELETE RESTRICT NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE questions DROP CONSTRAINT FK_8ADC54D559027487');
        $this->addSql('DROP TABLE questions');
        $this->addSql('DROP TABLE question_themes');
    }
}
