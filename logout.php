<?php
/**
 * CSE Department TaskHub - User Sign Out
 * 
 * PHP version 8.2+
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

logout_user();
set_flash('info', 'You have been signed out successfully.');
redirect('login.php');
