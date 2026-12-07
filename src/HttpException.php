<?php
declare(strict_types=1);

final class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $statusCode,
        string $message,
        public readonly array $details = []
    ) {
        parent::__construct($message);
    }
}
