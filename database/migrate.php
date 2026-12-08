<?php

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

connect_database();

fwrite(STDOUT, "Base de données prête.\n");
