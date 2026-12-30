<?php

declare(strict_types=1);

namespace Filzmann\Shared\Permission\V1;

/**
 * Neutraler Identitäts- und Versionshandshake des gemeinsamen
 * Gruppen-Berechtigungsmodell-Vertrags V1 (systemweit beauftragt 2026-12-29):
 * Apps liefern ihr gruppenbezogenes Berechtigungsmodell (own/group/foreign
 * je Objektart mit Operationen) ueber diesen Vertrag aus, damit Consumer
 * (z. B. flz_permission_matrix) daraus standardisierte Berechtigungszeilen
 * rendern koennen — unabhaengig von einer einzelnen App.
 *
 * Vertrag:
 * - Aenderungen am Vertrag sind additiv; bestehende Felder und Methoden bleiben erhalten.
 * - Consumer pruefen zuerst Contract::supports(<version>); eine nicht unterstuetzte
 *   Version ist fail-closed (keine Interpretation unbekannter Werte).
 */
final class Contract {
    public const NAME = 'flz_shared/group-permission-model';
    public const VERSION = '1.0';
    public const CAPABILITY = 'group-permission-model';

    public static function supports(string $requestedVersion): bool {
        return $requestedVersion === self::VERSION;
    }
}
