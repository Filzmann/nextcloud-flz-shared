<?php

declare(strict_types=1);

// Unit-Tests für Filzmann\Shared\Organization\V1\OrganizationSnapshotClient (fail-closed
// Consumer des flz_organization-V1-Vertrags). Invariante: ohne aktivierte App,
// ohne Vertragsklassen, bei Provider-Fehler oder ungültigem Snapshot ist das Ergebnis
// null — der Standalone-Zustand bleibt gültig und erteilt keine Rechte.

namespace OCP\App {
    interface IAppManager {
        public function isEnabledForUser(string $appId, ?\OCP\IUser $user = null): bool;
        /** @return list<string> */
        public function getEnabledApps(): array;
    }
}

namespace OCP {
    interface IUser {}
    class Server {
        public static mixed $service = null;
        public static function get(string $class): mixed {
            if (self::$service instanceof \Throwable) {
                throw self::$service;
            }
            return self::$service;
        }
    }
}

namespace Psr\Log {
    interface LoggerInterface {
        public function warning(string $message, array $context = []): void;
    }
}

namespace OCA\FlzOrganization\PublicApi\V1 {
    class Contract {
        public static function supports(string $version): bool {
            return $version === '1.0';
        }
    }
    class Snapshot {
        public function __construct(private string $version, private bool $valid, private array $data) {}
        public function contractVersion(): string {
            return $this->version;
        }
        public function isValid(): bool {
            return $this->valid;
        }
        public function toArray(): array {
            return $this->data;
        }
    }
    class OrganizationSnapshotService {
        public function __construct(private Snapshot $snapshot) {}
        public function snapshot(): Snapshot {
            return $this->snapshot;
        }
    }
}

namespace {
    require dirname(__DIR__) . '/packages/php-runtime/src/Organization/V1/OrganizationSnapshotClient.php';

    use Filzmann\Shared\Organization\V1\OrganizationSnapshotClient;
    use OCA\FlzOrganization\PublicApi\V1\OrganizationSnapshotService;
    use OCA\FlzOrganization\PublicApi\V1\Snapshot;
    use OCP\App\IAppManager;
    use OCP\Server;
    use Psr\Log\LoggerInterface;

    function check(bool $condition, string $message): void {
        if (!$condition) {
            fwrite(STDERR, "FAIL: {$message}\n");
            exit(1);
        }
    }

    final class Apps implements IAppManager {
        public function __construct(private array $enabled) {}
        public function isEnabledForUser(string $appId, ?\OCP\IUser $user = null): bool {
            return in_array($appId, $this->enabled, true);
        }
        public function getEnabledApps(): array {
            return $this->enabled;
        }
    }

    final class Log implements LoggerInterface {
        /** @var list<array{0:string,1:array}> */
        public array $warnings = [];
        public function warning(string $message, array $context = []): void {
            $this->warnings[] = [$message, $context];
        }
    }

    $data = ['status' => 'VALID', 'definition' => ['teamGroupPrefix' => 'ASN-']];

    // Gültiger Snapshot
    Server::$service = new OrganizationSnapshotService(new Snapshot('1.0', true, $data));
    $client = new OrganizationSnapshotClient(new Apps(['flz_organization']));
    check($client->snapshot() === $data, 'gültiger Snapshot wird durchgereicht');

    // App nicht aktiviert
    $off = new OrganizationSnapshotClient(new Apps(['other']));
    check($off->snapshot() === null, 'App deaktiviert -> null');

    // Ungültiger Snapshot (valid=false)
    Server::$service = new OrganizationSnapshotService(new Snapshot('1.0', false, $data));
    check((new OrganizationSnapshotClient(new Apps(['flz_organization'])))->snapshot() === null, 'ungültiger Snapshot -> null');

    // Falsche Vertragsversion im Snapshot
    Server::$service = new OrganizationSnapshotService(new Snapshot('9.9', true, $data));
    check((new OrganizationSnapshotClient(new Apps(['flz_organization'])))->snapshot() === null, 'falsche Version -> null');

    // Provider-Fehler wird geloggt und liefert null
    Server::$service = new RuntimeException('kaputt');
    $log = new Log();
    $broken = new OrganizationSnapshotClient(new Apps(['flz_organization']), $log, 'testapp');
    check($broken->snapshot() === null, 'Provider-Fehler -> null');
    check(count($log->warnings) === 1 && $log->warnings[0][1]['app'] === 'testapp', 'Provider-Fehler wird datensparm geloggt');

    echo "organization-snapshot-client-test passed\n";
}
