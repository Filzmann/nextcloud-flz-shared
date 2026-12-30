<?php

declare(strict_types=1);

namespace Filzmann\Shared\AdminAccess;

use InvalidArgumentException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * App-lokale Autorität für höchstens 24 Stunden gültigen Admin-Vollzugriff (ADR 0004).
 * Wer Freigaben verwalten darf, entscheidet die injizierte Manager-Policy app-lokal.
 */
final class TemporaryAdminAccessService implements TemporaryAdminAccessChecker, TemporaryAdminAccessManager
{
    public const MAX_DURATION_MINUTES = 1440;

    public function __construct(
        private IUserSession $session,
        private IGroupManager $groups,
        private TemporaryAdminAccessRepositoryInterface $repository,
        private ITimeFactory $clock,
        private LoggerInterface $logger,
        private TemporaryAdminAccessManagerPolicy $managerPolicy,
    ) {}

    public function activate(string $targetUid, int $durationMinutes): array
    {
        $actorUid = $this->requireManager();
        $targetUid = $this->requireAdminTarget($targetUid);
        if ($durationMinutes < 1 || $durationMinutes > self::MAX_DURATION_MINUTES) {
            throw new InvalidArgumentException('Die Freigabedauer muss zwischen 1 und 1440 Minuten liegen.');
        }

        $startsAt = $this->clock->now();
        $endsAt = $startsAt->modify('+' . $durationMinutes . ' minutes');
        $grant = $this->repository->replaceActive($targetUid, $actorUid, $startsAt, $endsAt);
        $this->logger->info('Temporary app admin access granted.', ['grant_id' => $grant['id'] ?? null]);
        return $grant;
    }

    public function revoke(string $targetUid): bool
    {
        $actorUid = $this->requireManager();
        $revoked = $this->repository->revokeActive($this->requireAdminTarget($targetUid), $actorUid, $this->clock->now());
        if ($revoked) {
            $this->logger->info('Temporary app admin access revoked.');
        }
        return $revoked;
    }

    public function hasActiveGrant(string $uid): bool
    {
        $uid = trim($uid);
        try {
            if ($uid === '' || !$this->groups->isAdmin($uid)) {
                return false;
            }
            return $this->repository->activeFor($uid, $this->clock->now()) !== null;
        } catch (Throwable) {
            $this->logger->error('Temporary app admin access check failed.');
            return false;
        }
    }

    public function state(): array
    {
        $uid = $this->session->getUser()?->getUID() ?? '';
        if ($uid === '' || (!$this->canManageGrantsFor($uid) && !$this->canViewHistoryFor($uid))) {
            throw new TemporaryAdminAccessDeniedException('Zugriff verweigert.');
        }
        $state = ['maxDurationMinutes' => self::MAX_DURATION_MINUTES, 'canManageGrants' => $this->canManageGrantsFor($uid)];
        if ($this->canViewHistoryFor($uid)) {
            $state['history'] = $this->repository->history();
        }
        return $state;
    }

    public function canManageGrants(): bool
    {
        $uid = $this->session->getUser()?->getUID() ?? '';
        return $uid !== '' && $this->canManageGrantsFor($uid);
    }

    /** Lesen der Historie ist eine eigene Berechtigung (read), getrennt vom Verwalten (manage). */
    public function canViewGrantHistory(): bool
    {
        $uid = $this->session->getUser()?->getUID() ?? '';
        return $uid !== '' && $this->canViewHistoryFor($uid);
    }

    private function canManageGrantsFor(string $uid): bool
    {
        try {
            return $this->managerPolicy->canManageGrants($uid);
        } catch (Throwable) {
            $this->logger->error('Temporary app admin access grantor check failed.');
            return false;
        }
    }

    private function canViewHistoryFor(string $uid): bool
    {
        try {
            if ($this->managerPolicy instanceof TemporaryAdminAccessHistoryViewerPolicy) {
                return $this->managerPolicy->canViewGrantHistory($uid);
            }
            return $this->managerPolicy->canManageGrants($uid);
        } catch (Throwable) {
            $this->logger->error('Temporary app admin access history viewer check failed.');
            return false;
        }
    }

    public function currentAdminNeedsGrant(): bool
    {
        $uid = $this->session->getUser()?->getUID() ?? '';
        if ($uid === '') {
            return false;
        }
        try {
            return $this->groups->isAdmin($uid) && !$this->hasActiveGrant($uid);
        } catch (Throwable) {
            $this->logger->error('Temporary app admin entry-state check failed.');
            return false;
        }
    }

    private function requireManager(): string
    {
        $uid = $this->session->getUser()?->getUID() ?? '';
        if ($uid === '' || !$this->canManageGrants()) {
            throw new TemporaryAdminAccessDeniedException('Zugriff verweigert.');
        }
        return $uid;
    }

    private function requireAdminTarget(string $targetUid): string
    {
        $targetUid = trim($targetUid);
        try {
            if ($targetUid === '' || !$this->groups->isAdmin($targetUid)) {
                throw new InvalidArgumentException('Zielkonto ist keine aktuelle Nextcloud-Administration.');
            }
        } catch (InvalidArgumentException $error) {
            throw $error;
        } catch (Throwable) {
            throw new InvalidArgumentException('Zielkonto ist keine aktuelle Nextcloud-Administration.');
        }
        return $targetUid;
    }
}
