<?php

declare(strict_types=1);

namespace Vroum\Support;

use RuntimeException;

/**
 * Refus métier d'une action de corbeille (restauration ou purge) :
 * le message est destiné à être affiché tel quel à l'utilisateur.
 */
final class TrashActionRefusedException extends RuntimeException
{
}
