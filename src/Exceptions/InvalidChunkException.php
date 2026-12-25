<?php

declare(strict_types=1);

namespace RahulHaque\Filepond\Exceptions;

use Exception;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class InvalidChunkException extends Exception implements HttpExceptionInterface
{
    protected $message = 'Invalid or corrupted chunk received.';

    protected $code = 400;

    /**
     * Get the HTTP status code for the exception
     */
    public function getStatusCode(): int
    {
        return $this->code;
    }

    /**
     * Get the HTTP headers for the exception
     */
    public function getHeaders(): array
    {
        return [];
    }
}
