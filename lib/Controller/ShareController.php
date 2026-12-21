<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Service\ShareService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class ShareController extends BaseController {
    public function __construct(IRequest $request, LoggerInterface $logger, private ShareService $shares) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/recipes/{recipeId}/shares')]
    public function list(int $recipeId): DataResponse {
        return $this->respond(fn (): array => ['shares' => $this->shares->list($recipeId)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/{recipeId}/shares')]
    public function create(int $recipeId): DataResponse {
        return $this->respond(fn (): array => ['share' => $this->shares->create($recipeId, $this->payload('share'))], Http::STATUS_CREATED);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1/recipes/{recipeId}/shares/{shareId}')]
    public function delete(int $recipeId, int $shareId): DataResponse {
        return $this->respond(function () use ($recipeId, $shareId): array {
            $this->shares->delete($recipeId, $shareId);
            return ['ok' => true];
        });
    }
}
