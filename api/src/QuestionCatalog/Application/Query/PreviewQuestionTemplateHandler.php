<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\RoleTemplatePreviewResponse;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\RoleTemplateSnapshot;
use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsQueryHandler]
final readonly class PreviewQuestionTemplateHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private TemplatePreviewFinderInterface $templatePreviewFinder,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(PreviewQuestionTemplateQuery $query): RoleTemplatePreviewResponse
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(QuestionCatalogPermissionNode::QuestionTemplate, Action::Read),
            new QuestionCatalogResourceContext(),
        );

        $profile = TemplateProfile::fromString($query->profile);
        $questions = $this->templatePreviewFinder->findActiveQuestionsForProfile($profile);
        $snapshot = new RoleTemplateSnapshot(
            profile: $profile,
            capturedAt: $this->clock->now(),
            questions: $questions,
        );

        return RoleTemplatePreviewResponse::fromSnapshot($snapshot);
    }
}
