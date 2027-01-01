<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229140947 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create collaborators, interviews, and interview_question_entries tables for Interview bounded context';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE collaborators (id UUID NOT NULL, display_name VARCHAR(120) NOT NULL, normalized_name VARCHAR(255) NOT NULL, profile VARCHAR(16) NOT NULL, active BOOLEAN DEFAULT true NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_collaborators_normalized_name ON collaborators (normalized_name)');
        $this->addSql('CREATE TABLE interview_question_entries (id UUID NOT NULL, source_question_id UUID NOT NULL, source_theme_id UUID NOT NULL, theme_name VARCHAR(120) NOT NULL, theme_display_order INT NOT NULL, question_label VARCHAR(500) NOT NULL, role_target VARCHAR(16) NOT NULL, required BOOLEAN NOT NULL, display_order INT NOT NULL, collaborator_answer TEXT DEFAULT NULL, lead_feedback_draft TEXT DEFAULT NULL, lead_feedback_shared TEXT DEFAULT NULL, lead_feedback_visibility VARCHAR(16) DEFAULT \'NONE\' NOT NULL, private_note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, interview_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_interview_entries_order ON interview_question_entries (interview_id, theme_display_order, source_theme_id, display_order, source_question_id)');
        $this->addSql('CREATE INDEX IDX_BA1748A955D69D95 ON interview_question_entries (interview_id)');
        $this->addSql('CREATE TABLE interviews (id UUID NOT NULL, collaborator_profile VARCHAR(16) NOT NULL, period VARCHAR(64) NOT NULL, normalized_period VARCHAR(128) NOT NULL, status VARCHAR(24) NOT NULL, template_captured_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, last_collaborator_accessed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, collaborator_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_interviews_status_created ON interviews (status, created_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_interviews_collaborator_period ON interviews (collaborator_id, normalized_period)');
        $this->addSql('CREATE INDEX IDX_3A75268230098C8C ON interviews (collaborator_id)');
        $this->addSql('ALTER TABLE interview_question_entries ADD CONSTRAINT FK_BA1748A955D69D95 FOREIGN KEY (interview_id) REFERENCES interviews (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE interviews ADD CONSTRAINT FK_3A75268230098C8C FOREIGN KEY (collaborator_id) REFERENCES collaborators (id) ON DELETE RESTRICT NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE interview_question_entries DROP CONSTRAINT FK_BA1748A955D69D95');
        $this->addSql('ALTER TABLE interviews DROP CONSTRAINT FK_3A75268230098C8C');
        $this->addSql('DROP TABLE interview_question_entries');
        $this->addSql('DROP TABLE interviews');
        $this->addSql('DROP TABLE collaborators');
    }
}
