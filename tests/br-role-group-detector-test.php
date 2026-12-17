<?php

declare(strict_types=1);

// Unit-Tests für Filzmann\Shared\Service\BrRoleGroupDetector.
// Invariante: Vorhandene passende BR-Rollen-Gruppen werden erkannt und
// wiederverwendet (Priorität: übergebene Vertrags-Gruppe, dann Namensabgleich
// in natürlicher Sortierung), damit keine Duplikate angelegt werden.

namespace OCP {
    interface IGroup {
        public function getGID(): string;
    }
    interface IGroupManager {
        /** @return list<IGroup> */
        public function search(string $search = '', ?int $limit = null, ?int $offset = null): array;
        public function groupExists(string $gid): bool;
    }
}

namespace {
    require dirname(__DIR__) . '/packages/php-runtime/src/Service/BrRoleGroupDetector.php';

    use Filzmann\Shared\Service\BrRoleGroupDetector;
    use OCP\IGroup;
    use OCP\IGroupManager;

    function assertSameValue($expected, $actual, string $message): void {
        if ($expected !== $actual) {
            fwrite(STDERR, $message . "\nExpected: " . var_export($expected, true) . "\nActual:   " . var_export($actual, true) . "\n");
            exit(1);
        }
    }

    final class FakeGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string {
            return $this->gid;
        }
    }

    final class FakeGroupManager implements IGroupManager {
        /** @param list<string> $groups */
        public function __construct(private array $groups) {}
        public function search(string $search = '', ?int $limit = null, ?int $offset = null): array {
            return array_map(static fn(string $gid): IGroup => new FakeGroup($gid), $this->groups);
        }
        public function groupExists(string $gid): bool {
            return in_array($gid, $this->groups, true);
        }
    }

    // Beide Duplikat-Varianten vorhanden: natürlicher Sortierung nach gewinnt
    // "Betriebsrat*" vor "BR-*", der Vorsitzende-Treffer ist eindeutig.
    $groups = ['BR-Mitglieder', 'BR-Vorsitzende', 'BR-Stellvertreter', 'Betriebsrat', 'Betriebsrat-Vorsitzende', 'Betriebsrat-Stellvertreter', 'ASN-C', 'Bereich-Nordost'];
    $detector = new BrRoleGroupDetector(new FakeGroupManager($groups));

    assertSameValue(
        ['Betriebsrat', 'Betriebsrat-Vorsitzende', 'Betriebsrat-Stellvertreter'],
        array_values($detector->detect()),
        'Detection must prefer naturally sorted name matches and skip unrelated groups.',
    );
    assertSameValue(
        ['member' => 'Betriebsrat', 'chair' => 'Betriebsrat-Vorsitzende', 'deputy' => 'Betriebsrat-Stellvertreter'],
        $detector->detect(),
        'Detection must map roles to detected groups.',
    );

    // Übergebene Vertrags-Gruppe hat Vorrang, sofern sie existiert.
    $preferred = $detector->detect([
        'member' => 'BR-Mitglieder',
        'chair' => 'BR-Vorsitzende',
        'deputy' => 'BR-Stellvertreter',
    ]);
    assertSameValue(
        ['member' => 'BR-Mitglieder', 'chair' => 'BR-Vorsitzende', 'deputy' => 'BR-Stellvertreter'],
        $preferred,
        'Existing preferred groups from the organization contract must win.',
    );

    // Nicht existierende Vertrags-Gruppe wird ignoriert, Namensabgleich greift.
    $mixed = $detector->detect(['chair' => 'NichtVorhanden']);
    assertSameValue('Betriebsrat-Vorsitzende', $mixed['chair'], 'Missing preferred group must fall back to name match.');

    // Kandidaten: organization zuerst, dann name-match, ohne Dubletten.
    $candidates = $detector->candidates(['member' => 'BR-Mitglieder']);
    assertSameValue('BR-Mitglieder', $candidates['member'][0]['group_id'], 'Preferred candidate must be first.');
    assertSameValue('organization', $candidates['member'][0]['detected_via'], 'Preferred candidate must be marked as organization.');
    assertSameValue('Betriebsrat', $candidates['member'][1]['group_id'], 'Name match must follow.');
    assertSameValue('name-match', $candidates['member'][1]['detected_via'], 'Name match must be marked as name-match.');
    assertSameValue(2, count($candidates['member']), 'Candidates must not contain duplicates.');
    assertSameValue('Betriebsrat-Vorsitzende', $candidates['chair'][0]['group_id'], 'Chair candidate must match the chair pattern, naturally sorted first.');
    assertSameValue(['Betriebsrat-Vorsitzende', 'BR-Vorsitzende'], array_column($candidates['chair'], 'group_id'), 'All chair name matches must be listed as candidates.');

    // resolveOrDefault: erkannt vor Default.
    $resolved = $detector->resolveOrDefault([], ['member' => 'BR-Mitglieder', 'chair' => 'BR-Vorsitzende', 'deputy' => 'BR-Stellvertreter']);
    assertSameValue('Betriebsrat', $resolved['member'], 'Detected group must win over the default.');

    // Nichts vorhanden: Defaults greifen, Rollen ohne Default bleiben leer.
    $emptyDetector = new BrRoleGroupDetector(new FakeGroupManager(['ASN-C']));
    assertSameValue([], $emptyDetector->detect(), 'No matching groups must yield an empty detection.');
    $fallback = $emptyDetector->resolveOrDefault([], ['member' => 'BR-Mitglieder']);
    assertSameValue('BR-Mitglieder', $fallback['member'], 'Default must be used when nothing is detected.');
    assertSameValue('', $fallback['chair'], 'Roles without detection and default must stay empty.');

    echo "BrRoleGroupDetector tests passed\n";
}
