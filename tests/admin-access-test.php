<?php

declare(strict_types=1);

// Provider-Tests für das Kategorie-A-Modul Filzmann\Shared\AdminAccess
// (app-lokaler, zeitlich begrenzter Admin-Vollzugriff nach Parent-ADR 0004).
// Invariante: Nur Grant-Manager dürfen Freigaben aktivieren/widerrufen/sehen;
// Ziel muss Nextcloud-Admin sein; Dauer 1..1440 Minuten; HTTP-Vertrag
// (status/activate/revoke, JSON-Shapes, Codes 400/403/500) bleibt stabil.

require_once __DIR__ . '/php-stubs.php';

$src = dirname(__DIR__) . '/packages/php-runtime/src/AdminAccess';
foreach ([
    'TemporaryAdminAccessDeniedException.php',
    'TemporaryAdminAccessChecker.php',
    'TemporaryAdminAccessManager.php',
    'TemporaryAdminAccessRepositoryInterface.php',
    'TemporaryAdminAccessManagerPolicy.php',
    'TemporaryAdminAccessHistoryViewerPolicy.php',
    'DbTemporaryAdminAccessRepository.php',
    'GroupTemporaryAdminAccessManagerPolicy.php',
    'TemporaryAdminAccessService.php',
    'TemporaryAdminAccessController.php',
] as $file) {
    require_once $src . '/' . $file;
}

use Filzmann\Shared\AdminAccess\DbTemporaryAdminAccessRepository;
use Filzmann\Shared\AdminAccess\GroupTemporaryAdminAccessManagerPolicy;
use Filzmann\Shared\AdminAccess\TemporaryAdminAccessController;
use Filzmann\Shared\AdminAccess\TemporaryAdminAccessDeniedException;
use Filzmann\Shared\AdminAccess\TemporaryAdminAccessHistoryViewerPolicy;
use Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use Filzmann\Shared\AdminAccess\TemporaryAdminAccessManagerPolicy;
use Filzmann\Shared\AdminAccess\TemporaryAdminAccessRepositoryInterface;
use Filzmann\Shared\AdminAccess\TemporaryAdminAccessService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

function aaAssertSame(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('AdminAccess-Test fehlgeschlagen: ' . $label . ' — erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
    }
}

function aaAssertTrue(mixed $actual, string $label): void
{
    aaAssertSame(true, $actual, $label);
}

function aaExpectException(callable $callback, string $class, string $label): void
{
    try {
        $callback();
    } catch (Throwable $error) {
        if ($error instanceof $class) {
            return;
        }
        throw new RuntimeException('AdminAccess-Test fehlgeschlagen: ' . $label . ' — unerwartete Exception ' . $error::class . ': ' . $error->getMessage());
    }
    throw new RuntimeException('AdminAccess-Test fehlgeschlagen: ' . $label . ' — keine Exception geworfen, erwartet ' . $class);
}

final class AaUser implements IUser {
    public function __construct(private string $uid) {}
    public function getUID(): string { return $this->uid; }
}

final class AaSession implements IUserSession {
    public function __construct(public ?string $uid) {}
    public function getUser(): ?IUser { return $this->uid === null ? null : new AaUser($this->uid); }
}

final class AaGroups implements IGroupManager {
    /** @param array<string, list<string>> $groups */
    public function __construct(public array $admins = [], public array $groups = []) {}
    public function isAdmin(string $uid): bool { return in_array($uid, $this->admins, true); }
    public function isInGroup(string $uid, string $gid): bool { return in_array($uid, $this->groups[$gid] ?? [], true); }
}

final class AaClock implements ITimeFactory {
    public function __construct(public DateTimeImmutable $now) {}
    public function now(): DateTimeImmutable { return $this->now; }
}

final class AaLogger implements LoggerInterface {
    /** @var list<array{string, string, array}> */
    public array $records = [];
    public function emergency($message, array $context = []): void { $this->log('emergency', $message, $context); }
    public function alert($message, array $context = []): void { $this->log('alert', $message, $context); }
    public function critical($message, array $context = []): void { $this->log('critical', $message, $context); }
    public function error($message, array $context = []): void { $this->log('error', (string)$message, $context); }
    public function warning($message, array $context = []): void { $this->log('warning', (string)$message, $context); }
    public function notice($message, array $context = []): void { $this->log('notice', (string)$message, $context); }
    public function info($message, array $context = []): void { $this->log('info', (string)$message, $context); }
    public function debug($message, array $context = []): void { $this->log('debug', (string)$message, $context); }
    public function log($level, $message, array $context = []): void { $this->records[] = [(string)$level, (string)$message, $context]; }
}

final class AaPolicy implements TemporaryAdminAccessManagerPolicy {
    /** @param array<string, bool> $allowed */
    public function __construct(public array $allowed = [], public bool $throws = false) {}
    public function canManageGrants(string $uid): bool {
        if ($this->throws) {
            throw new RuntimeException('Gruppenprüfung fehlgeschlagen.');
        }
        return $this->allowed[$uid] ?? false;
    }
}

/** Policy mit getrennter Historien-Leseberechtigung (read vs. manage). */
final class AaHistoryPolicy implements TemporaryAdminAccessManagerPolicy, TemporaryAdminAccessHistoryViewerPolicy {
    /** @param array<string, bool> $managers @param array<string, bool> $viewers */
    public function __construct(public array $managers = [], public array $viewers = []) {}
    public function canManageGrants(string $uid): bool { return $this->managers[$uid] ?? false; }
    public function canViewGrantHistory(string $uid): bool { return $this->viewers[$uid] ?? false; }
}

/** In-Memory-Fake des Repository-Vertrags; zeichnet Aufrufe auf. */
final class AaRepository implements TemporaryAdminAccessRepositoryInterface {
    /** @var list<array{0:string,1:array}> */
    public array $calls = [];
    public ?array $active = null;
    public array $history = [];
    public bool $throwOnActive = false;
    public function replaceActive(string $targetUid, string $grantedBy, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array {
        $this->calls[] = ['replaceActive', func_get_args()];
        return ['id' => 7, 'targetUid' => $targetUid, 'grantedBy' => $grantedBy, 'startsAt' => $startsAt, 'endsAt' => $endsAt, 'revokedAt' => null, 'revokedBy' => null];
    }
    public function revokeActive(string $targetUid, string $revokedBy, DateTimeImmutable $revokedAt): bool {
        $this->calls[] = ['revokeActive', func_get_args()];
        return true;
    }
    public function activeFor(string $targetUid, DateTimeImmutable $at): ?array {
        $this->calls[] = ['activeFor', func_get_args()];
        if ($this->throwOnActive) {
            throw new RuntimeException('DB weg.');
        }
        return $this->active;
    }
    public function history(): array { return $this->history; }
    public function historyForUid(string $uid, int $limit): array { return array_slice($this->history, 0, $limit); }
}

final class AaExpr implements IExpressionBuilder {
    public function eq(string $x, $y): string { return $x . '=' . (string)$y; }
    public function isNull(string $x): string { return $x . ' IS NULL'; }
    public function lte(string $x, $y): string { return $x . '<=' . (string)$y; }
    public function gt(string $x, $y): string { return $x . '>' . (string)$y; }
    public function orX(...$expressions): string { return '(' . implode(' OR ', $expressions) . ')'; }
}

final class AaResult implements IResult {
    public function __construct(private array|false $row, private array $rows = []) {}
    public function fetchAssociative(): array|false { return $this->row; }
    public function fetchAllAssociative(): array { return $this->rows; }
}

/** QueryBuilder-Fake: zeichnet die Aufrufkette auf und liefert eingestellte Ergebnisse. */
class AaQueryBuilder implements IQueryBuilder {
    /** @var list<string> */
    public array $log = [];
    public string $table = '';
    public int $statementResult = 1;
    public int $insertId = 42;
    public array|false $row = false;
    public array $rows = [];
    public ?int $maxResults = null;
    private function rec(string $entry): self { $this->log[] = $entry; return $this; }
    public function update(string $table): self { $this->table = $table; return $this->rec('update:' . $table); }
    public function insert(string $table): self { $this->table = $table; return $this->rec('insert:' . $table); }
    public function select(...$columns): self { return $this->rec('select:' . implode(',', $columns)); }
    public function from(string $table): self { $this->table = $table; return $this->rec('from:' . $table); }
    public function set(string $column, $value): self { return $this->rec('set:' . $column); }
    public function setValue(string $column, $value): self { return $this->rec('setValue:' . $column); }
    public function where($expression): self { return $this->rec('where'); }
    public function andWhere($expression): self { return $this->rec('andWhere'); }
    public function orderBy(string $column, ?string $direction = null): self { return $this->rec('orderBy:' . $column); }
    public function setMaxResults(int $limit): self { $this->maxResults = $limit; return $this->rec('max:' . $limit); }
    public function executeStatement(): int { $this->rec('executeStatement'); return $this->statementResult; }
    public function executeQuery(): IResult { $this->rec('executeQuery'); return new AaResult($this->row, $this->rows); }
    public function createNamedParameter($value, int $type = self::PARAM_STR): string { return 'param'; }
    public function expr(): IExpressionBuilder { return new AaExpr(); }
    public function getLastInsertId(): int { return $this->insertId; }
}

class AaConnection implements IDBConnection {
    /** @var list<string> */
    public array $tx = [];
    /** @var list<AaQueryBuilder> */
    public array $builders = [];
    public array|false $nextRow = false;
    public array $nextRows = [];
    public function getQueryBuilder(): IQueryBuilder {
        $qb = new AaQueryBuilder();
        $qb->row = $this->nextRow;
        $qb->rows = $this->nextRows;
        $this->builders[] = $qb;
        return $qb;
    }
    public function beginTransaction(): void { $this->tx[] = 'begin'; }
    public function commit(): void { $this->tx[] = 'commit'; }
    public function rollBack(): void { $this->tx[] = 'rollback'; }
}

/** In-Memory-Fake des nativen Locking-Providers; zeichnet Locks auf. */
final class AaLocking implements \OCP\Lock\ILockingProvider {
    /** @var list<array{0:string,1:string|null,2:int}> */
    public array $acquired = [];
    /** @var list<array{0:string,1:int}> */
    public array $released = [];
    public bool $throwOnAcquire = false;
    public function isLocked(string $path, int $type): bool { return false; }
    public function acquireLock(string $path, int $type, ?string $readablePath = null): void {
        if ($this->throwOnAcquire) throw new \OCP\Lock\LockedException($path);
        $this->acquired[] = [$path, $readablePath, $type];
    }
    public function releaseLock(string $path, int $type): void { $this->released[] = [$path, $type]; }
    public function changeLock(string $path, int $targetType): void {}
    public function releaseAll(): void {}
}

final class AaRequest implements IRequest {}

final class AaL10n implements IL10N {
    public function t(string $text, $parameters = []): string { return $text; }
}

class AaManager implements TemporaryAdminAccessManager {
    public ?Throwable $throwOn = null;
    public array $state = ['maxDurationMinutes' => 1440, 'history' => []];
    public array $grant = ['id' => 7, 'targetUid' => 'admin2', 'startsAt' => null, 'endsAt' => null];
    public function activate(string $targetUid, int $durationMinutes): array {
        if ($this->throwOn) { throw $this->throwOn; }
        return $this->grant;
    }
    public function revoke(string $targetUid): bool { return true; }
    public function state(): array {
        if ($this->throwOn) { throw $this->throwOn; }
        return $this->state;
    }
    public function canManageGrants(): bool { return true; }
    public function currentAdminNeedsGrant(): bool { return false; }
}

// ---------- Service ----------

$now = new DateTimeImmutable('2026-12-10 12:00:00', new DateTimeZone('UTC'));
$makeService = static function (?string $uid, array $admins, array $policyAllowed, AaRepository $repo, ?AaLogger $logger = null) use ($now): array {
    $session = new AaSession($uid);
    $groups = new AaGroups($admins);
    $policy = new AaPolicy($policyAllowed);
    $logger ??= new AaLogger();
    $service = new TemporaryAdminAccessService($session, $groups, $repo, new AaClock($now), $logger, $policy);
    return [$service, $repo, $logger];
};

// Positiv: Manager aktiviert Freigabe für Admin-Ziel; Endzeit = Start + Dauer.
[$service, $repo] = $makeService('dpo', ['admin1', 'admin2'], ['dpo' => true], new AaRepository());
$grant = $service->activate('admin2', 60);
aaAssertSame('admin2', $grant['targetUid'], 'activate: Ziel');
aaAssertSame($now->modify('+60 minutes')->format(DATE_ATOM), $grant['endsAt']->format(DATE_ATOM), 'activate: Endzeit');
aaAssertSame('replaceActive', $repo->calls[0][0], 'activate: replaceActive aufgerufen');
aaAssertSame('dpo', $repo->calls[0][1][1], 'activate: grantedBy');

// Negativ: Nicht-Manager -> Denied, Repository unangetastet.
[$service, $repo] = $makeService('nobody', ['admin2'], ['dpo' => true], new AaRepository());
aaExpectException(static fn() => $service->activate('admin2', 60), TemporaryAdminAccessDeniedException::class, 'activate ohne Manager-Recht');
aaAssertSame(0, count($repo->calls), 'activate verweigert: keine Nebenwirkung');

// Negativ: Ziel ist kein Nextcloud-Admin -> InvalidArgument.
[$service, $repo] = $makeService('dpo', ['admin2'], ['dpo' => true], new AaRepository());
aaExpectException(static fn() => $service->activate('user1', 60), InvalidArgumentException::class, 'activate mit Nicht-Admin-Ziel');

// Grenzen: 0 und 1441 Minuten abgelehnt, 1 und 1440 akzeptiert.
foreach ([0, 1441] as $bad) {
    aaExpectException(static fn() => $service->activate('admin2', $bad), InvalidArgumentException::class, 'activate Dauer ' . $bad . ' abgelehnt');
}
foreach ([1, 1440] as $ok) {
    $service->activate('admin2', $ok);
}
aaAssertSame(1440, TemporaryAdminAccessService::MAX_DURATION_MINUTES, 'MAX_DURATION_MINUTES');

// Widerruf: Manager -> true; Nicht-Manager -> Denied.
[$service, $repo] = $makeService('dpo', ['admin2'], ['dpo' => true], new AaRepository());
aaAssertTrue($service->revoke('admin2'), 'revoke durch Manager');
aaAssertSame('revokeActive', $repo->calls[0][0], 'revoke: revokeActive aufgerufen');
[$service] = $makeService('nobody', ['admin2'], ['dpo' => true], new AaRepository());
aaExpectException(static fn() => $service->revoke('admin2'), TemporaryAdminAccessDeniedException::class, 'revoke ohne Manager-Recht');

// hasActiveGrant: Nicht-Admin -> false ohne DB; Admin mit aktiver Freigabe -> true; DB-Fehler -> false + Log.
[$service, $repo] = $makeService('dpo', ['admin1'], [], new AaRepository());
aaAssertSame(false, $service->hasActiveGrant('user1'), 'hasActiveGrant: Nicht-Admin');
aaAssertSame(0, count($repo->calls), 'hasActiveGrant: kein DB-Zugriff für Nicht-Admin');
$repo->active = ['id' => 1];
aaAssertTrue($service->hasActiveGrant('admin1'), 'hasActiveGrant: aktiver Grant');
$repo->throwOnActive = true;
[$service, , $logger] = $makeService('dpo', ['admin1'], [], $repo);
aaAssertSame(false, $service->hasActiveGrant('admin1'), 'hasActiveGrant: DB-Fehler -> false');
aaAssertTrue(count($logger->records) > 0, 'hasActiveGrant: DB-Fehler wird geloggt');

// state: Manager sieht maxDurationMinutes + history; Nicht-Manager -> Denied.
$repo = new AaRepository();
$repo->history = [['id' => 3]];
[$service] = $makeService('dpo', [], ['dpo' => true], $repo);
$state = $service->state();
aaAssertSame(1440, $state['maxDurationMinutes'], 'state: maxDurationMinutes');
aaAssertSame([['id' => 3]], $state['history'], 'state: history');
aaAssertSame(true, $state['canManageGrants'], 'state: canManageGrants-Flag');
[$service] = $makeService('nobody', [], ['dpo' => true], new AaRepository());
aaExpectException(static fn() => $service->state(), TemporaryAdminAccessDeniedException::class, 'state ohne Manager-Recht');

// state mit getrennter History-Policy: reiner History-Viewer sieht history ohne manage-Flag; activate bleibt verweigert.
$repo = new AaRepository();
$repo->history = [['id' => 7]];
$viewerPolicy = new AaHistoryPolicy(managers: ['dpo' => true], viewers: ['auditor' => true]);
$viewerService = new TemporaryAdminAccessService(new AaSession('auditor'), new AaGroups(), $repo, new AaClock($now), new AaLogger(), $viewerPolicy);
$state = $viewerService->state();
aaAssertSame([['id' => 7]], $state['history'], 'state: History-Viewer sieht die Historie');
aaAssertSame(false, $state['canManageGrants'], 'state: History-Viewer ohne Manager-Recht erhält canManageGrants=false');
aaAssertSame(false, $viewerService->canManageGrants(), 'canManageGrants: History-Viewer ist kein Manager');
aaAssertSame(true, $viewerService->canViewGrantHistory(), 'canViewGrantHistory: Viewer');
aaExpectException(static fn() => $viewerService->activate('admin1', 60), TemporaryAdminAccessDeniedException::class, 'activate bleibt History-Viewer verweigert');
$managerOnly = new TemporaryAdminAccessService(new AaSession('dpo'), new AaGroups(['admin1']), $repo, new AaClock($now), new AaLogger(), $viewerPolicy);
aaAssertSame(true, $managerOnly->canManageGrants(), 'canManageGrants: Manager');
aaAssertSame(false, $managerOnly->canViewGrantHistory(), 'canViewGrantHistory: Manager ohne Viewer-Recht sieht keine Historie');
$state = $managerOnly->state();
aaAssertSame(true, $state['canManageGrants'], 'state: Manager-Flag gesetzt');
aaAssertSame(false, array_key_exists('history', $state), 'state: ohne History-Recht wird keine Historie ausgeliefert');
[$nobodyService] = $makeService('nobody', [], [], new AaRepository());
aaExpectException(static fn() => $nobodyService->state(), TemporaryAdminAccessDeniedException::class, 'state: weder manage noch history -> Denied');

// canManageGrants spiegelt die Policy; Policy-Fehler -> false + Log.
[$service, , $logger] = $makeService('dpo', [], ['dpo' => true], new AaRepository());
aaAssertTrue($service->canManageGrants(), 'canManageGrants: true');
$policy = new AaPolicy([], throws: true);
$service = new TemporaryAdminAccessService(new AaSession('dpo'), new AaGroups(), new AaRepository(), new AaClock($now), $logger, $policy);
aaAssertSame(false, $service->canManageGrants(), 'canManageGrants: Policy-Fehler -> false');
aaAssertTrue(count($logger->records) > 0, 'canManageGrants: Fehler geloggt');

// currentAdminNeedsGrant: Admin ohne Grant -> true; mit Grant -> false; Nicht-Admin -> false; ohne Session -> false.
$repo = new AaRepository();
[$service] = $makeService('admin1', ['admin1'], [], $repo);
aaAssertTrue($service->currentAdminNeedsGrant(), 'currentAdminNeedsGrant: Admin ohne Grant');
$repo->active = ['id' => 1];
aaAssertSame(false, $service->currentAdminNeedsGrant(), 'currentAdminNeedsGrant: Admin mit Grant');
[$service] = $makeService('user1', ['admin1'], [], new AaRepository());
aaAssertSame(false, $service->currentAdminNeedsGrant(), 'currentAdminNeedsGrant: Nicht-Admin');
[$service] = $makeService(null, ['admin1'], [], new AaRepository());
aaAssertSame(false, $service->currentAdminNeedsGrant(), 'currentAdminNeedsGrant: keine Session');

// Gruppen-Policy: nur Gruppenmitglieder dürfen.
$groupPolicy = new GroupTemporaryAdminAccessManagerPolicy(new AaGroups([], ['Datenschutzbeauftragte' => ['dpo1']]), 'Datenschutzbeauftragte');
aaAssertTrue($groupPolicy->canManageGrants('dpo1'), 'GroupPolicy: Mitglied');
aaAssertSame(false, $groupPolicy->canManageGrants('other'), 'GroupPolicy: Nicht-Mitglied');
aaAssertSame(false, $groupPolicy->canManageGrants(''), 'GroupPolicy: leerer UID');
aaAssertTrue($groupPolicy->canViewGrantHistory('dpo1'), 'GroupPolicy: Historie sichtbar für Mitglied');
aaAssertSame(false, $groupPolicy->canViewGrantHistory('other'), 'GroupPolicy: Historie gesperrt für Nicht-Mitglied');

// ---------- Repository (Fake-QueryBuilder) ----------

$connection = new AaConnection();
$dbRepo = new DbTemporaryAdminAccessRepository($connection, 'test_admin_access');
$grant = $dbRepo->replaceActive('admin2', 'dpo', $now, $now->modify('+30 minutes'));
aaAssertSame(['begin', 'commit'], $connection->tx, 'replaceActive: Transaktion begin+commit');
aaAssertSame('test_admin_access', $connection->builders[0]->table, 'replaceActive: Update auf App-Tabelle');
aaAssertSame('test_admin_access', $connection->builders[1]->table, 'replaceActive: Insert auf App-Tabelle');
aaAssertSame(42, $grant['id'], 'replaceActive: lastInsertId');
aaAssertSame('admin2', $grant['targetUid'], 'replaceActive: Mapping targetUid');
aaAssertSame(null, $grant['revokedAt'], 'replaceActive: neuer Grant nicht revoked');

// Rollback bei Fehler.
$failConnection = new class extends AaConnection {
    public function getQueryBuilder(): IQueryBuilder {
        $qb = new class extends AaQueryBuilder {
            public function executeStatement(): int { throw new RuntimeException('DB-Fehler'); }
        };
        $this->builders[] = $qb;
        return $qb;
    }
};
$dbRepo = new DbTemporaryAdminAccessRepository($failConnection, 'test_admin_access');
aaExpectException(static fn() => $dbRepo->replaceActive('admin2', 'dpo', $now, $now->modify('+30 minutes')), RuntimeException::class, 'replaceActive: Fehler propagiert');
aaAssertSame(['begin', 'rollback'], $failConnection->tx, 'replaceActive: Rollback bei Fehler');

// activeFor: keine Zeile -> null; mit Zeile -> gemappt (UTC-Mapping für Stringwerte).
$probe = new AaConnection();
$dbRepo = new DbTemporaryAdminAccessRepository($probe, 'test_admin_access');
$active = $dbRepo->activeFor('admin1', $now);
aaAssertSame(null, $active, 'activeFor: keine Zeile -> null');
aaAssertSame(1, $probe->builders[0]->maxResults, 'activeFor: Limit 1');

$probe = new AaConnection();
$probe->nextRow = ['id' => '9', 'target_uid' => 'admin1', 'granted_by' => 'dpo', 'starts_at' => '2026-12-10 12:00:00', 'ends_at' => '2026-12-10 13:00:00', 'revoked_at' => null, 'revoked_by' => null];
$dbRepo = new DbTemporaryAdminAccessRepository($probe, 'test_admin_access');
$active = $dbRepo->activeFor('admin1', $now);
aaAssertSame(9, $active['id'], 'activeFor: Mapping id');
aaAssertSame('2026-12-10 12:00:00+00:00', $active['startsAt']->format('Y-m-d H:i:sP'), 'activeFor: String-Datum als UTC gemappt');

// historyForUid: Limit wird gesetzt, Zeilen gemappt.
$probe = new AaConnection();
$probe->nextRows = [['id' => '3', 'target_uid' => 'admin1', 'granted_by' => 'dpo', 'starts_at' => $now, 'ends_at' => $now, 'revoked_at' => null, 'revoked_by' => null]];
$dbRepo = new DbTemporaryAdminAccessRepository($probe, 'test_admin_access');
$rows = $dbRepo->historyForUid('dpo', 5);
aaAssertSame(1, count($rows), 'historyForUid: eine Zeile');
aaAssertSame(5, $probe->builders[0]->maxResults, 'historyForUid: Limit gesetzt');
aaAssertSame('admin1', $rows[0]['targetUid'], 'historyForUid: Mapping targetUid');

// Locking: replaceActive/revokeActive serialisieren pro Ziel über exklusiven nativen Lock.
$locking = new AaLocking();
$conn = new AaConnection();
$dbRepo = new DbTemporaryAdminAccessRepository($conn, 'test_admin_access', $locking);
$dbRepo->replaceActive('admin2', 'dpo', $now, $now->modify('+30 minutes'));
aaAssertSame(1, count($locking->acquired), 'replaceActive: Lock wird gehalten');
aaAssertSame('test_admin_access/admin2', $locking->acquired[0][0], 'replaceActive: Lock-Key aus Tabelle + Ziel-UID');
aaAssertSame(\OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE, $locking->acquired[0][2], 'replaceActive: exklusiver Lock');
aaAssertSame(1, count($locking->released), 'replaceActive: Lock wird freigegeben');
aaAssertSame($locking->acquired[0][0], $locking->released[0][0], 'replaceActive: gleicher Lock-Key wird freigegeben');
$dbRepo->revokeActive('admin2', 'dpo', $now);
aaAssertSame(2, count($locking->acquired), 'revokeActive: Lock wird gehalten');
aaAssertSame(2, count($locking->released), 'revokeActive: Lock wird freigegeben');

// Lock-Konflikt: fail-closed — LockedException propagiert, keine DB-Schreibzugriffe.
$locking = new AaLocking();
$locking->throwOnAcquire = true;
$conn = new AaConnection();
$dbRepo = new DbTemporaryAdminAccessRepository($conn, 'test_admin_access', $locking);
aaExpectException(static fn() => $dbRepo->replaceActive('admin2', 'dpo', $now, $now->modify('+30 minutes')), \OCP\Lock\LockedException::class, 'replaceActive: Lock-Konflikt propagiert fail-closed');
aaAssertSame(0, count($conn->builders), 'replaceActive: bei Lock-Konflikt keine DB-Statements');
aaAssertSame([], $conn->tx, 'replaceActive: bei Lock-Konflikt keine Transaktion');

// Ohne Locking-Provider bleibt das Verhalten abwärtskompatibel unverändert.
$conn = new AaConnection();
$dbRepo = new DbTemporaryAdminAccessRepository($conn, 'test_admin_access');
$dbRepo->replaceActive('admin2', 'dpo', $now, $now->modify('+30 minutes'));
aaAssertSame(['begin', 'commit'], $conn->tx, 'ohne Locking-Provider: Transaktion unverändert');

// ---------- Controller (HTTP-Vertrag) ----------

$manager = new AaManager();
$manager->state = ['maxDurationMinutes' => 1440, 'history' => [['id' => 1, 'startsAt' => $now, 'endsAt' => $now, 'revokedAt' => null]]];
$controller = new TemporaryAdminAccessController('flztest', new AaRequest(), $manager, new AaLogger(), new AaL10n());
$response = $controller->status();
aaAssertSame(200, $response->getStatus(), 'status: 200');
$data = $response->getData();
aaAssertSame(1440, $data['maxDurationMinutes'], 'status: maxDurationMinutes');
aaAssertSame($now->format(DATE_ATOM), $data['history'][0]['startsAt'], 'status: Datum als DATE_ATOM serialisiert');

$response = $controller->activate('admin2', 60);
aaAssertSame(200, $response->getStatus(), 'activate: 200');
aaAssertSame('admin2', $response->getData()['grant']['targetUid'], 'activate: grant');

$response = $controller->revoke('admin2');
aaAssertSame(['revoked' => true], $response->getData(), 'revoke: Shape');

// Negativ: Denied -> 403; InvalidArgument -> 400; Throwable -> 500 + Log.
$deniedManager = new class extends AaManager {
    public function activate(string $targetUid, int $durationMinutes): array { throw new TemporaryAdminAccessDeniedException('Zugriff verweigert.'); }
    public function state(): array { throw new TemporaryAdminAccessDeniedException('Zugriff verweigert.'); }
};
$controller = new TemporaryAdminAccessController('flztest', new AaRequest(), $deniedManager, new AaLogger(), new AaL10n());
aaAssertSame(Http::STATUS_FORBIDDEN, $controller->status()->getStatus(), 'status: 403 bei Denied');
aaAssertSame(Http::STATUS_FORBIDDEN, $controller->activate('admin2', 60)->getStatus(), 'activate: 403 bei Denied');

$invalidManager = new class extends AaManager {
    public function activate(string $targetUid, int $durationMinutes): array { throw new InvalidArgumentException('Dauer ungültig.'); }
};
$controller = new TemporaryAdminAccessController('flztest', new AaRequest(), $invalidManager, new AaLogger(), new AaL10n());
$response = $controller->activate('admin2', 0);
aaAssertSame(Http::STATUS_BAD_REQUEST, $response->getStatus(), 'activate: 400 bei InvalidArgument');
aaAssertSame('Dauer ungültig.', $response->getData()['message'], 'activate: Fehlermeldung');

$logger = new AaLogger();
$brokenManager = new AaManager();
$brokenManager->throwOn = new RuntimeException('kaputt');
$controller = new TemporaryAdminAccessController('flztest', new AaRequest(), $brokenManager, $logger, new AaL10n());
aaAssertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->status()->getStatus(), 'status: 500 bei Throwable');
aaAssertTrue(count($logger->records) > 0, 'status: Throwable wird geloggt');
aaAssertSame('Der Vollzugriff konnte nicht verarbeitet werden.', $controller->status()->getData()['message'], 'status: generische 500-Meldung');

echo "flz_shared AdminAccess provider tests passed\n";
