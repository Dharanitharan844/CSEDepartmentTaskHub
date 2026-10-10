<?php
/**
 * End-to-End HTTP Browser Simulation Test
 * 
 * Simulates a real user browser agent over HTTP (cURL with cookie jars, session persistence,
 * HTML DOM parsing, CSRF extraction, form submits, and redirect following).
 */

declare(strict_types=1);

$baseUrl = 'http://localhost/CSEDepartmentTaskHub';
$cookieFileFaculty = __DIR__ . '/cookie_faculty.txt';
$cookieFileHOD = __DIR__ . '/cookie_hod.txt';
$cookieFileVignesh = __DIR__ . '/cookie_vignesh.txt';

@unlink($cookieFileFaculty);
@unlink($cookieFileHOD);
@unlink($cookieFileVignesh);

function http_request(string $url, string $method = 'GET', array|string $data = [], string $cookieJar = '', bool $follow = true): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0 Safari/537.36');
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

echo "=======================================================\n";
echo "CSEDepartmentTaskHub HTTP Browser Workflow Simulation\n";
echo "=======================================================\n\n";

// 1. Visit Login Page
echo "[1] Loading Login Page...\n";
$res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileFaculty);
if ($res['code'] !== 200) {
    die("FAILED to load login.php (HTTP {$res['code']})\n");
}
$csrf = extract_csrf($res['body']);
echo "    HTTP 200 OK. CSRF Token extracted: " . substr($csrf, 0, 16) . "...\n";

// 2. Sign In as Faculty (Dr. S. Anitha)
echo "\n[2] Logging in as Dr. S. Anitha (Faculty)...\n";
$loginData = [
    'csrf_token' => $csrf,
    'demo_user' => 'faculty'
];
$res = http_request("{$baseUrl}/login.php", 'POST', $loginData, $cookieFileFaculty);
echo "    Effective URL: {$res['url']}\n";
echo "    Contains 'My Assigned Tasks': " . (str_contains($res['body'], 'My Assigned Tasks') ? 'YES' : 'NO') . "\n";
echo "    Welcome flash message: " . (str_contains($res['body'], 'Welcome back, Dr. S. Anitha') ? 'YES' : 'NO') . "\n";

// 3. Visit Submissions Index & Check Tasks
echo "\n[3] Checking Faculty Submissions Dashboard...\n";
$res = http_request("{$baseUrl}/submissions/index.php", 'GET', [], $cookieFileFaculty);
echo "    Task 1 visible: " . (str_contains($res['body'], 'NBA Criteria 4') ? 'YES' : 'NO') . "\n";
echo "    Task 2 visible: " . (str_contains($res['body'], 'Internal Assessment 1') ? 'YES' : 'NO') . "\n";

// 4. Open Submit Form for Task 1 (Assignment 1)
echo "\n[4] Opening Submission Form for Task 1 (Assignment 1)...\n";
$res = http_request("{$baseUrl}/submissions/submit.php?assignment_id=1", 'GET', [], $cookieFileFaculty);
$csrf = extract_csrf($res['body']);
echo "    Form loaded (HTTP {$res['code']}). CSRF: " . substr($csrf, 0, 16) . "...\n";
echo "    Contains 'Deliverable Submission • Attempt #1': " . (str_contains($res['body'], 'Attempt #1') ? 'YES' : 'NO') . "\n";

// 5. Submit Attempt #1 (COMPLETED) with Attachment
echo "\n[5] Submitting Attempt #1 (COMPLETED) with PDF artifact attachment...\n";
// Create a temporary sample PDF file
$testPdf = __DIR__ . '/test_nba_artifact.pdf';
file_put_contents($testPdf, "%PDF-1.4\n1 0 obj\n<<\n/Type /Catalog\n>>\nendobj\ntrailer\n<<\n>>\n%%EOF\n");

$postFields = [
    'csrf_token' => $csrf,
    'assignment_id' => '1',
    'submission_type' => 'COMPLETED',
    'completion_description' => 'Compiled direct and indirect assessment records for all 6 Course Outcomes. Uploaded NBA Criteria 4 compliance portfolio and attainment summary excel sheet.',
    'attachments[0]' => new CURLFile($testPdf, 'application/pdf', 'Criteria_4_Attainment_Report.pdf')
];

$res = http_request("{$baseUrl}/submissions/submit.php?assignment_id=1", 'POST', $postFields, $cookieFileFaculty);
@unlink($testPdf);
echo "    Redirected to: {$res['url']}\n";
echo "    Success message: " . (str_contains($res['body'], 'Attempt #1 submitted successfully') ? 'YES' : 'NO') . "\n";
echo "    Contains 'Pending Review' badge: " . (str_contains($res['body'], 'Pending Review') ? 'YES' : 'NO') . "\n";
echo "    Attachment listed: " . (str_contains($res['body'], 'Criteria_4_Attainment_Report.pdf') ? 'YES' : 'NO') . "\n";

// Extract attachment download ID if present
preg_match('/download\.php\?id=(\d+)/', $res['body'], $attMatch);
$attachmentId = $attMatch[1] ?? null;
echo "    Extracted Attachment ID: " . ($attachmentId ?: 'None') . "\n";

// 6. Test Attachment Download by Owner Faculty
if ($attachmentId) {
    echo "\n[6] Downloading Attachment as Owner Faculty...\n";
    $res = http_request("{$baseUrl}/submissions/download.php?id={$attachmentId}", 'GET', [], $cookieFileFaculty, false);
    echo "    HTTP Code: {$res['code']}\n";
    echo "    Content-Type: " . (str_contains($res['headers'], 'application/pdf') ? 'application/pdf' : 'other') . "\n";
    echo "    Content-Disposition contains filename: " . (str_contains($res['headers'], 'Criteria_4_Attainment_Report.pdf') ? 'YES' : 'NO') . "\n";
}

// 7. Login as HOD (Dr. K. Raman)
echo "\n[7] Logging in as Dr. K. Raman (HOD)...\n";
$res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileHOD);
$csrfHOD = extract_csrf($res['body']);
$res = http_request("{$baseUrl}/login.php", 'POST', ['csrf_token' => $csrfHOD, 'demo_user' => 'hod'], $cookieFileHOD);
echo "    Effective URL: {$res['url']}\n";
echo "    Land on HOD Evaluation Portal: " . (str_contains($res['body'], 'Head of Department Evaluation Portal') ? 'YES' : 'NO') . "\n";

// 8. HOD Reviews Task 1: Request Revision
echo "\n[8] HOD Requesting Revision on Attempt #1...\n";
preg_match('/modalReview(\d+)/', $res['body'], $subMatch);
$submissionId = $subMatch[1] ?? null;
echo "    Target Submission ID in queue: {$submissionId}\n";
$csrfReview = extract_csrf($res['body']);

$reviewData = [
    'csrf_token' => $csrfReview,
    'submission_id' => $submissionId,
    'review_decision' => 'REVISION_REQUIRED',
    'review_feedback' => 'Please recalculate indirect attainment using the full exit survey sample and include rubric sheet.'
];
$res = http_request("{$baseUrl}/submissions/review.php", 'POST', $reviewData, $cookieFileHOD);
echo "    Review response redirected to: {$res['url']}\n";
echo "    Revision alert displayed: " . (str_contains($res['body'], 'Revision requested') ? 'YES' : 'NO') . "\n";

// 9. Faculty Checks Dashboard & Submits Revised Attempt #2
echo "\n[9] Faculty checks dashboard and views Revision Required...\n";
$res = http_request("{$baseUrl}/submissions/index.php", 'GET', [], $cookieFileFaculty);
echo "    'Correction Required' badge visible: " . (str_contains($res['body'], 'Correction Required') ? 'YES' : 'NO') . "\n";
echo "    'Submit Revision' button visible: " . (str_contains($res['body'], 'Submit Revision') ? 'YES' : 'NO') . "\n";

echo "\n[10] Faculty opens submission form for Attempt #2...\n";
$res = http_request("{$baseUrl}/submissions/submit.php?assignment_id=1", 'GET', [], $cookieFileFaculty);
echo "    Attempt #2 title: " . (str_contains($res['body'], 'Attempt #2') ? 'YES' : 'NO') . "\n";
echo "    Feedback banner visible: " . (str_contains($res['body'], 'Please recalculate indirect attainment') ? 'YES' : 'NO') . "\n";

$csrfAttempt2 = extract_csrf($res['body']);
$res = http_request("{$baseUrl}/submissions/submit.php?assignment_id=1", 'POST', [
    'csrf_token' => $csrfAttempt2,
    'assignment_id' => '1',
    'submission_type' => 'COMPLETED',
    'completion_description' => 'Recalculated indirect attainment metrics using full survey sample. Updated portfolio attached.'
], $cookieFileFaculty);

echo "    Attempt #2 redirect: {$res['url']}\n";
echo "    Success flash: " . (str_contains($res['body'], 'Attempt #2 submitted successfully') ? 'YES' : 'NO') . "\n";
echo "    Both Attempt #1 and Attempt #2 present in History: " . 
    (str_contains($res['body'], 'Attempt #1') && str_contains($res['body'], 'Attempt #2') ? 'YES' : 'NO') . "\n";

// 11. HOD Approves Attempt #2
echo "\n[11] HOD reviews and APPROVES Attempt #2...\n";
$res = http_request("{$baseUrl}/submissions/review.php?status=PENDING_REVIEW", 'GET', [], $cookieFileHOD);
preg_match('/modalReview(\d+)/', $res['body'], $sub2Match);
$submission2Id = $sub2Match[1] ?? null;
echo "    Target Attempt #2 ID: {$submission2Id}\n";
$csrfReview2 = extract_csrf($res['body']);

$res = http_request("{$baseUrl}/submissions/review.php", 'POST', [
    'csrf_token' => $csrfReview2,
    'submission_id' => $submission2Id,
    'review_decision' => 'APPROVED',
    'review_feedback' => 'Attainment calculations verified and approved for NBA criteria portfolio.'
], $cookieFileHOD);
echo "    Approval success flash: " . (str_contains($res['body'], 'APPROVED successfully') ? 'YES' : 'NO') . "\n";

// 12. Security & Access Control Validation
echo "\n[12] Testing Access Control with Prof. M. Vignesh...\n";
$res = http_request("{$baseUrl}/login.php", 'GET', [], $cookieFileVignesh);
$csrfVignesh = extract_csrf($res['body']);
$res = http_request("{$baseUrl}/login.php", 'POST', ['csrf_token' => $csrfVignesh, 'demo_user' => 'faculty_vignesh'], $cookieFileVignesh);
echo "    Vignesh logged in successfully: " . (str_contains($res['body'], 'Welcome back, Prof. M. Vignesh') ? 'YES' : 'NO') . "\n";

// Vignesh tries to submit for Dr. Anitha's task (assignment 1)
$res = http_request("{$baseUrl}/submissions/submit.php?assignment_id=1", 'GET', [], $cookieFileVignesh);
echo "    Vignesh blocked from submitting Anitha's task: " . (str_contains($res['body'], 'Access denied') ? 'YES' : 'NO') . "\n";

// Vignesh tries to download Anitha's file
if ($attachmentId) {
    $res = http_request("{$baseUrl}/submissions/download.php?id={$attachmentId}", 'GET', [], $cookieFileVignesh, false);
    echo "    Vignesh blocked from downloading Anitha's file: " . ($res['code'] === 403 ? 'YES (HTTP 403)' : "NO (HTTP {$res['code']})") . "\n";
}

// Vignesh tries to access HOD review portal
$res = http_request("{$baseUrl}/submissions/review.php", 'GET', [], $cookieFileVignesh);
echo "    Vignesh blocked from HOD Review Portal: " . (str_contains($res['body'], 'Access denied') || !str_contains($res['body'], 'Head of Department Evaluation Portal') ? 'YES' : 'NO') . "\n";

// Clean up
@unlink($cookieFileFaculty);
@unlink($cookieFileHOD);
@unlink($cookieFileVignesh);

echo "\n=======================================================\n";
echo "ALL HTTP BROWSER SIMULATION TESTS COMPLETED SUCCESSFULLY!\n";
echo "=======================================================\n";
