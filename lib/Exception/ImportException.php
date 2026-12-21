<?php

declare(strict_types=1);

namespace OCA\CookNest\Exception;

final class ImportException extends CookNestException {
    public function __construct(string $message, ?\Throwable $previous = null) {
        parent::__construct($message, 422, $previous);
    }
}
