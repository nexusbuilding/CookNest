<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Service\PlannerService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class PlannerController extends BaseController {
    public function __construct(IRequest $request, LoggerInterface $logger, private PlannerService $planner) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/planner')]
    public function list(): DataResponse {
        return $this->respond(function (): array {
            $today = new \DateTimeImmutable('today');
            $from = (string)$this->request->getParam('from', $today->modify('monday this week')->format('Y-m-d'));
            $to = (string)$this->request->getParam('to', $today->modify('sunday this week')->format('Y-m-d'));
            return ['meals' => $this->planner->list($from, $to)];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/planner')]
    public function create(): DataResponse {
        if (is_array($this->request->getParam('plan', null))) {
            return $this->respond(fn (): array => $this->planner->generate($this->payload('plan')));
        }
        return $this->respond(fn (): array => ['meal' => $this->planner->create($this->payload('meal'))], Http::STATUS_CREATED);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/planner/ai')]
    public function generate(): DataResponse {
        return $this->respond(fn (): array => $this->planner->generate($this->payload('plan')));
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1/planner/{id}')]
    public function update(int $id): DataResponse {
        return $this->respond(fn (): array => ['meal' => $this->planner->update($id, $this->payload('meal'))]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1/planner/{id}')]
    public function delete(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $this->planner->delete($id);
            return ['ok' => true];
        });
    }
}
