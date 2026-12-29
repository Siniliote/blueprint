<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security;

use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActorRoleScopeTest extends TestCase
{
    public function testActorRoleExposesValues(): void
    {
        self::assertSame(['LEAD', 'COLLABORATOR', 'CTO'], ActorRole::values());
    }

    public function testFromRoleAndFromStringResolveValidRoles(): void
    {
        $lead = ActorRoleScope::fromRole(ActorRole::LEAD);
        $collaborator = ActorRoleScope::fromString('COLLABORATOR');
        $cto = ActorRoleScope::fromString('CTO');

        self::assertSame(ActorRole::LEAD, $lead->role());
        self::assertTrue($lead->isLead());

        self::assertSame(ActorRole::COLLABORATOR, $collaborator->role());
        self::assertFalse($collaborator->isLead());

        self::assertSame(ActorRole::CTO, $cto->role());
        self::assertFalse($cto->isLead());
    }

    #[DataProvider('provideInvalidActorRoles')]
    public function testFromStringRejectsInvalidValuesFailClosed(string $invalidRole): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Invalid actor role "%s".', $invalidRole));

        ActorRoleScope::fromString($invalidRole);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidActorRoles(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
        yield 'padded LEAD' => [' LEAD '];
        yield 'lowercase lead' => ['lead'];
        yield 'unknown role' => ['ADMIN'];
    }
}
