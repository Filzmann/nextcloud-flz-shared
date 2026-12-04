<?php

declare(strict_types=1);

namespace Filzmann\Shared\AdminAccess;

/** Read-only Grenze für einen aktuell gültigen Admin-Vollzugriff. */
interface TemporaryAdminAccessChecker
{
    public function hasActiveGrant(string $uid): bool;
}
