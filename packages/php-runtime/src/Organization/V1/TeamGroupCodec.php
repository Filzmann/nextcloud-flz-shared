<?php

declare(strict_types=1);

namespace Filzmann\Shared\Organization\V1;

use InvalidArgumentException;

/**
 * Kanonischer Codec für Assistenzteam-Gruppen (z. B. Präfix „ASN-“).
 *
 * Vertrag: Ein Team-Kürzel besteht nur aus Unicode-Buchstaben und Ziffern
 * (1..maxLength). Eine Gruppe gehört genau dann zum Team, wenn sie mit dem
 * konfigurierten Präfix beginnt und der Rest ein gültiges Kürzel ist; ein
 * optionaler Suffix (z. B. „-Urlaub“) kennzeichnet abgeleitete Gruppen derselben
 * Teamfamilie. Dadurch werden ähnlich benannte technische Gruppen nicht
 * versehentlich als eigene Teams behandelt.
 */
final class TeamGroupCodec
{
    public static function normalizeTeamCode(string $teamCode, int $maxLength): string
    {
        $teamCode = trim($teamCode);
        if (!self::isValidTeamCode($teamCode, $maxLength))
        {
            throw new InvalidArgumentException('Ungültiger Organisationsteam-Code.');
        }
        return $teamCode;
    }

    public static function isValidTeamCode(string $teamCode, int $maxLength): bool
    {
        if ($maxLength < 1)
        {
            return false;
        }
        return preg_match('/^[\p{L}\p{N}]{1,' . $maxLength . '}$/u', trim($teamCode)) === 1;
    }

    /**
     * Team-Kürzel aus einer Gruppen-ID; null, wenn die Gruppe nicht zur
     * Teamfamilie gehört. Leerer Suffix = exakte Teamgruppe.
     */
    public static function teamCodeFromGroupId(string $groupId, string $prefix, int $maxLength, string $suffix = ''): ?string
    {
        if ($prefix === '')
        {
            return null;
        }
        $pattern = '/^' . preg_quote($prefix, '/') . '([\p{L}\p{N}]{1,' . $maxLength . '})' . preg_quote($suffix, '/') . '$/u';
        if (preg_match($pattern, $groupId, $matches) !== 1)
        {
            return null;
        }
        return $matches[1];
    }

    /**
     * @param list<string> $groupIds
     * @return list<string> eindeutige, sortierte Team-Kürzel
     */
    public static function teamCodesFromGroupIds(array $groupIds, string $prefix, int $maxLength): array
    {
        $codes = [];
        foreach ($groupIds as $groupId)
        {
            $code = self::teamCodeFromGroupId((string)$groupId, $prefix, $maxLength);
            if ($code !== null)
            {
                $codes[$code] = true;
            }
        }
        $codes = array_keys($codes);
        usort($codes, 'strcasecmp');
        return $codes;
    }

    public static function teamGroupName(string $prefix, string $teamCode): string
    {
        return $prefix . $teamCode;
    }
}
