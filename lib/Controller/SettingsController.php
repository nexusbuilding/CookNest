<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Service\AI\AiProviderRegistry;
use OCA\CookNest\Service\SettingsService;
use OCA\CookNest\Service\WebRecipeSearchService;
use OCA\CookNest\Service\CoverImageSearchService;
use OCA\CookNest\Service\UserContext;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class SettingsController extends BaseController {
    public function __construct(IRequest $request, LoggerInterface $logger, private SettingsService $settings, private CoverImageSearchService $coverImages, private UserContext $userContext, private AiProviderRegistry $ai, private WebRecipeSearchService $web) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/settings')]
    public function get(): DataResponse {
        return $this->respond(fn (): array => ['settings' => $this->settings->get($this->userContext->userId())]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1/settings')]
    public function save(): DataResponse {
        return $this->respond(fn (): array => ['settings' => $this->settings->save($this->userContext->userId(), $this->payload('settings'))]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/settings/fill-missing-covers')]
    public function fillMissingCovers(): DataResponse {
        return $this->respond(fn (): array => ['result' => $this->coverImages->fillMissing(10)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/settings/test-ai')]
    public function testAi(): DataResponse {
        return $this->respond(fn (): array => ['test' => $this->ai->test($this->userContext->userId(), (string)$this->request->getParam('language', 'de'))]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/settings/test-web-search')]
    public function testWebSearch(): DataResponse {
        return $this->respond(fn (): array => ['test' => $this->web->test($this->userContext->userId(), (string)$this->request->getParam('language', 'de'))]);
    }
}
