<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$options = parseOptions(array_slice($argv, 1));
$appId = $options['app-id'] ?? '';
$appNamespace = $options['app-namespace'] ?? '';
$target = $options['target'] ?? '';
$explicitBrowserTarget = $options['browser-target'] ?? '';
$composerBinary = $options['composer-bin'] ?? 'composer';
$component = $options['component'] ?? 'all';

if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $appId)) {
    fail('Ungültige App-ID.');
}
if ($component !== 'pdfjs' && !preg_match('/^[A-Z][A-Za-z0-9]{1,63}$/', $appNamespace)) {
    fail('Ungültiger App-Namespace.');
}
if ($target === '' || $target[0] !== '/') {
    fail('Das Bundle-Ziel muss ein absoluter Pfad sein.');
}
if (file_exists($target)) {
    fail('Das Bundle-Ziel existiert bereits und wird nicht überschrieben.');
}
if ($explicitBrowserTarget !== '' && $explicitBrowserTarget[0] !== '/') {
    fail('Das Browser-Ziel muss ein absoluter Pfad sein.');
}
if ($explicitBrowserTarget !== '' && file_exists($explicitBrowserTarget)) {
    fail('Das Browser-Ziel existiert bereits und wird nicht überschrieben.');
}
if ($composerBinary === '' || str_contains($composerBinary, "\0")) {
    fail('Das Composer-Binary ist ungültig.');
}
if (!in_array($component, ['all', 'browser', 'pdfjs'], true)) {
    fail('Die Bundle-Komponente muss all, browser oder pdfjs sein.');
}
if (in_array($component, ['browser', 'pdfjs'], true) && $explicitBrowserTarget !== '') {
    fail('Dieser Build verwendet target direkt und akzeptiert kein separates Browser-Ziel.');
}

$browserPackage = $root . '/packages/browser';
$browserManifest = readJson($browserPackage . '/package.json');

if ($component === 'browser') {
    if (!mkdir($target, 0775, true) && !is_dir($target)) {
        fail('Browser-Bundle-Verzeichnis konnte nicht angelegt werden: ' . $target);
    }
    writeBrowserBundle($browserPackage, $target, $appNamespace, $appId);
    writeFile($target . '/LICENSE', readRequired($root . '/LICENSE'));
    $lock = [
        'schema' => 1,
        'component' => 'browser',
        'app_id' => $appId,
        'app_namespace' => $appNamespace,
        'browser_global' => 'window.OCA.' . $appNamespace . '.Shared',
        'packages' => [
            'browser' => [
                'name' => $browserManifest['name'] ?? null,
                'version' => $browserManifest['version'] ?? null,
                'sha256' => directoryDigest($browserPackage),
            ],
        ],
    ];
    writeFile($target . '/flz-shared.lock.json', json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    echo 'Built isolated browser bundle for ' . $appId . "\n";
    exit(0);
}

if ($component === 'pdfjs') {
    buildPdfjsBundle($root . '/packages/pdfjs', $target, $appId);
    exit(0);
}

$phpPackage = $root . '/packages/php-runtime';
$phpManifest = readJson($phpPackage . '/composer.json');
$phpVersion = trim(readRequired($phpPackage . '/VERSION'));
$phpTarget = $target . '/php/src';
$browserTarget = $explicitBrowserTarget !== '' ? $explicitBrowserTarget : $target . '/browser';
foreach ([$phpTarget . '/Controller', $phpTarget . '/Model', $phpTarget . '/Service', $browserTarget] as $directory) {
    if (!mkdir($directory, 0775, true) && !is_dir($directory)) {
        fail('Bundle-Verzeichnis konnte nicht angelegt werden: ' . $directory);
    }
}

$prefix = 'OCA\\' . $appNamespace . '\\Vendor\\Filzmann\\Shared';
$phpSourceIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($phpPackage . '/src', FilesystemIterator::SKIP_DOTS)
);
$phpSources = [];
foreach ($phpSourceIterator as $phpFile) {
    if ($phpFile->isFile()) {
        $phpSources[] = str_replace('\\', '/', substr($phpFile->getPathname(), strlen($phpPackage . '/src') + 1));
    }
}
sort($phpSources, SORT_STRING);
foreach ($phpSources as $relative) {
    $destination = $phpTarget . '/' . $relative;
    $parent = dirname($destination);
    if (!is_dir($parent) && !mkdir($parent, 0775, true) && !is_dir($parent)) {
        fail('Bundle-Verzeichnis konnte nicht angelegt werden: ' . $parent);
    }
    $source = readRequired($phpPackage . '/src/' . $relative);
    $source = str_replace('namespace Filzmann\\Shared\\', 'namespace ' . $prefix . '\\', $source);
    writeFile($destination, $source);
}

$consumerComposer = [
    'name' => $appId . '/flz-shared-runtime-bundle',
    'description' => 'Generated app-local FLZ shared runtime bundle.',
    'type' => 'library',
    'license' => 'AGPL-3.0-or-later',
    'require' => [
        'php' => '>=8.3',
    ],
    'autoload' => [
        'psr-4' => [
            $prefix . '\\' => 'src/',
        ],
    ],
    'config' => [
        'autoloader-suffix' => $appNamespace . 'FlzShared' . substr(hash('sha256', $appId . ':' . $phpVersion), 0, 16),
    ],
];
writeFile(
    $target . '/php/composer.json',
    json_encode($consumerComposer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
);
runComposer($composerBinary, $target . '/php');

writeBrowserBundle($browserPackage, $browserTarget, $appNamespace, $appId);

writeFile($target . '/LICENSE', readRequired($root . '/LICENSE'));
$lock = [
    'schema' => 1,
    'app_id' => $appId,
    'app_namespace' => $appNamespace,
    'php_namespace' => $prefix,
    'browser_global' => 'window.OCA.' . $appNamespace . '.Shared',
    'packages' => [
        'php' => [
            'name' => $phpManifest['name'] ?? null,
            'version' => $phpVersion,
            'sha256' => directoryDigest($phpPackage),
        ],
        'browser' => [
            'name' => $browserManifest['name'] ?? null,
            'version' => $browserManifest['version'] ?? null,
            'sha256' => directoryDigest($browserPackage),
        ],
    ],
];
writeFile($target . '/flz-shared.lock.json', json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

echo 'Built isolated bundle for ' . $appId . "\n";

function buildPdfjsBundle(string $pdfjsPackage, string $target, string $appId): void
{
    $manifest = readJson($pdfjsPackage . '/dist-manifest.json');
    $packageManifest = readJson($pdfjsPackage . '/package.json');
    $lockManifest = readJson($pdfjsPackage . '/package-lock.json');

    $version = $manifest['version'] ?? null;
    if (($manifest['schema'] ?? null) !== 1 || ($manifest['component'] ?? null) !== 'pdfjs'
        || ($manifest['dist_root'] ?? null) !== 'dist' || !is_string($version) || $version === '') {
        fail('Ungültiges PDF.js-Dist-Manifest.');
    }
    if (($manifest['purl'] ?? null) !== 'pkg:npm/pdfjs-dist@' . $version) {
        fail('PDF.js-PURL ist nicht versionsgepinnt.');
    }
    if (($packageManifest['dependencies']['pdfjs-dist'] ?? null) !== $version) {
        fail('package.json pinnt pdfjs-dist nicht exakt auf die Manifestversion.');
    }
    $locked = $lockManifest['packages']['node_modules/pdfjs-dist'] ?? null;
    if (!is_array($locked) || ($locked['version'] ?? null) !== $version
        || !is_string($locked['integrity'] ?? null) || !str_starts_with($locked['integrity'], 'sha512-')) {
        fail('package-lock.json pinnt pdfjs-dist nicht mit sha512-Integrität.');
    }

    $dist = $pdfjsPackage . '/dist';
    $expectedTree = $manifest['tree_sha256'] ?? null;
    $expectedCount = $manifest['file_count'] ?? null;
    if (!is_string($expectedTree) || !preg_match('/^[a-f0-9]{64}$/', $expectedTree)
        || !is_int($expectedCount) || $expectedCount < 1) {
        fail('PDF.js-Dist-Manifest enthält keinen gültigen Baumhash.');
    }
    if (treeDigest($dist) !== $expectedTree || countTreeFiles($dist) !== $expectedCount) {
        fail('Die zentrale PDF.js-Quelle stimmt nicht mit dem gepinnten Dist-Manifest überein.');
    }

    if (!mkdir($target, 0775, true) && !is_dir($target)) {
        fail('PDF.js-Bundle-Verzeichnis konnte nicht angelegt werden: ' . $target);
    }
    copyTree($dist, $target);
    if (treeDigest($target) !== $expectedTree || countTreeFiles($target) !== $expectedCount) {
        fail('Das erzeugte PDF.js-Bundle stimmt nicht mit dem gepinnten Dist-Manifest überein.');
    }
    echo 'Built pinned pdfjs vendor bundle for ' . $appId . ' (' . $manifest['purl'] . ", tree {$expectedTree})\n";
}

function copyTree(string $source, string $destination): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($iterator as $entry) {
        $relative = substr($entry->getPathname(), strlen($source) + 1);
        $targetPath = $destination . '/' . $relative;
        if ($entry->isDir()) {
            if (!is_dir($targetPath) && !mkdir($targetPath, 0775, true) && !is_dir($targetPath)) {
                fail('PDF.js-Bundle-Verzeichnis konnte nicht angelegt werden: ' . $targetPath);
            }
        } elseif ($entry->isFile()) {
            if (copy($entry->getPathname(), $targetPath) === false) {
                fail('PDF.js-Bundle-Datei konnte nicht kopiert werden: ' . $relative);
            }
        } else {
            fail('PDF.js-Quelle enthält keine reguläre Datei: ' . $relative);
        }
    }
}

/** @return list<string> */
function treeFiles(string $directory): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            fail('Der Baum enthält keine reguläre Datei: ' . $file->getPathname());
        }
        $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
    }
    sort($files, SORT_STRING);
    return $files;
}

function countTreeFiles(string $directory): int
{
    return count(treeFiles($directory));
}

function treeDigest(string $directory): string
{
    $hash = hash_init('sha256');
    foreach (treeFiles($directory) as $file) {
        hash_update($hash, $file . "\0");
        if (!hash_update_file($hash, $directory . '/' . $file)) {
            fail('Datei kann nicht gehasht werden: ' . $directory . '/' . $file);
        }
    }
    return hash_final($hash);
}

/** @return array<string, string> */
function parseOptions(array $arguments): array {
    $options = [];
    foreach ($arguments as $argument) {
        if (!str_starts_with($argument, '--') || !str_contains($argument, '=')) {
            fail('Optionen müssen als --name=wert angegeben werden.');
        }
        [$name, $value] = explode('=', substr($argument, 2), 2);
        $options[$name] = $value;
    }
    return $options;
}

/** @return array<string, mixed> */
function readJson(string $path): array {
    $decoded = json_decode(readRequired($path), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        fail('Ungültiges JSON: ' . $path);
    }
    return $decoded;
}

function readRequired(string $path): string {
    $content = @file_get_contents($path);
    if ($content === false) {
        fail('Quellbestandteil fehlt: ' . $path);
    }
    return $content;
}

function writeFile(string $path, string $content): void {
    if (@file_put_contents($path, $content) === false) {
        fail('Bundle-Datei konnte nicht geschrieben werden: ' . $path);
    }
}

function writeBrowserBundle(string $browserPackage, string $browserTarget, string $appNamespace, string $appId): void
{
    foreach (['api-client.js', 'model.js', 'repository.js', 'ui.js', 'overlay.js', 'l10n.js', 'pdfjs-loader.js', 'tabs.js', 'app-shell.js', 'components.js'] as $file) {
        $source = readRequired($browserPackage . '/src/' . $file);
        $source = str_replace('__APP_NAMESPACE__', $appNamespace, $source);
        $source = str_replace('__APP_ID__', $appId, $source);
        writeFile($browserTarget . '/' . $file, $source);
    }
}

function directoryDigest(string $directory): string {
    $entries = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
        $entries[$relative] = hash_file('sha256', $file->getPathname());
    }
    ksort($entries);
    return hash('sha256', json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function runComposer(string $composerBinary, string $workingDirectory): void {
    $command = [
        $composerBinary,
        'dump-autoload',
        '--no-dev',
        '--classmap-authoritative',
        '--no-interaction',
        '--no-plugins',
        '--no-scripts',
    ];
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $workingDirectory);
    if (!is_resource($process)) {
        fail('Composer konnte für das app-lokale Bundle nicht gestartet werden.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) {
        fail('Composer-Autoloader konnte nicht erzeugt werden: ' . trim($stdout . "\n" . $stderr));
    }
}

function fail(string $message): never {
    fwrite(STDERR, $message . "\n");
    exit(1);
}
