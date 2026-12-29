<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Controller;

use App\Interview\Application\Command\GenerateInterviewAccessCommand;
use App\Interview\Application\Command\RegenerateInterviewAccessCommand;
use App\Interview\Application\Command\ResetInterviewAccessPasswordCommand;
use App\Interview\Application\Command\RevokeInterviewAccessCommand;
use App\Interview\Application\DTO\GeneratedInterviewAccessView;
use App\Interview\Application\DTO\InterviewAccessEventView;
use App\Interview\Application\DTO\InterviewAccessSummaryView;
use App\Interview\Application\DTO\ResetAccessPasswordView;
use App\Interview\Application\Query\GetInterviewAccessSummaryQuery;
use App\Interview\Application\Query\ListInterviewAccessEventsQuery;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\AccessSecretGeneratorInterface;
use App\Interview\Domain\Service\AccessUrlBuilderInterface;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\Service\QrCodeGeneratorInterface;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\UserInterface\Http\Payload\GenerateInterviewAccessPayload;
use App\Interview\UserInterface\Http\Payload\RegenerateInterviewAccessPayload;
use App\Interview\UserInterface\Http\Payload\ResetInterviewAccessPasswordPayload;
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

#[Route('/api/interviews/{id}/access', name: 'api_interviews_access_')]
#[OA\Tag(name: 'Interview Access')]
final class InterviewAccessController extends AbstractController
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
        private readonly InterviewIdGenerator $idGenerator,
        private readonly AccessSecretGeneratorInterface $secretGenerator,
        private readonly AccessUrlBuilderInterface $urlBuilder,
        private readonly QrCodeGeneratorInterface $qrCodeGenerator,
    ) {
    }

    #[Route('', name: 'generate', methods: ['POST'])]
    #[RequirePermission(node: InterviewPermissionNode::InterviewAccess, action: Action::Create)]
    #[RequirePermission(node: InterviewPermissionNode::Interview, action: Action::Read)]
    #[OA\Post(summary: 'Generate an individual protected access link and QR code for an interview')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Interview UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Interview access generated',
        content: new Model(type: GeneratedInterviewAccessView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function generate(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
        #[MapRequestPayload(acceptFormat: 'json')] GenerateInterviewAccessPayload $payload = new GenerateInterviewAccessPayload(),
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        if (null === $payload->password) {
            $generatedPassword = $this->secretGenerator->generateTemporaryPassword();
            $plainPassword = $generatedPassword;
        } else {
            $generatedPassword = null;
            $plainPassword = $payload->password;
        }

        $accessId = $this->idGenerator->nextAccessId()->toString();
        $plainAccessToken = $this->secretGenerator->generateAccessToken();
        $expiresAt = self::parseIsoDateTime($payload->expiresAt);

        $this->commandBus->dispatch(new GenerateInterviewAccessCommand(
            actor: $subject,
            accessId: $accessId,
            interviewId: $id,
            plainAccessToken: $plainAccessToken,
            plainPassword: $plainPassword,
            expiresAt: $expiresAt,
        ));

        $summary = $this->queryBus->ask(new GetInterviewAccessSummaryQuery(
            actor: $subject,
            interviewId: $id,
        ));

        $accessUrl = $this->urlBuilder->build($plainAccessToken);
        $qrCode = $this->qrCodeGenerator->generate($accessUrl);

        return $this->json(new GeneratedInterviewAccessView(
            accessUrl: $accessUrl,
            qrCodeSvg: $qrCode->svg,
            qrCodeDataUri: $qrCode->dataUri,
            generatedPassword: $generatedPassword,
            status: InterviewAccessStatus::from($summary->status),
            expiresAt: self::parseIsoDateTime($summary->expiresAt),
        ), Response::HTTP_CREATED);
    }

    #[Route('/reset-password', name: 'reset_password', methods: ['POST'])]
    #[RequirePermission(node: InterviewPermissionNode::InterviewAccess, action: Action::Update)]
    #[RequirePermission(node: InterviewPermissionNode::Interview, action: Action::Read)]
    #[OA\Post(summary: 'Reset the access password for an interview')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Interview UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Interview access password reset',
        content: new Model(type: ResetAccessPasswordView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function resetPassword(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
        #[MapRequestPayload(acceptFormat: 'json')] ResetInterviewAccessPasswordPayload $payload = new ResetInterviewAccessPasswordPayload(),
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        if (null === $payload->password) {
            $generatedPassword = $this->secretGenerator->generateTemporaryPassword();
            $plainPassword = $generatedPassword;
        } else {
            $generatedPassword = null;
            $plainPassword = $payload->password;
        }

        $this->commandBus->dispatch(new ResetInterviewAccessPasswordCommand(
            actor: $subject,
            interviewId: $id,
            plainPassword: $plainPassword,
        ));

        $summary = $this->queryBus->ask(new GetInterviewAccessSummaryQuery(
            actor: $subject,
            interviewId: $id,
        ));

        return $this->json(new ResetAccessPasswordView(
            status: InterviewAccessStatus::from($summary->status),
            generatedPassword: $generatedPassword,
            expiresAt: self::parseIsoDateTime($summary->expiresAt),
        ));
    }

    #[Route('/revoke', name: 'revoke', methods: ['POST'])]
    #[RequirePermission(node: InterviewPermissionNode::InterviewAccess, action: Action::Update)]
    #[RequirePermission(node: InterviewPermissionNode::Interview, action: Action::Read)]
    #[OA\Post(summary: 'Revoke the active access link for an interview')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Interview UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Interview access revoked',
        content: new Model(type: InterviewAccessSummaryView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    public function revoke(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();

        $this->commandBus->dispatch(new RevokeInterviewAccessCommand(
            actor: $subject,
            interviewId: $id,
        ));

        return $this->json($this->queryBus->ask(new GetInterviewAccessSummaryQuery(
            actor: $subject,
            interviewId: $id,
        )));
    }

    #[Route('/regenerate', name: 'regenerate', methods: ['POST'])]
    #[RequirePermission(node: InterviewPermissionNode::InterviewAccess, action: Action::Update)]
    #[RequirePermission(node: InterviewPermissionNode::Interview, action: Action::Read)]
    #[OA\Post(summary: 'Regenerate the access link and QR code for an interview')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Interview UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Interview access regenerated',
        content: new Model(type: GeneratedInterviewAccessView::class),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    #[OA\Response(response: Response::HTTP_CONFLICT, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, ref: '#/components/responses/ValidationFailed')]
    public function regenerate(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
        #[MapRequestPayload(acceptFormat: 'json')] RegenerateInterviewAccessPayload $payload = new RegenerateInterviewAccessPayload(),
    ): JsonResponse {
        $subject = $user->toAuthenticatedSubject();
        $plainAccessToken = $this->secretGenerator->generateAccessToken();
        $expiresAt = self::parseIsoDateTime($payload->expiresAt);

        $this->commandBus->dispatch(new RegenerateInterviewAccessCommand(
            actor: $subject,
            interviewId: $id,
            plainAccessToken: $plainAccessToken,
            plainPassword: $payload->password,
            expiresAt: $expiresAt,
        ));

        $summary = $this->queryBus->ask(new GetInterviewAccessSummaryQuery(
            actor: $subject,
            interviewId: $id,
        ));

        $accessUrl = $this->urlBuilder->build($plainAccessToken);
        $qrCode = $this->qrCodeGenerator->generate($accessUrl);

        return $this->json(new GeneratedInterviewAccessView(
            accessUrl: $accessUrl,
            qrCodeSvg: $qrCode->svg,
            qrCodeDataUri: $qrCode->dataUri,
            generatedPassword: null,
            status: InterviewAccessStatus::from($summary->status),
            expiresAt: self::parseIsoDateTime($summary->expiresAt),
        ));
    }

    #[Route('/events', name: 'events', methods: ['GET'])]
    #[RequirePermission(node: InterviewPermissionNode::InterviewAccess, action: Action::Read)]
    #[OA\Get(summary: 'List access audit events for an interview')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'Interview UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Returns the list of interview access events',
        content: new OA\JsonContent(
            type: 'array',
            items: new OA\Items(ref: new Model(type: InterviewAccessEventView::class)),
        ),
    )]
    #[OA\Response(response: Response::HTTP_BAD_REQUEST, ref: '#/components/responses/BadRequest')]
    #[OA\Response(response: Response::HTTP_UNAUTHORIZED, ref: '#/components/responses/Unauthorized')]
    #[OA\Response(response: Response::HTTP_FORBIDDEN, ref: '#/components/responses/Forbidden')]
    #[OA\Response(response: Response::HTTP_NOT_FOUND, ref: '#/components/responses/NotFound')]
    public function events(
        #[CurrentUser] AuthenticatedUserInterface $user,
        string $id,
    ): JsonResponse {
        return $this->json($this->queryBus->ask(new ListInterviewAccessEventsQuery(
            actor: $user->toAuthenticatedSubject(),
            interviewId: $id,
        )));
    }

    private static function parseIsoDateTime(?string $value): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $value);
        if (false === $parsed) {
            throw new \UnexpectedValueException(sprintf('Invalid ISO-8601 date-time "%s".', $value));
        }

        return $parsed->setTimezone(new \DateTimeZone('UTC'));
    }
}
