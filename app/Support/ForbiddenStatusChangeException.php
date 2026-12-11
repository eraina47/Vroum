<?php

declare(strict_types=1);

namespace Vroum\Support;

use RuntimeException;

/** Le rôle de l'utilisateur ne permet pas ce changement de statut (réponse 403). */
final class ForbiddenStatusChangeException extends RuntimeException
{
}
