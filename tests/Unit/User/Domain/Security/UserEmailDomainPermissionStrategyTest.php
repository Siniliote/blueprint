<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\ResourceContextInterface;
use App\Shared\Domain\Security\SecurityScopes;
use App\User\Domain\Entity\User;
use App\User\Domain\Security\EmailDomainScope;
use App\User\Domain\Security\UserEmailDomainPermissionStrategy;
use App\User\Domain\Security\UserPermissionNode;
use App\User\Domain\Security\UserPermissionNodeProvider;
use App\User\Domain\Security\UserResourceContext;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserEmailDomainPermissionStrategyTest extends TestCase
{
    public function testPermissionNodeAndProviderExposeUserNode(): void
    {
        $provider = new UserPermissionNodeProvider();

        self::assertSame('user', UserPermissionNode::User->value());
        self::assertSame([UserPermissionNode::User], $provider->provide());
    }

    public function testEmailDomainScopeNormalizesAndMatchesExactDomain(): void
    {
        $scope = EmailDomainScope::fromString('  @Acme.TEST  ');

        self::assertSame('acme.test', $scope->domain);
        self::assertTrue($scope->allowsDomain('acme.test'));
        self::assertTrue($scope->allowsDomain('ACME.TEST'));
        self::assertTrue($scope->allowsDomain('@acme.test'));
        self::assertFalse($scope->allowsDomain('sub.acme.test'));
        self::assertFalse($scope->allowsDomain('other.test'));
    }

    #[DataProvider('provideEmptyDomains')]
    public function testEmailDomainScopeRejectsEmptyDomain(string $invalidDomain): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new EmailDomainScope($invalidDomain);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideEmptyDomains(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
        yield 'at sign only' => ['@'];
        yield 'multiple at signs' => ['@@@'];
    }

    public function testUserResourceContextExtractsNormalizedEmailAndDomain(): void
    {
        $user = User::register(
            UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            Email::fromString('Alice@Acme.TEST'),
            'Alice',
            'Martin',
            new \DateTimeImmutable('2026-01-10T10:00:00+00:00'),
        );

        $fromUser = UserResourceContext::fromUser($user);
        $fromEmail = UserResourceContext::fromEmail(Email::fromString('Bob@Sub.Acme.TEST'));

        self::assertSame('alice@acme.test', $fromUser->email);
        self::assertSame('acme.test', $fromUser->emailDomain);
        self::assertSame('bob@sub.acme.test', $fromEmail->email);
        self::assertSame('sub.acme.test', $fromEmail->emailDomain);
    }

    #[DataProvider('provideInvalidResourceEmails')]
    public function testUserResourceContextRejectsInvalidEmail(string $invalidEmail): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new UserResourceContext($invalidEmail);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidResourceEmails(): iterable
    {
        yield 'empty' => [''];
        yield 'no at sign' => ['alice.acme.test'];
        yield 'trailing at sign' => ['alice@'];
    }

    public function testSupportsOnlyUserResourceContext(): void
    {
        $strategy = new UserEmailDomainPermissionStrategy();
        $otherResource = new class implements ResourceContextInterface {};

        self::assertFalse($strategy->supports(null));
        self::assertFalse($strategy->supports($otherResource));
        self::assertTrue($strategy->supports(new UserResourceContext('alice@acme.test')));
    }

    public function testEvaluateDeniesUnsupportedResource(): void
    {
        $strategy = new UserEmailDomainPermissionStrategy();
        $decision = $strategy->evaluate(
            new AuthenticatedSubject('admin@example.com'),
            new Permission(UserPermissionNode::User, Action::Read),
            null,
        );

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Scope, $decision->axis);
        self::assertSame('scope.unsupported_resource', $decision->reason);
    }

    public function testEvaluateGrantsWhenSubjectHasNoEmailDomainScope(): void
    {
        $strategy = new UserEmailDomainPermissionStrategy();
        $decision = $strategy->evaluate(
            new AuthenticatedSubject('admin@example.com'),
            new Permission(UserPermissionNode::User, Action::Read),
            new UserResourceContext('alice@acme.test'),
        );

        self::assertTrue($decision->granted);
        self::assertSame(DecisionAxis::Scope, $decision->axis);
        self::assertSame('scope.email_domain_unrestricted', $decision->reason);
        self::assertSame(['targetDomain' => 'acme.test'], $decision->context);
    }

    #[DataProvider('provideScopeEvaluationCases')]
    public function testEvaluateChecksEmailDomainScope(
        string $scopeDomain,
        string $targetEmail,
        bool $expectedGranted,
        string $expectedReason,
    ): void {
        $strategy = new UserEmailDomainPermissionStrategy();
        $subject = new AuthenticatedSubject(
            identifier: 'tenant@acme.test',
            scopes: new SecurityScopes(new EmailDomainScope($scopeDomain)),
        );

        $decision = $strategy->evaluate(
            $subject,
            new Permission(UserPermissionNode::User, Action::Read),
            new UserResourceContext($targetEmail),
        );

        self::assertSame($expectedGranted, $decision->granted);
        self::assertSame(DecisionAxis::Scope, $decision->axis);
        self::assertSame($expectedReason, $decision->reason);
    }

    /**
     * @return iterable<string, array{string, string, bool, string}>
     */
    public static function provideScopeEvaluationCases(): iterable
    {
        yield 'exact match' => ['acme.test', 'alice@acme.test', true, 'scope.email_domain_matched'];
        yield 'case insensitive match' => ['ACME.TEST', 'ALICE@Acme.Test', true, 'scope.email_domain_matched'];
        yield 'subdomain denied' => ['acme.test', 'alice@sub.acme.test', false, 'scope.email_domain_mismatch'];
        yield 'different domain denied' => ['acme.test', 'bob@other.test', false, 'scope.email_domain_mismatch'];
        yield 'prefix domain denied' => ['acme.test', 'alice@myacme.test', false, 'scope.email_domain_mismatch'];
        yield 'suffix domain denied' => ['acme.test', 'alice@acme.test.evil.com', false, 'scope.email_domain_mismatch'];
    }
}
