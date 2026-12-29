<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Controller;

use App\QuestionCatalog\Application\DTO\RoleTemplatePreviewResponse;
use App\QuestionCatalog\Application\Query\PreviewQuestionTemplateQuery;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedUserInterface;
use App\Shared\UserInterface\Security\Attribute\RequirePermission;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/question-templates/{profile}/preview', name: 'api_question_templates_preview', methods: ['GET'])]
#[OA\Tag(name: 'Question Templates')]
#[RequirePermission(node: QuestionCatalogPermissionNode::QuestionTemplate, action: Action::Read)]
final class PreviewQuestionTemplateController extends AbstractController
{
    public function __construct(
        private readonly QueryBusInterface $queryBus,
    ) {
    }

    #[OA\Get(summary: 'Preview the active interview question template for a target profile')]
    #[OA\Parameter(
        name: 'profile',
        in: 'path',
        required: true,
        description: 'Target template profile (BACK or FRONT)',
        schema: new OA\Schema(type: 'string', enum: ['BACK', 'FRONT']),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the ordered preview of active questions for the profile',
        content: new Model(type: RoleTemplatePreviewResponse::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    public function __invoke(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $profile,
    ): JsonResponse {
        return $this->json($this->queryBus->ask(new PreviewQuestionTemplateQuery(
            actor: $user->toAuthenticatedSubject(),
            profile: $profile,
        )));
    }
}
