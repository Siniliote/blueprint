<?php

declare(strict_types=1);

namespace App\Interview\Domain\Entity;

use App\Interview\Domain\ValueObject\FrozenQuestionData;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Domain\ValueObject\LeadFeedbackVisibility;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'interview_question_entries')]
#[ORM\Index(name: 'idx_interview_entries_order', columns: ['interview_id', 'theme_display_order', 'source_theme_id', 'display_order', 'source_question_id'])]
class InterviewQuestionEntry
{
    #[ORM\Id]
    #[ORM\Column(type: 'interview_question_entry_id')]
    private InterviewQuestionEntryId $id;

    #[ORM\ManyToOne(targetEntity: Interview::class)]
    #[ORM\JoinColumn(name: 'interview_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Interview $interview;

    #[ORM\Column(name: 'source_question_id', type: 'guid')]
    private string $sourceQuestionId;

    #[ORM\Column(name: 'source_theme_id', type: 'guid')]
    private string $sourceThemeId;

    #[ORM\Column(name: 'theme_name', type: 'string', length: 120)]
    private string $themeName;

    #[ORM\Column(name: 'theme_display_order', type: 'integer')]
    private int $themeDisplayOrder;

    #[ORM\Column(name: 'question_label', type: 'string', length: 500)]
    private string $questionLabel;

    #[ORM\Column(name: 'role_target', type: 'string', length: 16)]
    private string $roleTarget;

    #[ORM\Column(type: 'boolean')]
    private bool $required;

    #[ORM\Column(name: 'display_order', type: 'integer')]
    private int $displayOrder;

    #[ORM\Column(name: 'collaborator_answer', type: 'text', nullable: true)]
    /** @phpstan-ignore property.unusedType (Schema-ready column populated in Tranche 3 / F3) */
    private ?string $collaboratorAnswer;

    #[ORM\Column(name: 'lead_feedback_draft', type: 'text', nullable: true)]
    /** @phpstan-ignore property.unusedType (Schema-ready column populated in F3) */
    private ?string $leadFeedbackDraft;

    #[ORM\Column(name: 'lead_feedback_shared', type: 'text', nullable: true)]
    /** @phpstan-ignore property.unusedType (Schema-ready column populated in F3) */
    private ?string $leadFeedbackShared;

    #[ORM\Column(name: 'lead_feedback_visibility', type: 'string', length: 16, enumType: LeadFeedbackVisibility::class, options: ['default' => 'NONE'])]
    private LeadFeedbackVisibility $leadFeedbackVisibility;

    #[ORM\Column(name: 'private_note', type: 'text', nullable: true)]
    /** @phpstan-ignore property.unusedType (Schema-ready column populated in F3) */
    private ?string $privateNote;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        InterviewQuestionEntryId $id,
        Interview $interview,
        FrozenQuestionData $frozenQuestion,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->interview = $interview;
        $this->sourceQuestionId = $frozenQuestion->sourceQuestionId;
        $this->sourceThemeId = $frozenQuestion->sourceThemeId;
        $this->themeName = $frozenQuestion->themeName;
        $this->themeDisplayOrder = $frozenQuestion->themeDisplayOrder;
        $this->questionLabel = $frozenQuestion->questionLabel;
        $this->roleTarget = $frozenQuestion->roleTarget;
        $this->required = $frozenQuestion->required;
        $this->displayOrder = $frozenQuestion->displayOrder;
        $this->collaboratorAnswer = null;
        $this->leadFeedbackDraft = null;
        $this->leadFeedbackShared = null;
        $this->leadFeedbackVisibility = LeadFeedbackVisibility::NONE;
        $this->privateNote = null;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public static function freeze(
        InterviewQuestionEntryId $id,
        Interview $interview,
        FrozenQuestionData $frozenQuestion,
        \DateTimeImmutable $now,
    ): self {
        return new self($id, $interview, $frozenQuestion, $now);
    }

    /** @api */
    public function id(): InterviewQuestionEntryId
    {
        return $this->id;
    }

    /** @api */
    public function interview(): Interview
    {
        return $this->interview;
    }

    /** @api */
    public function sourceQuestionId(): string
    {
        return $this->sourceQuestionId;
    }

    /** @api */
    public function sourceThemeId(): string
    {
        return $this->sourceThemeId;
    }

    /** @api */
    public function themeName(): string
    {
        return $this->themeName;
    }

    /** @api */
    public function themeDisplayOrder(): int
    {
        return $this->themeDisplayOrder;
    }

    /** @api */
    public function questionLabel(): string
    {
        return $this->questionLabel;
    }

    /** @api */
    public function roleTarget(): string
    {
        return $this->roleTarget;
    }

    /** @api */
    public function isRequired(): bool
    {
        return $this->required;
    }

    /** @api */
    public function displayOrder(): int
    {
        return $this->displayOrder;
    }

    /** @api */
    public function collaboratorAnswer(): ?string
    {
        return $this->collaboratorAnswer;
    }

    /** @api */
    public function leadFeedbackDraft(): ?string
    {
        return $this->leadFeedbackDraft;
    }

    /** @api */
    public function leadFeedbackShared(): ?string
    {
        return $this->leadFeedbackShared;
    }

    /** @api */
    public function leadFeedbackVisibility(): LeadFeedbackVisibility
    {
        return $this->leadFeedbackVisibility;
    }

    /** @api */
    public function privateNote(): ?string
    {
        return $this->privateNote;
    }

    /** @api */
    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @api */
    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
