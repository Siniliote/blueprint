<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Controller;

use App\Interview\Application\Command\LogoutCollaboratorSessionCommand;
use App\Interview\Application\Command\UpdateCollaboratorPreparationAnswerCommand;
use App\Interview\Application\DTO\CollaboratorInterviewQuestionView;
use App\Interview\Application\DTO\CollaboratorInterviewView;
use App\Interview\Application\Query\GetCollaboratorInterviewEntryQuery;
use App\Interview\Application\Query\GetCollaboratorInterviewQuery;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\UserInterface\Http\Payload\UpdateCollaboratorAnswerPayload;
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

#[Route('/api/collaborator/interview', name: 'api_collaborator_interview_')]
#[OA\Tag(name: 'Collaborator Interview')]
final class CollaboratorInterviewController extends AbstractController
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
    ) {
    }

    #[Route('', name: 'get', methods: ['GET'])]
    #[RequirePermission(node: InterviewPermissionNode::CollaboratorInterview, action: Action::Read)]
    #[OA\Get(summary: 'Get the authenticated collaborator interview')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the collaborator view of the interview',
        content: new Model(type: CollaboratorInterviewView::class),
    )]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function get(
        #[CurrentUser] AuthenticatedUserInterface $user,
    ): JsonResponse {
        return $this->json($this->queryBus->ask(new GetCollaboratorInterviewQuery(
            actor: $user->toAuthenticatedSubject(),
        )), Response::HTTP_OK, [
            'Cache-Control' => 'no-store',
        ]);
    }

    #[Route('/entries/{entryId}/answer', name: 'entry_answer', methods: ['PUT'])]
    #[RequirePermission(node: InterviewPermissionNode::CollaboratorInterview, action: Action::Update)]
    #[RequirePermission(node: InterviewPermissionNode::CollaboratorInterview, action: Action::Read)]
    #[OA\Put(summary: 'Update a collaborator preparation answer for an interview question entry')]
    #[OA\Parameter(
        name: 'entryId',
        in: 'path',
        required: true,
        description: 'Interview question entry UUID',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Collaborator preparation answer updated',
        content: new Model(type: CollaboratorInterviewQuestionView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function updateAnswer(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $entryId,
        #[MapRequestPayload(acceptFormat: 'json')] UpdateCollaboratorAnswerPayload $payload,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        $this->commandBus->dispatch(new UpdateCollaboratorPreparationAnswerCommand(
            actor: $subject,
            entryId: $entryId,
            answer: $payload->answer,
        ));

        return $this->json($this->queryBus->ask(new GetCollaboratorInterviewEntryQuery(
            actor: $subject,
            entryId: $entryId,
        )), Response::HTTP_OK, [
            'Cache-Control' => 'no-store',
        ]);
    }

    #[Route('/logout', name: 'logout', methods: ['POST'])]
    #[RequirePermission(node: InterviewPermissionNode::CollaboratorInterview, action: Action::Read)]
    #[OA\Post(summary: 'Revoke the current collaborator session')]
    #[OA\Response(
        response: Response::HTTP_NO_CONTENT,
        description: 'Collaborator session revoked',
    )]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    public function logout(
        #[CurrentUser] AuthenticatedUserInterface $user,
    ): Response {
        $this->commandBus->dispatch(new LogoutCollaboratorSessionCommand(
            actor: $user->toAuthenticatedSubject(),
        ));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
