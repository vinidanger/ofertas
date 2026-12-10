<?php

namespace App\Stores\MercadoLivre;

use App\Exceptions\IntegrationException;

class MlApiException extends IntegrationException
{
    public function __construct(string $message, public int $status = 0)
    {
        parent::__construct($message, in_array($status, [401, 403], true));
    }
}
