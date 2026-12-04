<?php

declare(strict_types=1);

namespace Filzmann\Shared\SuiteNavigation;

use OC\CapabilitiesManager;
use Throwable;

/**
 * Liest den öffentlichen orgsuite-SuiteMenuCapability-Vertrag
 * (['orgsuite' => ['menu_enabled' => bool, 'menu_apps' => array{flz: list<string>, br: list<string>}]])
 * defensiv über den DI-registrierten nativen CapabilitiesManager (OC\CapabilitiesManager; NC 35
 * bietet keine öffentliche OCP-Reader-Schnittstelle, der NC-Kern injiziert dieselbe Klasse).
 * Fehlende, ungültige oder fehlerhafte Capability liefert null (gültiger Standalone-Zustand).
 */
final class SuiteMenuReader
{
    public const SUITE_APP_ID = 'orgsuite';

    public function __construct(
        private ?CapabilitiesManager $capabilitiesManager = null,
    ) {}

    /**
     * @return array{menu_enabled: bool, menu_apps: ?list<string>}|null
     */
    public function read(string $suite): ?array
    {
        try {
            $capabilities = $this->capabilitiesManager?->getCapabilities() ?? [];
        } catch (Throwable) {
            return null;
        }
        $orgsuite = $capabilities[self::SUITE_APP_ID] ?? null;
        if (!is_array($orgsuite)
            || !array_key_exists('menu_enabled', $orgsuite)
            || !is_bool($orgsuite['menu_enabled'])
        ) {
            return null;
        }
        $menuApps = $orgsuite['menu_apps'][$suite] ?? null;
        return [
            'menu_enabled' => $orgsuite['menu_enabled'],
            'menu_apps' => is_array($menuApps)
                ? array_values(array_filter($menuApps, 'is_string'))
                : null,
        ];
    }
}
