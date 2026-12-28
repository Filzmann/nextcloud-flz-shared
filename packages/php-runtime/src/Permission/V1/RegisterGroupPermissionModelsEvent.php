<?php

declare(strict_types=1);

namespace Filzmann\Shared\Permission\V1;

use OCP\EventDispatcher\Event;
use Throwable;

/**
 * Registrierungs-Event des gruppenbezogenen Berechtigungsmodells V1:
 * Consumer (z. B. flz_permission_matrix) feuern dieses Event serverweit;
 * jede App mit gruppenbezogenen Rechten registriert hier ihren
 * GroupPermissionModelProvider.
 *
 * Vertrag:
 * - register() prueft den Vertrag fail-closed: contract_version muss Contract::VERSION
 *   entsprechen, capabilities muessen Contract::CAPABILITY enthalten, doppelte App-IDs
 *   werden als Registrierungsfehler markiert (kein stilles Ueberschreiben).
 */
final class RegisterGroupPermissionModelsEvent extends Event {
    public const CONTRACT_VERSION = Contract::VERSION;

    /** @var array<string, GroupPermissionModelProvider> */
    private array $providers = [];
    /** @var array<string, string> */
    private array $registrationFailures = [];

    public function register(GroupPermissionModelProvider $provider): void {
        try {
            $descriptor = $provider->descriptor();
            $appId = (string)($descriptor['app_id'] ?? '');
            if (
                ($descriptor['contract_version'] ?? null) !== self::CONTRACT_VERSION
                || !in_array(Contract::CAPABILITY, (array)($descriptor['capabilities'] ?? []), true)
                || isset($this->providers[$appId])
                || isset($this->registrationFailures[$appId])
            ) {
                $this->registrationFailures[$appId] = 'Provider incompatible.';
                unset($this->providers[$appId]);
                return;
            }
            $this->providers[$appId] = $provider;
        } catch (Throwable) {
            $this->registrationFailures[$provider::class] = 'Provider incompatible.';
        }
    }

    /** @return array<string, GroupPermissionModelProvider> */
    public function providers(): array { return $this->providers; }
    /** @return array<string, string> */
    public function registrationFailures(): array { return $this->registrationFailures; }
}
