<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Controller;

use App\QuestionCatalog\Application\Command\CreateQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\HideQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\RenameQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\ShowQuestionThemeCommand;
use App\QuestionCatalog\Application\DTO\QuestionThemeView;
use App\QuestionCatalog\Application\Query\GetQuestionThemeQuery;
use App\QuestionCatalog\Application\Query\ListQuestionThemesQuery;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Service\QuestionCatalogIdGenerator;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use App\QuestionCatalog\UserInterface\Http\Payload\CreateQuestionThemePayload;
use App\QuestionCatalog\UserInterface\Http\Payload\ListQuestionThemesQueryPayload;
use App\QuestionCatalog\UserInterface\Http\Payload\UpdateQuestionThemePayload;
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

#[Route('/api/question-themes', name: 'api_question_themes_')]
#[OA\Tag(name: 'Question Themes')]
final class QuestionThemeController extends AbstractController
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
        private readonly QuestionCatalogIdGenerator $idGenerator,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Read)]
    #[OA\Get(summary: 'List all question themes')]
    #[OA\Parameter(
        name: 'status',
        in: 'query',
        required: false,
        description: 'Filter themes by visibility status (VISIBLE or HIDDEN)',
        schema: new OA\Schema(type: 'string', enum: ['VISIBLE', 'HIDDEN']),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the list of question themes',
        content: new OA\JsonContent(
            type: 'array',
            items: new OA\Items(ref: new Model(type: QuestionThemeView::class)),
        ),
    )]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function list(
        #[CurrentUser] AuthenticatedUserInterface $user,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] ListQuestionThemesQueryPayload $query = new ListQuestionThemesQueryPayload(),
    ): JsonResponse {
        $status = null !== $query->status ? ThemeStatus::from($query->status) : null;

        return $this->json($this->queryBus->ask(new ListQuestionThemesQuery(
            actor: $user->toAuthenticatedSubject(),
            status: $status,
        )));
    }

    #[Route('/{id}', name: 'get', methods: ['GET'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Read)]
    #[OA\Get(summary: 'Get a question theme by ID')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Question theme UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the question theme',
        content: new Model(type: QuestionThemeView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function get(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        return $this->json($this->queryBus->ask(new GetQuestionThemeQuery(
            actor: $user->toAuthenticatedSubject(),
            id: $id,
        )));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Create)]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Read)]
    #[OA\Post(summary: 'Create a new question theme')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Question theme created',
        content: new Model(type: QuestionThemeView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function create(
        #[CurrentUser] AuthenticatedUserInterface $user,
        #[MapRequestPayload(acceptFormat: 'json')] CreateQuestionThemePayload $payload,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();
        $id = $this->idGenerator->nextThemeId();

        $this->commandBus->dispatch(new CreateQuestionThemeCommand(
            actor: $subject,
            id: $id->toString(),
            name: $payload->name,
            displayOrder: $payload->displayOrder,
        ));

        $theme = $this->queryBus->ask(new GetQuestionThemeQuery(
            actor: $subject,
            id: $id->toString(),
        ));

        return $this->json($theme, Response::HTTP_CREATED, [
            'Location' => $this->generateUrl('api_question_themes_get', ['id' => $id->toString()]),
        ]);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Update)]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Read)]
    #[OA\Put(summary: 'Rename and reorder an existing question theme')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Question theme UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Question theme updated',
        content: new Model(type: QuestionThemeView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function update(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
        #[MapRequestPayload(acceptFormat: 'json')] UpdateQuestionThemePayload $payload,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        $this->commandBus->dispatch(new RenameQuestionThemeCommand(
            actor: $subject,
            id: $id,
            name: $payload->name,
            displayOrder: $payload->displayOrder,
        ));

        return $this->json($this->queryBus->ask(new GetQuestionThemeQuery(
            actor: $subject,
            id: $id,
        )));
    }

    #[Route('/{id}/hide', name: 'hide', methods: ['POST'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Update)]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Read)]
    #[OA\Post(summary: 'Hide a question theme from active templates')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Question theme UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Question theme hidden',
        content: new Model(type: QuestionThemeView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function hide(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        $this->commandBus->dispatch(new HideQuestionThemeCommand(
            actor: $subject,
            id: $id,
        ));

        return $this->json($this->queryBus->ask(new GetQuestionThemeQuery(
            actor: $subject,
            id: $id,
        )));
    }

    #[Route('/{id}/show', name: 'show', methods: ['POST'])]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Update)]
    #[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTheme, action: Action::Read)]
    #[OA\Post(summary: 'Make a hidden question theme visible again')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Question theme UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Question theme marked visible',
        content: new Model(type: QuestionThemeView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function show(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        $this->commandBus->dispatch(new ShowQuestionThemeCommand(
            actor: $subject,
            id: $id,
        ));

        return $this->json($this->queryBus->ask(new GetQuestionThemeQuery(
            actor: $subject,
            id: $id,
        )));
    }
}
