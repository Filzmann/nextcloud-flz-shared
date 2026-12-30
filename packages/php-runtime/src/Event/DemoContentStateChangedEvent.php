<?php

declare(strict_types=1);

namespace Filzmann\Shared\Event;

use OCP\EventDispatcher\Event;

/**
 * Gemeinsamer Demo-Content-Vertrag V1 (Zukunftsplan-Eintrag DC-01, systemweit
 * beauftragt 2026-12-19): Wird serverweit über IEventDispatcher gefeuert, wenn die
 * zentrale Steuerung (flz_data_protection, DPO-Oberfläche) den Demo-Content der
 * Suite gesammelt aktiviert oder deaktiviert, z. B. ausgelöst durch die Gruppe
 * 'Datenschutzbeauftragte'. Jede App mit Demo-Content registriert einen Listener
 * und reagiert über ihr eigenes DemoContentPackInterface.
 *
 * Vertrag: Das Event trägt ausschließlich den gewünschten Zielzustand (bool
 * $active) und fasst niemals fremde App-Daten an; fachliche Daten ändert
 * ausschließlich die jeweilige App in ihrem eigenen Pack.
 */
class DemoContentStateChangedEvent extends Event {
    public function __construct(private readonly bool $active) {}

    /** Gewünschter Zielzustand des Demo-Contents: true = aktiv, false = deaktiviert. */
    public function isActive(): bool {
        return $this->active;
    }
}
