<?php

declare(strict_types=1);

// Unit-Tests für die fail-closed Vertrags-Clients:
//  - Dpa\V1\DpaDMarkClient (flz_dpa-V1-Vertrag „dpa-d-marked")
//  - Capacity\V1\CapacityQueryClient (flz_kapazitaet-V1 CapacityQueryEvent)
// Invariante: Ohne aktivierte Provider-App, ohne ladbare Vertragsklassen, bei
// Provider-Fehlern oder ungültigen Payloads ist das Ergebnis leer bzw.
// 'unknown' — der Standalone-Zustand bleibt gültig und erteilt keine Rechte.

namespace OCP {
    interface IUser {}
    interface IServerContainer {
        public function get(string $class): mixed;
    }
}

namespace OCP\App {
    interface IAppManager {
        public function isEnabledForUser(string $appId, ?\OCP\IUser $user = null): bool;
    }
}

namespace OCP\EventDispatcher {
    class Event {}
    interface IEventDispatcher {
        public function dispatchTyped(object $event): void;
    }
}

namespace OCP {
    interface IConfig {
        public function getSystemValueString(string $key, string $default = ''): string;
    }
}

namespace OCA\FlzDpa\PublicApi\V1 {
    class Contract {
        public static function supports(string $version): bool {
            return $version === '1.0';
        }
    }
    class DpaDMarkProvider {
        public function __construct(private mixed $payload) {}
        public function dMarkedUids(): mixed {
            if ($this->payload instanceof \Throwable) {
                throw $this->payload;
            }
            return $this->payload;
        }
    }
}

namespace OCA\FlzKapazitaet\PublicApi\V1 {
    class Contract {
        public static function supports(string $version): bool {
            return $version === '1.0';
        }
    }
    class CapacityInterval {
        public function __construct(private bool $overlaps, private bool $covers) {}
        public function overlaps(\DateTimeImmutable $start, \DateTimeImmutable $end): bool {
            return $this->overlaps;
        }
        public function coversShift(\DateTimeImmutable $start, \DateTimeImmutable $end, string $tz): bool {
            return $this->covers;
        }
    }
    class CapacityQueryEvent extends \OCP\EventDispatcher\Event {
        /** @var list<object> */
        private array $intervals = [];
        public function __construct(private \DateTimeImmutable $start, private \DateTimeImmutable $end, private array $uids) {}
        public function add(object $interval): void {
            $this->intervals[] = $interval;
        }
        public function capacities(): array {
            return $this->intervals;
        }
    }
}

namespace {
    require dirname(__DIR__) . '/packages/php-runtime/src/Dpa/V1/DpaDMarkClient.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Capacity/V1/CapacityQueryClient.php';

    use Filzmann\Shared\Capacity\V1\CapacityQueryClient;
    use Filzmann\Shared\Dpa\V1\DpaDMarkClient;
    use OCA\FlzKapazitaet\PublicApi\V1\CapacityInterval;
    use OCA\FlzKapazitaet\PublicApi\V1\CapacityQueryEvent;
    use OCP\App\IAppManager;
    use OCP\EventDispatcher\IEventDispatcher;
    use OCP\IConfig;
    use OCP\IServerContainer;

    function check(bool $condition, string $message): void {
        if (!$condition) {
            fwrite(STDERR, "FAIL: {$message}\n");
            exit(1);
        }
    }

    final class FakeAppManager implements IAppManager {
        public function __construct(private bool $enabled) {}
        public function isEnabledForUser(string $appId, ?\OCP\IUser $user = null): bool {
            return $this->enabled;
        }
    }

    final class FakeContainer implements IServerContainer {
        public function __construct(private mixed $service) {}
        public function get(string $class): mixed {
            return $this->service;
        }
    }

    final class FakeDispatcher implements IEventDispatcher {
        /** @var list<object> */
        public array $events = [];
        public function __construct(private ?\Closure $onEvent = null) {}
        public function dispatchTyped(object $event): void {
            $this->events[] = $event;
            if ($this->onEvent !== null) {
                ($this->onEvent)($event);
            }
        }
    }

    final class FakeConfig implements IConfig {
        public function __construct(private string $timezone = 'UTC') {}
        public function getSystemValueString(string $key, string $default = ''): string {
            return $key === 'timezone' ? $this->timezone : $default;
        }
    }

    $validPayload = ['contract' => 'dpa-d-marked', 'version' => '1.0', 'uids' => ['b', 'a', 'a', ''], 'capacities' => ['a' => 150]];

    // DpaDMarkClient: gültiger Vertrag
    $client = new DpaDMarkClient(
        new FakeAppManager(true),
        new FakeContainer(new \OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider($validPayload)),
    );
    check($client->dMarkedUids() === ['a', 'b'], 'dMarkedUids sortiert/eindeutig');
    check($client->isDMarked('a') && !$client->isDMarked('c') && !$client->isDMarked(' '), 'isDMarked');
    check($client->capacityFor('a') === 150 && $client->capacityFor('b') === null, 'capacityFor');

    // DpaDMarkClient: fail-closed
    $disabled = new DpaDMarkClient(new FakeAppManager(false), new FakeContainer(null));
    check($disabled->dMarkedUids() === [] && $disabled->capacityFor('a') === null && !$disabled->isDMarked('a'), 'App deaktiviert -> leer');
    $broken = new DpaDMarkClient(new FakeAppManager(true), new FakeContainer(new \OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider(new RuntimeException('down'))));
    check($broken->dMarkedUids() === [], 'Provider-Fehler -> leer');
    $wrongContract = new DpaDMarkClient(new FakeAppManager(true), new FakeContainer(new \OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider(['contract' => 'other', 'version' => '1.0', 'uids' => ['a']])));
    check($wrongContract->dMarkedUids() === [], 'fremder Vertrag -> leer');

    // CapacityQueryClient: within / partial / outside / unknown
    $start = new DateTimeImmutable('2026-01-05 08:00:00');
    $end = new DateTimeImmutable('2026-01-05 14:00:00');
    $within = new CapacityQueryClient(new FakeDispatcher(static function (object $event): void {
        /** @var CapacityQueryEvent $event */
        $event->add(new CapacityInterval(true, true));
    }), new FakeConfig());
    check($within->check('user1', $start, $end) === 'within', 'within');
    $partial = new CapacityQueryClient(new FakeDispatcher(static function (object $event): void {
        $event->add(new CapacityInterval(true, false));
    }), new FakeConfig());
    check($partial->check('user1', $start, $end) === 'partial', 'partial');
    $outside = new CapacityQueryClient(new FakeDispatcher(static function (object $event): void {
        $event->add(new CapacityInterval(false, true));
    }), new FakeConfig());
    check($outside->check('user1', $start, $end) === 'outside', 'outside');
    $noListener = new CapacityQueryClient(new FakeDispatcher(), new FakeConfig('Mars/Olympus_Mons'));
    check($noListener->check('user1', $start, $end) === 'outside', 'keine Kapazitätsmeldungen -> outside (Zeitzone invalid -> UTC-Fallback greift nicht, da keine Meldungen)');
    check($noListener->check('', $start, $end) === 'unknown', 'leere UID -> unknown');
    check($noListener->check('user1', $end, $start) === 'unknown', 'invertiertes Intervall -> unknown');

    echo "dpa-capacity-client-test passed\n";
}
