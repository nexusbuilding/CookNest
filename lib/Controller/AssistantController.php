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
    #[ApiRoute(verb: 'GET', url: '/api/v1/assistant/capabilities')]
    public function capabilities(): DataResponse {
        return $this->respond(fn (): array => ['capabilities' => $this->assistant->capabilities()]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/assistant/chat')]
    public function chat(): DataResponse {
        return $this->respond(function (): array {
            $history = $this->request->getParam('history', []);
            $recipeId = $this->request->getParam('recipeId', null);
            return ['response' => $this->assistant->answer(
                (string)$this->request->getParam('question', ''),
                (string)$this->request->getParam('language', 'de'),
                is_array($history) ? array_values($history) : [],
                is_numeric($recipeId) ? (int)$recipeId : null,
                filter_var($this->request->getParam('web', false), FILTER_VALIDATE_BOOLEAN),
                filter_var($this->request->getParam('create', false), FILTER_VALIDATE_BOOLEAN),
                is_numeric($this->request->getParam('chatId', null)) ? (int)$this->request->getParam('chatId') : null,
            )];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/assistant/chats')]
    public function chats(): DataResponse {
        $recipeId = $this->request->getParam('recipeId', null);
        return $this->respond(fn (): array => ['chats' => $this->assistant->chats(is_numeric($recipeId) ? (int)$recipeId : null)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1/assistant/chats/{id}')]
    public function showChat(int $id): DataResponse {
        return $this->respond(fn (): array => ['chat' => $this->assistant->chat($id)]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1/assistant/chats/{id}')]
    public function renameChat(int $id): DataResponse {
        return $this->respond(fn (): array => ['chat' => $this->assistant->renameChat($id, (string)$this->request->getParam('title', ''))]);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1/assistant/chats/{id}')]
    public function deleteChat(int $id): DataResponse {
        return $this->respond(function () use ($id): array {
            $this->assistant->deleteChat($id);
            return ['ok' => true];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/assistant/chats/{id}/messages/{messageId}/saved')]
    public function markSaved(int $id, int $messageId): DataResponse {
        return $this->respond(function () use ($id, $messageId): array {
            $this->assistant->markSaved($id, $messageId, (int)$this->request->getParam('recipeId', 0));
            return ['ok' => true];
        });
    }
}
