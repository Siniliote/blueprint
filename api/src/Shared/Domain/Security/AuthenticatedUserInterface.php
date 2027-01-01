<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

/**
 * Domain contract implemented by the Infrastructure security user.
 *
 * Allows UserInterface controllers to type-hint #[CurrentUser] without depending on Infrastructure.
 */
interface AuthenticatedUserInterface
{
    /** @api */
    public function toAuthenticatedSubject(): AuthenticatedSubject;
}
