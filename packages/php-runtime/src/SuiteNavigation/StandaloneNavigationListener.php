<?php

declare(strict_types=1);

namespace Filzmann\Shared\SuiteNavigation;

use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use OCP\Navigation\INavigationManager;

/**
 * Gemeinsame Consumer-Regel des orgsuite-SuiteMenuCapability-Vertrags
 * (verbindliche Fallback-Regel Simon 2026-12-01, orgsuite/docs/architecture.md):
 * Eine Fachapp registriert ihre eigene Hauptnavigation, wenn orgsuite nicht
 * aktiviert ist ODER menu_enabled === false ODER menu_apps für die eigene
 * Suite vorhanden ist und die eigene App-ID darin fehlt. App-spezifisch
 * bleiben nur App-ID, Suite, und der Navigationseintrag (Factory).
 *
 * @template-implements IEventListener<LoadAdditionalEntriesEvent>
 */
class StandaloneNavigationListener implements IEventListener
{
    /**
     * @param callable(): array<string, mixed> $entryFactory Baut den app-spezifischen Navigationseintrag.
     */
    public function __construct(
        private IUserSession $userSession,
        private IAppManager $appManager,
        private INavigationManager $navigation,
        private SuiteMenuReader $menuReader,
        private string $appId,
        private string $suite,
        private $entryFactory,
    ) {}

    public function handle(Event $event): void
    {
        if (!$event instanceof LoadAdditionalEntriesEvent) {
            return;
        }
        $user = $this->userSession->getUser();
        if ($user === null) {
            return;
        }

        // OrgSuite nicht aktiviert: eigene Navigation zeigen.
        if (!$this->appManager->isEnabledForUser(SuiteMenuReader::SUITE_APP_ID, $user)) {
            $this->registerStandaloneEntry();
            return;
        }

        // OrgSuite aktiv: öffentliche Capability defensiv lesen. Fehlend oder
        // fehlerhaft => bisheriges Verhalten (kein eigener Eintrag).
        $menu = $this->menuReader->read($this->suite);
        if ($menu === null) {
            return;
        }
        if ($menu['menu_enabled'] === false) {
            $this->registerStandaloneEntry();
            return;
        }
        // menu_apps-Fallback: Suite-Menü aktiv, eigene App-ID fehlt im Katalog.
        if ($menu['menu_apps'] !== null && !in_array($this->appId, $menu['menu_apps'], true)) {
            $this->registerStandaloneEntry();
        }
    }

    private function registerStandaloneEntry(): void
    {
        $entryFactory = $this->entryFactory;
        $this->navigation->add(static fn(): array => $entryFactory());
    }
}
