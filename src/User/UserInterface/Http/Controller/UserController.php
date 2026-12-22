<?php

declare(strict_types=1);

namespace App\User\UserInterface\Http\Controller;

use App\Shared\Problem\ProblemDetails;
use App\Shared\UserInterface\OpenApi\ProblemDetailsSchema;
use App\User\Application\Command\CreateUserCommand;
use App\User\Application\Command\CreateUserHandler;
use App\User\Application\Command\DeleteUserCommand;
use App\User\Application\Command\DeleteUserHandler;
use App\User\Application\Command\UpdateUserCommand;
use App\User\Application\Command\UpdateUserHandler;
use App\User\Application\DTO\UserView;
use App\User\Application\Query\GetUserHandler;
use App\User\Application\Query\GetUserQuery;
use App\User\Application\Query\ListUsersHandler;
use App\User\UserInterface\Http\Payload\CreateUserPayload;
use App\User\UserInterface\Http\Payload\UpdateUserPayload;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/users', name: 'api_users_')]
#[OA\Tag(name: 'Users')]
final class UserController extends AbstractController
{
    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'List all users')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the list of users',
        content: new OA\JsonContent(
            type: 'array',
            items: new OA\Items(ref: new Model(type: UserView::class)),
        ),
    )]
    public function list(ListUsersHandler $handler): JsonResponse
    {
        return $this->json($handler());
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    #[OA\Get(summary: 'Get a user by ID')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'User UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the user',
        content: new Model(type: UserView::class),
    )]
    #[OA\Response(
        response: Response::HTTP_BAD_REQUEST,
        description: 'Invalid user ID',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    #[OA\Response(
        response: Response::HTTP_NOT_FOUND,
        description: 'User not found',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    public function show(string $id, GetUserHandler $handler): JsonResponse
    {
        return $this->json($handler(new GetUserQuery($id)));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Post(summary: 'Create a new user')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'User created',
        content: new Model(type: UserView::class),
    )]
    #[OA\Response(
        response: Response::HTTP_CONFLICT,
        description: 'Email already exists',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    #[OA\Response(
        response: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Validation error',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    public function create(
        #[MapRequestPayload] CreateUserPayload $payload,
        CreateUserHandler $handler,
    ): JsonResponse {
        $user = $handler(new CreateUserCommand(
            email: $payload->email,
            firstName: $payload->firstName,
            lastName: $payload->lastName,
        ));

        return $this->json($user, Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    #[OA\Put(summary: 'Update an existing user')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'User UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'User updated',
        content: new Model(type: UserView::class),
    )]
    #[OA\Response(
        response: Response::HTTP_BAD_REQUEST,
        description: 'Invalid user ID',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    #[OA\Response(
        response: Response::HTTP_NOT_FOUND,
        description: 'User not found',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    #[OA\Response(
        response: Response::HTTP_CONFLICT,
        description: 'Email already exists',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    #[OA\Response(
        response: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Validation error',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    public function update(
        string $id,
        #[MapRequestPayload] UpdateUserPayload $payload,
        UpdateUserHandler $handler,
    ): JsonResponse {
        $user = $handler(new UpdateUserCommand(
            id: $id,
            email: $payload->email,
            firstName: $payload->firstName,
            lastName: $payload->lastName,
        ));

        return $this->json($user);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[OA\Delete(summary: 'Delete a user')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'User UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'User deleted')]
    #[OA\Response(
        response: Response::HTTP_BAD_REQUEST,
        description: 'Invalid user ID',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    #[OA\Response(
        response: Response::HTTP_NOT_FOUND,
        description: 'User not found',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    public function delete(string $id, DeleteUserHandler $handler): JsonResponse
    {
        $handler(new DeleteUserCommand($id));

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
