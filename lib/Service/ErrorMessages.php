<?php

declare(strict_types=1);

namespace OCA\CookNest\Service;

use OCA\CookNest\Exception\CookNestException;
use OCA\CookNest\Exception\ImportException;
use OCP\IL10N;

/**
 * Turns technical failures (blocked local addresses, refused connections,
 * timeouts, HTTP errors of AI or search services) into messages that say
 * what went wrong and how to fix it, translated for the current user.
 */
final class ErrorMessages {
    public function __construct(private IL10N $l10n) {
    }

    /** Translated display name of a service, e.g. "The AI service". */
    public function label(string $service): string {
        return $this->l10n->t($service);
    }

    /** User-facing, translated message for any exception. */
    public function message(\Throwable $e, ?string $service = null): string {
        $known = $e instanceof CookNestException ? $e : $this->explain($e, $service);
        if ($known === null) {
            return $this->l10n->t('An unexpected error occurred: %s. Details are in the Nextcloud log.', [$this->shorten($e->getMessage())]);
        }
        $text = $this->l10n->t($known->getMessage(), $known->getParams());
        $cause = $known->getPrevious();
        if ($cause !== null && !$cause instanceof CookNestException && !str_contains($text, $this->shorten($cause->getMessage(), 60))) {
            // Show the low-level reason too, so problems can be diagnosed without the server log.
            $text .= ' ' . $this->l10n->t('Technical detail: %s', [$this->shorten($cause->getMessage(), 220)]);
        }
        return $text;
    }

    /**
     * Maps HTTP client failures to a CookNestException with an English template.
     * Returns null for errors it does not recognise.
     */
    public function explain(\Throwable $e, ?string $service = null): ?CookNestException {
        if ($e instanceof CookNestException) {
            return $e;
        }
        $service = $service !== null ? $this->l10n->t($service) : $this->l10n->t('The external service');
        $url = $this->url($e);
        $target = $url !== null ? $this->origin($url) : null;

        if ($e instanceof \OCP\Http\Client\LocalServerException || str_contains($e->getMessage(), 'violates local access rules')) {
            $host = $target ?? (preg_match('/\(([^)]+)\)|Host "([^"]+)"/', $e->getMessage(), $m) === 1 ? ($m[1] ?: $m[2]) : '?');
            return (new ImportException('Nextcloud blocks connections to addresses in your local network (%1$s). An administrator can allow them with: occ config:system:set allow_local_remote_servers --value=true --type=boolean (Docker: docker exec -u www-data <container> php occ …)', $e))->withParams([$host]);
        }
        if (str_contains($e->getMessage(), 'No DNS record found') || str_contains($e->getMessage(), 'Could not resolve host')) {
            return (new ImportException('%1$s: the address %2$s could not be found. Check the spelling of the address.', $e))->withParams([$service, $target ?? '?']);
        }

        $curl = $this->curlError($e->getMessage());
        if ($curl === 28 || stripos($e->getMessage(), 'timed out') !== false) {
            return (new ImportException('%1$s at %2$s did not answer in time. Large local models can take several minutes: increase the timeout in the CookNest settings or use a smaller model.', $e))->withParams([$service, $target ?? '?']);
        }
        if ($curl === 7 || stripos($e->getMessage(), 'Connection refused') !== false || stripos($e->getMessage(), 'Failed to connect') !== false) {
            return (new ImportException('%1$s at %2$s is not reachable. Check that the service is running and that the Nextcloud server can reach this address (for Ollama: OLLAMA_HOST=0.0.0.0 and the firewall).', $e))->withParams([$service, $target ?? '?']);
        }
        if ($curl === 60 || $curl === 35 || stripos($e->getMessage(), 'SSL') !== false) {
            return (new ImportException('%1$s at %2$s: the secure connection failed (%3$s). Check the certificate or use the correct http/https address.', $e))->withParams([$service, $target ?? '?', $this->shorten($e->getMessage(), 120)]);
        }

        $response = method_exists($e, 'getResponse') ? $e->getResponse() : null;
        if ($response !== null && method_exists($response, 'getStatusCode')) {
            $status = (int)$response->getStatusCode();
            $detail = $this->detail((string)$response->getBody());
            return $this->httpError($service, $status, $detail, $target, $e);
        }
        if ($curl !== null) {
            return (new ImportException('%1$s at %2$s could not be reached: %3$s', $e))->withParams([$service, $target ?? '?', $this->shorten($e->getMessage(), 160)]);
        }
        return null;
    }

    /** Explains a non-2xx answer of an external service. */
    public function httpError(string $service, int $status, string $detail, ?string $target = null, ?\Throwable $previous = null): CookNestException {
        $service = $this->l10n->t($service);
        $where = $target ?? '?';
        if ($status === 401 || $status === 403) {
            return (new ImportException('%1$s rejected the API key (HTTP %2$s). Check the key in the CookNest settings.', $previous))->withParams([$service, $status]);
        }
        if ($status === 404 && preg_match('/model.*not found|not found.*model|pull/i', $detail) === 1) {
            return (new ImportException('%1$s does not know this model: %2$s. Check the model name in the settings (for Ollama see "ollama list").', $previous))->withParams([$service, $detail]);
        }
        if ($status === 404) {
            return (new ImportException('%1$s answered "not found" (HTTP 404) at %2$s. Check the endpoint URL in the settings.', $previous))->withParams([$service, $where]);
        }
        if ($status === 429) {
            return (new ImportException('%1$s reports too many requests or an exhausted quota (HTTP 429). Please try again later.', $previous))->withParams([$service]);
        }
        if ($detail !== '') {
            return (new ImportException('%1$s returned an error (HTTP %2$s): %3$s', $previous))->withParams([$service, $status, $detail]);
        }
        return (new ImportException('%1$s returned an error (HTTP %2$s).', $previous))->withParams([$service, $status]);
    }

    /** Extracts a readable message from a JSON or text error body. */
    public function detail(string $body): string {
        $body = trim($body);
        if ($body === '') {
            return '';
        }
        $json = json_decode($body, true);
        if (is_array($json)) {
            $candidates = [$json['error']['message'] ?? null, $json['error'] ?? null, $json['message'] ?? null, $json['detail'] ?? null, $json['ocs']['meta']['message'] ?? null];
            foreach ($candidates as $candidate) {
                if (is_string($candidate) && trim($candidate) !== '') {
                    return $this->shorten($candidate, 240);
                }
            }
        }
        if (str_starts_with($body, '<')) {
            return '';
        }
        return $this->shorten($body, 240);
    }

    private function url(\Throwable $e): ?string {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if (method_exists($current, 'getRequest')) {
                try {
                    return (string)$current->getRequest()->getUri();
                } catch (\Throwable) {
                }
            }
        }
        return null;
    }

    private function origin(string $url): string {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host'])) {
            return $url;
        }
        return ($parts['scheme'] ?? 'http') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private function curlError(string $message): ?int {
        return preg_match('/cURL error (\d+)/', $message, $m) === 1 ? (int)$m[1] : null;
    }

    private function shorten(string $text, int $length = 200): string {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? $text);
        $text = preg_replace('~\s*\(see https?://curl\.haxx\.se[^)]*\)~', '', $text) ?? $text;
        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
    }
}
