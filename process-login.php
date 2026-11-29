<?php

declare(strict_types=1);

// Keep the legacy endpoint working while routing authentication through
// the same handler used by login.php.
require_once __DIR__ . '/auth.php';
