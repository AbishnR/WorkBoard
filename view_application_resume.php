<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/resume_storage.php';

$user = require_login();
if ($user['role'] !== 'employer') {
    http_response_code(403);
    exit('Only employers can view applicant PDFs.');
}

$applicationId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($applicationId === false || $applicationId === null || $applicationId < 1) {
    http_response_code(404);
    exit('PDF not found.');
}

$statement = $pdo->prepare(
    'SELECT a.resume_file
     FROM applications AS a
     INNER JOIN jobs AS j ON j.id = a.job_id
     WHERE a.id = :application_id
       AND j.employer_id = :employer_id
       AND a.resume_file IS NOT NULL'
);
$statement->execute([
    'application_id' => $applicationId,
    'employer_id' => $user['id'],
]);
$application = $statement->fetch();

if (!$application || !preg_match('/\A[a-f0-9]{64}\.pdf\z/', $application['resume_file'])) {
    http_response_code(404);
    exit('PDF not found.');
}

try {
    $filePath = resume_storage_directory() . DIRECTORY_SEPARATOR . $application['resume_file'];
} catch (RuntimeException $exception) {
    error_log('WorkBoard private resume storage error: ' . $exception->getMessage());
    http_response_code(500);
    exit('The PDF could not be opened.');
}

if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('PDF not found.');
}

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="applicant-resume.pdf"');
header('Content-Length: ' . (string) filesize($filePath));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');

readfile($filePath);
