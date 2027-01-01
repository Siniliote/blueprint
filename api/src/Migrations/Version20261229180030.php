<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229180030 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create interview_access_sessions table for bounded collaborator sessions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE interview_access_sessions (id UUID NOT NULL, interview_id UUID NOT NULL, collaborator_id UUID NOT NULL, token_hash VARCHAR(64) NOT NULL, credential_version INT NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, absolute_expires_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, last_seen_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, revocation_reason VARCHAR(64) DEFAULT NULL, interview_access_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_interview_sessions_access_active ON interview_access_sessions (interview_access_id, revoked_at)');
        $this->addSql('CREATE INDEX idx_interview_sessions_expires_at ON interview_access_sessions (expires_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_interview_access_sessions_token_hash ON interview_access_sessions (token_hash)');
        $this->addSql('CREATE INDEX IDX_CD0A972176801CCE ON interview_access_sessions (interview_access_id)');
        $this->addSql('ALTER TABLE interview_access_sessions ADD CONSTRAINT FK_CD0A972176801CCE FOREIGN KEY (interview_access_id) REFERENCES interview_accesses (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE interview_access_sessions DROP CONSTRAINT FK_CD0A972176801CCE');
        $this->addSql('DROP TABLE interview_access_sessions');
    }
}
