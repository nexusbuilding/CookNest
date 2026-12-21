<?php

declare(strict_types=1);

namespace OCA\CookNest\Exception;

final class NotFoundException extends CookNestException {
    public function __construct(string $message = 'Resource not found') {
        parent::__construct($message, 404);
    }
}
