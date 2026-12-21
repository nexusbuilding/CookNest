<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\AppInfo\Application;
use OCA\CookNest\Exception\CookNestException;
use OCA\CookNest\Service\CoverImageSearchService;
use OCA\CookNest\Service\ExportService;
use OCA\CookNest\Service\FileStorageService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Binary endpoints (images, attachments, exports). They stay regular routes so
 * that browsers can load them with the session cookie and mobile apps with
 * Basic auth / app passwords.
 */
final class FileController extends Controller {
    private const INLINE_MIME_TYPES = [
        'image/avif',
        'image/gif',
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
        'audio/mpeg',
        'audio/ogg',
        'audio/wav',
        'video/mp4',
        'video/ogg',
        'video/webm',
    ];

    public function __construct(
        IRequest $request,
        private LoggerInterface $logger,
        private FileStorageService $files,
        private CoverImageSearchService $coverImages,
        private ExportService $exports,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[FrontpageRoute(verb: 'GET', url: '/recipes/{id}/cover/preview')]
    public function previewCover(int $id): DataDisplayResponse|JSONResponse {
        try {
            $preview = $this->coverImages->previewCandidate($id, (string)$this->request->getParam('url', ''));
            return new DataDisplayResponse($preview['content'], 200, [
                'Content-Type' => $preview['mime'],
                'Cache-Control' => 'private, max-age=300',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[FrontpageRoute(verb: 'GET', url: '/media/{id}/watch-cover')]
    public function watchCover(int $id): DataDisplayResponse|JSONResponse {
        try {
            $file = $this->files->read($id);
            $mime = $this->safeMime((string)$file['mime']);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'], true)) {
                throw new \InvalidArgumentException('Unsupported image format');
            }
            $dimensions = @getimagesizefromstring($file['content']);
            if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] * $dimensions[1] > 20000000) {
                throw new \InvalidArgumentException('Invalid or excessively large image');
            }
            if (!function_exists('imagecreatefromstring')) {
                throw new \RuntimeException('Image conversion is unavailable');
            }
            $source = @imagecreatefromstring($file['content']);
            if ($source === false) {
                throw new \InvalidArgumentException('Image format is not supported by the server');
            }
            $scale = min(1, 320 / $dimensions[0], 160 / $dimensions[1]);
            $width = max(1, (int)round($dimensions[0] * $scale));
            $height = max(1, (int)round($dimensions[1] * $scale));
            $thumbnail = imagecreatetruecolor($width, $height);
            imagealphablending($thumbnail, false);
            imagesavealpha($thumbnail, true);
            imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $width, $height, $dimensions[0], $dimensions[1]);
            ob_start();
            try {
                if (!imagepng($thumbnail)) {
                    throw new \RuntimeException('Image conversion failed');
                }
                $content = ob_get_contents();
            } finally {
                ob_end_clean();
                imagedestroy($source);
                imagedestroy($thumbnail);
            }
            if (!is_string($content)) {
                throw new \RuntimeException('Image conversion failed');
            }
            return new DataDisplayResponse($content, 200, [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'private, max-age=3600',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[FrontpageRoute(verb: 'GET', url: '/media/{id}')]
    public function display(int $id): DataDisplayResponse|DataDownloadResponse|JSONResponse {
        try {
            $file = $this->files->read($id);
            $mime = $this->safeMime((string)$file['mime']);
            if (!in_array($mime, self::INLINE_MIME_TYPES, true)) {
                return new DataDownloadResponse($file['content'], $file['name'], 'application/octet-stream', 200, [
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store',
                ]);
            }
            return new DataDisplayResponse($file['content'], 200, [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="' . addcslashes($file['name'], '"\\') . '"',
                'Cache-Control' => 'private, max-age=3600',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self' data:; media-src 'self'",
            ]);
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[FrontpageRoute(verb: 'GET', url: '/recipes/{id}/export/{format}')]
    public function download(int $id, string $format): DataDownloadResponse|JSONResponse {
        try {
            $file = $this->exports->export($id, $format);
            return new DataDownloadResponse($file['data'], $file['filename'], $file['mime']);
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }

    private function error(\Throwable $e): JSONResponse {
        if ($e instanceof CookNestException) {
            return new JSONResponse(['error' => \OCP\Server::get(\OCA\CookNest\Service\ErrorMessages::class)->message($e)], $e->getHttpStatus());
        }
        if ($e instanceof \InvalidArgumentException) {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        }
        $this->logger->error('CookNest file request failed', ['app' => Application::APP_ID, 'exception' => $e]);
        return new JSONResponse(['error' => 'Unexpected error'], Http::STATUS_INTERNAL_SERVER_ERROR);
    }

    private function safeMime(string $mime): string {
        $mime = mb_strtolower(trim(explode(';', $mime, 2)[0]));
        return preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#', $mime) === 1 ? $mime : 'application/octet-stream';
    }
}
