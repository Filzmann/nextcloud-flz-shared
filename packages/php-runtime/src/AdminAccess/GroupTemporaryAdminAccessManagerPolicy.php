<?php

declare(strict_types=1);

namespace Filzmann\Shared\AdminAccess;

use OCP\IGroupManager;

/**
 * Standard-Policy: Freigaben verwalten dürfen Mitglieder einer nativen
 * Nextcloud-Gruppe (bei den FLZ-Apps die Gruppe „Datenschutzbeauftragte“).
 */
final class GroupTemporaryAdminAccessManagerPolicy implements TemporaryAdminAccessManagerPolicy
{
    public function __construct(
        private IGroupManager $groups,
        private string $groupName,
    ) {}

    public function canManageGrants(string $uid): bool
    {
        return $uid !== '' && $this->groups->isInGroup($uid, $this->groupName);
    }
}
