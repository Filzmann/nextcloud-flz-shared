<?php

declare(strict_types=1);

// Minimale Test-Stubs für Nextcloud-/PSR-Schnittstellen, damit die zustandslosen
// Kategorie-A-Quellen ohne Nextcloud-Laufzeitumgebung unit-testbar sind.
// Die Stubs werden nur definiert, wenn die echte Schnittstelle nicht existiert.

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface {
            public function emergency($message, array $context = []): void;
            public function alert($message, array $context = []): void;
            public function critical($message, array $context = []): void;
            public function error($message, array $context = []): void;
            public function warning($message, array $context = []): void;
            public function notice($message, array $context = []): void;
            public function info($message, array $context = []): void;
            public function debug($message, array $context = []): void;
            public function log($level, $message, array $context = []): void;
        }
    }
}

namespace OCP {
    if (!interface_exists(IUser::class)) {
        interface IUser {
            public function getUID(): string;
        }
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession {
            public function getUser(): ?IUser;
        }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager {
            public function isAdmin(string $uid): bool;
            public function isInGroup(string $uid, string $gid): bool;
        }
    }
    if (!interface_exists(IRequest::class)) {
        interface IRequest {}
    }
    if (!interface_exists(IL10N::class)) {
        interface IL10N {
            public function t(string $text, $parameters = []): string;
        }
    }
    if (!interface_exists(IDBConnection::class)) {
        interface IDBConnection {
            public function getQueryBuilder(): \OCP\DB\QueryBuilder\IQueryBuilder;
            public function beginTransaction(): void;
            public function commit(): void;
            public function rollBack(): void;
        }
    }
}

namespace OCP\AppFramework\Utility {
    if (!interface_exists(ITimeFactory::class)) {
        interface ITimeFactory {
            public function now(): \DateTimeImmutable;
        }
    }
}

namespace OCP\Lock {
    if (!interface_exists(ILockingProvider::class)) {
        interface ILockingProvider {
            public const LOCK_SHARED = 1;
            public const LOCK_EXCLUSIVE = 2;
            public function isLocked(string $path, int $type): bool;
            public function acquireLock(string $path, int $type, ?string $readablePath = null): void;
            public function releaseLock(string $path, int $type): void;
            public function changeLock(string $path, int $targetType): void;
            public function releaseAll(): void;
        }
    }
    if (!class_exists(LockedException::class)) {
        class LockedException extends \Exception {}
    }
}

namespace OCP\DB\QueryBuilder {
    if (!interface_exists(IQueryBuilder::class)) {
        interface IQueryBuilder {
            public const PARAM_STR = 1;
            public const PARAM_NULL = 5;
            public const PARAM_DATETIME_IMMUTABLE = 16;
            public function update(string $table): self;
            public function insert(string $table): self;
            public function select(...$columns): self;
            public function from(string $table): self;
            public function set(string $column, $value): self;
            public function setValue(string $column, $value): self;
            public function where($expression): self;
            public function andWhere($expression): self;
            public function orderBy(string $column, ?string $direction = null): self;
            public function setMaxResults(int $limit): self;
            public function executeStatement(): int;
            public function executeQuery(): \OCP\DB\IResult;
            public function createNamedParameter($value, int $type = self::PARAM_STR): string;
            public function expr(): IExpressionBuilder;
            public function getLastInsertId(): int;
        }
    }
    if (!interface_exists(IExpressionBuilder::class)) {
        interface IExpressionBuilder {
            public function eq(string $x, $y): string;
            public function isNull(string $x): string;
            public function lte(string $x, $y): string;
            public function gt(string $x, $y): string;
            public function orX(...$expressions): string;
        }
    }
}

namespace OCP\DB {
    if (!interface_exists(IResult::class)) {
        interface IResult {
            public function fetchAssociative(): array|false;
            public function fetchAllAssociative(): array;
        }
    }
}

namespace OCP\AppFramework {
    if (!class_exists(Controller::class)) {
        abstract class Controller {
            public function __construct(protected string $appName, protected \OCP\IRequest $request) {}
        }
    }
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_BAD_REQUEST = 400;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_INTERNAL_SERVER_ERROR = 500;
        }
    }
}

namespace OCP\AppFramework\Http {
    if (!class_exists(JSONResponse::class)) {
        class JSONResponse {
            public function __construct(private $data = [], private int $status = 200) {}
            public function getData() { return $this->data; }
            public function getStatus(): int { return $this->status; }
        }
    }
}

namespace OCP\AppFramework\Http\Attribute {
    if (!class_exists(NoAdminRequired::class)) {
        #[\Attribute(\Attribute::TARGET_METHOD)]
        final class NoAdminRequired {}
    }
    if (!class_exists(NoCSRFRequired::class)) {
        #[\Attribute(\Attribute::TARGET_METHOD)]
        final class NoCSRFRequired {}
    }
}

namespace OCP\App {
    if (!interface_exists(IAppManager::class)) {
        interface IAppManager {
            public function isEnabledForUser(string $appId, \OCP\IUser $user): bool;
        }
    }
}

namespace OC {
    if (!class_exists(CapabilitiesManager::class)) {
        class CapabilitiesManager {
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(bool $public = false, bool $initialState = false): array { return []; }
        }
    }
}

namespace OCP {
    if (!interface_exists(INavigationManager::class)) {
        interface INavigationManager {
            public const TYPE_APPS = 'link';
            public function add(callable $entry): void;
        }
    }
}

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
    }
    if (!interface_exists(IEventListener::class)) {
        interface IEventListener {
            public function handle(Event $event): void;
        }
    }
}

namespace OCP\Navigation\Events {
    if (!class_exists(LoadAdditionalEntriesEvent::class)) {
        class LoadAdditionalEntriesEvent extends \OCP\EventDispatcher\Event {}
    }
}
