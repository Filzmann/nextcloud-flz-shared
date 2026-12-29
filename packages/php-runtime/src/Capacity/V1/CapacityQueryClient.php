<?php

declare(strict_types=1);

namespace Filzmann\Shared\Capacity\V1;

use DateTimeImmutable;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use Throwable;

/**
 * Fail-closed Client für den öffentlichen flz_kapazitaet-V1-Vertrag
 * (CapacityQueryEvent): prüft, ob ein Schichtintervall in die deklarierten
 * Arbeitskapazitäten (Zeiträume) einer Person fällt.
 *
 * Ergebnis: within  = mindestens eine Kapazitätsmeldung deckt die Schicht
 *           partial = Meldungen überlappen den Zeitraum, keine deckt die Schicht
 *           outside = keine Kapazitätsmeldung überlappt den Zeitraum
 *           unknown = flz_kapazitaet fehlt/ist inkompatibel oder ungültige
 *                     Eingabe (gültiger Standalone-Zustand, keine Rechte)
 */
final class CapacityQueryClient
{
    private const EVENT_CLASS = 'OCA\\FlzKapazitaet\\PublicApi\\V1\\CapacityQueryEvent';
    private const CONTRACT_CLASS = 'OCA\\FlzKapazitaet\\PublicApi\\V1\\Contract';

    public function __construct(
        private readonly IEventDispatcher $events,
        private readonly IConfig $config,
    )
    {
    }

    public function check(string $uid, DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        $uid = trim($uid);
        if ($uid === '' || $end <= $start)
        {
            return 'unknown';
        }
        if (!class_exists(self::EVENT_CLASS) || !class_exists(self::CONTRACT_CLASS))
        {
            return 'unknown';
        }
        if (!(self::CONTRACT_CLASS)::supports('1.0'))
        {
            return 'unknown';
        }
        try
        {
            $eventClass = self::EVENT_CLASS;
            /** @var object $event */
            $event = new $eventClass($start, $end, [$uid]);
            $this->events->dispatchTyped($event);
            $intervals = $event->capacities();
        }
        catch (Throwable)
        {
            return 'unknown';
        }
        if (!is_array($intervals))
        {
            return 'unknown';
        }
        $tz = $this->timezone();
        $overlapping = 0;
        foreach ($intervals as $interval)
        {
            if (!is_object($interval) || !method_exists($interval, 'overlaps') || !$interval->overlaps($start, $end))
            {
                continue;
            }
            $overlapping++;
            if (method_exists($interval, 'coversShift') && $interval->coversShift($start, $end, $tz))
            {
                return 'within';
            }
        }
        return $overlapping > 0 ? 'partial' : 'outside';
    }

    /** Instanz-Zeitzone aus den Nextcloud-Systemeinstellungen (config.php 'timezone'), Fallback UTC. */
    private function timezone(): string
    {
        $tz = trim($this->config->getSystemValueString('timezone', 'UTC'));
        return in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'UTC';
    }
}
