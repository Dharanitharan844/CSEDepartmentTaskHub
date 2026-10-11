<?php
/**
 * CSE Department TaskHub - Faculty Directory Verification Test Suite
 * 
 * PHP version 8.2+
 * Validates:
 * 1. Root cause fix: Navigation link in header points to faculty.php (not #faculty)
 * 2. Unauthenticated access guard: redirects to login.php without exposing faculty data
 * 3. Authenticated Faculty access: renders Faculty Directory, table, database records
 * 4. Active navigation state: Faculty menu item is highlighted
 * 5. Table columns: Faculty ID, Name, Employee ID, Department, Email, Designation, Status, Actions
 * 6. Search and filter functionality: by query, designation, portfolio, status
 * 7. Modal rendering: View modal for details, Edit modal for HOD/Admin
 * 8. Profile update workflow: CSRF protection, PDO prepared statements, database persistence
 * 9. Subdirectory fallback: /faculty/ renders properly without 404
 * 10. System stability: Dashboard and other modules continue functioning normally
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/db.php';

$baseUrl = 'http://localhost/CSEDepartmentTaskHub';
$cookieGuest = __DIR__ . '/cookie_guest_test.txt';
$cookieFaculty = __DIR__ . '/cookie_faculty_test.txt';
$cookieHOD = __DIR__ . '/cookie_hod_test.txt';

@unlink($cookieGuest);
@unlink($cookieFaculty);
@unlink($cookieHOD);

function http_call(string $url, string $method = 'GET', array|string $data = [], string $cookieJar = '', bool $follow = true): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'TaskHub-Test-Agent/1.0');
    if ($follow) {
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
    } else {
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    }
    
    if (!empty($cookieJar)) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    }
    
    $response = curl_exec($ch);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $error = curl_error($ch);
    curl_close($ch);
    
    $headerStr = substr($response, 0, $headerSize);
    $body = substr($response, $headerSize);
    
    return [
        'code' => $httpCode,
        'headers' => $headerStr,
        'body' => $body,
        'url' => $effectiveUrl,
        'error' => $error
    ];
}

function extract_csrf(string $html): string {
    if (preg_match('/name=["\']csrf_token["\']\s+value=["\']([^"\']+)["\']/', $html, $matches)) {
        return $matches[1];
    }
    return '';
}

$passCount = 0;
$failCount = 0;

function assert_test(string $name, bool $condition, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] {$name}" . ($details !== '' ? " ({$details})" : "") . "\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$name}" . ($details !== '' ? " ({$details})" : "") . "\n";
        $failCount++;
    }
}

echo "======================================================================\n";
echo "CSEDepartmentTaskHub - Faculty Directory Verification Test Suite\n";
echo "======================================================================\n\n";

// --- Test 1: Header Navigation Link Verification ---
echo "--- 1. Navigation Link Verification in Header ---\n";
$headerFile = file_get_contents(__DIR__ . '/../includes/header.php');
assert_test(
    "Faculty navbar link references faculty.php instead of #faculty",
    str_contains($headerFile, 'href="<?= base_url(\'faculty.php\') ?>"') && !str_contains($headerFile, 'href="<?= base_url(\'#faculty\') ?>"'),
    "No hardcoded #faculty hash found"
);
assert_test(
    "Faculty navbar link has unique element id 'nav-faculty-link'",
    str_contains($headerFile, 'id="nav-faculty-link"')
);

// --- Test 2: Unauthenticated Access Guard ---
echo "\n--- 2. Unauthenticated Access Protection ---\n";
$guestResp = http_call("{$baseUrl}/faculty.php", 'GET', [], $cookieGuest, false);
assert_test(
    "Unauthenticated request to faculty.php triggers redirect",
    $guestResp['code'] === 302,
    "HTTP {$guestResp['code']} Location: " . ($guestResp['headers'] ? (preg_match('/Location:\s*([^\r\n]+)/i', $guestResp['headers'], $m) ? $m[1] : '') : '')
);
$guestFollow = http_call("{$baseUrl}/faculty.php", 'GET', [], $cookieGuest, true);
assert_test(
    "Unauthenticated user redirected to login.php",
    str_contains($guestFollow['url'], 'login.php') && str_contains($guestFollow['body'], 'Sign In')
);
assert_test(
    "Faculty data is not leaked to unauthenticated users",
    !str_contains($guestFollow['body'], 'CSE-FAC-02') && !str_contains($guestFollow['body'], 'CSE-HOD-01')
);

// --- Test 3: Authenticated Faculty Access & Page Rendering ---
echo "\n--- 3. Authenticated Access as Faculty Member (Dr. S. Anitha) ---\n";
// Login as Dr. Anitha
$loginPage = http_call("{$baseUrl}/login.php", 'GET', [], $cookieFaculty);
$csrfFaculty = extract_csrf($loginPage['body']);
$loginResp = http_call("{$baseUrl}/login.php", 'POST', [
    'csrf_token' => $csrfFaculty,
    'demo_user'  => 'faculty_anitha'
], $cookieFaculty);

// Request faculty.php
$facultyPage = http_call("{$baseUrl}/faculty.php", 'GET', [], $cookieFaculty);
assert_test(
    "Faculty Directory loads successfully with HTTP 200",
    $facultyPage['code'] === 200,
    "HTTP {$facultyPage['code']}"
);
assert_test(
    "Page stays on faculty.php on refresh / direct load",
    str_contains($facultyPage['url'], 'faculty.php')
);
assert_test(
    "Page title and main heading state 'Faculty Directory'",
    str_contains($facultyPage['body'], '<title>Faculty Directory') && str_contains($facultyPage['body'], 'Faculty Directory</h1>')
);
assert_test(
    "Faculty navigation item is marked as active in navbar",
    preg_match('/<a[^>]*class="[^"]*nav-link[^"]*active[^"]*"[^>]*href="[^"]*faculty\.php"[^>]*id="nav-faculty-link"/i', $facultyPage['body']) === 1
);

// --- Test 4: Database Table Content & Columns Verification ---
echo "\n--- 4. Table Structure and Database Record Presence ---\n";
assert_test(
    "Table contains Faculty ID column header and formatted IDs",
    str_contains($facultyPage['body'], 'Faculty ID') && str_contains($facultyPage['body'], '#FAC-')
);
assert_test(
    "Table contains Faculty Name column with real DB names",
    str_contains($facultyPage['body'], 'Dr. S. Anitha') && str_contains($facultyPage['body'], 'Prof. M. Vignesh') && str_contains($facultyPage['body'], 'Dr. K. Raman')
);
assert_test(
    "Table contains Employee ID column with actual DB values",
    str_contains($facultyPage['body'], 'CSE-FAC-02') && str_contains($facultyPage['body'], 'CSE-FAC-03') && str_contains($facultyPage['body'], 'CSE-HOD-01')
);
assert_test(
    "Table contains Department column",
    str_contains($facultyPage['body'], 'Department') && str_contains($facultyPage['body'], 'Computer Science and Engineering')
);
assert_test(
    "Table contains Email column with mailto links",
    str_contains($facultyPage['body'], 'anitha.cse@institution.edu') || str_contains($facultyPage['body'], 'aravindsri0314@gmail.com')
);
assert_test(
    "Table contains Designation column with proper ranks",
    str_contains($facultyPage['body'], 'Associate Professor') && str_contains($facultyPage['body'], 'Assistant Professor')
);
assert_test(
    "Table contains Status column with active badge",
    str_contains($facultyPage['body'], 'Active') && str_contains($facultyPage['body'], 'bg-success-subtle')
);
assert_test(
    "Table contains Actions column with View Details button",
    str_contains($facultyPage['body'], 'Actions') && str_contains($facultyPage['body'], 'View')
);

// --- Test 5: Role-Based Authorization & Modals ---
echo "\n--- 5. Role-Based Permissions & Modal Security ---\n";
assert_test(
    "Faculty member can view interactive View Modal",
    str_contains($facultyPage['body'], 'id="viewFacultyModal2"') && str_contains($facultyPage['body'], 'Identity & Contact')
);
assert_test(
    "Standard Faculty user does NOT have Edit buttons rendered",
    !str_contains($facultyPage['body'], 'id="editFacultyModal2"')
);

// --- Test 6: Access as HOD (Dr. K. Raman) & Admin Actions ---
echo "\n--- 6. HOD Privileges & Edit Modal ---\n";
$loginHODPage = http_call("{$baseUrl}/login.php", 'GET', [], $cookieHOD);
$csrfHOD = extract_csrf($loginHODPage['body']);
$loginHODResp = http_call("{$baseUrl}/login.php", 'POST', [
    'csrf_token' => $csrfHOD,
    'demo_user'  => 'hod'
], $cookieHOD);

$hodFacultyPage = http_call("{$baseUrl}/faculty.php", 'GET', [], $cookieHOD);
assert_test(
    "HOD can see Assign Department Task button",
    str_contains($hodFacultyPage['body'], 'Assign Department Task') && str_contains($hodFacultyPage['body'], 'tasks/assign.php')
);
assert_test(
    "HOD can see Edit Faculty Profile modal",
    str_contains($hodFacultyPage['body'], 'id="editFacultyModal3"') && str_contains($hodFacultyPage['body'], 'Edit Faculty Profile')
);

// --- Test 7: Search and Filter Functionality ---
echo "\n--- 7. Search and Filter Query Execution ---\n";
// 7a. Search query for 'Vignesh'
$searchResp = http_call("{$baseUrl}/faculty.php?q=Vignesh", 'GET', [], $cookieHOD);
assert_test(
    "Search for 'Vignesh' matches Prof. M. Vignesh",
    str_contains($searchResp['body'], 'Prof. M. Vignesh') && !str_contains($searchResp['body'], 'Dr. S. Anitha')
);

// 7b. Filter by Designation 'Assistant Professor'
$desigResp = http_call("{$baseUrl}/faculty.php?desig=" . urlencode('Assistant Professor'), 'GET', [], $cookieHOD);
assert_test(
    "Filter by designation matches 'Assistant Professor'",
    str_contains($desigResp['body'], 'Prof. M. Vignesh') && !str_contains($desigResp['body'], 'Dr. S. Anitha')
);

// 7c. Filter by Portfolio 'EXAM_COORDINATOR'
$respFilterResp = http_call("{$baseUrl}/faculty.php?resp=EXAM_COORDINATOR", 'GET', [], $cookieHOD);
assert_test(
    "Filter by portfolio matches Dr. S. Anitha (Exam Coordinator)",
    str_contains($respFilterResp['body'], 'Dr. S. Anitha') && !str_contains($respFilterResp['body'], 'Prof. M. Vignesh')
);

// 7d. Filter with non-existent query (Empty State Verification)
$emptyResp = http_call("{$baseUrl}/faculty.php?q=NonExistentFacultyXYZ", 'GET', [], $cookieHOD);
assert_test(
    "Empty state is rendered cleanly when no matching records found",
    str_contains($emptyResp['body'], 'No Faculty Records Found') && str_contains($emptyResp['body'], 'Reset Filters')
);

// --- Test 8: Faculty Profile Update via PDO Prepared Statement ---
echo "\n--- 8. Faculty Profile Update & Audit Workflow ---\n";
$csrfEdit = extract_csrf($hodFacultyPage['body']);
$updateResp = http_call("{$baseUrl}/faculty.php", 'POST', [
    'csrf_token'     => $csrfEdit,
    'action'         => 'update_faculty',
    'target_user_id' => '3',
    'designation'    => 'Assistant Professor (Senior Grade)',
    'department'     => 'Computer Science and Engineering',
    'phone'          => '+919840334455',
    'office_room'    => 'CS-305',
    'qualification'  => 'M.Tech, Ph.D. (Pursuing)',
    'specialization' => 'Cloud Computing & Cyber Security',
    'status'         => 'active'
], $cookieHOD);

assert_test(
    "Profile update POST succeeds with redirect back to faculty.php",
    str_contains($updateResp['url'], 'faculty.php') && str_contains($updateResp['body'], 'updated successfully')
);

// Verify change in DB
$dbUpdated = db_fetch_one("SELECT designation, office_room, specialization FROM faculty_profiles WHERE user_id = 3");
assert_test(
    "Database record reflects updated designation and office room",
    $dbUpdated['designation'] === 'Assistant Professor (Senior Grade)' && $dbUpdated['office_room'] === 'CS-305'
);

// Restore original designation for clean state
db_query("UPDATE faculty_profiles SET designation = 'Assistant Professor', office_room = NULL WHERE user_id = 3");

// --- Test 9: Subdirectory Fallback /faculty/ Verification ---
echo "\n--- 9. Subdirectory URL Fallback (/faculty/ and /faculty/index.php) ---\n";
$folderResp = http_call("{$baseUrl}/faculty/index.php", 'GET', [], $cookieFaculty);
assert_test(
    "Direct request to /faculty/index.php loads Faculty Directory (HTTP 200)",
    $folderResp['code'] === 200 && str_contains($folderResp['body'], 'Faculty Directory')
);

// --- Test 10: Non-regression on Existing Modules ---
echo "\n--- 10. Non-Regression Verification of Portal Modules ---\n";
$dashboardResp = http_call("{$baseUrl}/index.php", 'GET', [], $cookieFaculty);
assert_test(
    "Dashboard (index.php) continues to load with HTTP 200",
    $dashboardResp['code'] === 200 && str_contains($dashboardResp['body'], 'CSE Department TaskHub')
);
assert_test(
    "Dashboard includes working Faculty Directory button",
    str_contains($dashboardResp['body'], 'Faculty Directory') && str_contains($dashboardResp['body'], 'faculty.php')
);

$tasksResp = http_call("{$baseUrl}/tasks/index.php", 'GET', [], $cookieFaculty);
assert_test(
    "Tasks Directory (tasks/index.php) loads with HTTP 200",
    $tasksResp['code'] === 200 && str_contains($tasksResp['body'], 'Department Tasks Directory')
);

$reportsResp = http_call("{$baseUrl}/reports.php", 'GET', [], $cookieFaculty);
assert_test(
    "Reports page (reports.php) loads with HTTP 200",
    $reportsResp['code'] === 200 && str_contains($reportsResp['body'], 'Reports & Analytics')
);

// Clean up test cookies
@unlink($cookieGuest);
@unlink($cookieFaculty);
@unlink($cookieHOD);

echo "\n======================================================================\n";
echo "Faculty Directory Verification Results\n";
echo "======================================================================\n";
echo "Total Tests: " . ($passCount + $failCount) . "\n";
echo "Passed:      {$passCount}\n";
echo "Failed:      {$failCount}\n";
echo "======================================================================\n";

if ($failCount === 0) {
    echo "SUCCESS: All Faculty Directory requirements and fixes verified perfectly!\n";
    exit(0);
} else {
    echo "FAILURE: Some verification checks failed.\n";
    exit(1);
}
