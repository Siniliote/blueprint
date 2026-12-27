<?php

declare(strict_types=1);

namespace App\User\UserInterface\Http\Controller;

use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedUserInterface;
use App\Shared\Problem\ProblemDetails;
use App\Shared\UserInterface\OpenApi\ProblemDetailsSchema;
use App\Shared\UserInterface\Security\Attribute\RequirePermission;
use App\User\Application\DTO\UserListItemResponse;
use App\User\Application\Query\SearchUserQuery;
use App\User\Domain\Security\UserPermissionNode;
use App\User\UserInterface\Http\Payload\SearchUserPayload;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/users/search', name: 'api_users_search', methods: ['POST'])]
#[OA\Tag(name: 'Users')]
#[RequirePermission(node: UserPermissionNode::User, action: Action::Read)]
final class SearchUserController extends AbstractController
{
    public function __construct(
        private readonly QueryBusInterface $queryBus,
    ) {
    }

    #[OA\Post(summary: 'Search users with filters, sorting, and pagination')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns a paginated list of users',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(
                    property: 'items',
                    type: 'array',
                    items: new OA\Items(ref: new Model(type: UserListItemResponse::class)),
                ),
                new OA\Property(property: 'total', type: 'integer'),
            ],
            type: 'object',
        ),
    )]
    #[OA\Response(
        response: Response::HTTP_UNAUTHORIZED,
        description: 'Authentication required',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    #[OA\Response(
        response: Response::HTTP_FORBIDDEN,
        description: 'Insufficient permissions',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    #[OA\Response(
        response: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Validation error',
        content: new OA\MediaType(mediaType: ProblemDetails::CONTENT_TYPE, schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class))),
    )]
    public function __invoke(
        #[CurrentUser] AuthenticatedUserInterface $user,
        #[MapRequestPayload(acceptFormat: 'json')] SearchUserPayload $payload,
    ): JsonResponse {
        $response = $this->queryBus->ask(new SearchUserQuery(
            subject: $user->toAuthenticatedSubject(),
            searchText: $payload->query->searchText,
            createdFrom: $payload->query->createdFrom,
            createdTo: $payload->query->createdTo,
            page: $payload->page,
            limit: $payload->limit,
            sorting: $payload->sorting,
            orderBy: $payload->orderBy,
        ));

        return $this->json($response);
    }
}
