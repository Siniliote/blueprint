<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Exception\AccessDeniedException as DomainAccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Infrastructure\Security\RequirePermissionListener;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Shared\UserInterface\Security\Attribute\RequirePermission;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException as SymfonyAccessDeniedException;

final class RequirePermissionListenerTest extends TestCase
{
    public function testRequirePermissionAttributeConvertsToPermission(): void
    {
        $attribute = new RequirePermission(TestPermissionNode::Order, Action::Update);
        $permission = $attribute->toPermission();

        self::assertTrue($permission->equals(new Permission(TestPermissionNode::Order, Action::Update)));
    }

    public function testItIgnoresSubRequests(): void
    {
        $listener = $this->createListener(new TokenStorage());
        $controller = new #[RequirePermission(TestPermissionNode::Order, Action::Read)] class {
            public function __invoke(): Response
            {
                return new Response();
            }
        };

        $event = new ControllerEvent(
            self::createStub(HttpKernelInterface::class),
            $controller,
            Request::create('/api/orders'),
            HttpKernelInterface::SUB_REQUEST,
        );

        $listener($event);

        self::addToAssertionCount(1);
    }

    public function testItIgnoresControllersWithoutRequirePermissionAttribute(): void
    {
        $listener = $this->createListener(new TokenStorage());
        $controller = new class {
            public function __invoke(): Response
            {
                return new Response();
            }
        };

        $event = new ControllerEvent(
            self::createStub(HttpKernelInterface::class),
            $controller,
            Request::create('/api/public'),
            HttpKernelInterface::MAIN_REQUEST,
        );

        $listener($event);

        self::addToAssertionCount(1);
    }

    public function testItThrowsSymfonyAccessDeniedWhenUnauthenticated(): void
    {
        $listener = $this->createListener(new TokenStorage());
        $controller = new #[RequirePermission(TestPermissionNode::Order, Action::Read)] class {
            public function __invoke(): Response
            {
                return new Response();
            }
        };

        $event = new ControllerEvent(
            self::createStub(HttpKernelInterface::class),
            $controller,
            Request::create('/api/orders'),
            HttpKernelInterface::MAIN_REQUEST,
        );

        $this->expectException(SymfonyAccessDeniedException::class);
        $this->expectExceptionMessage('Authentication required.');

        $listener($event);
    }

    public function testItThrowsDomainAccessDeniedAndLogsInfoWhenPermissionIsMissing(): void
    {
        $tokenStorage = new TokenStorage();
        $user = new SecurityUser('user@example.com', ['ROLE_USER'], PermissionSet::empty());
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $logger = $this->createSpyLogger();
        $listener = $this->createListener($tokenStorage, $logger);
        $controller = new #[RequirePermission(TestPermissionNode::Order, Action::Delete)] class {
            public function __invoke(): Response
            {
                return new Response();
            }
        };

        $event = new ControllerEvent(
            self::createStub(HttpKernelInterface::class),
            $controller,
            Request::create('/api/orders/1', 'DELETE'),
            HttpKernelInterface::MAIN_REQUEST,
        );

        try {
            $listener($event);
            self::fail('Expected DomainAccessDeniedException.');
        } catch (DomainAccessDeniedException $exception) {
            self::assertFalse($exception->decision->granted);
            self::assertSame(DecisionAxis::Rbac, $exception->decision->axis);
            self::assertSame('rbac.permission_missing', $exception->decision->reason);
            self::assertCount(1, $logger->records);
            self::assertSame(LogLevel::INFO, $logger->records[0]['level']);
            self::assertSame('Declarative permission check denied.', $logger->records[0]['message']);
            self::assertSame('user@example.com', $logger->records[0]['context']['subject']);
            self::assertSame('order:delete', $logger->records[0]['context']['permission']);
        }
    }

    public function testItAllowsRequestWhenAllRepeatableRequirePermissionAttributesAreSatisfied(): void
    {
        $tokenStorage = new TokenStorage();
        $user = new SecurityUser(
            identifier: 'admin@example.com',
            roles: ['ROLE_USER'],
            permissions: new PermissionSet(
                new Permission(TestPermissionNode::Order, Action::Read),
                new Permission(TestPermissionNode::Invoice, Action::Read),
            ),
        );
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $listener = $this->createListener($tokenStorage);
        $controller = new #[RequirePermission(TestPermissionNode::Order, Action::Read)] #[RequirePermission(TestPermissionNode::Invoice, Action::Read)] class {
            public function __invoke(): Response
            {
                return new Response();
            }
        };

        $event = new ControllerEvent(
            self::createStub(HttpKernelInterface::class),
            $controller,
            Request::create('/api/orders'),
            HttpKernelInterface::MAIN_REQUEST,
        );

        $listener($event);

        self::addToAssertionCount(1);
    }

    private function createListener(TokenStorage $tokenStorage, ?AbstractLogger $logger = null): RequirePermissionListener
    {
        return new RequirePermissionListener(
            $tokenStorage,
            new PermissionDecisionMaker([new RbacPermissionStrategy()]),
            $logger,
        );
    }

    /**
     * @return AbstractLogger&object{records: list<array{level: mixed, message: string, context: array<mixed>}>}
     */
    private function createSpyLogger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
            public array $records = [];

            /**
             * @param array<mixed> $context
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => $level,
                    'message' => (string) $message,
                    'context' => $context,
                ];
            }
        };
    }
}
