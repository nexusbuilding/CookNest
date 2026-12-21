<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Service\CoverImageSearchService;
use OCA\CookNest\Service\DuplicateService;
use OCA\CookNest\Service\RecipeService;
use OCA\CookNest\Service\AI\RecipeRefinementService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class RecipeController extends BaseController {
    public function __construct(IRequest $request, LoggerInterface $logger, private RecipeService $recipes, private DuplicateService $duplicates, private CoverImageSearchService $coverImages, private RecipeRefinementService $refinement) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/recipes')]
    public function list(): DataResponse {
        return $this->respond(function (): array {
            $params = $this->request->getParams();
            $filters = [
                'search' => $params['search'] ?? '',
                'status' => $params['status'] ?? null,
                'difficulty' => $params['difficulty'] ?? null,
                'maxTime' => $params['maxTime'] ?? null,
                'maxCalories' => $params['maxCalories'] ?? null,
                'tags' => $params['tags'] ?? [],
                'categories' => $params['categories'] ?? [],
                'tools' => $params['tools'] ?? [],
                'ingredients' => $params['ingredients'] ?? [],
                'excludeAllergens' => $params['excludeAllergens'] ?? [],
                'sort' => $params['sort'] ?? 'updated_at',
                'direction' => $params['direction'] ?? 'DESC',
            ];
            if (array_key_exists('favorite', $params) && $params['favorite'] !== '') {
                $filters['favorite'] = filter_var($params['favorite'], FILTER_VALIDATE_BOOLEAN);
            }
            return ['recipes' => $this->recipes->list($filters, (int)($params['limit'] ?? 200))];
        });
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/recipes/{id}')]
    public function get(int $id): DataResponse {
        return $this->respond(fn (): array => ['recipe' => $this->recipes->get($id)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes')]
    public function create(): DataResponse {
        return $this->respond(fn (): array => ['recipe' => $this->recipes->create($this->payload('recipe'))], Http::STATUS_CREATED);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1/recipes/{id}')]
    public function update(int $id): DataResponse {
        return $this->respond(fn (): array => ['recipe' => $this->recipes->update($id, $this->payload('recipe'))]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1/recipes/{id}')]
    public function delete(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $this->recipes->delete($id);
            return ['ok' => true];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/delete')]
    public function deleteSelected(): DataResponse {
        $recipeIds = $this->recipeIds();
        return $this->respond(fn (): array => ['changed' => $this->recipes->deleteMany($recipeIds)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/{id}/favorite')]
    public function favorite(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $favorite = filter_var($this->request->getParam('favorite', true), FILTER_VALIDATE_BOOLEAN);
            $this->recipes->setFavorite($id, $favorite);
            return ['ok' => true, 'favorite' => $favorite];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/{id}/cooked')]
    public function cooked(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $this->recipes->markCooked($id);
            return ['ok' => true];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/{id}/cover/search')]
    public function searchCover(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $query = trim((string)$this->request->getParam('query', ''));
            $page = max(1, (int)$this->request->getParam('page', 1));
            return ['candidates' => $this->coverImages->findCandidates($id, $query !== '' ? $query : null, $page)];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/{id}/cover')]
    public function setCover(int $id): DataResponse {
        return $this->respond(fn (): array => ['media' => $this->coverImages->storeCandidate(
            $id,
            (string)$this->request->getParam('url', ''),
            (string)$this->request->getParam('downloadUrl', ''),
        )]);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/recipes/{id}/versions')]
    public function versions(int $id): DataResponse {
        return $this->respond(fn (): array => ['versions' => $this->recipes->versions($id)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/{id}/restore/{revision}')]
    public function restore(int $id, int $revision): DataResponse {
        return $this->respond(fn (): array => ['recipe' => $this->recipes->restore($id, $revision)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/duplicates/check')]
    public function duplicates(): DataResponse {
        return $this->respond(fn (): array => ['matches' => $this->duplicates->find($this->payload('recipe'))]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/{id}/merge')]
    public function merge(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $incoming = $this->payload('recipe');
            $incomingId = (int)$this->request->getParam('incomingRecipeId', 0);
            if ($incomingId > 0) {
                $incoming = $this->recipes->get($incomingId);
            }
            $merged = $this->duplicates->merge($this->recipes->get($id), $incoming);
            return ['recipe' => $this->recipes->update($id, $merged)];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/refinement/analyze')]
    public function analyzeRefinement(): DataResponse {
        $recipeIds = $this->recipeIds();
        return $this->respond(fn (): array => ['proposals' => count($recipeIds) === 1
            ? [$this->refinement->analyzeOne($recipeIds[0])]
            : $this->refinement->analyze($recipeIds)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/refinement/apply')]
    public function applyRefinement(): DataResponse {
        $proposals = $this->request->getParam('proposals', []);
        return $this->respond(fn (): array => ['changed' => $this->refinement->apply(is_array($proposals) ? $proposals : [])]);
    }

    /** @return list<int> */
    private function recipeIds(): array {
        $ids = $this->request->getParam('recipeIds', []);
        return is_array($ids) ? array_map('intval', $ids) : [];
    }
}
