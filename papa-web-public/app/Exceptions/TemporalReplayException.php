<?php

namespace App\Exceptions;

use RuntimeException;

class TemporalReplayException extends RuntimeException
{
    public function __construct(
        public readonly string $failureCode,
        string $message,
        public readonly string $path = 'manifest',
        public readonly array $context = []
    ) {
        parent::__construct($message);
    }

    public function toArray(): array
    {
        return [
            'error_code' => $this->failureCode,
            'path' => $this->path,
            'message' => $this->getMessage(),
            'context' => $this->context,
        ];
    }
}
