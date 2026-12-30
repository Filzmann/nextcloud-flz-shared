<?php

declare(strict_types=1);

namespace Filzmann\Shared\AdminAccess;

use OCP\IGroupManager;

/**
 * Standard-Policy: Freigaben verwalten dürfen Mitglieder einer nativen
 * Nextcloud-Gruppe (bei den FLZ-Apps die Gruppe „Datenschutzbeauftragte“).
 * Die Freigabe-Historie darf dieselbe Gruppe einsehen; eine feiner
 * getrennte Lese-Ebene ist auf Gruppenebene nicht konfigurierbar.
 */
final class GroupTemporaryAdminAccessManagerPolicy implements TemporaryAdminAccessManagerPolicy, TemporaryAdminAccessHistoryViewerPolicy
{
    public function __construct(
        private IGroupManager $groups,
        private string $groupName,
    ) {}

    public function canManageGrants(string $uid): bool
    {
        return $uid !== '' && $this->groups->isInGroup($uid, $this->groupName);
    }

    public function canViewGrantHistory(string $uid): bool
    {
        return $this->canManageGrants($uid);
    }
}
