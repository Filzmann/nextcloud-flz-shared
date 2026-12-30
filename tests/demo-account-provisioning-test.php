<?php

declare(strict_types=1);

// Unit-Tests für Filzmann\Shared\Service\DemoAccountProvisioningService.
// Invariante (Suite-Demo-Packs, vereinheitlicht 2026-12-04): Registrierte
// Demokonten werden packübergreifend wiederverwendet — ein zweites Demo-Pack
// darf vorhandene, bereits registrierte Demo-Konten nutzen. Ein bereits
// vorhandenes, aber nicht registriertes Konto (fremd/LDAP) wird niemals
// übernommen, ebenso wenig bei Backend-Wechsel; dann wird nichts verändert.
// Die gemeinsame Registrierung liegt unter der festen Suite-App-ID
// 'flz-suite-demo'; frühere pro-Pack-Registries (AppConfig des jeweiligen
// ownerAppId) bleiben kompatibel und werden beim Lesen mitgeführt.

namespace OCP {
    interface IUser {
        public function getUID(): string;
        public function getBackendClassName(): ?string;
        public function canChangePassword(): bool;
        public function canChangeDisplayName(): bool;
        public function setPassword(string $password): bool;
        public function setDisplayName(string $displayName): bool;
    }
    interface IUserManager {
        public function get(string $uid): ?IUser;
        public function createUser(string $uid, string $password): ?IUser;
    }
    interface IGroup {
        public function canAddUser(): bool;
        public function addUser(IUser $user): bool;
    }
    interface IGroupManager {
        public function get(string $gid): ?IGroup;
        public function createGroup(string $gid): ?IGroup;
    }
    interface IAppConfig {
        public function getValueString(string $appId, string $key, string $default = ''): string;
        public function setValueString(string $appId, string $key, string $value): void;
    }
}

namespace {
    require_once dirname(__DIR__) . '/packages/php-runtime/src/Service/DemoAccountProvisioningService.php';

    use Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserManager;

    function dapAssertSame(mixed $expected, mixed $actual, string $label): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException('DemoAccountProvisioning-Test fehlgeschlagen: ' . $label . ' — erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
        }
    }

    function dapAssertThrows(callable $fn, string $needle, string $label): void
    {
        try {
            $fn();
        } catch (RuntimeException $error) {
            if (!str_contains($error->getMessage(), $needle)) {
                throw new RuntimeException('DemoAccountProvisioning-Test fehlgeschlagen: ' . $label . ' — Fehlermeldung enthält nicht "' . $needle . '": ' . $error->getMessage());
            }
            return;
        }
        throw new RuntimeException('DemoAccountProvisioning-Test fehlgeschlagen: ' . $label . ' — kein RuntimeException geworfen.');
    }

    final class FakeUser implements IUser {
        public string $displayName = '';
        public string $password = '';
        public function __construct(public string $uid, public string $backend = 'Database', public bool $writable = true) {}
        public function getUID(): string { return $this->uid; }
        public function getBackendClassName(): ?string { return $this->backend; }
        public function canChangePassword(): bool { return $this->writable; }
        public function canChangeDisplayName(): bool { return $this->writable; }
        public function setPassword(string $password): bool { $this->password = $password; return $this->writable; }
        public function setDisplayName(string $displayName): bool { $this->displayName = $displayName; return $this->writable; }
    }

    final class FakeUserManager implements IUserManager {
        /** @var array<string, FakeUser> */
        public array $users = [];
        public function get(string $uid): ?IUser { return $this->users[$uid] ?? null; }
        public function createUser(string $uid, string $password): ?IUser {
            $user = new FakeUser($uid);
            $user->password = $password;
            $this->users[$uid] = $user;
            return $user;
        }
    }

    final class FakeGroup implements IGroup {
        /** @var list<string> */
        public array $members = [];
        public function __construct(public string $gid) {}
        public function canAddUser(): bool { return true; }
        public function addUser(IUser $user): bool {
            if (!in_array($user->getUID(), $this->members, true)) $this->members[] = $user->getUID();
            return true;
        }
    }

    final class FakeGroupManager implements IGroupManager {
        /** @var array<string, FakeGroup> */
        public array $groups = [];
        public function get(string $gid): ?IGroup { return $this->groups[$gid] ?? null; }
        public function createGroup(string $gid): ?IGroup {
            $group = new FakeGroup($gid);
            $this->groups[$gid] = $group;
            return $group;
        }
    }

    final class FakeAppConfig implements IAppConfig {
        /** @var array<string, array<string, string>> */
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = ''): string {
            return $this->values[$appId][$key] ?? $default;
        }
        public function setValueString(string $appId, string $key, string $value): void {
            $this->values[$appId][$key] = $value;
        }
    }

    $fixtures = [
        ['uid' => 'flz-demo-a', 'displayName' => 'Demo A', 'groups' => ['demo-Team']],
        ['uid' => 'flz-demo-b', 'displayName' => 'Demo B', 'groups' => ['demo-Team']],
    ];

    // 1: Erstes Pack legt Konten an und registriert sie in der gemeinsamen Suite-Registry.
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $config = new FakeAppConfig();
    $service = new DemoAccountProvisioningService($users, $groups, $config);
    $result = $service->provision('flzurlaub-demo', $fixtures);
    dapAssertSame(['createdUsers' => 2, 'reusedUsers' => 0, 'createdGroups' => 0, 'proposedGroups' => ['demo-Team']], $result, 'erstes Pack legt 2 Konten an und schlägt die Gruppe nur vor');
    dapAssertSame('flz-demo-a', $users->users['flz-demo-a']->password, 'Passwort ist die UID');
    $registry = json_decode($config->getValueString('flz-suite-demo', 'demo_account_registry'), true);
    dapAssertSame('flzurlaub-demo', $registry['flz-demo-a']['ownerAppId'] ?? null, 'Registrierung liegt unter flz-suite-demo');
    dapAssertSame('Database', $registry['flz-demo-b']['backendClass'] ?? null, 'Backend wird registriert');

    // 2: Zweites Pack (anderer Owner) nutzt vorhandene registrierte Konten wieder.
    $result = $service->provision('flzcalendar-demo', $fixtures);
    dapAssertSame(['createdUsers' => 0, 'reusedUsers' => 2, 'createdGroups' => 0, 'proposedGroups' => ['demo-Team']], $result, 'zweites Pack wiederverwendet registrierte Konten und legt keine Gruppe an');
    dapAssertSame('Demo A', $users->users['flz-demo-a']->displayName, 'Anzeigename wird aktualisiert');
    dapAssertSame(false, isset($groups->groups['demo-Team']), 'nicht bestätigte Demogruppe wird nicht angelegt');
    $groups->groups['demo-Team'] = new FakeGroup('demo-Team');
    $service->provision('flzcalendar-demo', $fixtures);
    dapAssertSame(['flz-demo-a', 'flz-demo-b'], $groups->groups['demo-Team']->members, 'bei vorhandener Gruppe wird die Mitgliedschaft gesetzt');

    // 3: Bereits vorhandenes, aber nicht registriertes Konto wird niemals übernommen.
    $users->users['real-user'] = new FakeUser('real-user');
    dapAssertThrows(
        static fn() => $service->provision('flzcalendar-demo', [['uid' => 'real-user', 'displayName' => 'Real', 'groups' => []]]),
        'nicht als Demokonto registriert',
        'fremdes vorhandenes Konto wird abgelehnt',
    );
    dapAssertSame('', $users->users['real-user']->password, 'fremdes Konto bleibt unverändert');

    // 4: Registriertes Konto mit anderem Backend wird abgelehnt.
    $users->users['flz-demo-a']->backend = 'LDAP';
    dapAssertThrows(
        static fn() => $service->provision('flzplaner-demo', $fixtures),
        'anderes Benutzer-Backend',
        'Backend-Wechsel wird abgelehnt',
    );
    $users->users['flz-demo-a']->backend = 'Database';

    // 5: Frühere pro-Pack-Registry (AppConfig des ownerAppId) bleibt kompatibel.
    $legacy = new FakeAppConfig();
    $legacy->setValueString('flzrooms-demo', 'demo_account_registry', json_encode([
        'flz-demo-room' => ['ownerAppId' => 'flzrooms-demo', 'backendClass' => 'Database'],
    ]));
    $users2 = new FakeUserManager();
    $users2->users['flz-demo-room'] = new FakeUser('flz-demo-room');
    $service2 = new DemoAccountProvisioningService($users2, new FakeGroupManager(), $legacy);
    $result = $service2->provision('flzrooms-demo', [['uid' => 'flz-demo-room', 'displayName' => 'Romy', 'groups' => []]]);
    dapAssertSame(['createdUsers' => 0, 'reusedUsers' => 1, 'createdGroups' => 0, 'proposedGroups' => []], $result, 'legacy pro-Pack-Registry wird wiederverwendet');
    dapAssertSame(
        'flzrooms-demo',
        json_decode($legacy->getValueString('flz-suite-demo', 'demo_account_registry'), true)['flz-demo-room']['ownerAppId'] ?? null,
        'Legacy-Eintrag wird in die gemeinsame Registry migriert',
    );

    // 6: removeRegistryEntry entfernt aus der gemeinsamen Registry.
    $service->removeRegistryEntry('flzurlaub-demo', 'flz-demo-b');
    $registry = json_decode($config->getValueString('flz-suite-demo', 'demo_account_registry'), true);
    dapAssertSame(false, isset($registry['flz-demo-b']), 'removeRegistryEntry entfernt den Eintrag');

    echo "flz_shared DemoAccountProvisioningService tests passed\n";
}
