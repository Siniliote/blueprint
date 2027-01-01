<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Controller;

use App\Interview\Application\Command\OpenInterviewCommand;
use App\Interview\Application\DTO\InterviewLeadView;
use App\Interview\Application\Query\GetInterviewQuery;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\UserInterface\Http\Payload\OpenInterviewPayload;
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

#[Route('/api/interviews', name: 'api_interviews_')]
#[OA\Tag(name: 'Interviews')]
final class InterviewController extends AbstractController
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
        private readonly InterviewIdGenerator $idGenerator,
    ) {
    }

    #[Route('/{id}', name: 'get', methods: ['GET'])]
    #[RequirePermission(node: InterviewPermissionNode::Interview, action: Action::Read)]
    #[OA\Get(summary: 'Get an interview by ID')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Interview UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the interview with frozen questions',
        content: new Model(type: InterviewLeadView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function get(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        return $this->json($this->queryBus->ask(new GetInterviewQuery(
            actor: $user->toAuthenticatedSubject(),
            id: $id,
        )));
    }

    #[Route('', name: 'open', methods: ['POST'])]
    #[RequirePermission(node: InterviewPermissionNode::Interview, action: Action::Create)]
    #[RequirePermission(node: InterviewPermissionNode::Interview, action: Action::Read)]
    #[OA\Post(summary: 'Open a new interview for a collaborator and freeze the active question template')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Interview opened',
        content: new Model(type: InterviewLeadView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function open(
        #[CurrentUser] AuthenticatedUserInterface $user,
        #[MapRequestPayload(acceptFormat: 'json')] OpenInterviewPayload $payload,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();
        $id = $this->idGenerator->nextInterviewId();

        $this->commandBus->dispatch(new OpenInterviewCommand(
            actor: $subject,
            id: $id->toString(),
            collaboratorId: $payload->collaboratorId,
            period: $payload->period,
        ));

        $interview = $this->queryBus->ask(new GetInterviewQuery(
            actor: $subject,
            id: $id->toString(),
        ));

        return $this->json($interview, Response::HTTP_CREATED, [
            'Location' => $this->generateUrl('api_interviews_get', ['id' => $id->toString()]),
        ]);
    }
}
