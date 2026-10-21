<?php
/**
 * CSE Department TaskHub - Database Initializer
 *
 * PHP version 8.2+
 * Verifies the database and imports the existing schema.
 * Does not create demo users, faculty members, tasks, or assignments.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

/**
 * Verify the database and ensure the schema tables exist.
 *
 * Existing records are preserved.
 */
function run_database_init(): array
{
    $results = [];

    try {
        // 1. Connect to the MySQL server.
        $serverDsn = sprintf(
            'mysql:host=%s;port=%d;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_CHARSET
        );

        $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        // 2. Verify the database exists.
        $serverPdo->exec(
            'CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` 
             CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );

        $results[] = 'Database verified successfully.';

        // 3. Connect to the application database.
        require_once dirname(__DIR__) . '/includes/db.php';

        $pdo = get_db_connection();

        // 4. Locate the schema file.
        $schemaPath = dirname(__DIR__) . '/database/schema.sql';

        if (!is_file($schemaPath)) {
            return [
                'success' => false,
                'error' => 'Schema file not found: ' . $schemaPath,
            ];
        }

        // 5. Import the schema.
        // The schema uses CREATE TABLE IF NOT EXISTS to preserve
        // existing tables and their records.
        $sql = file_get_contents($schemaPath);

        if ($sql === false) {
            return [
                'success' => false,
                'error' => 'Unable to read schema.sql.',
            ];
        }

        $pdo->exec($sql);

        $results[] = 'Database schema verified/imported successfully.';

        // 6. Count existing users.
        $userCount = (int) $pdo
            ->query('SELECT COUNT(*) FROM users')
            ->fetchColumn();

        $results[] = sprintf(
            'Existing user accounts: %d. Existing accounts were preserved.',
            $userCount
        );

        // 7. Report existing tasks without creating sample tasks.
        $taskCount = (int) $pdo
            ->query('SELECT COUNT(*) FROM tasks')
            ->fetchColumn();

        $results[] = sprintf(
            'Existing department tasks: %d. No demo tasks were created.',
            $taskCount
        );

        return [
            'success' => true,
            'messages' => $results,
        ];

    } catch (Throwable $e) {
        error_log('Database initialization error: ' . $e->getMessage());

        return [
            'success' => false,
            'error' => 'Database initialization failed. Check the PHP error log.',
        ];
    }
}

// Run only when this file is accessed directly.
$isDirectCli = (
    PHP_SAPI === 'cli'
    && isset($argv[0])
    && realpath($argv[0]) === realpath(__FILE__)
);

$isDirectWeb = (
    isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)
);

if ($isDirectCli || $isDirectWeb) {
    $result = run_database_init();

    if (PHP_SAPI === 'cli') {
        if ($result['success']) {
            echo "SUCCESS:\n";
            echo implode("\n", $result['messages']) . "\n";
        } else {
            echo 'ERROR: ' . $result['error'] . "\n";
            exit(1);
        }
    } else {
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            $result,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );
    }
}