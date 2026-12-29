<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security;

use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\TestCase;

final class CollaboratorAccessScopeTest extends TestCase
{
    public function testExposesCollaboratorInterviewAndSessionIdentifiers(): void
    {
        $scope = new CollaboratorAccessScope(
            collaboratorId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01',
            interviewId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02',
            sessionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b03',
        );

        $scopes = new SecurityScopes($scope);
        self::assertSame($scope, $scopes->get(CollaboratorAccessScope::class));
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01', $scope->collaboratorId);
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01', $scope->collaboratorId());
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02', $scope->interviewId);
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02', $scope->interviewId());
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b03', $scope->sessionId);
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b03', $scope->sessionId());
    }
}
