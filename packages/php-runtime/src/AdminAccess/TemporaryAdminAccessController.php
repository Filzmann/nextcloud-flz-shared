<?php

declare(strict_types=1);

namespace Filzmann\Shared\AdminAccess;

use DateTimeInterface;
use InvalidArgumentException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dünne generische API für app-lokale, zeitbegrenzte Vollzugriffszeiträume.
 * Pro App erweitert ein dünner lokaler Controller diese Klasse und reicht nur
 * die appId durch; Routen und JSON-Vertrag bleiben damit pro App unverändert.
 */
class TemporaryAdminAccessController extends Controller
{
    public function __construct(
        string $appId,
        IRequest $request,
        private TemporaryAdminAccessManager $manager,
        private LoggerInterface $logger,
        private ?IL10N $l10n = null,
    ) {
        parent::__construct($appId, $request);
    }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function status(): JSONResponse
    {
        try {
            $state = $this->manager->state();
            $state['history'] = array_map([$this, 'serializeGrant'], $state['history'] ?? []);
            return new JSONResponse($state);
        } catch (TemporaryAdminAccessDeniedException) {
            return $this->denied();
        } catch (Throwable $error) {
            return $this->failed($error);
        }
    }

    #[NoAdminRequired]
    public function activate(string $targetUid, int $durationMinutes): JSONResponse
    {
        try {
            return new JSONResponse(['grant' => $this->serializeGrant($this->manager->activate($targetUid, $durationMinutes))]);
        } catch (InvalidArgumentException $error) {
            return new JSONResponse(['message' => $this->t($error->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (TemporaryAdminAccessDeniedException) {
            return $this->denied();
        } catch (Throwable $error) {
            return $this->failed($error);
        }
    }

    #[NoAdminRequired]
    public function revoke(string $targetUid): JSONResponse
    {
        try {
            return new JSONResponse(['revoked' => $this->manager->revoke($targetUid)]);
        } catch (InvalidArgumentException $error) {
            return new JSONResponse(['message' => $this->t($error->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (TemporaryAdminAccessDeniedException) {
            return $this->denied();
        } catch (Throwable $error) {
            return $this->failed($error);
        }
    }

    private function serializeGrant(array $grant): array
    {
        foreach (['startsAt', 'endsAt', 'revokedAt'] as $field) {
            if (($grant[$field] ?? null) instanceof DateTimeInterface) {
                $grant[$field] = $grant[$field]->format(DATE_ATOM);
            }
        }
        return $grant;
    }

    private function denied(): JSONResponse
    {
        return new JSONResponse(['message' => $this->t('Keine Berechtigung.')], Http::STATUS_FORBIDDEN);
    }

    private function failed(Throwable $error): JSONResponse
    {
        $this->logger->error('Temporärer Admin-Vollzugriff konnte nicht verarbeitet werden.', ['exception' => $error]);
        return new JSONResponse(['message' => $this->t('Der Vollzugriff konnte nicht verarbeitet werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
    }
}
