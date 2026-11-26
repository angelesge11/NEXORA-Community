<?php

namespace App\Support;

use RuntimeException;

/** A business-rule refusal with the HTTP status it should map to. Framework-free; rendered as JSON in bootstrap/app.php. */
final class RuleViolation extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}
