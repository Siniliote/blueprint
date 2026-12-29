<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Exception\CollaboratorNotFoundException;
use App\Interview\Domain\Exception\InterviewAlreadyExistsForPeriodException;
use App\Interview\Domain\Repository\CollaboratorRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\FrozenQuestionData;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\QuestionTemplate\ActiveQuestionTemplateProviderInterface;
use App\Shared\Application\QuestionTemplate\ActiveTemplateProfile;
use App\Shared\Application\QuestionTemplate\FrozenTemplateQuestion;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class OpenInterviewHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private CollaboratorRepository $collaboratorRepository,
        private InterviewRepository $interviewRepository,
        private ActiveQuestionTemplateProviderInterface $templateProvider,
        private InterviewIdGenerator $idGenerator,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(OpenInterviewCommand $command): void
    {
        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(InterviewPermissionNode::Interview, Action::Create),
            new InterviewResourceContext(),
        );

        $interviewId = InterviewId::fromString($command->id);
        $collaboratorId = CollaboratorId::fromString($command->collaboratorId);
        $period = InterviewPeriod::create($command->period)->valueOrThrow();

        $collaborator = $this->collaboratorRepository->findById($collaboratorId);
        if (null === $collaborator) {
            throw CollaboratorNotFoundException::withId($collaboratorId);
        }

        if ($this->interviewRepository->existsByCollaboratorAndNormalizedPeriod($collaboratorId, $period->normalized())) {
            throw InterviewAlreadyExistsForPeriodException::forCollaboratorAndPeriod($collaboratorId, $period);
        }

        $frozenTemplate = $this->templateProvider->captureForProfile(
            self::toActiveTemplateProfile($collaborator->profile()),
        );

        $frozenQuestions = array_map(
            static fn (FrozenTemplateQuestion $question): FrozenQuestionData => new FrozenQuestionData(
                sourceQuestionId: $question->questionId,
                sourceThemeId: $question->themeId,
                themeName: $question->themeName,
                themeDisplayOrder: $question->themeDisplayOrder,
                questionLabel: $question->label,
                roleTarget: $question->roleTarget,
                required: $question->required,
                displayOrder: $question->displayOrder,
            ),
            $frozenTemplate->questions,
        );

        $interview = Interview::open(
            id: $interviewId,
            collaborator: $collaborator,
            period: $period,
            templateCapturedAt: $frozenTemplate->capturedAt,
            frozenQuestions: $frozenQuestions,
            idGenerator: $this->idGenerator,
            now: $this->clock->now(),
        );

        $this->interviewRepository->save($interview);
    }

    private static function toActiveTemplateProfile(CollaboratorProfile $profile): ActiveTemplateProfile
    {
        return match ($profile) {
            CollaboratorProfile::BACK => ActiveTemplateProfile::BACK,
            CollaboratorProfile::FRONT => ActiveTemplateProfile::FRONT,
        };
    }
}
