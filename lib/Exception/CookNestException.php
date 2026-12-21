<?php

declare(strict_types=1);

namespace OCA\CookNest\Exception;

/**
 * Base exception whose message is an English l10n template; the API layer
 * translates it with the given parameters (vsprintf style %s / %1$s).
 */
class CookNestException extends \RuntimeException {
    /** @var list<string> */
    private array $params = [];

    public function __construct(string $message, private readonly int $httpStatus = 400, ?\Throwable $previous = null) {
        parent::__construct($message, 0, $previous);
    }

    public function getHttpStatus(): int {
        return $this->httpStatus;
    }

    /** @param list<scalar> $params */
    public function withParams(array $params): static {
        $this->params = array_map('strval', $params);
        return $this;
    }

    /** @return list<string> */
    public function getParams(): array {
        return $this->params;
    }

    /** Message with parameters filled in, untranslated (for logs and tests). */
    public function plainMessage(): string {
        return $this->params === [] ? $this->getMessage() : vsprintf($this->getMessage(), $this->params);
    }
}
