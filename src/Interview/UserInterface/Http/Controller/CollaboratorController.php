<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Controller;

use App\Interview\Application\Command\CreateCollaboratorCommand;
use App\Interview\Application\DTO\CollaboratorView;
use App\Interview\Application\Query\GetCollaboratorQuery;
use App\Interview\Application\Query\ListCollaboratorsQuery;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\UserInterface\Http\Payload\CreateCollaboratorPayload;
use App\Interview\UserInterface\Http\Payload\ListCollaboratorsQueryPayload;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedUserInterface;
use App\Shared\UserInterface\Security\Attribute\RequirePermission;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/collaborators', name: 'api_collaborators_')]
#[OA\Tag(name: 'Collaborators')]
final class CollaboratorController extends AbstractController
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
        private readonly InterviewIdGenerator $idGenerator,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[RequirePermission(node: InterviewPermissionNode::Collaborator, action: Action::Read)]
    #[OA\Get(summary: 'List all collaborators')]
    #[OA\Parameter(
        name: 'active',
        in: 'query',
        required: false,
        description: 'Filter collaborators by active status (true or false)',
        schema: new OA\Schema(type: 'string', enum: ['true', 'false']),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the list of collaborators',
        content: new OA\JsonContent(
            type: 'array',
            items: new OA\Items(ref: new Model(type: CollaboratorView::class)),
        ),
    )]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function list(
        #[CurrentUser] AuthenticatedUserInterface $user,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] ListCollaboratorsQueryPayload $query = new ListCollaboratorsQueryPayload(),
    ): JsonResponse {
        $active = match ($query->active) {
            'true' => true,
            'false' => false,
            default => null,
        };

        return $this->json($this->queryBus->ask(new ListCollaboratorsQuery(
            actor: $user->toAuthenticatedSubject(),
            active: $active,
        )));
    }

    #[Route('/{id}', name: 'get', methods: ['GET'])]
    #[RequirePermission(node: InterviewPermissionNode::Collaborator, action: Action::Read)]
    #[OA\Get(summary: 'Get a collaborator by ID')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Collaborator UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the collaborator',
        content: new Model(type: CollaboratorView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function get(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        return $this->json($this->queryBus->ask(new GetCollaboratorQuery(
            actor: $user->toAuthenticatedSubject(),
            id: $id,
        )));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[RequirePermission(node: InterviewPermissionNode::Collaborator, action: Action::Create)]
    #[RequirePermission(node: InterviewPermissionNode::Collaborator, action: Action::Read)]
    #[OA\Post(summary: 'Create a new collaborator')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Collaborator created',
        content: new Model(type: CollaboratorView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function create(
        #[CurrentUser] AuthenticatedUserInterface $user,
        #[MapRequestPayload(acceptFormat: 'json')] CreateCollaboratorPayload $payload,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();
        $id = $this->idGenerator->nextCollaboratorId();

        $this->commandBus->dispatch(new CreateCollaboratorCommand(
            actor: $subject,
            id: $id->toString(),
            displayName: $payload->displayName,
            profile: $payload->profile,
        ));

        $collaborator = $this->queryBus->ask(new GetCollaboratorQuery(
            actor: $subject,
            id: $id->toString(),
        ));

        return $this->json($collaborator, Response::HTTP_CREATED, [
            'Location' => $this->generateUrl('api_collaborators_get', ['id' => $id->toString()]),
        ]);
    }
}
