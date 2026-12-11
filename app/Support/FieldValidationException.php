<?php

declare(strict_types=1);

namespace Vroum\Support;

use InvalidArgumentException;

final class FieldValidationException extends InvalidArgumentException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
