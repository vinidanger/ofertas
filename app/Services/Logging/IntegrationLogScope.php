<?php

namespace App\Services\Logging;

/** Uma chamada em andamento; fecha com ok() ou fail(). */
class IntegrationLogScope
{
    protected bool $closed = false;
    protected array $context = [];

    public function __construct(
        protected string $service,
        protected string $action,
        protected ?string $endpoint,
        protected mixed $request,
        protected string $direction,
        protected int $startedAt,
    ) {
    }

    public function with(array $context): static
    {
        $this->context = array_merge($this->context, $context);
        return $this;
    }

    public function ok(?int $httpStatus = null, mixed $response = null): void
    {
        $this->close('success', $httpStatus, $response, null);
    }

    public function fail(string $error, ?int $httpStatus = null, mixed $response = null): void
    {
        $this->close('error', $httpStatus, $response, $error);
    }

    protected function close(string $status, ?int $httpStatus, mixed $response, ?string $error): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        IntegrationLogger::write([
            'service' => $this->service,
            'action' => $this->action,
            'direction' => $this->direction,
            'status' => $status,
            'http_status' => $httpStatus,
            'duration_ms' => (int) round((hrtime(true) - $this->startedAt) / 1_000_000),
            'endpoint' => $this->endpoint,
            'request' => $this->request,
            'response' => $response,
            'error' => $error,
            'context' => $this->context,
        ]);
    }
}
