<?php

declare(strict_types=1);

namespace Filzmann\Shared\Permission\V1;

/**
 * Provider-Schnittstelle des gruppenbezogenen Berechtigungsmodells V1:
 * Eine App liefert damit ihr own/group/foreign-Berechtigungsmodell aus
 * (z. B. eigene Eintraege lesen/schreiben/loeschen, Gruppeneintraege
 * bearbeiten, fremde nur lesen), damit Consumer daraus standardisierte
 * Berechtigungszeilen rendern koennen.
 *
 * Vertrag:
 * - descriptor() traegt app_id, app_label, contract_version (muss Contract::VERSION
 *   entsprechen) und capabilities (muss Contract::CAPABILITY enthalten).
 * - collectModel() liefert das vollstaendige Modell der App; ein fehlender oder
 *   inkompatibler Provider ist ein gueltiger Zustand (kein Modell, fail-closed).
 */
interface GroupPermissionModelProvider {
    /** @return array{app_id: string, app_label: string, contract_version: string, capabilities: list<string>} */
    public function descriptor(): array;

    public function collectModel(): GroupPermissionModel;
}
