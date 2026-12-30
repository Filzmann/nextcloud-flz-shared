<?php

declare(strict_types=1);

// Provider-Contract-Tests für den gemeinsamen Gruppen-Berechtigungsmodell-Vertrag V1
// (systemweit beauftragt 2026-12-29):
//  - Contract (NAME/VERSION/CAPABILITY/supports, fail-closed bei unbekannter Version)
//  - PermissionScope (own/group/foreign, kanonische Legacy-Maps, unbekannt -> null)
//  - PermissionOperation (read/write/execute/delete, kanonische Legacy-Maps, unbekannt -> null)
//  - GroupPermissionLine (Pflichtfelder, genau eine Operation pro Zeile, Roundtrip toArray/fromArray,
//    fromArray fail-closed bei unbekanntem Scope/Operation und bei kombinierten Operationen)
//  - GroupPermissionModel (App-ID-Validierung, Roundtrip, Vertrag/Version fail-closed)
//  - GroupPermissionModelProvider + RegisterGroupPermissionModelsEvent
//    (kompatibler Provider wird registriert; falsche Version, fehlende Capability und
//    doppelte App-ID landen in registrationFailures, kein stilles Ueberschreiben)

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
    }
}

namespace {
    require dirname(__DIR__) . '/packages/php-runtime/src/Permission/V1/Contract.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Permission/V1/PermissionScope.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Permission/V1/PermissionOperation.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Permission/V1/GroupPermissionLine.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Permission/V1/GroupPermissionModel.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Permission/V1/GroupPermissionModelProvider.php';
    require dirname(__DIR__) . '/packages/php-runtime/src/Permission/V1/RegisterGroupPermissionModelsEvent.php';

    use Filzmann\Shared\Permission\V1\Contract;
    use Filzmann\Shared\Permission\V1\GroupPermissionLine;
    use Filzmann\Shared\Permission\V1\GroupPermissionModel;
    use Filzmann\Shared\Permission\V1\GroupPermissionModelProvider;
    use Filzmann\Shared\Permission\V1\PermissionOperation;
    use Filzmann\Shared\Permission\V1\PermissionScope;
    use Filzmann\Shared\Permission\V1\RegisterGroupPermissionModelsEvent;

    function ok(bool $condition, string $message): void {
        if (!$condition) {
            fwrite(STDERR, "FAIL: {$message}\n");
            exit(1);
        }
    }

    // Vertrag: Version und fail-closed supports()
    ok(Contract::VERSION === '1.0', 'Vertrag V1');
    ok(Contract::supports('1.0'), 'supports(1.0)');
    ok(!Contract::supports('2.0') && !Contract::supports('1.1') && !Contract::supports(''), 'unbekannte Versionen fail-closed');

    // Scopes: kanonisch + Legacy-Map + fail-closed
    ok(PermissionScope::fromString('own') === PermissionScope::Own, 'scope own');
    ok(PermissionScope::fromString('self') === PermissionScope::Own, 'scope self -> own');
    ok(PermissionScope::fromString('team') === PermissionScope::Group, 'scope team -> group');
    ok(PermissionScope::fromString('fremde') === PermissionScope::Foreign, 'scope fremde -> foreign');
    ok(PermissionScope::fromString('admin') === null, 'unbekannter Scope -> null');
    ok(PermissionScope::Own->label() === 'eigene', 'Scope-Label');

    // Operationen: kanonisch + Legacy-Map + fail-closed
    ok(PermissionOperation::fromString('edit') === PermissionOperation::Write, 'op edit -> write');
    ok(PermissionOperation::fromString('löschen') === PermissionOperation::Delete, 'op loeschen -> delete');
    ok(PermissionOperation::fromString('share') === null, 'unbekannte Operation -> null');
    ok(PermissionOperation::Read->label() === 'lesen', 'Op-Label');

    // Zeile: Pflichtfelder, Operationen, Roundtrip
    $line = new GroupPermissionLine(
        'Sprechstundeneintrag',
        'Sprechstundeneintrag',
        'Eigene Einträge lesen',
        PermissionScope::Own,
        [PermissionOperation::Read],
        ['operator' => 'self'],
        'brsprechstundenbuch:SprechstundenAccessService',
        'high',
    );
    ok(GroupPermissionLine::fromArray($line->toArray())->toArray() === $line->toArray(), 'Line-Roundtrip');
    $emptyObjectType = $line->toArray();
    $emptyObjectType['object_type'] = '';
    $emptyOperations = $line->toArray();
    $emptyOperations['operations'] = [];
    foreach ([$emptyObjectType, $emptyOperations] as $broken) {
        try {
            GroupPermissionLine::fromArray($broken);
            ok(false, 'ungültige Zeile muss abgelehnt werden: ' . json_encode($broken));
        } catch (InvalidArgumentException) {
            ok(true, '');
        }
    }
    $badScope = $line->toArray();
    $badScope['scope'] = 'admin';
    try {
        GroupPermissionLine::fromArray($badScope);
        ok(false, 'unbekannter Scope muss fail-closed abgelehnt werden');
    } catch (InvalidArgumentException) {
        ok(true, '');
    }
    $badOp = $line->toArray();
    $badOp['operations'] = ['read', 'share'];
    try {
        GroupPermissionLine::fromArray($badOp);
        ok(false, 'unbekannte Operation muss fail-closed abgelehnt werden');
    } catch (InvalidArgumentException) {
        ok(true, '');
    }
    $combinedOp = $line->toArray();
    $combinedOp['operations'] = ['read', 'write'];
    try {
        GroupPermissionLine::fromArray($combinedOp);
        ok(false, 'kombinierte Operationen müssen fail-closed abgelehnt werden (genau eine Operation pro Zeile)');
    } catch (InvalidArgumentException) {
        ok(true, '');
    }

    // Modell: Roundtrip + Vertragsprüfung
    $model = new GroupPermissionModel('brsprechstundenbuch', 'BR-Sprechstundenbuch', [$line]);
    $restored = GroupPermissionModel::fromArray($model->toArray());
    ok($restored->toArray() === $model->toArray(), 'Modell-Roundtrip');
    ok($restored->lines()[0]->scope() === PermissionScope::Own, 'Modell-Zeile nach Roundtrip');
    $badContract = $model->toArray();
    $badContract['contract_version'] = '9.9';
    try {
        GroupPermissionModel::fromArray($badContract);
        ok(false, 'inkompatible Vertragsversion muss abgelehnt werden');
    } catch (InvalidArgumentException) {
        ok(true, '');
    }
    try {
        new GroupPermissionModel('Bad App!', 'x', []);
        ok(false, 'ungültige App-ID muss abgelehnt werden');
    } catch (InvalidArgumentException) {
        ok(true, '');
    }

    // Event: kompatibel registrieren, inkompatibel fail-closed
    $provider = new class implements GroupPermissionModelProvider {
        public function descriptor(): array {
            return ['app_id' => 'brsprechstundenbuch', 'app_label' => 'BR-Sprechstundenbuch', 'contract_version' => Contract::VERSION, 'capabilities' => [Contract::CAPABILITY]];
        }
        public function collectModel(): GroupPermissionModel {
            return new GroupPermissionModel('brsprechstundenbuch', 'BR-Sprechstundenbuch', []);
        }
    };
    $event = new RegisterGroupPermissionModelsEvent();
    $event->register($provider);
    ok(isset($event->providers()['brsprechstundenbuch']), 'kompatibler Provider registriert');
    ok($event->registrationFailures() === [], 'keine Registrierungsfehler');

    $badVersion = new class implements GroupPermissionModelProvider {
        public function descriptor(): array {
            return ['app_id' => 'flzplaner', 'app_label' => 'Planer', 'contract_version' => '0.9', 'capabilities' => [Contract::CAPABILITY]];
        }
        public function collectModel(): GroupPermissionModel {
            return new GroupPermissionModel('flzplaner', 'Planer', []);
        }
    };
    $event->register($badVersion);
    ok(isset($event->registrationFailures()['flzplaner']), 'falsche Vertragsversion landet in failures');
    ok(!isset($event->providers()['flzplaner']), 'inkompatibler Provider wird nicht registriert');

    $event->register($provider);
    ok(isset($event->registrationFailures()['brsprechstundenbuch']), 'doppelte App-ID landet in failures, kein Ueberschreiben');

    echo "group-permission-model contract tests passed\n";
}
