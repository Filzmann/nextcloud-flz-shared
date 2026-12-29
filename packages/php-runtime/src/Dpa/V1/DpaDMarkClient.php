<?php

declare(strict_types=1);

namespace Filzmann\Shared\Dpa\V1;

use OCP\App\IAppManager;
use OCP\IServerContainer;
use Throwable;

/**
 * Fail-closed Consumer des öffentlichen flz_dpa-V1-Vertrags „dpa-d-marked“:
 * Liefert die UIDs aller D-markierten Fälle. Ohne aktivierte flz_dpa-App,
 * ohne ladbare Vertragsklassen, ohne unterstützte Version oder bei
 * Provider-Fehlern ist das Ergebnis leer (Standalone: kein Logging).
 */
final class DpaDMarkClient
{
    public function __construct(
        private readonly IAppManager $appManager,
        private readonly IServerContainer $container,
        private readonly string $providerClass = 'OCA\\FlzDpa\\PublicApi\\V1\\DpaDMarkProvider',
        private readonly string $contractClass = 'OCA\\FlzDpa\\PublicApi\\V1\\Contract',
    )
    {
    }

    /**
     * @return list<string> sortierte, eindeutige UIDs der D-markierten Fälle
     */
    public function dMarkedUids(): array
    {
        $payload = $this->payload();
        if ($payload === null)
        {
            return [];
        }
        $uids = [];
        foreach ($payload['uids'] as $uid)
        {
            if (is_string($uid) && trim($uid) !== '')
            {
                $uids[] = trim($uid);
            }
        }
        $uids = array_values(array_unique($uids));
        sort($uids, SORT_STRING);
        return $uids;
    }

    /**
     * Deklarierte Absicherung (Hundertstel Stunden) der D-markierten AS;
     * null, wenn keine Absicherung erfasst oder der Vertrag kein
     * capacities-Feld liefert (abwärts kompatibel).
     */
    public function capacityFor(string $uid): ?int
    {
        $payload = $this->payload();
        if ($payload === null)
        {
            return null;
        }
        $capacities = $payload['capacities'] ?? null;
        if (!is_array($capacities))
        {
            return null;
        }
        $uid = trim($uid);
        return isset($capacities[$uid]) && is_int($capacities[$uid]) ? $capacities[$uid] : null;
    }

    public function isDMarked(string $uid): bool
    {
        $uid = trim($uid);
        return $uid !== '' && in_array($uid, $this->dMarkedUids(), true);
    }

    /**
     * @return array{contract:string,version:string,uids:list<string>,capacities?:array<string,?int>}|null
     */
    private function payload(): ?array
    {
        if (!$this->appManager->isEnabledForUser('flz_dpa'))
        {
            return null;
        }
        if (!class_exists($this->contractClass) || !class_exists($this->providerClass))
        {
            return null;
        }
        if (!($this->contractClass)::supports('1.0'))
        {
            return null;
        }
        try
        {
            $provider = $this->container->get($this->providerClass);
            $payload = $provider->dMarkedUids();
        }
        catch (Throwable)
        {
            return null;
        }
        if (!is_array($payload)
            || ($payload['contract'] ?? null) !== 'dpa-d-marked'
            || ($payload['version'] ?? null) !== '1.0'
            || !isset($payload['uids']) || !is_array($payload['uids']))
        {
            return null;
        }
        return $payload;
    }
}
