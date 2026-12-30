<?php

declare(strict_types=1);

namespace Filzmann\Shared\AdminAccess;

/**
 * Optionale Erweiterung der Manager-Policy: Wer die Historie der Admin-Vollzugriffe
 * lesen darf, ohne Freigaben verwalten zu dürfen. Implementierungen, die dieses
 * Interface nicht erfüllen, fallen auf canManageGrants() zurück.
 */
interface TemporaryAdminAccessHistoryViewerPolicy
{
    public function canViewGrantHistory(string $uid): bool;
}
