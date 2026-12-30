<?php

declare(strict_types=1);

// Unit-Tests für die neutralen Organisations-/Team-Vertragsklassen:
//  - Organization\V1\TeamGroupCodec (Team-Kürzel, Gruppenpräfix-Match, Suffixe)
//  - Organization\V1\OrganizationDefinitionSnapshot (Projektion des flz_organization-V1-Snapshots)
//  - Permission\V1\StoredRoleList (JSON-Rollenlisten-Codec, fail-closed)
// Invariante: Assistenzteams sind genau die Gruppen "<präfix><kürzel>" mit
// gültigem Kürzel; Suffix-Gruppen (z. B. "-Urlaub") derselben Familie werden
// erkannt, technische Gruppen nicht.

namespace {
    require dirname(__DIR__) . '/packages/php-runtime/src/Organization/V1/TeamGroupCodec.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Organization/V1/OrganizationDefinitionSnapshot.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Permission/V1/StoredRoleList.php';

    use Filzmann\Shared\Organization\V1\OrganizationDefinitionSnapshot;
    use Filzmann\Shared\Organization\V1\TeamGroupCodec;
    use Filzmann\Shared\Permission\V1\StoredRoleList;

    function check(bool $condition, string $message): void {
        if (!$condition) {
            fwrite(STDERR, "FAIL: {$message}\n");
            exit(1);
        }
    }

    // --- TeamGroupCodec ---
    check(TeamGroupCodec::normalizeTeamCode(' AB ', 16) === 'AB', 'normalize trimt');
    check(TeamGroupCodec::normalizeTeamCode('A1', 16) === 'A1', 'Buchstaben+Ziffern erlaubt');
    check(TeamGroupCodec::isValidTeamCode('Ä7', 16), 'Umlaute erlaubt');
    check(!TeamGroupCodec::isValidTeamCode('A-B', 16), 'Bindestrich ist kein gültiges Kürzel');
    check(!TeamGroupCodec::isValidTeamCode('', 16), 'leeres Kürzel ungültig');
    check(!TeamGroupCodec::isValidTeamCode(str_repeat('A', 17), 16), 'Maximalänge greift');
    try {
        TeamGroupCodec::normalizeTeamCode('A-B', 16);
        check(false, 'normalizeTeamCode wirft bei ungültigem Kürzel');
    } catch (InvalidArgumentException) {
        check(true, 'normalizeTeamCode wirft InvalidArgumentException');
    }

    check(TeamGroupCodec::teamCodeFromGroupId('ASN-AB', 'ASN-', 16) === 'AB', 'exakte Teamgruppe');
    check(TeamGroupCodec::teamCodeFromGroupId('ASN-AB-Urlaub', 'ASN-', 16) === null, 'Suffix-Gruppe ist keine exakte Teamgruppe');
    check(TeamGroupCodec::teamCodeFromGroupId('ASN-AB-Urlaub', 'ASN-', 16, '-Urlaub') === 'AB', 'Suffix-Familie erkennt Team');
    check(TeamGroupCodec::teamCodeFromGroupId('ASN-', 'ASN-', 16) === null, 'bloßes Präfix ist kein Team');
    check(TeamGroupCodec::teamCodeFromGroupId('ASN-', 'ASN-', 16, '-Urlaub') === null, 'Präfix+Suffix ohne Kürzel ist kein Team');
    check(TeamGroupCodec::teamCodeFromGroupId('Bereich-West', 'ASN-', 16) === null, 'fremde Gruppe ist kein Team');
    check(TeamGroupCodec::teamCodeFromGroupId('ASN-AB', '', 16) === null, 'leeres Präfix matcht nie');
    check(TeamGroupCodec::teamCodeFromGroupId('ASN.AB', 'ASN.', 16) === 'AB', 'Regex-Metazeichen im Präfix werden gequotet');

    check(
        TeamGroupCodec::teamCodesFromGroupIds(['ASN-B', 'Bereich-West', 'ASN-A', 'ASN-A', 'ASN-X-Urlaub'], 'ASN-', 16) === ['A', 'B'],
        'teamCodesFromGroupIds: eindeutig, sortiert, ohne Suffix-Gruppen',
    );
    check(TeamGroupCodec::teamGroupName('ASN-', 'AB') === 'ASN-AB', 'teamGroupName');

    // --- OrganizationDefinitionSnapshot ---
    $data = [
        'teamGroupPrefix' => 'ASN-',
        'teamLabelPrefix' => 'Assistenzteam',
        'teamCodeMaxLength' => 16,
        'roles' => ['eb' => ['groupId' => 'EB', 'label' => 'Einsatzbegleitung', 'areaScoped' => true]],
        'areas' => ['west' => ['groupId' => 'Bereich-West', 'label' => 'West']],
        'hierarchy' => [],
        'organizationTeams' => [],
    ];
    $snapshot = OrganizationDefinitionSnapshot::fromArray($data);
    check($snapshot->toArray() === $data, 'Roundtrip toArray');
    check($snapshot->teamGroupPrefix() === 'ASN-', 'teamGroupPrefix');
    check($snapshot->roleKeysForGroups(['EB', 'Bereich-West']) === ['eb'], 'roleKeysForGroups');
    check($snapshot->roleGroupIds() === ['EB'], 'roleGroupIds');
    check($snapshot->roleGroupId('eb') === 'EB' && $snapshot->roleGroupId('x') === null, 'roleGroupId');
    check($snapshot->roleLabel('eb') === 'Einsatzbegleitung' && $snapshot->roleLabel('x') === 'x', 'roleLabel');
    check($snapshot->roleIsAreaScopedByGroup('EB') && !$snapshot->roleIsAreaScopedByGroup('Bereich-West'), 'roleIsAreaScopedByGroup');
    check($snapshot->normalizeTeamCode('AB') === 'AB', 'normalizeTeamCode delegiert an Codec');

    foreach ([
        ['roles' => 'x'],
        ['teamGroupPrefix' => 5],
        ['teamCodeMaxLength' => 0],
    ] as $invalid) {
        try {
            OrganizationDefinitionSnapshot::fromArray($invalid + $data);
            check(false, 'fromArray lehnt ungültige Daten ab: ' . json_encode($invalid));
        } catch (InvalidArgumentException) {
            check(true, 'fromArray wirft InvalidArgumentException');
        }
    }

    // --- StoredRoleList ---
    $allowed = ['pdl', 'deputy_pdl', 'bl'];
    $stored = StoredRoleList::encode(['deputy_pdl', 'pdl']);
    check($stored === '["deputy_pdl","pdl"]', 'encode');
    check(StoredRoleList::decode($stored, $allowed) === ['pdl', 'deputy_pdl'], 'decode sortiert nach erlaubter Reihenfolge');
    check(StoredRoleList::decode('["deputy_pdl","pdl","deputy_pdl"]', $allowed) === ['pdl', 'deputy_pdl'], 'decode dedupliziert');
    check(StoredRoleList::decode('["unknown"]', $allowed) === [], 'decode fail-closed bei unbekannter Rolle');
    check(StoredRoleList::decode('{"a":1}', $allowed) === [], 'decode fail-closed bei Objekt');
    check(StoredRoleList::decode('not json', $allowed) === [], 'decode fail-closed bei ungültigem JSON');
    check(StoredRoleList::decode('[1]', $allowed) === [], 'decode fail-closed bei Nicht-String');
    check(StoredRoleList::isValid($stored, $allowed) && !StoredRoleList::isValid('["unknown"]', $allowed) && !StoredRoleList::isValid('x', $allowed), 'isValid');

    echo "organization-snapshot-contract-test passed\n";
}
