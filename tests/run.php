<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$buildScript = $root . '/scripts/build-app-bundle.php';

if (!is_file($buildScript)) {
    throw new RuntimeException('Der app-isolierende Bundle-Build fehlt.');
}

$temporaryRoot = sys_get_temp_dir() . '/flz-shared-test-' . bin2hex(random_bytes(8));
$first = $temporaryRoot . '/first';
$second = $temporaryRoot . '/second';
$separate = $temporaryRoot . '/separate';
$separateBrowser = $temporaryRoot . '/separate-browser';
$browserOnlySource = $temporaryRoot . '/browser-only-source';
$browserOnlyFirst = $temporaryRoot . '/calendar-browser-first';
$browserOnlySecond = $temporaryRoot . '/calendar-browser-second';

try {
    foreach ([$first, $second] as $target) {
        $command = [
            PHP_BINARY,
            $buildScript,
            '--app-id=flzurlaub',
            '--app-namespace=FlzUrlaub',
            '--target=' . $target,
        ];
        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root);
        if (!is_resource($process)) {
            throw new RuntimeException('Der Bundle-Build konnte nicht gestartet werden.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0) {
            throw new RuntimeException("Der Bundle-Build ist fehlgeschlagen: {$stdout}{$stderr}");
        }
    }

    $firstFiles = bundleFiles($first);
    $secondFiles = bundleFiles($second);
    if ($firstFiles !== $secondFiles) {
        throw new RuntimeException('Zwei Builds derselben Eingabe sind nicht bytegleich.');
    }

    foreach ([
        'php/vendor/autoload.php',
        'php/composer.json',
        'php/src/Controller/ApiResponder.php',
        'php/src/Model/ModelApiTrait.php',
        'php/src/Service/AppLogger.php',
        'php/src/AdminAccess/TemporaryAdminAccessService.php',
        'php/src/Html/AllowlistHtmlSanitizer.php',
        'php/src/Ui/AdminAccessOverlay.php',
        'php/src/AdminAccess/DbTemporaryAdminAccessRepository.php',
        'php/src/AdminAccess/TemporaryAdminAccessController.php',
        'php/src/SuiteNavigation/SuiteMenuReader.php',
        'php/src/SuiteNavigation/StandaloneNavigationListener.php',
        'php/src/Event/DemoContentStateChangedEvent.php',
        'php/src/DemoContent/DemoContentPackInterface.php',
        'php/src/Service/DemoAccountProvisioningService.php',
        'browser/api-client.js',
        'browser/model.js',
        'browser/repository.js',
        'browser/ui.js',
        'browser/overlay.js',
        'browser/l10n.js',
        'browser/pdfjs-loader.js',
        'browser/tabs.js',
        'LICENSE',
        'flz-shared.lock.json',
    ] as $required) {
        if (!array_key_exists($required, $firstFiles)) {
            throw new RuntimeException('Gebündelte Laufzeitdatei fehlt: ' . $required);
        }
    }

    $phpSource = $firstFiles['php/src/Model/ModelApiTrait.php'];
    if (!str_contains($phpSource, 'namespace OCA\\FlzUrlaub\\Vendor\\Filzmann\\Shared\\Model;')) {
        throw new RuntimeException('Der PHP-Namespace ist nicht app-spezifisch isoliert.');
    }

    $browserSource = implode("\n", array_intersect_key($firstFiles, array_flip([
        'browser/api-client.js',
        'browser/model.js',
        'browser/repository.js',
        'browser/ui.js',
        'browser/overlay.js',
        'browser/l10n.js',
        'browser/pdfjs-loader.js',
        'browser/tabs.js',
    ])));
    if (!str_contains($browserSource, 'window.OCA.FlzUrlaub.Shared')) {
        throw new RuntimeException('Der Browser-Namespace ist nicht app-spezifisch isoliert.');
    }
    $l10nSource = $firstFiles['browser/l10n.js'];
    if (!str_contains($l10nSource, "const appId = 'flzurlaub';") || str_contains($l10nSource, '__APP_ID__')) {
        throw new RuntimeException('Die App-ID ist im gebündelten l10n-Modul nicht app-spezifisch ersetzt.');
    }
    if (!str_contains($l10nSource, 'window.FlzUrlaub.l10n = l10n;')) {
        throw new RuntimeException('Das bewahrte App-Global window.<NS>.l10n fehlt im gebündelten l10n-Modul.');
    }
    $pdfjsSource = $firstFiles['browser/pdfjs-loader.js'];
    if (!str_contains($pdfjsSource, "linkTo('flzurlaub', `js/vendor/pdfjs/") || str_contains($pdfjsSource, '__APP_ID__')) {
        throw new RuntimeException('Die App-ID ist im gebündelten pdfjs-loader nicht app-spezifisch ersetzt.');
    }

    foreach ($firstFiles as $path => $content) {
        if (str_contains($content, 'LocalBase')) {
            throw new RuntimeException('Die gebaute Laufzeitkopie enthält weiterhin LocalBase: ' . $path);
        }
    }

    $lock = json_decode($firstFiles['flz-shared.lock.json'], true, flags: JSON_THROW_ON_ERROR);
    if (($lock['schema'] ?? null) !== 1 || ($lock['app_id'] ?? null) !== 'flzurlaub') {
        throw new RuntimeException('Der Bundle-Lock beschreibt die Ziel-App nicht stabil.');
    }
    if (($lock['packages']['php']['name'] ?? null) !== 'filzmann/shared-runtime'
        || ($lock['packages']['browser']['name'] ?? null) !== '@filzmann/shared-browser') {
        throw new RuntimeException('Der Bundle-Lock enthält nicht beide Quellpakete.');
    }
    foreach (['php', 'browser'] as $package) {
        $digest = (string)($lock['packages'][$package]['sha256'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $digest)) {
            throw new RuntimeException('Quellpaket-Digest fehlt: ' . $package);
        }
    }

    $separateCommand = [
        PHP_BINARY,
        $buildScript,
        '--app-id=flzurlaub',
        '--app-namespace=FlzUrlaub',
        '--target=' . $separate,
        '--browser-target=' . $separateBrowser,
    ];
    $process = proc_open($separateCommand, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) {
        throw new RuntimeException('Der getrennte Browser-Build konnte nicht gestartet werden.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) {
        throw new RuntimeException("Der getrennte Browser-Build ist fehlgeschlagen: {$stdout}{$stderr}");
    }
    if (is_dir($separate . '/browser') || !is_file($separateBrowser . '/api-client.js')) {
        throw new RuntimeException('Ein explizites Browser-Ziel wird nicht getrennt erzeugt.');
    }

    mkdir($browserOnlySource . '/scripts', 0775, true);
    copy($buildScript, $browserOnlySource . '/scripts/build-app-bundle.php');
    copy($root . '/LICENSE', $browserOnlySource . '/LICENSE');
    copyTree($root . '/packages/browser', $browserOnlySource . '/packages/browser');

    foreach ([$browserOnlyFirst, $browserOnlySecond] as $browserOnlyTarget) {
        $browserOnlyCommand = [
            PHP_BINARY,
            $browserOnlySource . '/scripts/build-app-bundle.php',
            '--component=browser',
            '--app-id=flzcalendar',
            '--app-namespace=FlzCalendar',
            '--target=' . $browserOnlyTarget,
        ];
        $process = proc_open($browserOnlyCommand, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $browserOnlySource);
        if (!is_resource($process)) {
            throw new RuntimeException('Der reine Browser-Build konnte nicht gestartet werden.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0) {
            throw new RuntimeException("Der reine Browser-Build ist fehlgeschlagen: {$stdout}{$stderr}");
        }
    }
    $browserOnlyFiles = bundleFiles($browserOnlyFirst);
    if ($browserOnlyFiles !== bundleFiles($browserOnlySecond)) {
        throw new RuntimeException('Zwei reine Browser-Builds derselben Eingabe sind nicht bytegleich.');
    }
    foreach (['api-client.js', 'model.js', 'repository.js', 'ui.js', 'overlay.js', 'LICENSE', 'flz-shared.lock.json'] as $required) {
        if (!array_key_exists($required, $browserOnlyFiles)) {
            throw new RuntimeException('Datei im reinen Browser-Build fehlt: ' . $required);
        }
    }
    foreach ($browserOnlyFiles as $path => $content) {
        if (str_starts_with($path, 'php/')) {
            throw new RuntimeException('Der reine Browser-Build enthält unerwartet PHP: ' . $path);
        }
    }
    $browserOnlyLock = json_decode($browserOnlyFiles['flz-shared.lock.json'], true, flags: JSON_THROW_ON_ERROR);
    if (($browserOnlyLock['component'] ?? null) !== 'browser'
        || ($browserOnlyLock['app_id'] ?? null) !== 'flzcalendar'
        || ($browserOnlyLock['browser_global'] ?? null) !== 'window.OCA.FlzCalendar.Shared'
        || array_keys($browserOnlyLock['packages'] ?? []) !== ['browser']) {
        throw new RuntimeException('Der reine Browser-Lock beschreibt Ziel und Paket nicht eindeutig.');
    }
    $browserOnlyRuntimeCommand = [
        'node',
        $root . '/tests/browser-runtime.mjs',
        $browserOnlyFirst,
        'FlzCalendar',
        'flzcalendar',
    ];
    $process = proc_open($browserOnlyRuntimeCommand, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) {
        throw new RuntimeException('Der reine Browser-Laufzeitvertrag konnte nicht gestartet werden.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) {
        throw new RuntimeException("Der reine Browser-Laufzeitvertrag ist fehlgeschlagen: {$stdout}{$stderr}");
    }

    if (array_key_exists('php/autoload.php', $firstFiles)) {
        throw new RuntimeException('Ein paralleler handgeschriebener PHP-Autoloader ist unzulässig.');
    }
    require $first . '/php/vendor/autoload.php';
    $modelClass = 'OCA\\FlzUrlaub\\Vendor\\Filzmann\\Shared\\Model\\ModelApiTrait';
    if (!trait_exists($modelClass)) {
        throw new RuntimeException('Der isolierte Composer-Autoloader löst das Modelltrait nicht auf.');
    }

    $browserCommand = [
        'node',
        $root . '/tests/browser-runtime.mjs',
        $first . '/browser',
        'FlzUrlaub',
        'flzurlaub',
    ];
    $process = proc_open($browserCommand, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) {
        throw new RuntimeException('Der Browser-Laufzeitvertrag konnte nicht gestartet werden.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) {
        throw new RuntimeException("Der Browser-Laufzeitvertrag ist fehlgeschlagen: {$stdout}{$stderr}");
    }

    // Kategorie-A-Drittpaket pdfjs-dist: zentrale gepinnte Quelle und deterministischer App-Build.
    $pdfjsPackage = $root . '/packages/pdfjs';
    $pdfjsManifest = json_decode((string)file_get_contents($pdfjsPackage . '/dist-manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    if (($pdfjsManifest['purl'] ?? null) !== 'pkg:npm/pdfjs-dist@6.2.108'
        || ($pdfjsManifest['tree_sha256'] ?? null) !== '1cc5509c014455bf3888eeb413f44e99d2b7a724d0cce8c852b4758e7229a56b'
        || ($pdfjsManifest['file_count'] ?? null) !== 202) {
        throw new RuntimeException('Das zentrale PDF.js-Dist-Manifest ist nicht gepinnt.');
    }
    $pdfjsPackageJson = json_decode((string)file_get_contents($pdfjsPackage . '/package.json'), true, flags: JSON_THROW_ON_ERROR);
    if (($pdfjsPackageJson['dependencies']['pdfjs-dist'] ?? null) !== '6.2.108') {
        throw new RuntimeException('package.json pinnt pdfjs-dist nicht exakt auf 6.2.108.');
    }
    $pdfjsLock = json_decode((string)file_get_contents($pdfjsPackage . '/package-lock.json'), true, flags: JSON_THROW_ON_ERROR);
    $pdfjsLocked = $pdfjsLock['packages']['node_modules/pdfjs-dist'] ?? null;
    if (!is_array($pdfjsLocked) || ($pdfjsLocked['version'] ?? null) !== '6.2.108'
        || !str_starts_with((string)($pdfjsLocked['integrity'] ?? ''), 'sha512-')) {
        throw new RuntimeException('package-lock.json pinnt pdfjs-dist nicht mit sha512-Integrität.');
    }

    $pdfjsFirst = $temporaryRoot . '/pdfjs-first';
    $pdfjsSecond = $temporaryRoot . '/pdfjs-second';
    foreach ([$pdfjsFirst, $pdfjsSecond] as $pdfjsTarget) {
        [$status, $stdout, $stderr] = runProcess([
            PHP_BINARY,
            $buildScript,
            '--component=pdfjs',
            '--app-id=brstunden',
            '--target=' . $pdfjsTarget,
        ], $root);
        if ($status !== 0) {
            throw new RuntimeException("Der PDF.js-Bundle-Build ist fehlgeschlagen: {$stdout}{$stderr}");
        }
    }
    $pdfjsFiles = bundleFiles($pdfjsFirst);
    if ($pdfjsFiles !== bundleFiles($pdfjsSecond)) {
        throw new RuntimeException('Zwei PDF.js-Builds derselben Eingabe sind nicht bytegleich.');
    }
    if (count($pdfjsFiles) !== 202) {
        throw new RuntimeException('Der PDF.js-Build enthält nicht die gepinnte Dateizahl.');
    }
    foreach (['LICENSE', 'VERSION', 'pdf.min.mjs', 'pdf.worker.min.mjs'] as $required) {
        if (!array_key_exists($required, $pdfjsFiles)) {
            throw new RuntimeException('Datei im PDF.js-Build fehlt: ' . $required);
        }
    }
    if (treeDigestOf($pdfjsFirst) !== $pdfjsManifest['tree_sha256']) {
        throw new RuntimeException('Der PDF.js-Build stimmt nicht mit dem gepinnten Baumhash überein.');
    }
    [$status, $stdout, $stderr] = runProcess([
        PHP_BINARY,
        $buildScript,
        '--component=pdfjs',
        '--app-id=brstunden',
        '--target=' . $pdfjsFirst,
    ], $root);
    if ($status === 0 || !str_contains($stderr . $stdout, 'existiert bereits')) {
        throw new RuntimeException('Ein bestehendes PDF.js-Bundle-Ziel wurde nicht abgelehnt.');
    }

    require __DIR__ . '/admin-access-test.php';
    require __DIR__ . '/suite-navigation-test.php';
    require __DIR__ . '/allowlist-html-sanitizer-test.php';
    require __DIR__ . '/ui-admin-access-overlay-test.php';

    // Eigenständiger Prozess: eigene OCP-Stubs für IUserManager/IGroupManager/IAppConfig.
    [$demoStatus, $demoStdout, $demoStderr] = runProcess([PHP_BINARY, __DIR__ . '/demo-account-provisioning-test.php'], $root);
    if ($demoStatus !== 0) {
        throw new RuntimeException('DemoAccountProvisioningService-Test fehlgeschlagen: ' . $demoStderr . $demoStdout);
    }

    // Eigenständiger Prozess: eigene OCP-Stubs für IGroupManager/IGroup.
    [$detectorStatus, $detectorStdout, $detectorStderr] = runProcess([PHP_BINARY, __DIR__ . '/br-role-group-detector-test.php'], $root);
    if ($detectorStatus !== 0) {
        throw new RuntimeException('BrRoleGroupDetector-Test fehlgeschlagen: ' . $detectorStderr . $detectorStdout);
    }

    // Eigenständiger Prozess: Provider-Contract-Tests für den Demo-Content-Vertrag V1
    // (Event, Pack-Interface, DemoAccountProvisioningService::cleanup inkl. Negativfälle).
    [$demoContentStatus, $demoContentStdout, $demoContentStderr] = runProcess([PHP_BINARY, __DIR__ . '/demo-content-contract-test.php'], $root);
    if ($demoContentStatus !== 0) {
        throw new RuntimeException('Demo-Content-Contract-Test fehlgeschlagen: ' . $demoContentStderr . $demoContentStdout);
    }

    // Eigenständiger Prozess: Provider-Contract-Tests für den Gruppen-Berechtigungsmodell-Vertrag V1
    // (Contract, Scopes/Operationen, Zeile/Modell-Roundtrip, Registrierungs-Event inkl. Negativfälle).
    [$gpmStatus, $gpmStdout, $gpmStderr] = runProcess([PHP_BINARY, __DIR__ . '/group-permission-model-contract-test.php'], $root);
    if ($gpmStatus !== 0) {
        throw new RuntimeException('Group-Permission-Model-Contract-Test fehlgeschlagen: ' . $gpmStderr . $gpmStdout);
    }

    // Eigenständiger Prozess: Unit-Tests für TeamGroupCodec, OrganizationDefinitionSnapshot, StoredRoleList.
    [$orgStatus, $orgStdout, $orgStderr] = runProcess([PHP_BINARY, __DIR__ . '/organization-snapshot-contract-test.php'], $root);
    if ($orgStatus !== 0) {
        throw new RuntimeException('Organization-Snapshot-Contract-Test fehlgeschlagen: ' . $orgStderr . $orgStdout);
    }

    // Eigenständiger Prozess: fail-closed Tests für DpaDMarkClient und CapacityQueryClient.
    [$dpaStatus, $dpaStdout, $dpaStderr] = runProcess([PHP_BINARY, __DIR__ . '/dpa-capacity-client-test.php'], $root);
    if ($dpaStatus !== 0) {
        throw new RuntimeException('DPA-Capacity-Client-Test fehlgeschlagen: ' . $dpaStderr . $dpaStdout);
    }

    // Eigenständiger Prozess: fail-closed Test für OrganizationSnapshotClient (flz_organization-V1).
    [$oscStatus, $oscStdout, $oscStderr] = runProcess([PHP_BINARY, __DIR__ . '/organization-snapshot-client-test.php'], $root);
    if ($oscStatus !== 0) {
        throw new RuntimeException('Organization-Snapshot-Client-Test fehlgeschlagen: ' . $oscStderr . $oscStdout);
    }

    echo "flz_shared package and isolated bundle tests passed\n";
} finally {
    removeTree($temporaryRoot);
}

/** @return array{0: int, 1: string, 2: string} */
function runProcess(array $command, string $workingDirectory): array
{
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $workingDirectory);
    if (!is_resource($process)) {
        throw new RuntimeException('Der Prozess konnte nicht gestartet werden.');
    }
    fclose($pipes[0]);
    $stdout = (string)stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = (string)stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    return [proc_close($process), $stdout, $stderr];
}

function treeDigestOf(string $directory): string
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
        }
    }
    sort($files, SORT_STRING);
    $hash = hash_init('sha256');
    foreach ($files as $file) {
        hash_update($hash, $file . "\0");
        hash_update_file($hash, $directory . '/' . $file);
    }
    return hash_final($hash);
}

/** @return array<string, string> */
function bundleFiles(string $root): array {
    if (!is_dir($root)) {
        throw new RuntimeException('Bundle-Ziel fehlt: ' . $root);
    }
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        $files[$relative] = (string)file_get_contents($file->getPathname());
    }
    ksort($files);

    return $files;
}

function copyTree(string $source, string $target): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $item) {
        $relative = substr($item->getPathname(), strlen($source) + 1);
        $destination = $target . '/' . $relative;
        if ($item->isDir()) {
            if (!mkdir($destination, 0775, true) && !is_dir($destination)) {
                throw new RuntimeException('Temporäres Quellverzeichnis konnte nicht kopiert werden: ' . $destination);
            }
            continue;
        }
        $parent = dirname($destination);
        if (!is_dir($parent) && !mkdir($parent, 0775, true) && !is_dir($parent)) {
            throw new RuntimeException('Temporäres Zielverzeichnis konnte nicht angelegt werden: ' . $parent);
        }
        if (!copy($item->getPathname(), $destination)) {
            throw new RuntimeException('Temporäre Quelldatei konnte nicht kopiert werden: ' . $relative);
        }
    }
}

function removeTree(string $path): void {
    if ($path === '' || !str_starts_with($path, sys_get_temp_dir() . '/flz-shared-test-')) {
        throw new RuntimeException('Unsicheres temporäres Löschziel.');
    }
    if (!is_dir($path)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}
