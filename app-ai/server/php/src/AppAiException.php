<?php

declare(strict_types=1);

namespace Dowaba\AppAi;

use RuntimeException;

final class AppAiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $response
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly int $statusCode,
        string $message,
        public readonly array $response = [],
    ) {
        parent::__construct($message, $statusCode);
    }
}
