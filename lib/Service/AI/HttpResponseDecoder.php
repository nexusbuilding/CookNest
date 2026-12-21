<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\AI;

use OCA\CookNest\Exception\ImportException;
use OCA\CookNest\Service\ErrorMessages;
use OCP\Http\Client\IResponse;

final class HttpResponseDecoder {
    public function __construct(private ErrorMessages $errors) {
    }

    /** @return array<string, mixed> */
    public function json(IResponse $response, string $provider): array {
        $body = $response->getBody();
        if (is_resource($body)) {
            $body = stream_get_contents($body);
        }
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw $this->errors->httpError($provider, $response->getStatusCode(), $this->errors->detail((string)$body));
        }
        try {
            $decoded = json_decode((string)$body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw (new ImportException('%s did not answer with JSON. Check that the endpoint URL points to the API.', $e))->withParams([$provider]);
        }
        if (!is_array($decoded)) {
            throw (new ImportException('%s returned an unexpected response', null))->withParams([$provider]);
        }
        return $decoded;
    }
}
