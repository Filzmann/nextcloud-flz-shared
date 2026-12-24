<?php

declare(strict_types=1);

// Contract-Tests (Provider-Seite) für den gemeinsamen Demo-Content-Vertrag V1
// (Zukunftsplan-Eintrag DC-01, systemweit beauftragt 2026-12-19):
//  - Filzmann\Shared\Event\DemoContentStateChangedEvent (bool $active + Getter, extends OCP Event)
//  - Filzmann\Shared\DemoContent\DemoContentPackInterface (packId/install/cleanup/isActive/setActive)
//  - DemoAccountProvisioningService::cleanup(string $ownerAppId): array
// Invarianten: cleanup entfernt NUR Demokonten, die in der Suite-Registry
// (AppConfig 'flz-suite-demo', Key 'demo_account_registry') genau diesem ownerAppId
// zugeordnet sind, plus als Demo-Gruppe des Packs registrierte Gruppen, sofern nach
// dem Entfernen der eigenen Demokonten keine nicht-synthetischen Mitglieder mehr
// verbleiben — d.h. alle restlichen Mitglieder in der Suite-Registry registrierte
// (synthetische) Demokonten sind (gleich welchen Owners). Enthält eine registrierte
// Demo-Gruppe mindestens ein nicht registriertes Mitglied, bleibt sie erhalten
// (keptGroups). Fremdkonten und nicht registrierte Gruppen werden niemals angefasst.
// Vor jeder Mutation läuft ein Preflight wie bei provision().

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
    }
}

namespace OCP {
    interface IUser {
        public function getUID(): string;
        public function getBackendClassName(): ?string;
        public function canChangePassword(): bool;
        public function canChangeDisplayName(): bool;
        public function setPassword(string $password): bool;
        public function setDisplayName(string $displayName): bool;
        public function delete(): bool;
    }
    interface IUserManager {
        public function get(string $uid): ?IUser;
        public function createUser(string $uid, string $password): ?IUser;
    }
    interface IGroup {
        public function canAddUser(): bool;
        public function canRemoveUser(): bool;
        public function addUser(IUser $user): void;
        public function removeUser(IUser $user): void;
        public function inGroup(IUser $user): bool;
        /** @return list<IUser> */
        public function getUsers(): array;
        public function delete(): bool;
    }
    interface IGroupManager {
        public function get(string $gid): ?IGroup;
        public function createGroup(string $gid): ?IGroup;
    }
    interface IAppConfig {
        public function getValueString(string $appId, string $key, string $default = ''): string;
        public function setValueString(string $appId, string $key, string $value): void;
        public function deleteKey(string $appId, string $key): void;
    }
}

namespace {
    require_once dirname(__DIR__) . '/packages/php-runtime/src/Event/DemoContentStateChangedEvent.php';
    require_once dirname(__DIR__) . '/packages/php-runtime/src/DemoContent/DemoContentPackInterface.php';
    require_once dirname(__DIR__) . '/packages/php-runtime/src/Service/DemoAccountProvisioningService.php';

    use Filzmann\Shared\DemoContent\DemoContentPackInterface;
    use Filzmann\Shared\Event\DemoContentStateChangedEvent;
    use Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserManager;

    function dcAssert(bool $condition, string $label): void
    {
        if (!$condition) {
            throw new RuntimeException('Demo-Content-Contract-Test fehlgeschlagen: ' . $label);
        }
    }

    function dcAssertSame(mixed $expected, mixed $actual, string $label): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException('Demo-Content-Contract-Test fehlgeschlagen: ' . $label . ' — erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
        }
    }

    function dcAssertThrows(callable $fn, string $needle, string $label): void
    {
        try {
            $fn();
        } catch (\Exception $error) {
            if (!str_contains($error->getMessage(), $needle)) {
                throw new RuntimeException('Demo-Content-Contract-Test fehlgeschlagen: ' . $label . ' — Fehlermeldung enthält nicht "' . $needle . '": ' . $error->getMessage());
            }
            return;
        }
        throw new RuntimeException('Demo-Content-Contract-Test fehlgeschlagen: ' . $label . ' — keine Exception geworfen.');
    }

    final class FakeUser implements IUser {
        public string $displayName = '';
        public string $password = '';
        public bool $deleted = false;
        public ?FakeGroupManager $groupManager = null;
        public function __construct(public string $uid, public string $backend = 'Database', public bool $writable = true) {}
        public function getUID(): string { return $this->uid; }
        public function getBackendClassName(): ?string { return $this->backend; }
        public function canChangePassword(): bool { return $this->writable; }
        public function canChangeDisplayName(): bool { return $this->writable; }
        public function setPassword(string $password): bool { $this->password = $password; return $this->writable; }
        public function setDisplayName(string $displayName): bool { $this->displayName = $displayName; return $this->writable; }
        public function delete(): bool {
            if (!$this->writable || $this->deleted) return false;
            $this->deleted = true;
            $this->groupManager?->removeUserEverywhere($this->uid);
            return true;
        }
    }

    final class FakeUserManager implements IUserManager {
        /** @var array<string, FakeUser> */
        public array $users = [];
        public ?FakeGroupManager $groups = null;
        public function get(string $uid): ?IUser {
            $user = $this->users[$uid] ?? null;
            return ($user === null || $user->deleted) ? null : $user;
        }
        public function createUser(string $uid, string $password): ?IUser {
            $user = new FakeUser($uid);
            $user->password = $password;
            $user->groupManager = $this->groups;
            $this->users[$uid] = $user;
            return $user;
        }
        public function addExisting(FakeUser $user): void {
            $user->groupManager = $this->groups;
            $this->users[$user->uid] = $user;
        }
    }

    final class FakeGroup implements IGroup {
        /** @var array<string, IUser> */
        public array $members = [];
        public bool $deleted = false;
        public function __construct(public string $gid, public bool $removable = true, public bool $deletable = true) {}
        public function canAddUser(): bool { return true; }
        public function canRemoveUser(): bool { return $this->removable; }
        public function addUser(IUser $user): void { $this->members[$user->getUID()] = $user; }
        public function removeUser(IUser $user): void { unset($this->members[$user->getUID()]); }
        public function inGroup(IUser $user): bool { return isset($this->members[$user->getUID()]); }
        public function getUsers(): array { return array_values($this->members); }
        public function delete(): bool {
            if (!$this->deletable || $this->deleted) return false;
            $this->deleted = true;
            return true;
        }
    }

    final class FakeGroupManager implements IGroupManager {
        /** @var array<string, FakeGroup> */
        public array $groups = [];
        public function get(string $gid): ?IGroup {
            $group = $this->groups[$gid] ?? null;
            return ($group === null || $group->deleted) ? null : $group;
        }
        public function createGroup(string $gid): ?IGroup {
            $group = new FakeGroup($gid);
            $this->groups[$gid] = $group;
            return $group;
        }
        public function removeUserEverywhere(string $uid): void {
            foreach ($this->groups as $group) unset($group->members[$uid]);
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
        public function deleteKey(string $appId, string $key): void {
            unset($this->values[$appId][$key]);
        }
    }

    /** Kleinste Beispiel-Implementierung des Pack-Vertrags. */
    final class FakePack implements DemoContentPackInterface {
        private bool $active = false;
        public function __construct(private string $id) {}
        public function packId(): string { return $this->id; }
        public function install(): array { return ['pack' => $this->id, 'installed' => true]; }
        public function cleanup(): array { return ['pack' => $this->id, 'cleaned' => true]; }
        public function isActive(): bool { return $this->active; }
        public function setActive(bool $active): void { $this->active = $active; }
    }

    function dcRegistry(IAppConfig $config): array
    {
        $raw = $config->getValueString(DemoAccountProvisioningService::SUITE_REGISTRY_APP_ID, 'demo_account_registry', '');
        return $raw === '' ? [] : json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    }

    // --- 1: Event-Vertrag -----------------------------------------------------
    $eventRef = new ReflectionClass(DemoContentStateChangedEvent::class);
    dcAssert($eventRef->isSubclassOf(\OCP\EventDispatcher\Event::class), 'DemoContentStateChangedEvent extends OCP\\EventDispatcher\\Event');
    $ctor = $eventRef->getConstructor();
    dcAssert($ctor !== null && $ctor->getNumberOfParameters() === 1, 'Event-Konstruktor hat genau einen Parameter');
    $param = $ctor->getParameters()[0];
    dcAssertSame('active', $param->getName(), 'Event-Konstruktor-Parameter heißt active');
    dcAssertSame('bool', (string)$param->getType(), 'Event-Konstruktor-Parameter ist bool');
    dcAssertSame('bool', (string)$eventRef->getMethod('isActive')->getReturnType(), 'isActive(): bool');
    dcAssert((new DemoContentStateChangedEvent(true))->isActive() === true, 'Event mit active=true meldet isActive() true');
    dcAssert((new DemoContentStateChangedEvent(false))->isActive() === false, 'Event mit active=false meldet isActive() false');

    // --- 2: Interface-Vertrag -------------------------------------------------
    $ifaceRef = new ReflectionClass(DemoContentPackInterface::class);
    dcAssert($ifaceRef->isInterface(), 'DemoContentPackInterface ist ein Interface');
    $methods = [];
    foreach ($ifaceRef->getMethods() as $method) $methods[$method->getName()] = $method;
    $names = array_keys($methods);
    sort($names);
    dcAssertSame(['cleanup', 'install', 'isActive', 'packId', 'setActive'], $names, 'Interface deklariert genau packId/install/cleanup/isActive/setActive');
    dcAssertSame('string', (string)$methods['packId']->getReturnType(), 'packId(): string');
    dcAssertSame('array', (string)$methods['install']->getReturnType(), 'install(): array');
    dcAssertSame('array', (string)$methods['cleanup']->getReturnType(), 'cleanup(): array');
    dcAssertSame('bool', (string)$methods['isActive']->getReturnType(), 'isActive(): bool');
    dcAssertSame('void', (string)$methods['setActive']->getReturnType(), 'setActive(): void');
    $setActiveParams = $methods['setActive']->getParameters();
    dcAssert(count($setActiveParams) === 1 && $setActiveParams[0]->getName() === 'active' && (string)$setActiveParams[0]->getType() === 'bool', 'setActive(bool $active)');

    $pack = new FakePack('flz-test-demo');
    dcAssertSame('flz-test-demo', $pack->packId(), 'packId() liefert die Pack-ID');
    dcAssert($pack->isActive() === false, 'Pack startet inaktiv');
    $pack->setActive(true);
    dcAssert($pack->isActive() === true, 'setActive(true) spiegelt sich in isActive()');
    $pack->setActive(false);
    dcAssert($pack->isActive() === false, 'setActive(false) spiegelt sich in isActive()');
    dcAssert(is_array($pack->install()) && is_array($pack->cleanup()), 'install()/cleanup() liefern Arrays');

    // --- 3: provision() registriert createdGroups je Owner ---------------------
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $users->groups = $groups;
    $config = new FakeAppConfig();
    $service = new DemoAccountProvisioningService($users, $groups, $config);

    $result1 = $service->provision('flz-test-demo', [
        ['uid' => 'flz-demo-a', 'displayName' => 'Demo A', 'groups' => ['demo-Team', 'demo-intern']],
        ['uid' => 'flz-demo-b', 'displayName' => 'Demo B', 'groups' => ['demo-Team']],
    ]);
    $registry = dcRegistry($config);
    dcAssertSame(0, $result1['createdGroups'], 'provision legt keine Gruppen an');
    dcAssertSame(['demo-Team', 'demo-intern'], $result1['proposedGroups'], 'provision schlägt fehlende Gruppen als Neuanlage-Vorschlag vor');
    dcAssert(($registry['__created_groups__']['flz-test-demo'] ?? null) === null, 'provision registriert keine createdGroups mehr');

    // Zweiter Owner: vorhandene Gruppe wird genutzt, fehlende nur vorgeschlagen.
    $result2 = $service->provision('flz-other-demo', [
        ['uid' => 'flz-demo-c', 'displayName' => 'Demo C', 'groups' => ['demo-Team', 'other-group']],
    ]);
    $registry = dcRegistry($config);
    dcAssertSame(['demo-Team', 'other-group'], $result2['proposedGroups'], 'zweiter Owner schlägt alle zu diesem Zeitpunkt fehlenden Gruppen vor');
    dcAssertSame('flz-other-demo', $registry['flz-demo-c']['ownerAppId'] ?? null, 'zweites Pack registriert eigenes Konto');

    // Reservierte UID wird abgelehnt.
    dcAssertThrows(
        static fn() => $service->provision('flz-test-demo', [['uid' => '__created_groups__', 'displayName' => 'X', 'groups' => []]]),
        'reserviert',
        'provision lehnt reservierte UID ab',
    );

    // Fremde, nicht registrierte Objekte. Demo-Gruppen existieren nur, wenn sie
    // explizit bestätigt wurden (hier manuell als vorhandene Gruppen simuliert).
    $users->addExisting(new FakeUser('real-user'));
    $groups->createGroup('demo-Team');
    $groups->createGroup('demo-intern');
    $groups->createGroup('other-group');
    $groups->get('demo-Team')->addUser($users->users['flz-demo-a']);
    $groups->get('demo-Team')->addUser($users->users['flz-demo-b']);
    $groups->get('demo-Team')->addUser($users->users['flz-demo-c']);
    $groups->get('demo-intern')->addUser($users->users['flz-demo-a']);
    $groups->get('other-group')->addUser($users->users['flz-demo-c']);
    $groups->createGroup('foreign-Group');
    $groups->get('foreign-Group')->addUser($users->users['real-user']);
    $groups->createGroup('empty-foreign');
    $groups->get('demo-Team')->addUser($users->users['real-user']);

    // --- 4: cleanup() Happy Path ----------------------------------------------
    $result = $service->cleanup('flz-test-demo');
    dcAssertSame(2, $result['deletedUsers'], 'cleanup löscht genau die 2 eigenen Demokonten');
    dcAssertSame(0, $result['deletedGroups'], 'cleanup entfernt keine Gruppen, die nie automatisch registriert wurden');
    dcAssertSame([], $result['keptGroups'], 'ohne registrierte createdGroups gibt es keine keptGroups');
    dcAssert($users->get('flz-demo-a') === null, 'flz-demo-a ist gelöscht');
    dcAssert($users->get('flz-demo-b') === null, 'flz-demo-b ist gelöscht');
    dcAssert($users->get('real-user') !== null, 'fremdes Konto real-user bleibt erhalten');
    dcAssert($users->get('flz-demo-c') !== null, 'Demokonto des anderen Owners (fremde UID) bleibt erhalten');
    dcAssert($groups->get('demo-intern') !== null, 'nicht registrierte Gruppe demo-intern bleibt erhalten');
    dcAssert($groups->get('demo-Team') !== null, 'Demo-Gruppe mit Fremdmitgliedern bleibt erhalten');
    dcAssertSame(['flz-demo-c', 'real-user'], array_map(static fn(IUser $u) => $u->getUID(), $groups->get('demo-Team')->getUsers()), 'demo-Team enthält nur noch Nicht-Demokonten des Owners');
    dcAssert($groups->get('foreign-Group') !== null, 'nicht registrierte Gruppe foreign-Group bleibt erhalten');
    dcAssert($groups->get('empty-foreign') !== null, 'leere nicht registrierte Gruppe empty-foreign bleibt erhalten');

    $registry = dcRegistry($config);
    dcAssert(!isset($registry['flz-demo-a']) && !isset($registry['flz-demo-b']), 'Registry-Einträge der eigenen Demokonten sind entfernt');
    dcAssert(($registry['flz-demo-c']['ownerAppId'] ?? null) === 'flz-other-demo', 'fremder Registry-Eintrag bleibt unberührt');
    dcAssert(($registry['__created_groups__']['flz-test-demo'] ?? null) === null, 'createdGroups des Owners bleiben leer');
    dcAssert(($registry['__created_groups__']['flz-other-demo'] ?? null) === null, 'createdGroups des anderen Owners bleiben leer');

    // Idempotenz: erneutes cleanup ändert nichts mehr.
    $result2 = $service->cleanup('flz-test-demo');
    dcAssertSame(0, $result2['deletedUsers'], 'erneutes cleanup löscht keine Konten');
    dcAssertSame(0, $result2['deletedGroups'], 'erneutes cleanup entfernt keine Gruppen');
    dcAssertSame([], $result2['keptGroups'], 'erneutes cleanup meldet keptGroups unverändert');

    // Anderer Owner räumt auf: demo-Team hat danach nur noch das Fremdkonto.
    $result3 = $service->cleanup('flz-other-demo');
    dcAssertSame(1, $result3['deletedUsers'], 'anderer Owner löscht genau sein Konto');
    dcAssertSame(0, $result3['deletedGroups'], 'other-group ist nicht registriert und wird nicht entfernt');
    dcAssertSame([], $result3['keptGroups'], 'demo-Team gehört nicht dem Owner flz-other-demo und wird nicht inspiziert');
    dcAssert($users->get('flz-demo-c') === null, 'flz-demo-c ist gelöscht');
    dcAssert($users->get('real-user') !== null, 'real-user bleibt auch beim zweiten Cleanup erhalten');
    dcAssert($groups->get('other-group') !== null, 'nicht registrierte Gruppe other-group bleibt erhalten');
    dcAssert($groups->get('demo-Team') !== null, 'demo-Team bleibt erhalten');

    // --- 5: Negativfall fremdes Konto (Backend-Wechsel) -----------------------
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $users->groups = $groups;
    $config = new FakeAppConfig();
    $service = new DemoAccountProvisioningService($users, $groups, $config);
    $service->provision('flz-x-demo', [['uid' => 'flz-demo-x', 'displayName' => 'X', 'groups' => ['x-group']]]);
    $users->users['flz-demo-x']->backend = 'LDAP';
    $before = $config->getValueString('flz-suite-demo', 'demo_account_registry');
    dcAssertThrows(
        static fn() => $service->cleanup('flz-x-demo'),
        'anderes Benutzer-Backend',
        'cleanup bricht bei Backend-Wechsel ab',
    );
    dcAssert($users->get('flz-demo-x') !== null, 'Konto mit geändertem Backend wird nicht gelöscht');
    dcAssert($groups->get('x-group') === null, 'nie angelegte Gruppe x-group bleibt bei abgebrochenem Cleanup abwesend');
    dcAssertSame($before, $config->getValueString('flz-suite-demo', 'demo_account_registry'), 'Registry bleibt bei abgebrochenem Cleanup unverändert');

    // --- 6: Negativfall read-only Gruppe ---------------------------------------
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $users->groups = $groups;
    $config = new FakeAppConfig();
    $service = new DemoAccountProvisioningService($users, $groups, $config);
    $users->addExisting(new FakeUser('flz-demo-ro'));
    $roGroup = new FakeGroup('ro-group', removable: false);
    $roGroup->addUser($users->users['flz-demo-ro']);
    $groups->groups['ro-group'] = $roGroup;
    $config->setValueString('flz-suite-demo', 'demo_account_registry', json_encode([
        'flz-demo-ro' => ['ownerAppId' => 'flz-ro-demo', 'backendClass' => 'Database'],
        '__created_groups__' => ['flz-ro-demo' => ['ro-group']],
    ]));
    $before = $config->getValueString('flz-suite-demo', 'demo_account_registry');
    dcAssertThrows(
        static fn() => $service->cleanup('flz-ro-demo'),
        'schreibgeschützt',
        'cleanup bricht bei read-only Demo-Gruppe ab',
    );
    dcAssert($users->get('flz-demo-ro') !== null, 'Demokonto bleibt bei read-only Gruppe erhalten');
    dcAssert($groups->get('ro-group') !== null, 'read-only Gruppe bleibt erhalten');
    dcAssertSame($before, $config->getValueString('flz-suite-demo', 'demo_account_registry'), 'Registry bleibt bei read-only Gruppe unverändert');

    // --- 7: Negativfall beschädigte Registry -------------------------------------
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $users->groups = $groups;
    $config = new FakeAppConfig();
    $service = new DemoAccountProvisioningService($users, $groups, $config);
    $users->addExisting(new FakeUser('flz-demo-a'));
    $config->setValueString('flz-suite-demo', 'demo_account_registry', '{kaputt');
    dcAssertThrows(
        static fn() => $service->cleanup('flz-x-demo'),
        'beschädigt',
        'cleanup bricht bei ungültigem JSON ab',
    );
    dcAssert($users->get('flz-demo-a') !== null, 'Konto bleibt bei beschädigter Registry erhalten');

    $config->setValueString('flz-suite-demo', 'demo_account_registry', '{"flz-demo-a":"kaputt"}');
    dcAssertThrows(
        static fn() => $service->cleanup('flz-x-demo'),
        'beschädigt',
        'cleanup bricht bei strukturell beschädigter Registry ab',
    );
    dcAssert($users->get('flz-demo-a') !== null, 'Konto bleibt bei strukturell beschädigter Registry erhalten');

    $config->setValueString('flz-suite-demo', 'demo_account_registry', '["flz-demo-a"]');
    dcAssertThrows(
        static fn() => $service->cleanup('flz-x-demo'),
        'beschädigt',
        'cleanup bricht bei JSON-Liste statt Objekt ab',
    );

    // --- 8: Negativfall fehlende App-ID -----------------------------------------
    dcAssertThrows(
        static fn() => $service->cleanup('   '),
        'fehlt',
        'cleanup ohne App-ID wird abgelehnt',
    );

    // --- 9: Legacy pro-Pack-Registry bleibt kompatibel -------------------------
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $users->groups = $groups;
    $config = new FakeAppConfig();
    $service = new DemoAccountProvisioningService($users, $groups, $config);
    $users->addExisting(new FakeUser('flz-demo-old'));
    $legacyGroup = $groups->createGroup('legacy-group');
    $legacyGroup->addUser($users->users['flz-demo-old']);
    $config->setValueString('flz-legacy-demo', 'demo_account_registry', json_encode([
        'flz-demo-old' => ['ownerAppId' => 'flz-legacy-demo', 'backendClass' => 'Database'],
        '__created_groups__' => ['flz-legacy-demo' => ['legacy-group']],
    ]));
    $result = $service->cleanup('flz-legacy-demo');
    dcAssertSame(1, $result['deletedUsers'], 'Legacy-Demokonto wird gefunden und gelöscht');
    dcAssertSame(1, $result['deletedGroups'], 'Legacy-Demogruppe wird entfernt');
    dcAssert($users->get('flz-demo-old') === null, 'Legacy-Demokonto ist gelöscht');
    dcAssert($groups->get('legacy-group') === null, 'Legacy-Gruppe ist entfernt');
    dcAssertSame('', $config->getValueString('flz-legacy-demo', 'demo_account_registry', ''), 'Legacy-Registry-Schlüssel des Owners wird nach Cleanup entfernt');
    $registry = dcRegistry($config);
    dcAssert(!isset($registry['flz-demo-old']), 'Suite-Registry enthält das Legacy-Konto nicht mehr');
    dcAssert(($registry['__created_groups__']['flz-legacy-demo'] ?? null) === null, 'Legacy-createdGroups des Owners sind entfernt');

    // --- 10: cleanup() entfernt Demo-Gruppen ohne nicht-synthetische Mitglieder (DC-01-Erweiterung) ---
    // Eine dem Owner registrierte Demo-Gruppe wird gelöscht, wenn nach dem Entfernen der
    // eigenen Demokonten ALLE verbleibenden Mitglieder in der Suite-Registry registrierte
    // (synthetische) Demokonten sind — gleich welchen Owners. Enthält sie mindestens ein
    // nicht registriertes Mitglied, bleibt sie erhalten (keptGroups). Nicht registrierte
    // Gruppen werden niemals angefasst.
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $users->groups = $groups;
    $config = new FakeAppConfig();
    $service = new DemoAccountProvisioningService($users, $groups, $config);

    // Pack A provisioniert zwei Konten; Gruppen entstehen nur durch explizite
    // Bestätigung (hier manuell als vorhandene, registrierte Gruppen simuliert).
    $service->provision('flz-pack-a', [
        ['uid' => 'flz-a1', 'displayName' => 'A1', 'groups' => ['pack-a-solo', 'pack-a-shared', 'pack-a-mixed']],
        ['uid' => 'flz-a2', 'displayName' => 'A2', 'groups' => ['pack-a-shared']],
    ]);
    // Pack B nutzt die bestehende Gruppe pack-a-shared mit seinem registrierten Konto flz-b1.
    $service->provision('flz-pack-b', [
        ['uid' => 'flz-b1', 'displayName' => 'B1', 'groups' => ['pack-a-shared']],
    ]);
    // Explizit bestätigte Gruppen (manuell angelegt und als createdGroups registriert).
    $groups->createGroup('pack-a-solo');
    $groups->createGroup('pack-a-shared');
    $groups->createGroup('pack-a-mixed');
    $groups->get('pack-a-solo')->addUser($users->users['flz-a1']);
    $groups->get('pack-a-shared')->addUser($users->users['flz-a1']);
    $groups->get('pack-a-shared')->addUser($users->users['flz-a2']);
    $groups->get('pack-a-shared')->addUser($users->users['flz-b1']);
    $groups->get('pack-a-mixed')->addUser($users->users['flz-a1']);
    // Fremd-User (nicht in der Registry) als Mitglied von pack-a-mixed.
    $users->addExisting(new FakeUser('real-user'));
    $groups->get('pack-a-mixed')->addUser($users->users['real-user']);
    // Leere, aber dem Owner registrierte Demo-Gruppe pack-a-empty.
    $groups->createGroup('pack-a-empty');
    $registry = dcRegistry($config);
    $registry['__created_groups__']['flz-pack-a'] = ['pack-a-solo', 'pack-a-shared', 'pack-a-mixed', 'pack-a-empty'];
    $config->setValueString('flz-suite-demo', 'demo_account_registry', json_encode($registry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    // Nicht registrierte Gruppe mit Demo-Namen (mit synthetischem Mitglied).
    $groups->createGroup('demo-lookalike');
    $groups->get('demo-lookalike')->addUser($users->users['flz-a1']);

    $result = $service->cleanup('flz-pack-a');
    dcAssertSame(2, $result['deletedUsers'], 'cleanup löscht die 2 eigenen Demokonten');
    dcAssertSame(3, $result['deletedGroups'], 'solo (nur eigene Demos), shared (nur Fremd-Pack-Demos) und empty (leer) werden gelöscht');
    dcAssertSame(['pack-a-mixed'], $result['keptGroups'], 'Gruppe mit Fremd-User landet in keptGroups');
    dcAssert($groups->get('pack-a-solo') === null, 'Gruppe mit nur eigenen Demo-Mitgliedern ist entfernt');
    dcAssert($groups->get('pack-a-shared') === null, 'Gruppe mit nur Mitgliedern eines anderen Demo-Packs (alle synthetisch) ist entfernt');
    dcAssert($groups->get('pack-a-empty') === null, 'leere registrierte Gruppe ist entfernt');
    dcAssert($groups->get('pack-a-mixed') !== null, 'Gruppe mit nicht registriertem Mitglied bleibt erhalten');
    dcAssertSame(['real-user'], array_map(static fn(IUser $u) => $u->getUID(), $groups->get('pack-a-mixed')->getUsers()), 'pack-a-mixed enthält nur noch den Fremd-User');
    dcAssert($groups->get('demo-lookalike') !== null, 'nicht registrierte Gruppe mit Demo-Namen wird niemals angefasst');
    dcAssert($users->get('flz-a1') === null && $users->get('flz-a2') === null, 'eigene Demokonten sind gelöscht');
    dcAssert($users->get('flz-b1') !== null, 'Demokonto des anderen Packs bleibt als Konto erhalten (nur die Gruppe wird entfernt)');
    dcAssert($users->get('real-user') !== null, 'Fremd-User bleibt erhalten');

    $registry = dcRegistry($config);
    dcAssert(!isset($registry['flz-a1']) && !isset($registry['flz-a2']), 'eigene Registry-Einträge sind entfernt');
    dcAssert(($registry['flz-b1']['ownerAppId'] ?? null) === 'flz-pack-b', 'Registry-Eintrag des anderen Packs bleibt unberührt');
    dcAssertSame(['pack-a-mixed'], $registry['__created_groups__']['flz-pack-a'] ?? null, 'nur die kept-Gruppe verbleibt in createdGroups des Owners');
    dcAssert(!isset($registry['__created_groups__']['flz-pack-b']), 'anderer Owner hat keine createdGroups');

    // Idempotenz: erneutes cleanup des Owners ändert nichts mehr.
    $result = $service->cleanup('flz-pack-a');
    dcAssertSame(0, $result['deletedUsers'], 'erneutes cleanup löscht keine Konten');
    dcAssertSame(0, $result['deletedGroups'], 'erneutes cleanup entfernt keine Gruppen');
    dcAssertSame(['pack-a-mixed'], $result['keptGroups'], 'erneutes cleanup meldet keptGroups unverändert');
    dcAssert($groups->get('pack-a-mixed') !== null, 'kept-Gruppe bleibt erhalten');
    dcAssert($groups->get('demo-lookalike') !== null, 'nicht registrierte Gruppe bleibt bei erneutem cleanup unberührt');

    echo "flz_shared demo-content contract tests passed\n";
}
