<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\AppInfo\Application;
use OCA\CookNest\Exception\CookNestException;
use OCA\CookNest\Exception\ValidationException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Base for all JSON endpoints. They are exposed as versioned OCS routes
 * (/ocs/v2.php/apps/cooknest/api/v1/...) so that the web UI and native
 * iOS/Android clients share one API. Clients send `OCS-APIRequest: true`
 * and authenticate with the session cookie or an app password.
 */
abstract class BaseController extends OCSController {
    public function __construct(IRequest $request, private LoggerInterface $logger) {
        parent::__construct(Application::APP_ID, $request);
    }

    protected function respond(callable $callback, int $successStatus = Http::STATUS_OK): DataResponse {
        try {
            $value = $callback();
            return new DataResponse($value ?? ['ok' => true], $successStatus);
        } catch (ValidationException $e) {
            return new DataResponse(['error' => $e->getMessage(), 'errors' => $e->getErrors()], $e->getHttpStatus());
        } catch (CookNestException $e) {
            return new DataResponse(['error' => $e->getMessage()], $e->getHttpStatus());
        } catch (\InvalidArgumentException $e) {
            return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->logger->error('CookNest request failed', ['app' => Application::APP_ID, 'exception' => $e]);
            return new DataResponse(['error' => 'An unexpected error occurred'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    /** @return array<string, mixed> */
    protected function payload(string $key): array {
        $value = $this->request->getParam($key, null);
        if (is_array($value)) {
            return $value;
        }
        $params = $this->request->getParams();
        unset($params['_route'], $params['requesttoken'], $params['format']);
        return is_array($params) ? $params : [];
    }
}
