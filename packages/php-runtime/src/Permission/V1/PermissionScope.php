<?php

declare(strict_types=1);

namespace Filzmann\Shared\Permission\V1;

/**
 * Kanonischer Geltungsbereich einer gruppenbezogenen Berechtigungszeile.
 *
 * Vertrag:
 * - Genau drei Scopes: own, group, foreign (eigene, gruppenbezogene, fremde Objekte/Daten).
 * - fromString() mappt Legacy-/Freitext-Werte kanonisch; unbekannte Werte liefern null (fail-closed).
 */
enum PermissionScope: string {
    case Own = 'own';
    case Group = 'group';
    case Foreign = 'foreign';

    private const LEGACY_MAP = [
        'own' => self::Own,
        'self' => self::Own,
        'eigene' => self::Own,
        'eigen' => self::Own,
        'group' => self::Group,
        'team' => self::Group,
        'gruppe' => self::Group,
        'gruppen' => self::Group,
        'foreign' => self::Foreign,
        'other' => self::Foreign,
        'fremde' => self::Foreign,
        'fremd' => self::Foreign,
    ];

    public function label(): string {
        return match ($this) {
            self::Own => 'eigene',
            self::Group => 'gruppe',
            self::Foreign => 'fremde',
        };
    }

    /** Mappt Legacy-/Freitext-Werte kanonisch; unbekannte Werte liefern null (fail-closed). */
    public static function fromString(string $value): ?self {
        return self::LEGACY_MAP[strtolower(trim($value))] ?? null;
    }
}
