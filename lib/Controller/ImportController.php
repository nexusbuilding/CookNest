<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Exception\ValidationException;
use OCA\CookNest\Service\Import\ImportManager;
use OCA\CookNest\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class ImportController extends BaseController {
    public function __construct(IRequest $request, LoggerInterface $logger, private ImportManager $imports, private UserContext $userContext) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/import/preview')]
    public function preview(): DataResponse {
        return $this->respond(function (): array {
            $kind = (string)$this->request->getParam('kind', 'text');
            $payload = $this->payload('payload');
            $useAi = filter_var($this->request->getParam('useAi', false), FILTER_VALIDATE_BOOLEAN);
            $provider = $this->request->getParam('provider', null);
            return $this->imports->preview($this->userContext->userId(), $kind, $payload, $useAi, is_string($provider) ? $provider : null);
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/import/file')]
    public function file(): DataResponse {
        return $this->respond(function (): array {
            $upload = $this->request->getUploadedFile('file');
            if (!is_array($upload)) {
                throw new ValidationException('No file was uploaded', ['file' => 'Required']);
            }
            $payload = [
                'path' => (string)($upload['tmp_name'] ?? ''),
                'name' => (string)($upload['name'] ?? 'upload'),
                'mimeType' => (string)($upload['type'] ?? 'application/octet-stream'),
                'language' => (string)$this->request->getParam('language', 'en'),
            ];
            $useAi = filter_var($this->request->getParam('useAi', false), FILTER_VALIDATE_BOOLEAN);
            $provider = $this->request->getParam('provider', null);
            return $this->imports->preview($this->userContext->userId(), 'file', $payload, $useAi, is_string($provider) ? $provider : null);
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/import/refine')]
    public function refine(): DataResponse {
        return $this->respond(function (): array {
            $recipe = $this->payload('recipe');
            if ($recipe === []) {
                throw new ValidationException('Recipe preview is required', ['recipe' => 'Required']);
            }
            $language = (string)$this->request->getParam('language', 'en');
            $provider = $this->request->getParam('provider', null);
            $source = $this->request->getParam('source', null);
            return ['recipe' => $this->imports->refinePreview($this->userContext->userId(), $recipe, $language, is_string($provider) ? $provider : null, is_string($source) ? $source : null)];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/import/queue')]
    public function enqueue(): DataResponse {
        return $this->respond(function (): array {
            $kind = (string)$this->request->getParam('kind', 'url');
            $payload = $this->payload('payload');
            $useAi = filter_var($this->request->getParam('useAi', false), FILTER_VALIDATE_BOOLEAN);
            $provider = $this->request->getParam('provider', null);
            return ['job' => $this->imports->enqueue($this->userContext->userId(), $kind, $payload, $useAi, is_string($provider) ? $provider : null)];
        }, Http::STATUS_ACCEPTED);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/import/refinement/queue')]
    public function enqueueRefinement(): DataResponse {
        return $this->respond(function (): array {
            $previews = $this->payload('previews');
            $language = (string)$this->request->getParam('language', 'en');
            $provider = $this->request->getParam('provider', null);
            return ['job' => $this->imports->enqueueRefinement($this->userContext->userId(), $previews, $language, is_string($provider) ? $provider : null)];
        }, Http::STATUS_ACCEPTED);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/import/jobs/{id}/process')]
    public function process(int $id): DataResponse {
        return $this->respond(fn (): array => ['job' => $this->imports->processForUser($this->userContext->userId(), $id)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1/import/jobs/{id}')]
    public function delete(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $this->imports->deleteForUser($this->userContext->userId(), $id);
            return ['ok' => true];
        });
    }

    /**
     * Endpoint for trusted external clients, such as the CookNest Android connector.
     * Authentication is still enforced by Nextcloud; the CSRF exemption is required
     * because native clients do not have a browser request token.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/external/import/queue')]
    public function externalEnqueue(): DataResponse {
        return $this->respond(function (): array {
            $kind = (string)$this->request->getParam('kind', 'url');
            if (!in_array($kind, ['url', 'text'], true)) {
                throw new ValidationException('External imports support URL or text content only', ['kind' => 'Unsupported']);
            }
            $payload = $this->payload('payload');
            $payload['external'] = true;
            $useAi = filter_var($this->request->getParam('useAi', false), FILTER_VALIDATE_BOOLEAN);
            $provider = $this->request->getParam('provider', null);
            return ['job' => $this->imports->enqueue($this->userContext->userId(), $kind, $payload, $useAi, is_string($provider) ? $provider : null, false)];
        }, Http::STATUS_ACCEPTED);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/import/jobs')]
    public function history(): DataResponse {
        return $this->respond(fn (): array => ['jobs' => $this->imports->history($this->userContext->userId(), (int)$this->request->getParam('limit', 50))]);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/import/jobs/{id}')]
    public function job(int $id): DataResponse {
        return $this->respond(fn (): array => ['job' => $this->imports->job($this->userContext->userId(), $id)]);
    }
}
