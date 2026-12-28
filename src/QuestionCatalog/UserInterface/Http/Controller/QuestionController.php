<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Controller;

use App\QuestionCatalog\Application\Command\ActivateQuestionCommand;
use App\QuestionCatalog\Application\Command\CreateQuestionCommand;
use App\QuestionCatalog\Application\Command\DeactivateQuestionCommand;
use App\QuestionCatalog\Application\Command\UpdateQuestionCommand;
use App\QuestionCatalog\Application\DTO\QuestionView;
use App\QuestionCatalog\Application\Query\GetQuestionQuery;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Service\QuestionCatalogIdGenerator;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\UserInterface\Http\Payload\CreateQuestionPayload;
use App\QuestionCatalog\UserInterface\Http\Payload\UpdateQuestionPayload;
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
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/questions', name: 'api_questions_')]
#[OA\Tag(name: 'Questions')]
final class QuestionController extends AbstractController
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
        private readonly QuestionCatalogIdGenerator $idGenerator,
    ) {
    }

    #[Route('/{id}', name: 'get', methods: ['GET'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Read)]
    #[OA\Get(summary: 'Get a question by ID')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Question UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the question',
        content: new Model(type: QuestionView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function get(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        return $this->json($this->queryBus->ask(new GetQuestionQuery(
            actor: $user->toAuthenticatedSubject(),
            id: $id,
        )));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Create)]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Read)]
    #[OA\Post(summary: 'Create a new question')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Question created',
        content: new Model(type: QuestionView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function create(
        #[CurrentUser] AuthenticatedUserInterface $user,
        #[MapRequestPayload(acceptFormat: 'json')] CreateQuestionPayload $payload,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();
        $id = $this->idGenerator->nextQuestionId();

        $this->commandBus->dispatch(new CreateQuestionCommand(
            actor: $subject,
            id: $id->toString(),
            themeId: $payload->themeId,
            label: $payload->label,
            roleTarget: RoleTarget::from($payload->roleTarget),
            required: $payload->required,
            displayOrder: $payload->displayOrder,
        ));

        $question = $this->queryBus->ask(new GetQuestionQuery(
            actor: $subject,
            id: $id->toString(),
        ));

        return $this->json($question, Response::HTTP_CREATED, [
            'Location' => $this->generateUrl('api_questions_get', ['id' => $id->toString()]),
        ]);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Update)]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Read)]
    #[OA\Put(summary: 'Update an existing question')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Question UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Question updated',
        content: new Model(type: QuestionView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function update(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
        #[MapRequestPayload(acceptFormat: 'json')] UpdateQuestionPayload $payload,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        $this->commandBus->dispatch(new UpdateQuestionCommand(
            actor: $subject,
            id: $id,
            themeId: $payload->themeId,
            label: $payload->label,
            roleTarget: RoleTarget::from($payload->roleTarget),
            required: $payload->required,
            displayOrder: $payload->displayOrder,
        ));

        return $this->json($this->queryBus->ask(new GetQuestionQuery(
            actor: $subject,
            id: $id,
        )));
    }

    #[Route('/{id}/activate', name: 'activate', methods: ['POST'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Update)]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Read)]
    #[OA\Post(summary: 'Activate a question')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Question UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Question activated',
        content: new Model(type: QuestionView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function activate(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        $this->commandBus->dispatch(new ActivateQuestionCommand(
            actor: $subject,
            id: $id,
        ));

        return $this->json($this->queryBus->ask(new GetQuestionQuery(
            actor: $subject,
            id: $id,
        )));
    }

    #[Route('/{id}/deactivate', name: 'deactivate', methods: ['POST'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Update)]
    #[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Read)]
    #[OA\Post(summary: 'Deactivate a question')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Question UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Question deactivated',
        content: new Model(type: QuestionView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function deactivate(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        $this->commandBus->dispatch(new DeactivateQuestionCommand(
            actor: $subject,
            id: $id,
        ));

        return $this->json($this->queryBus->ask(new GetQuestionQuery(
            actor: $subject,
            id: $id,
        )));
    }
}
