<?php

declare(strict_types=1);

namespace Filzmann\Shared\DemoContent;

/**
 * Gemeinsamer Demo-Content-Vertrag V1 (Zukunftsplan-Eintrag DC-01, systemweit
 * beauftragt 2026-12-19): Jede App mit Demo-Content implementiert genau ein Pack
 * pro App. Auslöser sind der Admin (Admin-Oberfläche + occ) sowie serverweit das
 * DemoContentStateChangedEvent, das die App über einen Listener hört und auf
 * setActive()/install()/cleanup() ihres eigenen Packs abbildet.
 *
 * Vertrag: install()/cleanup() wirken ausschließlich auf app-eigene Daten und auf
 * Demokonten, die über DemoAccountProvisioningService in der gemeinsamen
 * Suite-Registry registriert sind. setActive() setzt nur den app-eigenen
 * AppConfig-Status (z. B. Key 'demo_content_active' der eigenen App) und fasst
 * niemals fremde App-Daten an.
 */
interface DemoContentPackInterface {
    /** Stabile Kennung des Packs, z. B. 'flzplaner-demo'. */
    public function packId(): string;

    /**
     * Legt den app-eigenen Demo-Content an (inkl. Demokonten über DemoAccountProvisioningService).
     *
     * @return array<string, mixed> fachliches Ergebnis, z. B. ['accounts' => ..., 'teams' => ...]
     */
    public function install(): array;

    /**
     * Räumt den app-eigenen Demo-Content vollständig wieder auf (inkl. der über
     * DemoAccountProvisioningService::cleanup() registrierten Demokonten und
     * Demo-Gruppen des Packs).
     *
     * @return array<string, mixed> fachliches Ergebnis, z. B. ['deletedUsers' => ..., 'deletedGroups' => ...]
     */
    public function cleanup(): array;

    /** App-eigener Aktiv-Status (AppConfig der eigenen App, z. B. 'demo_content_active'). */
    public function isActive(): bool;

    /** Setzt nur den app-eigenen AppConfig-Status; berührt keine fremden App-Daten. */
    public function setActive(bool $active): void;
}
