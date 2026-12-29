<?php

declare(strict_types=1);

namespace Filzmann\Shared\Permission\V1;

use JsonException;

/**
 * Kanonischer Codec für als JSON-Liste gespeicherte Organigramm-Rollen
 * (AppConfig-Werte der Form ["role-a","role-b"]).
 *
 * Fail-closed: decode() liefert bei ungültigem JSON, Nicht-Liste oder einem
 * unbekannten Rollenschlüssel die leere Liste; isValid() liefert false.
 * decode() sortiert eindeutig nach der Reihenfolge der erlaubten Schlüssel.
 */
final class StoredRoleList
{
    /**
     * @param list<string> $allowedRoles erlaubte Rollenschlüssel in kanonischer Reihenfolge
     * @return list<string>
     */
    public static function decode(string $stored, array $allowedRoles): array
    {
        $decoded = self::decodeRaw($stored);
        if ($decoded === null)
        {
            return [];
        }
        $roles = [];
        foreach ($decoded as $roleKey)
        {
            if (!is_string($roleKey) || !in_array($roleKey, $allowedRoles, true))
            {
                return [];
            }
            $roles[$roleKey] = true;
        }
        return self::sortByAllowed(array_keys($roles), $allowedRoles);
    }

    public static function isValid(string $stored, array $allowedRoles): bool
    {
        $decoded = self::decodeRaw($stored);
        if ($decoded === null)
        {
            return false;
        }
        foreach ($decoded as $roleKey)
        {
            if (!is_string($roleKey) || !in_array($roleKey, $allowedRoles, true))
            {
                return false;
            }
        }
        return true;
    }

    /** @param list<string> $roles */
    public static function encode(array $roles): string
    {
        return json_encode(array_values($roles), JSON_THROW_ON_ERROR);
    }

    /** @return list<mixed>|null */
    private static function decodeRaw(string $stored): ?array
    {
        try
        {
            $decoded = json_decode($stored, true, 8, JSON_THROW_ON_ERROR);
        }
        catch (JsonException)
        {
            return null;
        }
        if (!is_array($decoded) || !array_is_list($decoded))
        {
            return null;
        }
        return $decoded;
    }

    /** @param list<string> $roleKeys @return list<string> */
    private static function sortByAllowed(array $roleKeys, array $allowedRoles): array
    {
        usort($roleKeys, static fn(string $left, string $right): int => array_search($left, $allowedRoles, true) <=> array_search($right, $allowedRoles, true));
        return $roleKeys;
    }
}
