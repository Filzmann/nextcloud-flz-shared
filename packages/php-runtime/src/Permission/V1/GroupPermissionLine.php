<?php

declare(strict_types=1);

namespace Filzmann\Shared\Permission\V1;

use InvalidArgumentException;

/**
 * Eine Zeile des gruppenbezogenen Berechtigungsmodells: Fuer einen Objekttyp
 * (z. B. "Sprechstundeneintrag") gilt in einem Geltungsbereich (own/group/foreign)
 * genau eine Operation (z. B. eigene Eintraege lesen ODER schreiben ODER loeschen).
 * Kombinierte Operationen sind nicht zulaessig: Jede Operation ist eine eigene,
 * einzeln ables- und pruefbare Berechtigung.
 *
 * Vertrag:
 * - scope und operation sind kanonisch (PermissionScope/PermissionOperation); genau eine
 *   Operation pro Zeile; fromArray() lehnt unbekannte oder kombinierte Werte fail-closed ab.
 * - condition ist ein serialisierbarer Bedingungsbaum derselben Form wie im
 *   Matrix-Vertrag ({operator: group, group_id} | {operator: all|any, children: [...]} |
 *   {operator: self|authenticated|nextcloud-admin|app-admin-grant|object-invite}).
 * - toArray()/fromArray() sind stabil und verlustfrei (Roundtrip).
 */
final class GroupPermissionLine {
    /**
     * @param list<PermissionOperation> $operations
     * @param array<string, mixed> $condition
     */
    public function __construct(
        private string $objectType,
        private string $objectLabel,
        private string $detail,
        private PermissionScope $scope,
        private array $operations,
        private array $condition,
        private string $source,
        private string $confidence,
    ) {
        foreach ([$objectType, $objectLabel, $source] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Berechtigungszeilen-Felder dürfen nicht leer sein.');
            }
        }
        if (count($operations) !== 1) {
            throw new InvalidArgumentException('Eine Berechtigungszeile braucht genau eine Operation (Berechtigungen sind einzeln getrennt).');
        }
        foreach ($operations as $operation) {
            if (!$operation instanceof PermissionOperation) {
                throw new InvalidArgumentException('Ungültige Operation in der Berechtigungszeile.');
            }
        }
        if (!in_array($confidence, ['high', 'medium', 'low'], true)) {
            throw new InvalidArgumentException('Ungültige Vertrauensstufe der Berechtigungszeile.');
        }
        $this->operations = array_values($operations);
    }

    public function objectType(): string { return $this->objectType; }
    public function objectLabel(): string { return $this->objectLabel; }
    public function detail(): string { return $this->detail; }
    public function scope(): PermissionScope { return $this->scope; }
    /** @return list<PermissionOperation> */
    public function operations(): array { return $this->operations; }
    /** @return array<string, mixed> */
    public function condition(): array { return $this->condition; }
    public function source(): string { return $this->source; }
    public function confidence(): string { return $this->confidence; }

    /** Kanonische Transportform (z. B. über App-Grenzen per Array/JSON). */
    public function toArray(): array {
        return [
            'object_type' => $this->objectType,
            'object_label' => $this->objectLabel,
            'detail' => $this->detail,
            'scope' => $this->scope->value,
            'operations' => array_map(static fn(PermissionOperation $operation): string => $operation->value, $this->operations),
            'condition' => $this->condition,
            'source' => $this->source,
            'confidence' => $this->confidence,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self {
        $scope = PermissionScope::fromString((string)($data['scope'] ?? ''));
        if ($scope === null) {
            throw new InvalidArgumentException('Unbekannter Geltungsbereich in der Berechtigungszeile.');
        }
        $operations = [];
        foreach ((array)($data['operations'] ?? []) as $operation) {
            $parsed = PermissionOperation::fromString((string)$operation);
            if ($parsed === null) {
                throw new InvalidArgumentException('Unbekannte Operation in der Berechtigungszeile.');
            }
            $operations[] = $parsed;
        }
        return new self(
            (string)($data['object_type'] ?? ''),
            (string)($data['object_label'] ?? ''),
            (string)($data['detail'] ?? ''),
            $scope,
            $operations,
            is_array($data['condition'] ?? null) ? $data['condition'] : [],
            (string)($data['source'] ?? ''),
            (string)($data['confidence'] ?? ''),
        );
    }
}
