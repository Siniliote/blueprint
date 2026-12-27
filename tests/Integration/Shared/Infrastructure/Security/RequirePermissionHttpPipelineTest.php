<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Infrastructure\Security\HeaderApiAuthenticator;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Shared\Problem\ProblemDetails;
use App\Shared\UserInterface\Security\Attribute\RequirePermission;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ControllerResolverInterface;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class RequirePermissionHttpPipelineTest extends KernelTestCase
{
    public function testUnauthenticatedRequestToProtectedControllerReturnsRfc9457Unauthorized(): void
    {
        self::bootKernel();

        $httpKernel = $this->createTestHttpKernel();
        $response = $httpKernel->handle($this->createProtectedRequest());

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        self::assertSame(ProblemDetails::CONTENT_TYPE, $response->headers->get('Content-Type'));

        $payload = $this->decodeJson($response);
        self::assertSame('unauthorized', $payload['code']);
        self::assertSame(401, $payload['status']);
        self::assertSame('Unauthorized', $payload['title']);
        self::assertIsString($payload['type']);
        self::assertStringEndsWith('/problems/unauthorized', $payload['type']);
    }

    public function testAuthenticatedRequestWithoutRequiredPermissionReturnsRfc9457Forbidden(): void
    {
        self::bootKernel();

        $httpKernel = $this->createTestHttpKernel();
        $request = $this->createProtectedRequest();
        $request->headers->set(HeaderApiAuthenticator::SUBJECT_HEADER, 'user@example.com');

        $response = $httpKernel->handle($request);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame(ProblemDetails::CONTENT_TYPE, $response->headers->get('Content-Type'));

        $payload = $this->decodeJson($response);
        self::assertSame('forbidden', $payload['code']);
        self::assertSame(403, $payload['status']);
        self::assertSame('Forbidden', $payload['title']);
        self::assertIsString($payload['type']);
        self::assertStringEndsWith('/problems/forbidden', $payload['type']);
        self::assertArrayNotHasKey('detail', $payload);
    }

    public function testAuthenticatedRequestWithRequiredPermissionSucceeds(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $tokenStorage = $container->get('security.token_storage');

        $user = new SecurityUser(
            identifier: 'admin@example.com',
            roles: ['ROLE_USER'],
            permissions: new PermissionSet(new Permission(TestPermissionNode::Order, Action::Read)),
        );
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $httpKernel = $this->createTestHttpKernel();
        $response = $httpKernel->handle($this->createProtectedRequest());

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('ok', $response->getContent());
    }

    private function createProtectedRequest(): Request
    {
        $request = Request::create('/api/test-protected', 'GET');
        $request->attributes->set('_controller', 'test.protected_controller');

        return $request;
    }

    private function createTestHttpKernel(): HttpKernel
    {
        $container = self::getContainer();
        $dispatcher = $container->get('event_dispatcher');
        $requestStack = $container->get('request_stack');

        $controller = new #[RequirePermission(TestPermissionNode::Order, Action::Read)] class {
            public function __invoke(): Response
            {
                return new Response('ok', Response::HTTP_OK);
            }
        };

        $controllerResolver = new class($controller) implements ControllerResolverInterface {
            public function __construct(private readonly object $controller)
            {
            }

            public function getController(Request $request): callable|false
            {
                if (!\is_callable($this->controller)) {
                    return false;
                }

                return $this->controller;
            }
        };

        return new HttpKernel(
            dispatcher: $dispatcher,
            resolver: $controllerResolver,
            requestStack: $requestStack,
            argumentResolver: new ArgumentResolver(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(Response $response): array
    {
        $content = $response->getContent();
        self::assertIsString($content);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
