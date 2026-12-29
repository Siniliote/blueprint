<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Controller;

use App\Interview\Application\DTO\InterviewListItemResponse;
use App\Interview\Application\Query\SearchInterviewsQuery;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\UserInterface\Http\Payload\SearchInterviewsPayload;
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

#[Route('/api/interviews/search', name: 'api_interviews_search', methods: ['POST'])]
#[OA\Tag(name: 'Interviews')]
#[RequirePermission(node: InterviewPermissionNode::Interview, action: Action::Read)]
final class SearchInterviewsController extends AbstractController
{
    public function __construct(
        private readonly QueryBusInterface $queryBus,
    ) {
    }

    #[OA\Post(summary: 'Search interviews with filters, sorting, and pagination')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns a paginated list of interviews',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(
                    property: 'items',
                    type: 'array',
                    items: new OA\Items(ref: new Model(type: InterviewListItemResponse::class)),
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
        #[MapRequestPayload(acceptFormat: 'json')] SearchInterviewsPayload $payload,
    ): JsonResponse {
        $response = $this->queryBus->ask(new SearchInterviewsQuery(
            actor: $user->toAuthenticatedSubject(),
            collaboratorId: $payload->query->collaboratorId,
            profile: $payload->query->profile,
            period: $payload->query->period,
            status: $payload->query->status,
            accessStatus: $payload->query->accessStatus,
            page: $payload->page,
            limit: $payload->limit,
            sorting: $payload->sorting,
            orderBy: $payload->orderBy,
        ));

        return $this->json($response);
    }
}
