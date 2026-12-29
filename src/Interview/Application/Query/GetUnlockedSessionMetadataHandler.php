<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\UnlockedSessionMetadataView;
use App\Interview\Domain\Exception\InterviewAccessAuthenticationFailedException;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;

#[AsQueryHandler]
final readonly class GetUnlockedSessionMetadataHandler
{
    public function __construct(
        private CollaboratorInterviewFinderInterface $finder,
    ) {
    }

    public function __invoke(GetUnlockedSessionMetadataQuery $query): UnlockedSessionMetadataView
    {
        $sessionId = InterviewAccessSessionId::fromString($query->sessionId);
        $metadata = $this->finder->findSessionMetadataById($sessionId);
        if (null === $metadata) {
            throw InterviewAccessAuthenticationFailedException::invalidCredentials();
        }

        return $metadata;
    }
}
