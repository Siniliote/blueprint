<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Entity;

use App\QuestionCatalog\Domain\Event\QuestionThemeVisibilityWasChanged;
use App\QuestionCatalog\Domain\Event\QuestionThemeWasCreated;
use App\QuestionCatalog\Domain\Event\QuestionThemeWasRenamed;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\ValueObject\EventId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'question_themes')]
#[ORM\Index(name: 'idx_question_themes_order', columns: ['display_order', 'id'])]
#[ORM\UniqueConstraint(name: 'uniq_question_themes_normalized_name', columns: ['normalized_name'])]
class QuestionTheme extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'question_theme_id')]
    private ThemeId $id;

    #[ORM\Column(type: 'theme_name', length: ThemeName::MAX_LENGTH)]
    private ThemeName $name;

    #[ORM\Column(name: 'normalized_name', type: 'string', length: ThemeName::NORMALIZED_MAX_LENGTH)]
    private string $normalizedName;

    #[ORM\Column(type: 'string', length: 20, enumType: ThemeStatus::class)]
    private ThemeStatus $status;

    #[ORM\Column(name: 'display_order', type: 'integer')]
    private int $displayOrder;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        ThemeId $id,
        ThemeName $name,
        DisplayOrder $displayOrder,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->normalizedName = $name->normalized();
        $this->status = ThemeStatus::VISIBLE;
        $this->displayOrder = $displayOrder->value;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public static function create(
        ThemeId $id,
        ThemeName $name,
        DisplayOrder $displayOrder,
        \DateTimeImmutable $now,
    ): self {
        $theme = new self($id, $name, $displayOrder, $now);

        $theme->raise(new QuestionThemeWasCreated(
            eventId: EventId::generate(),
            aggregateId: $theme->id,
            occurredOn: $now,
            name: $theme->name->toString(),
            displayOrder: $theme->displayOrder,
        ));

        return $theme;
    }

    public function rename(
        ThemeName $name,
        DisplayOrder $displayOrder,
        \DateTimeImmutable $now,
    ): void {
        if ($this->name->equals($name) && $this->displayOrder === $displayOrder->value) {
            return;
        }

        $this->name = $name;
        $this->normalizedName = $name->normalized();
        $this->displayOrder = $displayOrder->value;
        $this->updatedAt = $now;

        $this->raise(new QuestionThemeWasRenamed(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            name: $this->name->toString(),
            displayOrder: $this->displayOrder,
        ));
    }

    public function hide(\DateTimeImmutable $now): void
    {
        if (ThemeStatus::HIDDEN === $this->status) {
            return;
        }

        $previousStatus = $this->status;
        $this->status = ThemeStatus::HIDDEN;
        $this->updatedAt = $now;

        $this->raise(new QuestionThemeVisibilityWasChanged(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            previousStatus: $previousStatus->value,
            newStatus: $this->status->value,
        ));
    }

    public function show(\DateTimeImmutable $now): void
    {
        if (ThemeStatus::VISIBLE === $this->status) {
            return;
        }

        $previousStatus = $this->status;
        $this->status = ThemeStatus::VISIBLE;
        $this->updatedAt = $now;

        $this->raise(new QuestionThemeVisibilityWasChanged(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            previousStatus: $previousStatus->value,
            newStatus: $this->status->value,
        ));
    }

    public function id(): ThemeId
    {
        return $this->id;
    }

    /** @api */
    public function name(): ThemeName
    {
        return $this->name;
    }

    /** @api */
    public function normalizedName(): string
    {
        return $this->normalizedName;
    }

    /** @api */
    public function status(): ThemeStatus
    {
        return $this->status;
    }

    /** @api */
    public function displayOrder(): DisplayOrder
    {
        return DisplayOrder::fromInt($this->displayOrder);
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
