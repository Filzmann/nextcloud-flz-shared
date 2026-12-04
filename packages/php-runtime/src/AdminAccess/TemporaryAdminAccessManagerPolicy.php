<?php

declare(strict_types=1);

namespace Filzmann\Shared\AdminAccess;

/** App-lokale Entscheidung, wer Freigaben verwalten darf (z. B. native Gruppe oder Fachrolle). */
interface TemporaryAdminAccessManagerPolicy
{
    public function canManageGrants(string $uid): bool;
}
