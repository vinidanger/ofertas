<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erro de integração com mensagem já em português claro para o cliente.
 * $sessionExpired = true indica que a credencial do cliente precisa ser refeita.
 * $retryAfter (segundos) vem quando a API pediu para esperar (HTTP 429).
 */
class IntegrationException extends RuntimeException
{
    public function __construct(
        string $message,
        public bool $sessionExpired = false,
        ?\Throwable $previous = null,
        public ?int $retryAfter = null,
        public ?int $httpStatus = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
