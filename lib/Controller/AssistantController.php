<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Service\AI\CookbookAssistantService;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class AssistantController extends BaseController {
    public function __construct(IRequest $request, LoggerInterface $logger, private CookbookAssistantService $assistant) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/assistant/chat')]
    public function chat(): DataResponse {
        return $this->respond(fn (): array => ['response' => $this->assistant->answer(
            (string)$this->request->getParam('question', ''),
            (string)$this->request->getParam('language', 'it'),
        )]);
    }
}
