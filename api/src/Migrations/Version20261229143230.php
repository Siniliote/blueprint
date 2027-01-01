<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229143230 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create interview_accesses and interview_access_events tables for Interview access management';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE interview_access_events (id UUID NOT NULL, interview_id UUID DEFAULT NULL, event_type VARCHAR(48) NOT NULL, occurred_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, actor_identifier VARCHAR(180) DEFAULT NULL, actor_role VARCHAR(32) DEFAULT NULL, metadata JSONB NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_interview_access_events_interview_occurred ON interview_access_events (interview_id, occurred_at)');
        $this->addSql('CREATE TABLE interview_accesses (id UUID NOT NULL, token_hash VARCHAR(64) NOT NULL, password_hash VARCHAR(255) NOT NULL, credential_version INT DEFAULT 1 NOT NULL, status VARCHAR(16) NOT NULL, expires_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, last_accessed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, interview_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8BFC090155D69D95 ON interview_accesses (interview_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_interview_accesses_token_hash ON interview_accesses (token_hash)');
        $this->addSql('ALTER TABLE interview_accesses ADD CONSTRAINT FK_8BFC090155D69D95 FOREIGN KEY (interview_id) REFERENCES interviews (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE interview_accesses DROP CONSTRAINT FK_8BFC090155D69D95');
        $this->addSql('DROP TABLE interview_access_events');
        $this->addSql('DROP TABLE interview_accesses');
    }
}
