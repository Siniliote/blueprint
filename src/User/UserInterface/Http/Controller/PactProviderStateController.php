<?php

declare(strict_types=1);

namespace App\User\UserInterface\Http\Controller;

use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\User\Application\Command\CreateUserCommand;
use App\User\Application\Command\DeleteUserCommand;
use App\User\Application\DTO\UserView;
use App\User\Application\Query\ListUsersQuery;
use App\User\Domain\ValueObject\UserId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Test-only endpoint invoked by the Pact Provider Verifier to set up and tear down
 * deterministic Provider States before verifying each contract interaction.
 */
#[When(env: 'test')]
#[Route('/_pact/provider-states', name: 'pact_provider_states', methods: ['POST'])]
final class PactProviderStateController extends AbstractController
{
    public const string DEFAULT_USER_ID = '01940000-0000-7000-8000-000000000001';
    public const string SECOND_USER_ID = '01940000-0000-7000-8000-000000000002';

    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{state?: string, params?: array<string, mixed>, action?: string} $payload */
        $payload = json_decode($request->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $state = $payload['state'] ?? '';
        $action = $payload['action'] ?? 'setup';
        $params = $payload['params'] ?? [];

        $this->resetUsers();

        if ('teardown' === $action) {
            return $this->json(['state' => $state, 'action' => 'teardown', 'status' => 'ok']);
        }

        match ($state) {
            '', 'no users exist' => null,
            'a user exists' => $this->seedSingleUser($params),
            'users exist' => $this->seedMultipleUsers(),
            'user email already exists' => $this->seedExistingEmailUser($params),
            default => null,
        };

        return $this->json([
            'state' => $state,
            'action' => 'setup',
            'status' => 'ok',
        ], Response::HTTP_OK);
    }

    private function resetUsers(): void
    {
        /** @var list<UserView> $users */
        $users = $this->queryBus->ask(new ListUsersQuery());

        foreach ($users as $user) {
            $this->commandBus->dispatch(new DeleteUserCommand($user->id));
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function seedSingleUser(array $params): void
    {
        $id = \is_string($params['id'] ?? null) ? $params['id'] : self::DEFAULT_USER_ID;
        $email = \is_string($params['email'] ?? null) ? $params['email'] : 'alice.martin@example.com';
        $firstName = \is_string($params['firstName'] ?? null) ? $params['firstName'] : 'Alice';
        $lastName = \is_string($params['lastName'] ?? null) ? $params['lastName'] : 'Martin';

        $this->commandBus->dispatch(new CreateUserCommand(
            id: UserId::fromString($id),
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
        ));
    }

    private function seedMultipleUsers(): void
    {
        $this->commandBus->dispatch(new CreateUserCommand(
            id: UserId::fromString(self::DEFAULT_USER_ID),
            email: 'alice.martin@example.com',
            firstName: 'Alice',
            lastName: 'Martin',
        ));

        $this->commandBus->dispatch(new CreateUserCommand(
            id: UserId::fromString(self::SECOND_USER_ID),
            email: 'bob.dupont@example.com',
            firstName: 'Bob',
            lastName: 'Dupont',
        ));
    }

    /**
     * @param array<string, mixed> $params
     */
    private function seedExistingEmailUser(array $params): void
    {
        $email = \is_string($params['email'] ?? null) ? $params['email'] : 'existing@example.com';

        $this->commandBus->dispatch(new CreateUserCommand(
            id: UserId::fromString(self::DEFAULT_USER_ID),
            email: $email,
            firstName: 'Existing',
            lastName: 'User',
        ));
    }
}
