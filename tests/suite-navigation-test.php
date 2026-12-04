<?php

declare(strict_types=1);

// Provider-Tests für das Kategorie-A-Modul Filzmann\Shared\SuiteNavigation
// (SuiteMenuCapability-Consumer-Regel, orgsuite-Vertrag Simon 2026-12-01).
// Invariante: Eine Fachapp registriert ihre eigene Hauptnavigation genau dann,
// wenn orgsuite nicht aktiviert ist ODER menu_enabled === false ODER menu_apps
// für die eigene Suite die eigene App-ID nicht enthält. Fehler/fehlende
// Capability => kein eigener Eintrag (orgsuite übernimmt).

require_once __DIR__ . '/php-stubs.php';

$src = dirname(__DIR__) . '/packages/php-runtime/src/SuiteNavigation';
foreach ([
    'SuiteMenuReader.php',
    'StandaloneNavigationListener.php',
] as $file) {
    require_once $src . '/' . $file;
}

use Filzmann\Shared\SuiteNavigation\StandaloneNavigationListener;
use Filzmann\Shared\SuiteNavigation\SuiteMenuReader;
use OCP\App\IAppManager;
use OC\CapabilitiesManager;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use OCP\INavigationManager;

function snAssertSame(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('SuiteNavigation-Test fehlgeschlagen: ' . $label . ' — erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
    }
}

final class SnUser implements IUser {
    public function __construct(private string $uid) {}
    public function getUID(): string { return $this->uid; }
}

final class SnSession implements IUserSession {
    public function __construct(public ?IUser $user) {}
    public function getUser(): ?IUser { return $this->user; }
}

final class SnAppManager implements IAppManager {
    public function __construct(public bool $orgsuiteEnabled) {}
    public function isEnabledForUser(string $appId, IUser $user): bool { return $this->orgsuiteEnabled; }
}

final class SnCapabilities extends CapabilitiesManager {
    public function __construct(public array $capabilities, public bool $throws = false) {}
    public function getCapabilities(bool $public = false, bool $initialState = false): array {
        if ($this->throws) { throw new RuntimeException('capabilities broken'); }
        return $this->capabilities;
    }
}

final class SnNavigation implements INavigationManager {
    /** @var list<array> */
    public array $entries = [];
    public function add(callable $entry): void { $this->entries[] = $entry(); }
}

$entry = ['id' => 'flzurlaub', 'type' => 'apps', 'app' => 'flzurlaub', 'href' => '/apps/flzurlaub/', 'icon' => 'app.svg', 'name' => 'Urlaub', 'order' => 82];
$makeListener = static function (?IUser $user, bool $orgsuiteEnabled, CapabilitiesManager $capabilities, &$nav) use ($entry): StandaloneNavigationListener {
    $nav = new SnNavigation();
    $reader = new SuiteMenuReader($capabilities);
    return new StandaloneNavigationListener(
        new SnSession($user),
        new SnAppManager($orgsuiteEnabled),
        $nav,
        $reader,
        'flzurlaub',
        'flz',
        static fn(): array => $entry,
    );
};
$user = new SnUser('user1');
$event = new LoadAdditionalEntriesEvent();

// Fremdes Event wird ignoriert.
$listener = $makeListener($user, false, new SnCapabilities([]), $nav);
$listener->handle(new Event());
snAssertSame(0, count($nav->entries), 'fremdes Event: keine Navigation');

// Kein eingeloggter Nutzer: keine Navigation.
$listener = $makeListener(null, false, new SnCapabilities([]), $nav);
$listener->handle($event);
snAssertSame(0, count($nav->entries), 'ohne Session: keine Navigation');

// orgsuite nicht aktiviert: eigener Eintrag.
$listener = $makeListener($user, false, new SnCapabilities([]), $nav);
$listener->handle($event);
snAssertSame(1, count($nav->entries), 'orgsuite deaktiviert: eigener Eintrag');
snAssertSame($entry, $nav->entries[0], 'Eintrag wird 1:1 durchgereicht');

// orgsuite aktiv, Capability fehlt/fehlerhaft: kein eigener Eintrag.
$listener = $makeListener($user, true, new SnCapabilities([]), $nav);
$listener->handle($event);
snAssertSame(0, count($nav->entries), 'Capability fehlt: orgsuite übernimmt');
$listener = $makeListener($user, true, new SnCapabilities([], throws: true), $nav);
$listener->handle($event);
snAssertSame(0, count($nav->entries), 'Capability-Fehler: orgsuite übernimmt');

// menu_enabled === false: eigener Eintrag.
$caps = new SnCapabilities(['orgsuite' => ['menu_enabled' => false, 'menu_apps' => ['flz' => ['flzurlaub'], 'br' => []]]]);
$listener = $makeListener($user, true, $caps, $nav);
$listener->handle($event);
snAssertSame(1, count($nav->entries), 'menu_enabled=false: eigener Eintrag');

// menu_enabled === true, menu_apps ohne eigene App-ID (andere Suite): kein Eintrag für flz.
$caps = new SnCapabilities(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar'], 'br' => ['brstunden']]]]);
$listener = $makeListener($user, true, $caps, $nav);
$listener->handle($event);
snAssertSame(1, count($nav->entries), 'menu_apps der eigenen Suite ohne eigene App-ID: Fallback-Eintrag');

// menu_enabled === true, eigene App-ID in menu_apps: kein eigener Eintrag.
$caps = new SnCapabilities(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzurlaub', 'flzcalendar'], 'br' => []]]]);
$listener = $makeListener($user, true, $caps, $nav);
$listener->handle($event);
snAssertSame(0, count($nav->entries), 'eigene App-ID in menu_apps: orgsuite übernimmt');

// menu_apps fehlt (alte orgsuite-Version): bisheriges Verhalten, kein eigener Eintrag.
$caps = new SnCapabilities(['orgsuite' => ['menu_enabled' => true]]);
$listener = $makeListener($user, true, $caps, $nav);
$listener->handle($event);
snAssertSame(0, count($nav->entries), 'menu_apps fehlt: kein Fallback (Altvertrag)');

// menu_enabled ist kein bool: ungültig => wie fehlende Capability.
$caps = new SnCapabilities(['orgsuite' => ['menu_enabled' => 'yes', 'menu_apps' => ['flz' => []]]]);
$listener = $makeListener($user, true, $caps, $nav);
$listener->handle($event);
snAssertSame(0, count($nav->entries), 'menu_enabled nicht bool: orgsuite übernimmt');

// BR-Suite: menu_apps.br wird für br-Apps geprüft.
$reader = new SuiteMenuReader(new SnCapabilities(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => [], 'br' => ['brstunden']]]]));
$listener = new StandaloneNavigationListener(new SnSession($user), new SnAppManager(true), $nav, $reader, 'brsprechstundenbuch', 'br', static fn(): array => ['id' => 'brsprechstundenbuch']);
$listener->handle($event);
snAssertSame(1, count($nav->entries), 'BR-App nicht in menu_apps.br: Fallback-Eintrag');

echo "flz_shared SuiteNavigation provider tests passed\n";
