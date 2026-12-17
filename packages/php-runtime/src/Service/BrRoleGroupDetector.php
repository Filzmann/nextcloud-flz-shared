<?php

declare(strict_types=1);

namespace Filzmann\Shared\Service;

use OCP\IGroupManager;

/**
 * Erkennung vorhandener BR-Rollen-Gruppen (Mitglied, Vorsitz, Stellvertretung).
 *
 * Vertrag: Beim Installieren bzw. Erststart einer App sollen vorhandene,
 * passende Nextcloud-Gruppen wiederverwendet werden, statt Duplikate
 * anzulegen. Priorität pro Rolle:
 * 1. explizit übergebene Gruppen-ID (z. B. Identitätsgruppe des
 *    flz_organization-Vertrags), sofern sie existiert;
 * 2. Namensabgleich vorhandener Gruppen (natürlich sortiert, erster Treffer).
 */
class BrRoleGroupDetector {
    public const ROLE_MEMBER = 'member';
    public const ROLE_CHAIR = 'chair';
    public const ROLE_DEPUTY = 'deputy';
    public const ROLES = [self::ROLE_MEMBER, self::ROLE_CHAIR, self::ROLE_DEPUTY];

    /** Rolle -> Regex für den Namensabgleich vorhandener Gruppen */
    public const ROLE_NAME_PATTERNS = [
        self::ROLE_MEMBER => '/^(BR[-_ ]?Mitglieder|Betriebsrat|works.?council[-_ ]?members?)$/iu',
        self::ROLE_CHAIR => '/Vorsitzende?$/iu',
        self::ROLE_DEPUTY => '/Stellvertreter$/iu',
    ];

    public function __construct(private IGroupManager $groupManager) {}

    /** @return list<string> vorhandene Gruppen-IDs, natürlich sortiert */
    public function existingGroupIds(): array {
        $ids = array_map(
            static fn($group): string => $group->getGID(),
            $this->groupManager->search(''),
        );
        sort($ids, SORT_NATURAL | SORT_FLAG_CASE);

        return $ids;
    }

    /**
     * @param array<string,string> $preferredByRole Rolle => bevorzugte Gruppen-ID (z. B. Organisationsvertrag)
     * @return array<string,string> Rolle => erkannte vorhandene Gruppen-ID; Rollen ohne Treffer fehlen
     */
    public function detect(array $preferredByRole = []): array {
        $existing = $this->existingGroupIds();
        $result = [];
        foreach (self::ROLES as $role) {
            $preferred = trim($preferredByRole[$role] ?? '');
            if ($preferred !== '' && in_array($preferred, $existing, true)) {
                $result[$role] = $preferred;
                continue;
            }
            $pattern = self::ROLE_NAME_PATTERNS[$role];
            foreach ($existing as $gid) {
                if (preg_match($pattern, $gid) === 1) {
                    $result[$role] = $gid;
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * Kandidatenliste pro Rolle für Admin-Vorschläge (Erststart-Auswahl).
     *
     * @param array<string,string> $preferredByRole
     * @return array<string, list<array{group_id:string, detected_via:string}>>
     */
    public function candidates(array $preferredByRole = []): array {
        $existing = $this->existingGroupIds();
        $result = [];
        foreach (self::ROLES as $role) {
            $roleCandidates = [];
            $seen = [];
            $preferred = trim($preferredByRole[$role] ?? '');
            if ($preferred !== '' && in_array($preferred, $existing, true)) {
                $roleCandidates[] = ['group_id' => $preferred, 'detected_via' => 'organization'];
                $seen[$preferred] = true;
            }
            $pattern = self::ROLE_NAME_PATTERNS[$role];
            foreach ($existing as $gid) {
                if (isset($seen[$gid])) {
                    continue;
                }
                if (preg_match($pattern, $gid) === 1) {
                    $roleCandidates[] = ['group_id' => $gid, 'detected_via' => 'name-match'];
                    $seen[$gid] = true;
                }
            }
            $result[$role] = $roleCandidates;
        }

        return $result;
    }

    /**
     * Liefert pro Rolle die erkannte vorhandene Gruppe oder den Default.
     *
     * @param array<string,string> $preferredByRole
     * @param array<string,string> $defaultsByRole
     * @return array<string,string>
     */
    public function resolveOrDefault(array $preferredByRole = [], array $defaultsByRole = []): array {
        $detected = $this->detect($preferredByRole);
        $result = [];
        foreach (self::ROLES as $role) {
            $result[$role] = $detected[$role] ?? ($defaultsByRole[$role] ?? '');
        }

        return $result;
    }
}
