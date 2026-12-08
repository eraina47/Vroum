<?php

declare(strict_types=1);

namespace Vroum\Services;

interface MailTransport
{
    public function send(string $recipient, string $subject, string $body): bool;
}
