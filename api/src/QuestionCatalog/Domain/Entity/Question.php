<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Entity;

use App\QuestionCatalog\Domain\Event\QuestionStatusWasChanged;
use App\QuestionCatalog\Domain\Event\QuestionWasCreated;
use App\QuestionCatalog\Domain\Event\QuestionWasUpdated;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\ValueObject\EventId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'questions')]
#[ORM\Index(name: 'idx_questions_theme_id', columns: ['theme_id'])]
#[ORM\Index(name: 'idx_questions_role_status', columns: ['role_target', 'status'])]
#[ORM\Index(name: 'idx_questions_order', columns: ['display_order', 'id'])]
class Question extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'question_id')]
    private QuestionId $id;

    #[ORM\ManyToOne(targetEntity: QuestionTheme::class)]
    #[ORM\JoinColumn(name: 'theme_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private QuestionTheme $theme;

    #[ORM\Column(type: 'question_label', length: QuestionLabel::MAX_LENGTH)]
    private QuestionLabel $label;

    #[ORM\Column(name: 'role_target', type: 'string', length: 20, enumType: RoleTarget::class)]
    private RoleTarget $roleTarget;

    #[ORM\Column(type: 'boolean')]
    private bool $required;

    #[ORM\Column(name: 'display_order', type: 'integer')]
    private int $displayOrder;

    #[ORM\Column(type: 'string', length: 20, enumType: QuestionStatus::class)]
    private QuestionStatus $status;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        QuestionId $id,
        QuestionTheme $theme,
        QuestionLabel $label,
        RoleTarget $roleTarget,
        bool $required,
        DisplayOrder $displayOrder,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->theme = $theme;
        $this->label = $label;
        $this->roleTarget = $roleTarget;
        $this->required = $required;
        $this->displayOrder = $displayOrder->value;
        $this->status = QuestionStatus::ACTIVE;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public static function create(
        QuestionId $id,
        QuestionTheme $theme,
        QuestionLabel $label,
        RoleTarget $roleTarget,
        bool $required,
        DisplayOrder $displayOrder,
        \DateTimeImmutable $now,
    ): self {
        $question = new self($id, $theme, $label, $roleTarget, $required, $displayOrder, $now);

        $question->raise(new QuestionWasCreated(
            eventId: EventId::generate(),
            aggregateId: $question->id,
            occurredOn: $now,
            themeId: $question->theme->id()->toString(),
            label: $question->label->toString(),
            roleTarget: $question->roleTarget->value,
            required: $question->required,
            displayOrder: $question->displayOrder,
        ));

        return $question;
    }

    public function update(
        QuestionTheme $theme,
        QuestionLabel $label,
        RoleTarget $roleTarget,
        bool $required,
        DisplayOrder $displayOrder,
        \DateTimeImmutable $now,
    ): void {
        if (
            $this->theme->id()->equals($theme->id())
            && $this->label->equals($label)
            && $this->roleTarget === $roleTarget
            && $this->required === $required
            && $this->displayOrder === $displayOrder->value
        ) {
            return;
        }

        $this->theme = $theme;
        $this->label = $label;
        $this->roleTarget = $roleTarget;
        $this->required = $required;
        $this->displayOrder = $displayOrder->value;
        $this->updatedAt = $now;

        $this->raise(new QuestionWasUpdated(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            themeId: $this->theme->id()->toString(),
            label: $this->label->toString(),
            roleTarget: $this->roleTarget->value,
            required: $this->required,
            displayOrder: $this->displayOrder,
        ));
    }

    public function activate(\DateTimeImmutable $now): void
    {
        if (QuestionStatus::ACTIVE === $this->status) {
            return;
        }

        $previousStatus = $this->status;
        $this->status = QuestionStatus::ACTIVE;
        $this->updatedAt = $now;

        $this->raise(new QuestionStatusWasChanged(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            previousStatus: $previousStatus->value,
            newStatus: $this->status->value,
        ));
    }

    public function deactivate(\DateTimeImmutable $now): void
    {
        if (QuestionStatus::INACTIVE === $this->status) {
            return;
        }

        $previousStatus = $this->status;
        $this->status = QuestionStatus::INACTIVE;
        $this->updatedAt = $now;

        $this->raise(new QuestionStatusWasChanged(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            previousStatus: $previousStatus->value,
            newStatus: $this->status->value,
        ));
    }

    public function id(): QuestionId
    {
        return $this->id;
    }

    /** @api */
    public function theme(): QuestionTheme
    {
        return $this->theme;
    }

    public function themeId(): ThemeId
    {
        return $this->theme->id();
    }

    public function label(): QuestionLabel
    {
        return $this->label;
    }

    public function roleTarget(): RoleTarget
    {
        return $this->roleTarget;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function displayOrder(): DisplayOrder
    {
        return DisplayOrder::fromInt($this->displayOrder);
    }

    public function status(): QuestionStatus
    {
        return $this->status;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
