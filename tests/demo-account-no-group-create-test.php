<?php

declare(strict_types=1);

// Invariante: Demo-Packs legen keine Gruppen mehr automatisch an. Fehlende
// Demogruppen werden nur als Vorschlag (proposedGroups) gemeldet und erst nach
// expliziter Bestätigung im Erststart angelegt. Demo-Konten werden nur bereits
// existierenden Gruppen zugeordnet.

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

    final class DapNoCreateUser implements IUser {
        public function __construct(private string $uid) {}
        public function getUID(): string { return $this->uid; }
        public function getBackendClassName(): ?string { return 'Database'; }
        public function canChangePassword(): bool { return true; }
        public function canChangeDisplayName(): bool { return true; }
        public function setPassword(string $password): bool { return true; }
        public function setDisplayName(string $displayName): bool { return true; }
    }

    final class DapNoCreateGroup implements IGroup {
        public array $users = [];
        public function canAddUser(): bool { return true; }
        public function addUser(IUser $user): bool { $this->users[] = $user; return true; }
    }

    final class DapNoCreateGroupManager implements IGroupManager {
        /** @param array<string,IGroup> $groups */
        public function __construct(private array $groups) {}
        public function get(string $gid): ?IGroup { return $this->groups[$gid] ?? null; }
        public function createGroup(string $gid): ?IGroup {
            throw new RuntimeException('Demo-Provisioning darf keine Gruppe anlegen: ' . $gid);
        }
    }

    final class DapNoCreateUserManager implements IUserManager {
        public array $users = [];
        public function get(string $uid): ?IUser { return $this->users[$uid] ?? null; }
        public function createUser(string $uid, string $password): ?IUser {
            return $this->users[$uid] = new DapNoCreateUser($uid);
        }
    }

    final class DapNoCreateAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = ''): string {
            return $this->values[$appId . ':' . $key] ?? $default;
        }
        public function setValueString(string $appId, string $key, string $value): void {
            $this->values[$appId . ':' . $key] = $value;
        }
    }

    function dapAssertSame(mixed $expected, mixed $actual, string $label): void {
        if ($expected !== $actual) {
            throw new RuntimeException('Fehlgeschlagen: ' . $label . ' — erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
        }
    }

    $existingGroup = new DapNoCreateGroup();
    $groups = new DapNoCreateGroupManager(['Demo-Bestehend' => $existingGroup]);
    $users = new DapNoCreateUserManager();
    $config = new DapNoCreateAppConfig();
    $service = new DemoAccountProvisioningService($users, $groups, $config);

    $result = $service->provision('demoapp', [
        ['uid' => 'demo.a', 'displayName' => 'Demo A', 'groups' => ['Demo-Bestehend', 'Demo-Neu']],
    ]);

    dapAssertSame(0, $result['createdGroups'], 'Demo-Provisioning legt keine Gruppe an.');
    dapAssertSame(['Demo-Neu'], $result['proposedGroups'] ?? null, 'Fehlende Demogruppen werden als Vorschlag gemeldet.');
    dapAssertSame(1, $result['createdUsers'], 'Demo-Konto wird weiterhin angelegt.');
    dapAssertSame(1, count($existingGroup->users), 'Demo-Konto wird nur der bestehenden Gruppe zugeordnet.');

    echo 'DemoAccountProvisioning no-group-create tests passed' . PHP_EOL;
}
