<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\Service\FileStorageService;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

final class MediaController extends BaseController {

    public function __construct(IRequest $request, LoggerInterface $logger, private FileStorageService $files) {
        parent::__construct($request, $logger);
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1/recipes/{recipeId}/media')]
    public function upload(int $recipeId): DataResponse {
        return $this->respond(function () use ($recipeId): array {
            $upload = $this->request->getUploadedFile('file');
            if (!is_array($upload)) {
                throw new \OCA\CookNest\Exception\ValidationException('No file was uploaded', ['file' => 'Required']);
            }
            return ['media' => $this->files->upload(
                $recipeId,
                $upload,
                $this->request->getParam('kind', null),
                $this->request->getParam('altText', null),
            )];
        });
    }

    #[NoAdminRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1/recipes/{recipeId}/media/{mediaId}')]
    public function delete(int $recipeId, int $mediaId): DataResponse {
        return $this->respond(function () use ($recipeId, $mediaId): array {
            $this->files->delete($recipeId, $mediaId);
            return ['ok' => true];
        });
    }
}
