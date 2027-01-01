<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Controller;

use App\Interview\Application\Command\UnlockInterviewAccessCommand;
use App\Interview\Application\DTO\UnlockedInterviewSessionView;
use App\Interview\Application\Query\GetUnlockedSessionMetadataQuery;
use App\Interview\Domain\Service\AccessSecretGeneratorInterface;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\UserInterface\Http\Payload\UnlockInterviewAccessPayload;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/interview-access/{accessToken}/unlock', name: 'api_interview_access_unlock', methods: ['POST'])]
#[OA\Tag(name: 'Collaborator Access')]
final class CollaboratorAccessUnlockController extends AbstractController
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
        private readonly InterviewIdGenerator $idGenerator,
        private readonly AccessSecretGeneratorInterface $secretGenerator,
    ) {
    }

    #[OA\Post(summary: 'Unlock an individual interview access with link token and password')]
    #[OA\Parameter(
        name: 'accessToken',
        in: 'path',
        required: true,
        description: 'Individual interview access token',
        schema: new OA\Schema(type: 'string'),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Interview access unlocked and collaborator session issued',
        content: new Model(type: UnlockedInterviewSessionView::class),
    )]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    #[OA\Response(response: Response::HTTP_TOO_MANY_REQUESTS, ref: '#/components/responses/TooManyRequests')]
    public function __invoke(
        Request $request,
        #[\SensitiveParameter] string $accessToken,
        #[MapRequestPayload(acceptFormat: 'json')] UnlockInterviewAccessPayload $payload,
    ): JsonResponse {
        $clientIp = $request->getClientIp() ?? 'unknown';
        $sessionId = $this->idGenerator->nextAccessSessionId()->toString();
        $plainSessionToken = $this->secretGenerator->generateAccessToken();

        $this->commandBus->dispatch(new UnlockInterviewAccessCommand(
            plainAccessToken: $accessToken,
            plainPassword: $payload->password,
            clientIp: $clientIp,
            sessionId: $sessionId,
            plainSessionToken: $plainSessionToken,
        ));

        $metadata = $this->queryBus->ask(new GetUnlockedSessionMetadataQuery($sessionId));

        return $this->json(new UnlockedInterviewSessionView(
            accessToken: $plainSessionToken,
            tokenType: 'Bearer',
            expiresAt: $metadata->expiresAt,
            absoluteExpiresAt: $metadata->absoluteExpiresAt,
        ), Response::HTTP_OK, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
