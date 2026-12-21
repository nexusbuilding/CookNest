<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Db\TaxonomyRepository;
use OCA\CookNest\Service\UserContext;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class TaxonomyController extends BaseController {
    public function __construct(IRequest $request, LoggerInterface $logger, private TaxonomyRepository $taxonomy, private UserContext $userContext) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/taxonomy')]
    public function list(): DataResponse {
        return $this->respond(fn (): array => $this->taxonomy->listForUser($this->userContext->userId()));
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/taxonomy/manage')]
    public function managed(): DataResponse {
        return $this->respond(fn (): array => [
            'taxonomy' => $this->taxonomy->listManagedForUser($this->userContext->userId()),
            'recipes' => $this->taxonomy->listRecipeChoicesForUser($this->userContext->userId()),
        ]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/taxonomy/{kind}')]
    public function add(string $kind): DataResponse {
        return $this->respond(fn (): array => ['item' => $this->taxonomy->addManaged(
            $this->userContext->userId(), $kind, (string)$this->request->getParam('name', '')
        )]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/taxonomy/{kind}/{id}/assign')]
    public function assign(string $kind, int $id): DataResponse {
        return $this->respond(fn (): array => ['changed' => $this->taxonomy->applyManagedToRecipes(
            $this->userContext->userId(), $kind, $id, $this->recipeIds()
        )]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/taxonomy/{kind}/{id}/remove')]
    public function remove(string $kind, int $id): DataResponse {
        return $this->respond(fn (): array => ['changed' => $this->taxonomy->removeManagedFromRecipes(
            $this->userContext->userId(), $kind, $id, $this->recipeIds()
        )]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1/taxonomy/{kind}/{id}')]
    public function delete(string $kind, int $id): DataResponse {
        return $this->respond(fn (): array => ['changed' => $this->taxonomy->deleteManaged($this->userContext->userId(), $kind, $id)]);
    }

    /** @return list<int> */
    private function recipeIds(): array {
        $value = $this->request->getParam('recipeIds', []);
        return is_array($value) ? array_map('intval', $value) : [];
    }
}
