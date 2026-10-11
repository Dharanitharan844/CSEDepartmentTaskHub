<?php
/**
 * CSE Department TaskHub - Faculty Directory (Subdirectory Entrypoint)
 * 
 * PHP version 8.2+
 * Forwards to root faculty.php to ensure both /faculty.php and /faculty/ URLs work cleanly.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/faculty.php';
