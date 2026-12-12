<?php

namespace App\Exceptions;

use DomainException;
use Throwable;

class IdolTaxStatusException extends DomainException
{
    public function __construct(
        string $message = 'Приём платежей этим айдолом временно приостановлен (требуется подтверждение статуса самозанятого).',
        public readonly string $errorCode = 'idol_npd_unavailable',
        int $code = 422,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
