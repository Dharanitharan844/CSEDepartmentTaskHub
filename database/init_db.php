<?php
/**
 * CSE Department TaskHub - Database Initializer & Academic Test Seeder
 * 
 * PHP version 8.2+
 * Ensures database exists, imports schema.sql, and provisions
 * standard testing credentials (HOD and Faculty) for development evaluation.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

function run_database_init(): array
{
    $results = [];

    // 1. Establish initial connection to MySQL server
    try {
        $serverDsn = sprintf('mysql:host=%s;port=%d;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
        $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);
        $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $results[] = "Database `" . DB_NAME . "` verified / created.";
    } catch (PDOException $e) {
        return ['success' => false, 'error' => "Failed to connect to MySQL server: " . $e->getMessage()];
    }

    // 2. Connect to the specific database
    require_once dirname(__DIR__) . '/includes/db.php';
    require_once dirname(__DIR__) . '/includes/auth.php';

    try {
        $pdo = get_db_connection();

        // 3. Import schema.sql
        $schemaPath = dirname(__DIR__) . '/database/schema.sql';
        if (!file_exists($schemaPath)) {
            return ['success' => false, 'error' => "Schema file not found at: {$schemaPath}"];
        }

        $sql = file_get_contents($schemaPath);
        $pdo->exec($sql);
        $results[] = "Schema tables and initial roles imported successfully.";

        // 4. Provision Seed Users if none exist
        $userCountStmt = $pdo->query("SELECT COUNT(*) FROM users");
        $userCount = (int)$userCountStmt->fetchColumn();

        if ($userCount === 0) {
            $defaultPasswordHash = hash_password('password123');

            // HOD User
            $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, status)
                VALUES ('hod_raman', 'hod.cse@institution.edu', :pwd, 'Dr. K. Raman', 'active')")
                ->execute([':pwd' => $defaultPasswordHash]);
            $hodId = (int)$pdo->lastInsertId();

            // Faculty User 1
            $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, status)
                VALUES ('faculty_anitha', 'anitha.cse@institution.edu', :pwd, 'Dr. S. Anitha', 'active')")
                ->execute([':pwd' => $defaultPasswordHash]);
            $anithaId = (int)$pdo->lastInsertId();

            // Faculty User 2
            $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, status)
                VALUES ('faculty_vignesh', 'vignesh.cse@institution.edu', :pwd, 'Prof. M. Vignesh', 'active')")
                ->execute([':pwd' => $defaultPasswordHash]);
            $vigneshId = (int)$pdo->lastInsertId();

            // Role IDs
            $roleHodId = (int)$pdo->query("SELECT id FROM roles WHERE name = 'HOD'")->fetchColumn();
            $roleFacultyId = (int)$pdo->query("SELECT id FROM roles WHERE name = 'FACULTY'")->fetchColumn();

            // Assign User Roles
            $urStmt = $pdo->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (:uid, :rid)");
            $urStmt->execute([':uid' => $hodId, ':rid' => $roleHodId]);
            $urStmt->execute([':uid' => $anithaId, ':rid' => $roleFacultyId]);
            $urStmt->execute([':uid' => $vigneshId, ':rid' => $roleFacultyId]);

            // Create Faculty Profiles
            $fpStmt = $pdo->prepare("INSERT INTO faculty_profiles (user_id, employee_id, designation, department, phone)
                VALUES (:uid, :emp, :desig, 'Computer Science and Engineering', :phone)");
            $fpStmt->execute([':uid' => $hodId, ':emp' => 'CSE-HOD-01', ':desig' => 'Professor & Head of Department', ':phone' => '+919840112233']);
            $fpStmt->execute([':uid' => $anithaId, ':emp' => 'CSE-FAC-02', ':desig' => 'Associate Professor', ':phone' => '+919840223344']);
            $fpStmt->execute([':uid' => $vigneshId, ':emp' => 'CSE-FAC-03', ':desig' => 'Assistant Professor', ':phone' => '+919840334455']);

            // Responsibilities
            $respExamId = (int)$pdo->query("SELECT id FROM responsibilities WHERE code = 'EXAM_COORDINATOR'")->fetchColumn();
            $respLabId = (int)$pdo->query("SELECT id FROM responsibilities WHERE code = 'LAB_INCHARGE'")->fetchColumn();

            $anithaProfId = (int)$pdo->query("SELECT id FROM faculty_profiles WHERE user_id = {$anithaId}")->fetchColumn();
            $vigneshProfId = (int)$pdo->query("SELECT id FROM faculty_profiles WHERE user_id = {$vigneshId}")->fetchColumn();

            if ($respExamId && $anithaProfId) {
                $pdo->prepare("INSERT INTO faculty_roles (faculty_id, responsibility_id, academic_year, assigned_by)
                    VALUES (:fid, :rid, '2026-2027', :by)")->execute([':fid' => $anithaProfId, ':rid' => $respExamId, ':by' => $hodId]);
            }
            if ($respLabId && $vigneshProfId) {
                $pdo->prepare("INSERT INTO faculty_roles (faculty_id, responsibility_id, academic_year, assigned_by)
                    VALUES (:fid, :rid, '2026-2027', :by)")->execute([':fid' => $vigneshProfId, ':rid' => $respLabId, ':by' => $hodId]);
            }

            // Create Sample Department Tasks
            $taskStmt = $pdo->prepare("INSERT INTO tasks (title, description, category, priority, status, due_date, created_by)
                VALUES (:title, :desc, :cat, :prio, :stat, :due, :by)");

            // Task 1: For Dr. Anitha (Assigned)
            $taskStmt->execute([
                ':title' => 'NBA Criteria 4: Student Performance & Course Outcome Attainment',
                ':desc'  => 'Compile direct and indirect assessment records, CO-PO attainment matrices, and course exit survey analysis for Odd Semester 2026.',
                ':cat'   => 'Accreditation',
                ':prio'  => 'high',
                ':stat'  => 'assigned',
                ':due'   => date('Y-m-d 17:00:00', strtotime('+5 days')),
                ':by'    => $hodId
            ]);
            $task1Id = (int)$pdo->lastInsertId();

            // Task 2: For Dr. Anitha (Assigned)
            $taskStmt->execute([
                ':title' => 'Internal Assessment 1: Question Paper Verification & Scheme of Evaluation',
                ':desc'  => 'Review and finalize question bank submissions from course handlers against Bloom’s Taxonomy mapping, with detailed answer key documentation.',
                ':cat'   => 'Examination',
                ':prio'  => 'urgent',
                ':stat'  => 'assigned',
                ':due'   => date('Y-m-d 17:00:00', strtotime('+3 days')),
                ':by'    => $hodId
            ]);
            $task2Id = (int)$pdo->lastInsertId();

            // Task 3: For Prof. Vignesh (Assigned)
            $taskStmt->execute([
                ':title' => 'Lab Infrastructure & Software Compliance Audit (Cloud Computing Lab)',
                ':desc'  => 'Audit workstation software licenses, system health registers, stock register maintenance, and backup configurations in Lab 3.',
                ':cat'   => 'Infrastructure',
                ':prio'  => 'medium',
                ':stat'  => 'assigned',
                ':due'   => date('Y-m-d 17:00:00', strtotime('+7 days')),
                ':by'    => $hodId
            ]);
            $task3Id = (int)$pdo->lastInsertId();

            // Task Assignments
            $asgnStmt = $pdo->prepare("INSERT INTO task_assignments (task_id, assigned_to, assigned_by, status, remarks)
                VALUES (:tid, :to, :by, :stat, :rem)");

            $asgnStmt->execute([
                ':tid'  => $task1Id,
                ':to'   => $anithaId,
                ':by'   => $hodId,
                ':stat' => 'in_progress',
                ':rem'  => 'Please coordinate with NBA steering committee.'
            ]);
            $asgnStmt->execute([
                ':tid'  => $task2Id,
                ':to'   => $anithaId,
                ':by'   => $hodId,
                ':stat' => 'pending',
                ':rem'  => 'Ensure compliance with university examination standards.'
            ]);
            $asgnStmt->execute([
                ':tid'  => $task3Id,
                ':to'   => $vigneshId,
                ':by'   => $hodId,
                ':stat' => 'in_progress',
                ':rem'  => 'Prepare report for upcoming department advisory board visit.'
            ]);

            $results[] = "Seed users (Dr. K. Raman - HOD, Dr. S. Anitha - Faculty, Prof. M. Vignesh - Faculty) and 3 sample academic tasks provisioned.";
        } else {
            $results[] = "Existing user accounts detected ({$userCount} records). Retained existing data without overwriting.";
        }

        return ['success' => true, 'messages' => $results];

    } catch (Throwable $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Reset default sample seed tasks (Tasks 1, 2, 3) to their clean initial state.
 * Removes any test submissions on these tasks and resets their statuses.
 */
function reset_seed_tasks(): bool
{
    try {
        $pdo = get_db_connection();
        $pdo->exec("DELETE FROM task_submissions WHERE task_id IN (1, 2, 3)");
        $pdo->exec("UPDATE tasks SET status = 'assigned', completed_at = NULL WHERE id IN (1, 2, 3)");
        $pdo->exec("UPDATE task_assignments SET status = 'in_progress', completed_at = NULL WHERE id = 1");
        $pdo->exec("UPDATE task_assignments SET status = 'pending', completed_at = NULL WHERE id = 2");
        $pdo->exec("UPDATE task_assignments SET status = 'in_progress', completed_at = NULL WHERE id = 3");
        return true;
    } catch (Throwable) {
        return false;
    }
}

// Only run immediately if invoked directly as the primary entry point script
$isDirectCli = (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__));
$isDirectWeb = (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__));

if ($isDirectCli || $isDirectWeb) {
    $res = run_database_init();
    if (php_sapi_name() === 'cli') {
        echo ($res['success'] ? "SUCCESS:\n" . implode("\n", $res['messages']) : "ERROR: " . $res['error']) . "\n";
    } else {
        header('Content-Type: application/json');
        echo json_encode($res, JSON_PRETTY_PRINT);
    }
}
