<?php

declare(strict_types=1);

namespace OCA\CookNest\Exception;

final class ForbiddenException extends CookNestException {
    public function __construct(string $message = 'Access denied') {
        parent::__construct($message, 403);
    }
}
