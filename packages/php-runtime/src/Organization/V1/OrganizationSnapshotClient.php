<?php

declare(strict_types=1);

namespace Filzmann\Shared\Organization\V1;

use OCP\App\IAppManager;
use OCP\Server;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lazy, fail-closed Consumer des öffentlichen flz_organization-V1-Runtime-Vertrags.
 *
 * Fehlende App, fehlende Vertragsklassen, nicht unterstützte Version, Provider-Fehler
 * oder ungültiger Snapshot liefern null (Standalone: deny by default, keine Rechte).
 */
final class OrganizationSnapshotClient
{
    private const PROVIDER_APP_ID = 'flz_organization';
    private const SUPPORTED_CONTRACT_VERSION = '1.0';

    public function __construct(
        private readonly IAppManager $apps,
        private readonly ?LoggerInterface $logger = null,
        private readonly string $logAppId = '',
    )
    {
    }

    public function snapshot(): ?array
    {
        try
        {
            if (!in_array(self::PROVIDER_APP_ID, $this->apps->getEnabledApps(), true))
            {
                return null;
            }
        }
        catch (Throwable $error)
        {
            return $this->providerFailure($error);
        }

        $contractClass = 'OCA\\FlzOrganization\\PublicApi\\V1\\Contract';
        $serviceClass = 'OCA\\FlzOrganization\\PublicApi\\V1\\OrganizationSnapshotService';
        if (!class_exists($contractClass)
            || !($contractClass)::supports(self::SUPPORTED_CONTRACT_VERSION)
            || !class_exists($serviceClass))
        {
            return null;
        }

        try
        {
            $service = Server::get($serviceClass);
            if (!$service instanceof $serviceClass)
            {
                return null;
            }
            $snapshot = $service->snapshot();
            if ($snapshot->contractVersion() !== self::SUPPORTED_CONTRACT_VERSION || !$snapshot->isValid())
            {
                return null;
            }
            return $snapshot->toArray();
        }
        catch (Throwable $error)
        {
            return $this->providerFailure($error);
        }
    }

    private function providerFailure(Throwable $error): null
    {
        $this->logger?->warning('Organisationsprovider konnte nicht gelesen werden.', [
            'app' => $this->logAppId,
            'provider' => self::PROVIDER_APP_ID,
            'exceptionClass' => $error::class,
        ]);
        return null;
    }
}
