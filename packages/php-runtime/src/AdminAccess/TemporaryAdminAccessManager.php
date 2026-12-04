<?php

declare(strict_types=1);

namespace Filzmann\Shared\AdminAccess;

/** Verwaltungsvertrag für app-lokale, zeitlich begrenzte Admin-Freigaben (ADR 0004). */
interface TemporaryAdminAccessManager
{
    public function activate(string $targetUid, int $durationMinutes): array;

    public function revoke(string $targetUid): bool;

    public function state(): array;

    public function canManageGrants(): bool;

    public function currentAdminNeedsGrant(): bool;
}
