<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Service\ShoppingService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class ShoppingController extends BaseController {
    public function __construct(IRequest $request, LoggerInterface $logger, private ShoppingService $shopping) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/shopping')]
    public function list(): DataResponse {
        return $this->respond(fn (): array => ['lists' => $this->shopping->list()]);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/shopping/{id}')]
    public function get(int $id): DataResponse {
        return $this->respond(fn (): array => ['list' => $this->shopping->get($id)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/shopping')]
    public function create(): DataResponse {
        return $this->respond(function (): array {
            $name = trim((string)$this->request->getParam('name', 'Shopping list'));
            $selections = $this->request->getParam('recipes', []);
            return ['list' => $this->shopping->fromRecipes($name, is_array($selections) ? $selections : [])];
        }, Http::STATUS_CREATED);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/shopping/{id}/recipes')]
    public function addRecipes(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $selections = $this->request->getParam('recipes', []);
            return ['list' => $this->shopping->addRecipes($id, is_array($selections) ? $selections : [])];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/shopping/{id}/items')]
    public function addItem(int $id): DataResponse {
        return $this->respond(fn (): array => ['item' => $this->shopping->addItem($id, $this->payload('item'))], Http::STATUS_CREATED);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1/shopping/{listId}/items/{itemId}')]
    public function updateItem(int $listId, int $itemId): DataResponse {
        return $this->respond(fn (): array => ['item' => $this->shopping->updateItem($listId, $itemId, $this->payload('item'))]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1/shopping/{id}')]
    public function delete(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $this->shopping->delete($id);
            return ['ok' => true];
        });
    }
}
