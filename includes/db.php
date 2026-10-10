<?php
/**
 * CSE Department TaskHub - Database Connection Provider (PDO)
 * 
 * PHP version 8.2+
 * Implements robust PDO connection management, prepared statement defaults,
 * error handling and connection status checks.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

/**
 * Returns a shared PDO instance (singleton pattern across request)
 * 
 * @throws PDOException if connection fails
 * @return PDO
 */
function get_db_connection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_PERSISTENT         => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET . " COLLATE " . DB_CHARSET . "_unicode_ci"
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        // Safe logging without leaking credentials
        error_log(sprintf(
            '[CSEDepartmentTaskHub] Database connection failed on host %s:%d, db %s: %s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            $e->getMessage()
        ));

        if (APP_ENV === 'development') {
            throw new PDOException(
                'Database Connection Failed: ' . $e->getMessage() . 
                '. (Ensure MySQL is running in XAMPP and database "' . DB_NAME . '" exists or import database/schema.sql)',
                (int)$e->getCode()
            );
        }

        throw new PDOException('A secure database connection could not be established. Please contact the administrator.');
    }
}

/**
 * Health check to test database connectivity without throwing unhandled exceptions.
 * Useful for the foundation dashboard and installer checks.
 * 
 * @return array{connected: bool, message: string, server_version: ?string, tables: array<string>}
 */
function check_db_health(): array
{
    try {
        $pdo = get_db_connection();
        $serverVersion = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);

        // Fetch available tables in the database
        $stmt = $pdo->query('SHOW TABLES');
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        return [
            'connected'      => true,
            'message'        => 'Connected successfully to ' . DB_NAME,
            'server_version' => (string)$serverVersion,
            'tables'         => $tables
        ];
    } catch (Throwable $e) {
        return [
            'connected'      => false,
            'message'        => $e->getMessage(),
            'server_version' => null,
            'tables'         => []
        ];
    }
}

/**
 * Helper to run a parameterized query and return the statement
 */
function db_query(string $sql, array $params = []): PDOStatement
{
    $pdo = get_db_connection();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/**
 * Helper to fetch a single row as associative array
 */
function db_fetch_one(string $sql, array $params = []): ?array
{
    $stmt = db_query($sql, $params);
    $result = $stmt->fetch();
    return $result === false ? null : $result;
}

/**
 * Helper to fetch a single scalar value from the first column of the first row
 */
function db_fetch_value(string $sql, array $params = []): mixed
{
    $stmt = db_query($sql, $params);
    return $stmt->fetchColumn();
}

/**
 * Helper to fetch all rows as associative array
 */
function db_fetch_all(string $sql, array $params = []): array
{
    $stmt = db_query($sql, $params);
    return $stmt->fetchAll();
}

/**
 * Helper to execute an INSERT/UPDATE/DELETE query
 */
function db_execute(string $sql, array $params = []): bool
{
    $stmt = db_query($sql, $params);
    return $stmt->rowCount() >= 0;
}

/**
 * Helper to get the last inserted ID
 */
function db_last_insert_id(): string
{
    return get_db_connection()->lastInsertId();
}
