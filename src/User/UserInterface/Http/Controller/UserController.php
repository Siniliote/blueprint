<?php

declare(strict_types=1);

namespace App\User\UserInterface\Http\Controller;

use App\User\Application\Command\CreateUserCommand;
use App\User\Application\Command\CreateUserHandler;
use App\User\Application\Command\DeleteUserCommand;
use App\User\Application\Command\DeleteUserHandler;
use App\User\Application\Command\UpdateUserCommand;
use App\User\Application\Command\UpdateUserHandler;
use App\User\Application\Query\GetUserHandler;
use App\User\Application\Query\GetUserQuery;
use App\User\Application\Query\ListUsersHandler;
use App\User\Domain\Exception\InvalidEmailException;
use App\User\Domain\Exception\InvalidUserIdException;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\UserInterface\Http\Payload\CreateUserPayload;
use App\User\UserInterface\Http\Payload\UpdateUserPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/users', name: 'api_users_')]
final class UserController extends AbstractController
{
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(ListUsersHandler $handler): JsonResponse
    {
        return $this->json($handler());
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(string $id, GetUserHandler $handler): JsonResponse
    {
        try {
            return $this->json($handler(new GetUserQuery($id)));
        } catch (InvalidUserIdException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (UserNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] CreateUserPayload $payload,
        CreateUserHandler $handler,
    ): JsonResponse {
        try {
            $user = $handler(new CreateUserCommand(
                email: $payload->email,
                firstName: $payload->firstName,
                lastName: $payload->lastName,
            ));

            return $this->json($user, Response::HTTP_CREATED);
        } catch (InvalidEmailException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (UserEmailAlreadyExistsException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        }
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    public function update(
        string $id,
        #[MapRequestPayload] UpdateUserPayload $payload,
        UpdateUserHandler $handler,
    ): JsonResponse {
        try {
            $user = $handler(new UpdateUserCommand(
                id: $id,
                email: $payload->email,
                firstName: $payload->firstName,
                lastName: $payload->lastName,
            ));

            return $this->json($user);
        } catch (InvalidUserIdException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (InvalidEmailException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (UserNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (UserEmailAlreadyExistsException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        }
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(string $id, DeleteUserHandler $handler): JsonResponse
    {
        try {
            $handler(new DeleteUserCommand($id));

            return new JsonResponse(null, Response::HTTP_NO_CONTENT);
        } catch (InvalidUserIdException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (UserNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }
    }
}
