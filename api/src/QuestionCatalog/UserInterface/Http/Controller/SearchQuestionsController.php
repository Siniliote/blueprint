<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Controller;

use App\QuestionCatalog\Application\DTO\QuestionListItemResponse;
use App\QuestionCatalog\Application\Query\SearchQuestionsQuery;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\UserInterface\Http\Payload\SearchQuestionsPayload;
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

#[Route('/api/questions/search', name: 'api_questions_search', methods: ['POST'])]
#[OA\Tag(name: 'Questions')]
#[RequirePermission(node: QuestionCatalogPermissionNode::Question, action: Action::Read)]
final class SearchQuestionsController extends AbstractController
{
    public function __construct(
        private readonly QueryBusInterface $queryBus,
    ) {
    }

    #[OA\Post(summary: 'Search questions with filters, sorting, and pagination')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns a paginated list of questions',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(
                    property: 'items',
                    type: 'array',
                    items: new OA\Items(ref: new Model(type: QuestionListItemResponse::class)),
                ),
                new OA\Property(property: 'total', type: 'integer'),
            ],
            type: 'object',
        ),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function __invoke(
        #[CurrentUser] AuthenticatedUserInterface $user,
        #[MapRequestPayload(acceptFormat: 'json')] SearchQuestionsPayload $payload,
    ): JsonResponse {
        $response = $this->queryBus->ask(new SearchQuestionsQuery(
            actor: $user->toAuthenticatedSubject(),
            searchText: $payload->query->searchText,
            roleTarget: $payload->query->roleTarget,
            themeId: $payload->query->themeId,
            status: $payload->query->status,
            required: $payload->query->required,
            page: $payload->page,
            limit: $payload->limit,
            sorting: $payload->sorting,
            orderBy: $payload->orderBy,
        ));

        return $this->json($response);
    }
}
