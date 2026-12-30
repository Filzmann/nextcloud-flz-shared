<?php

declare(strict_types=1);

namespace Filzmann\Shared\Permission\V1;

use InvalidArgumentException;

/**
 * Das gruppenbezogene Berechtigungsmodell einer App: alle Berechtigungszeilen
 * (own/group/foreign je Objekttyp) als eine versionierte, serialisierbare Einheit.
 *
 * Vertrag:
 * - toArray()/fromArray() sind stabil und verlustfrei (Roundtrip); fromArray() ist fail-closed.
 */
final class GroupPermissionModel {
    /** @param list<GroupPermissionLine> $lines */
    public function __construct(
        private string $appId,
        private string $appLabel,
        private array $lines,
    ) {
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $appId)) {
            throw new InvalidArgumentException('Ungültige Modell-App-ID.');
        }
        if (trim($appLabel) === '') {
            throw new InvalidArgumentException('Das Modell braucht einen App-Namen.');
        }
        foreach ($lines as $line) {
            if (!$line instanceof GroupPermissionLine) {
                throw new InvalidArgumentException('Ungültige Zeile im Berechtigungsmodell.');
            }
        }
        $this->lines = array_values($lines);
    }

    public function appId(): string { return $this->appId; }
    public function appLabel(): string { return $this->appLabel; }
    /** @return list<GroupPermissionLine> */
    public function lines(): array { return $this->lines; }

    public function toArray(): array {
        return [
            'contract' => Contract::NAME,
            'contract_version' => Contract::VERSION,
            'app_id' => $this->appId,
            'app_label' => $this->appLabel,
            'lines' => array_map(static fn(GroupPermissionLine $line): array => $line->toArray(), $this->lines),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self {
        if (($data['contract'] ?? null) !== Contract::NAME || !Contract::supports((string)($data['contract_version'] ?? ''))) {
            throw new InvalidArgumentException('Inkompatibles Berechtigungsmodell (Vertrag/Version).');
        }
        $lines = [];
        foreach ((array)($data['lines'] ?? []) as $line) {
            if (!is_array($line)) {
                throw new InvalidArgumentException('Ungültige Zeile im Berechtigungsmodell.');
            }
            $lines[] = GroupPermissionLine::fromArray($line);
        }
        return new self(
            (string)($data['app_id'] ?? ''),
            (string)($data['app_label'] ?? ''),
            $lines,
        );
    }
}
