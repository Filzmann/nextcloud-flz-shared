<?php

declare(strict_types=1);

namespace Filzmann\Shared\Service;

use InvalidArgumentException;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUserManager;
use RuntimeException;

/**
 * Zweck: Erzeugt ausschließlich eindeutig registrierte lokale Demokonten und deren Gruppenmitgliedschaften.
 * Zusammenspiel: App-spezifische Demo-Packs -> DemoAccountProvisioningService -> native Nextcloud-Benutzer- und Gruppenverwaltung.
 * Vertrag: Fremde oder LDAP-verwaltete Konten werden niemals wiederverwendet; alle Konten und bestehenden Gruppen werden vor der ersten Mutation geprüft.
 * Suite-weite Demokonten werden packübergreifend wiederverwendet: Die Registrierung liegt in der gemeinsamen
 * Suite-Registry (AppConfig von SUITE_REGISTRY_APP_ID). Frühere pro-Pack-Registries (AppConfig des jeweiligen
 * ownerAppId) bleiben lesend kompatibel und werden beim Schreiben in die gemeinsame Registry überführt.
 * Die Registry ist rückwärtskompatibel um createdGroups je ownerAppId erweitert (reservierter Schlüssel
 * CREATED_GROUPS_KEY): cleanup() entfernt nur Demokonten und Demo-Gruppen, die genau diesem Owner zugeordnet
 * sind — Demo-Gruppen auch dann, wenn nach dem Entfernen der eigenen Demokonten nur noch registrierte
 * (synthetische) Demokonten anderer Packs Mitglied sind; Fremdkonten und nicht registrierte Gruppen werden
 * niemals angefasst.
 */
final class DemoAccountProvisioningService {
    /** Feste App-ID der gemeinsamen Suite-Demokonto-Registry. */
    public const SUITE_REGISTRY_APP_ID = 'flz-suite-demo';

    private const REGISTRY_KEY = 'demo_account_registry';

    /**
     * Reservierter Registry-Schlüssel für die pro Owner registrierten Demo-Gruppen
     * (Format: array<ownerAppId, list<gid>>). Kollidiert nie mit einer UID, weil
     * normalizeFixtures() diese UID ablehnt.
     */
    public const CREATED_GROUPS_KEY = '__created_groups__';

    public function __construct(
        private IUserManager $users,
        private IGroupManager $groups,
        private IAppConfig $config,
    ) {}

    /**
     * @param list<array{uid:string,displayName:string,groups:list<string>}> $fixtures
     * @return array{createdUsers:int,reusedUsers:int,createdGroups:int}
     */
    public function provision(string $ownerAppId, array $fixtures): array {
        $ownerAppId = trim($ownerAppId);
        if ($ownerAppId === '') throw new InvalidArgumentException('Die Demo-App-ID fehlt.');

        $fixtures = $this->normalizeFixtures($fixtures);
        $registry = $this->registry($ownerAppId);
        $knownUsers = [];
        $knownGroups = [];

        foreach ($fixtures as $fixture) {
            $user = $this->users->get($fixture['uid']);
            if ($user !== null) {
                $owner = $registry[$fixture['uid']]['ownerAppId'] ?? null;
                $backend = $registry[$fixture['uid']]['backendClass'] ?? null;
                if ($owner === null) {
                    throw new RuntimeException("Das Konto {$fixture['uid']} ist bereits vorhanden, aber nicht als Demokonto registriert. Es wurde nichts verändert.");
                }
                if ($backend !== $user->getBackendClassName()) {
                    throw new RuntimeException("Das registrierte Demokonto {$fixture['uid']} verwendet inzwischen ein anderes Benutzer-Backend. Es wurde nichts verändert.");
                }
                if (!$user->canChangePassword()) {
                    throw new RuntimeException("Das Passwort des registrierten Demokontos {$fixture['uid']} kann im Benutzer-Backend nicht geändert werden. Es wurde nichts verändert.");
                }
                if (!$user->canChangeDisplayName()) {
                    throw new RuntimeException("Das registrierte Demokonto {$fixture['uid']} ist im Benutzer-Backend schreibgeschützt.");
                }
            }
            $knownUsers[$fixture['uid']] = $user;

            foreach ($fixture['groups'] as $groupId) {
                if (array_key_exists($groupId, $knownGroups)) continue;
                $group = $this->groups->get($groupId);
                if ($group !== null && !$group->canAddUser()) {
                    throw new RuntimeException("Die Gruppe {$groupId} ist schreibgeschützt. Das Demo-Pack wurde vor der ersten Änderung abgebrochen.");
                }
                $knownGroups[$groupId] = $group;
            }
        }

        $registry = $this->withoutOrphans($registry);
        // Gemeinsame Registry bei jedem Lauf schreiben: migriert Legacy-Einträge
        // der pro-Pack-Registry zuverlässig in die Suite-Registry.
        $this->saveRegistry($ownerAppId, $registry);

        $createdGroups = 0;
        foreach ($knownGroups as $groupId => $group) {
            if ($group !== null) continue;
            $group = $this->groups->createGroup($groupId);
            if ($group === null || !$group->canAddUser()) {
                throw new RuntimeException("Die lokale Demogruppe {$groupId} konnte nicht schreibbar angelegt werden.");
            }
            $knownGroups[$groupId] = $group;
            $createdGroups++;
            $registeredGroups = $registry[self::CREATED_GROUPS_KEY][$ownerAppId] ?? [];
            if (!in_array($groupId, $registeredGroups, true)) {
                $registeredGroups[] = $groupId;
            }
            $registry[self::CREATED_GROUPS_KEY][$ownerAppId] = $registeredGroups;
        }

        $createdUsers = 0;
        $reusedUsers = 0;
        foreach ($fixtures as $fixture) {
            $user = $knownUsers[$fixture['uid']];
            if ($user === null) {
                $user = $this->users->createUser($fixture['uid'], $fixture['uid']);
                if ($user === null) throw new RuntimeException("Das Demokonto {$fixture['uid']} konnte nicht angelegt werden.");
                $registry[$fixture['uid']] = [
                    'ownerAppId' => $ownerAppId,
                    'backendClass' => $user->getBackendClassName(),
                ];
                $this->saveRegistry($ownerAppId, $registry);
                $createdUsers++;
            } else {
                if (!$user->setPassword($fixture['uid'])) {
                    throw new RuntimeException("Das Passwort des registrierten Demokontos {$fixture['uid']} konnte nicht aktualisiert werden.");
                }
                $reusedUsers++;
            }

            $user->setDisplayName($fixture['displayName']);
            foreach ($fixture['groups'] as $groupId) {
                $group = $knownGroups[$groupId] ?? null;
                if (!$group instanceof IGroup) throw new RuntimeException("Die Demogruppe {$groupId} ist nicht verfügbar.");
                $group->addUser($user);
            }
        }

        // Gemeinsame Registry abschließend schreiben: persistiert auch die
        // registrierten createdGroups, wenn keine neuen Konten angelegt wurden.
        $this->saveRegistry($ownerAppId, $registry);

        return compact('createdUsers', 'reusedUsers', 'createdGroups');
    }

    /**
     * Entfernt NUR die in der Suite-Registry diesem ownerAppId zugeordneten Demokonten
     * (User löschen + Registry-Eintrag entfernen). Als Demo-Gruppe des Packs registrierte
     * Gruppen (createdGroups des Owners) werden entfernt, wenn nach dem Entfernen der
     * eigenen Demokonten ALLE verbleibenden Mitglieder in der Suite-Registry registrierte
     * (synthetische) Demokonten sind — gleich welchen Owners; leere Gruppen eingeschlossen.
     * Enthält eine registrierte Demo-Gruppe mindestens ein nicht registriertes
     * (nicht-synthetisches) Mitglied, bleibt sie mitsamt ihrem Registry-Eintrag erhalten
     * (keptGroups), damit ein späteres cleanup sie erneut prüfen kann.
     * Fremdkonten und nicht registrierte Gruppen werden niemals angefasst.
     * Vor jeder Mutation läuft ein Preflight wie bei provision(): beschädigte
     * Registry, Backend-Wechsel oder schreibgeschützte Demo-Gruppen brechen ab, ohne
     * etwas verändert zu haben.
     *
     * @return array{deletedUsers:int, deletedGroups:int, keptGroups:list<string>}
     */
    public function cleanup(string $ownerAppId): array {
        $ownerAppId = trim($ownerAppId);
        if ($ownerAppId === '') throw new InvalidArgumentException('Die Demo-App-ID fehlt.');

        $registry = $this->registry($ownerAppId);

        $ownedUids = [];
        foreach ($registry as $uid => $entry) {
            if ($uid === self::CREATED_GROUPS_KEY) continue;
            if (($entry['ownerAppId'] ?? null) === $ownerAppId) $ownedUids[] = (string)$uid;
        }
        $ownedGroupIds = [];
        foreach ($registry[self::CREATED_GROUPS_KEY][$ownerAppId] ?? [] as $gid) {
            if (is_string($gid) && $gid !== '') $ownedGroupIds[$gid] = true;
        }

        // Preflight vor jeder Mutation.
        $usersToDelete = [];
        $orphanUids = [];
        foreach ($ownedUids as $uid) {
            $user = $this->users->get($uid);
            if ($user === null) {
                $orphanUids[] = $uid;
                continue;
            }
            $backend = $registry[$uid]['backendClass'] ?? null;
            if ($backend !== $user->getBackendClassName()) {
                throw new RuntimeException("Das registrierte Demokonto {$uid} verwendet inzwischen ein anderes Benutzer-Backend. Es wurde nichts verändert.");
            }
            $usersToDelete[$uid] = $user;
        }
        $groupsToInspect = [];
        foreach (array_keys($ownedGroupIds) as $gid) {
            $group = $this->groups->get($gid);
            if ($group === null) continue;
            if (!$group->canRemoveUser()) {
                throw new RuntimeException("Die Demogruppe {$gid} ist schreibgeschützt. Das Cleanup wurde vor der ersten Änderung abgebrochen.");
            }
            $groupsToInspect[$gid] = $group;
        }

        // Mutationen: zuerst die eigenen Demokonten aus den registrierten
        // Demo-Gruppen nehmen und löschen, dann die leer gewordenen Gruppen.
        $deletedUsers = 0;
        foreach ($usersToDelete as $uid => $user) {
            foreach ($groupsToInspect as $group) {
                if ($group->inGroup($user)) $group->removeUser($user);
            }
            if (!$user->delete()) {
                throw new RuntimeException("Das Demokonto {$uid} konnte nicht gelöscht werden.");
            }
            unset($registry[$uid]);
            $deletedUsers++;
        }
        foreach ($orphanUids as $uid) unset($registry[$uid]);

        $deletedGroups = 0;
        $keptGroups = [];
        $remainingGroups = [];
        foreach (array_keys($ownedGroupIds) as $gid) {
            $group = $this->groups->get($gid);
            if ($group === null) continue;
            if (!$this->hasOnlySyntheticMembers($group, $registry)) {
                $keptGroups[] = $gid;
                $remainingGroups[] = $gid;
                continue;
            }
            if (!$group->delete()) {
                throw new RuntimeException("Die Demogruppe {$gid} ohne nicht-synthetische Mitglieder konnte nicht entfernt werden.");
            }
            $deletedGroups++;
        }
        if ($remainingGroups === []) {
            unset($registry[self::CREATED_GROUPS_KEY][$ownerAppId]);
        } else {
            $registry[self::CREATED_GROUPS_KEY][$ownerAppId] = $remainingGroups;
        }
        if (($registry[self::CREATED_GROUPS_KEY] ?? []) === []) unset($registry[self::CREATED_GROUPS_KEY]);

        $this->saveRegistry($ownerAppId, $registry);
        // Frühere pro-Pack-Registry des Owners entfernen, damit ihre Einträge
        // nicht erneut in die gemeinsame Registry eingelesen werden.
        if ($ownerAppId !== self::SUITE_REGISTRY_APP_ID
            && $this->config->getValueString($ownerAppId, self::REGISTRY_KEY, '') !== '') {
            $this->config->deleteKey($ownerAppId, self::REGISTRY_KEY);
        }

        return ['deletedUsers' => $deletedUsers, 'deletedGroups' => $deletedGroups, 'keptGroups' => $keptGroups];
    }

    public function removeRegistryEntry(string $ownerAppId, string $uid): void {
        $registry = $this->registry($ownerAppId);
        if (!array_key_exists($uid, $registry)) return;
        unset($registry[$uid]);
        $this->saveRegistry($ownerAppId, $registry);
    }

    /**
     * True, wenn ALLE verbleibenden Mitglieder der Gruppe in der Suite-Registry als
     * Demokonto registriert sind (synthetisch — gleich welchen Owners). Ein einziges
     * nicht registriertes (nicht-synthetisches) Mitglied macht die Gruppe schützenswert.
     * Die reservierte UID kann nie Mitglied sein (normalizeFixtures() lehnt sie ab).
     *
     * @param array<string,mixed> $registry
     */
    private function hasOnlySyntheticMembers(IGroup $group, array $registry): bool {
        foreach ($group->getUsers() as $member) {
            if (!is_array($registry[$member->getUID()] ?? null)) {
                return false;
            }
        }
        return true;
    }

    /** @param array<string,mixed> $registry @return array<string,mixed> */
    private function withoutOrphans(array $registry): array {
        $cleaned = $registry;
        foreach (array_keys($registry) as $uid) {
            if ($uid === self::CREATED_GROUPS_KEY) continue;
            if ($this->users->get((string)$uid) === null) unset($cleaned[$uid]);
        }
        return $cleaned;
    }

    /** @return list<array{uid:string,displayName:string,groups:list<string>}> */
    private function normalizeFixtures(array $fixtures): array {
        $result = [];
        foreach ($fixtures as $fixture) {
            if (!is_array($fixture)) throw new InvalidArgumentException('Ein Demokonto ist ungültig.');
            $uid = trim((string)($fixture['uid'] ?? ''));
            $displayName = trim((string)($fixture['displayName'] ?? ''));
            $groups = array_values(array_unique(array_filter(array_map(
                static fn(mixed $group): string => trim((string)$group),
                is_array($fixture['groups'] ?? null) ? $fixture['groups'] : [],
            ))));
            if ($uid === '' || $displayName === '') throw new InvalidArgumentException('UID und Anzeigename eines Demokontos sind erforderlich.');
            if ($uid === self::CREATED_GROUPS_KEY) throw new InvalidArgumentException('Die UID ' . self::CREATED_GROUPS_KEY . ' ist reserviert.');
            $result[] = ['uid' => $uid, 'displayName' => $displayName, 'groups' => $groups];
        }
        return $result;
    }

    /**
     * Gemeinsame Suite-Registry, gemergt mit der früheren pro-Pack-Registry
     * des aufrufenden Owners (lesend kompatibel, Schreiben nur gemeinsam).
     * createdGroups-Einträge beider Quellen werden je Owner zusammengeführt.
     *
     * @return array<string,mixed>
     */
    private function registry(string $ownerAppId): array {
        $merged = $this->readRegistry(self::SUITE_REGISTRY_APP_ID);
        if ($ownerAppId !== self::SUITE_REGISTRY_APP_ID) {
            foreach ($this->readRegistry($ownerAppId) as $uid => $entry) {
                if ($uid === self::CREATED_GROUPS_KEY) {
                    foreach ((array)$entry as $owner => $gids) {
                        foreach ((array)$gids as $gid) {
                            if (is_string($gid) && !in_array($gid, $merged[self::CREATED_GROUPS_KEY][$owner] ?? [], true)) {
                                $merged[self::CREATED_GROUPS_KEY][$owner][] = $gid;
                            }
                        }
                    }
                    continue;
                }
                $merged[$uid] ??= $entry;
            }
        }
        return $merged;
    }

    /** @return array<string,mixed> */
    private function readRegistry(string $appId): array {
        $raw = $this->config->getValueString($appId, self::REGISTRY_KEY, '');
        if ($raw === '') return [];
        try {
            $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new RuntimeException('Die Registrierung der Demokonten ist beschädigt. Es wurde nichts verändert.');
        }
        if (!is_array($decoded)) {
            throw new RuntimeException('Die Registrierung der Demokonten ist beschädigt. Es wurde nichts verändert.');
        }
        foreach ($decoded as $uid => $entry) {
            if ($uid === self::CREATED_GROUPS_KEY) {
                if (!is_array($entry)) {
                    throw new RuntimeException('Die Registrierung der Demokonten ist beschädigt. Es wurde nichts verändert.');
                }
                foreach ($entry as $owner => $gids) {
                    if (!is_string($owner) || !is_array($gids)) {
                        throw new RuntimeException('Die Registrierung der Demokonten ist beschädigt. Es wurde nichts verändert.');
                    }
                    foreach ($gids as $gid) {
                        if (!is_string($gid)) {
                            throw new RuntimeException('Die Registrierung der Demokonten ist beschädigt. Es wurde nichts verändert.');
                        }
                    }
                }
                continue;
            }
            if (!is_array($entry)
                || !is_string($entry['ownerAppId'] ?? null)
                || !is_string($entry['backendClass'] ?? null)) {
                throw new RuntimeException('Die Registrierung der Demokonten ist beschädigt. Es wurde nichts verändert.');
            }
        }
        return $decoded;
    }

    /** @param array<string,mixed> $registry */
    private function saveRegistry(string $ownerAppId, array $registry): void {
        unset($ownerAppId);
        $this->config->setValueString(
            self::SUITE_REGISTRY_APP_ID,
            self::REGISTRY_KEY,
            json_encode($registry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
    }

}
