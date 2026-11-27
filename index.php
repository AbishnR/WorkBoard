<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/resume_storage.php';

$user = require_login();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        $errors[] = 'Your form session expired. Reload the page and try again.';
    } elseif ($action === 'post_job' && $user['role'] !== 'employer') {
        http_response_code(403);
        $errors[] = 'Only employer accounts can post jobs.';
    } elseif ($action === 'remove_job' && $user['role'] !== 'employer') {
        http_response_code(403);
        $errors[] = 'Only employer accounts can remove jobs.';
    } elseif ($action === 'apply' && $user['role'] !== 'applicant') {
        http_response_code(403);
        $errors[] = 'Only applicant accounts can apply for jobs.';
    } elseif ($action === 'post_job') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $company = trim((string) ($_POST['company'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        if ($title === '' || $company === '' || $location === '' || $description === '') {
            $errors[] = 'Please complete every job listing field.';
        }
        if (strlen($title) > 120 || strlen($company) > 120 || strlen($location) > 120) {
            $errors[] = 'Title, company, and location must each be 120 characters or fewer.';
        }

        if ($errors === []) {
            $statement = $pdo->prepare(
                'INSERT INTO jobs (employer_id, title, company, location, description)
                 VALUES (:employer_id, :title, :company, :location, :description)'
            );
            $statement->execute([
                'employer_id' => $user['id'],
                'title' => $title,
                'company' => $company,
                'location' => $location,
                'description' => $description,
            ]);

            header('Location: index.php?posted=1');
            exit;
        }
    } elseif ($action === 'remove_job') {
        $jobId = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT);

        if ($jobId === false || $jobId === null || $jobId < 1) {
            $errors[] = 'Choose a valid job listing.';
        } else {
            $statement = $pdo->prepare(
                "UPDATE jobs
                 SET status = 'removed'
                 WHERE id = :job_id AND employer_id = :employer_id AND status = 'open'"
            );
            $statement->execute([
                'job_id' => $jobId,
                'employer_id' => $user['id'],
            ]);

            if ($statement->rowCount() !== 1) {
                $errors[] = 'That open job listing was not found or does not belong to your account.';
            } else {
                header('Location: index.php?removed=1');
                exit;
            }
        }
    } elseif ($action === 'apply') {
        $jobId = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT);
        $coverLetter = trim((string) ($_POST['cover_letter'] ?? ''));
        $resumeUpload = $_FILES['resume_pdf'] ?? ['error' => UPLOAD_ERR_NO_FILE];

        if ($jobId === false || $jobId === null) {
            $errors[] = 'Choose a valid job listing.';
        }
        if ($coverLetter === '') {
            $errors[] = 'Please include a short message with your application.';
        }
        $resumeError = validate_resume_upload($resumeUpload);
        if ($resumeError !== null) {
            $errors[] = $resumeError;
        }

        if ($errors === []) {
            $jobCheck = $pdo->prepare("SELECT id FROM jobs WHERE id = :id AND status = 'open'");
            $jobCheck->execute(['id' => $jobId]);

            if (!$jobCheck->fetch()) {
                $errors[] = 'That job listing is no longer available.';
            } else {
                $storedResume = null;
                if (($resumeUpload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    try {
                        $storedResume = store_resume_upload($resumeUpload);
                    } catch (RuntimeException $exception) {
                        error_log('WorkBoard resume upload failed: ' . $exception->getMessage());
                        $errors[] = 'The PDF could not be saved. Please try again or contact the site administrator.';
                    }
                }

                if ($errors === []) {
                    try {
                        $statement = $pdo->prepare(
                            'INSERT INTO applications
                                (job_id, applicant_id, applicant_name, applicant_email, cover_letter, resume_file)
                             VALUES
                                (:job_id, :applicant_id, :applicant_name, :applicant_email, :cover_letter, :resume_file)'
                        );
                        $statement->execute([
                            'job_id' => $jobId,
                            'applicant_id' => $user['id'],
                            'applicant_name' => $user['name'],
                            'applicant_email' => $user['email'],
                            'cover_letter' => $coverLetter,
                            'resume_file' => $storedResume,
                        ]);
                    } catch (Throwable $exception) {
                        if ($storedResume !== null) {
                            $resumePath = resume_storage_directory() . DIRECTORY_SEPARATOR . $storedResume;
                            if (is_file($resumePath) && !unlink($resumePath)) {
                                error_log('WorkBoard could not remove an orphaned resume after an application save failure.');
                            }
                        }
                        throw $exception;
                    }

                    header('Location: index.php?applied=1');
                    exit;
                }
            }
        }
    } elseif ($action !== 'post_job' && $action !== 'apply' && $action !== 'remove_job') {
        $errors[] = 'Unknown form submission.';
    }
}

$jobs = $pdo->query(
    "SELECT id, employer_id, title, company, location, description, created_at
     FROM jobs
     WHERE status = 'open'
     ORDER BY created_at DESC, id DESC"
)->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WorkBoard | Find your next opportunity</title>
    <link rel="stylesheet" href="assets/styles.css">
    <script src="assets/jobs.js" defer></script>
</head>
<body>
    <header class="site-header">
        <a class="brand" href="index.php">WorkBoard</a>
        <div class="account-actions">
            <?php if ($user['role'] === 'employer'): ?>
                <a class="account-nav-button" href="employer_applications.php">Applications</a>
            <?php else: ?>
                <a class="account-nav-button" href="applicant_applications.php">Applied</a>
            <?php endif; ?>
            <span class="signed-in">Signed in as <?= escape($user['name']) ?> (<?= escape(ucfirst($user['role'])) ?>)</span>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <button class="secondary-button" type="submit">Log out</button>
            </form>
        </div>
    </header>

    <main>
        <section class="hero">
            <p class="eyebrow">Find your next opportunity with us</p>
            <h1>Find work that works for you.</h1>
            <p>Explore opportunities or share an opening with your community.</p>
            <label class="search-label" for="job-search">Search jobs</label>
            <input id="job-search" class="search-input" type="search" placeholder="Job title, company, or location">
        </section>

        <?php if (isset($_GET['posted'])): ?>
            <p class="notice" role="status">Your job listing has been posted.</p>
        <?php elseif (isset($_GET['removed'])): ?>
            <p class="notice" role="status">Your job listing was removed from public listings. Its applications remain saved.</p>
        <?php elseif (isset($_GET['applied'])): ?>
            <p class="notice" role="status">Your application has been submitted.</p>
        <?php endif; ?>

        <?php if ($errors !== []): ?>
            <div class="error-box" role="alert">
                <p>Please fix the following:</p>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= escape($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <section class="jobs-section" aria-labelledby="jobs-heading">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">Opportunities</p>
                    <h2 id="jobs-heading">Latest jobs</h2>
                </div>
                <p id="results-count" class="results-count" aria-live="polite"><?= count($jobs) ?> jobs</p>
            </div>

            <?php if ($jobs === []): ?>
                <p class="empty-state">No open jobs right now. Employers can post a new listing below.</p>
            <?php else: ?>
                <div id="job-list" class="job-list">
                    <?php foreach ($jobs as $job): ?>
                        <article class="job-card">
                            <div class="job-card-heading">
                                <div>
                                    <h3><?= escape($job['title']) ?></h3>
                                    <p class="job-meta"><?= escape($job['company']) ?> <span aria-hidden="true">·</span> <?= escape($job['location']) ?></p>
                                </div>
                                <time datetime="<?= escape(date(DATE_ATOM, strtotime($job['created_at']))) ?>"><?= escape(date('M j, Y', strtotime($job['created_at']))) ?></time>
                            </div>
                            <p class="job-description"><?= nl2br(escape($job['description'])) ?></p>
                            <?php if ($user['role'] === 'applicant'): ?>
                                <details class="apply-details">
                                    <summary>Apply for this job</summary>
                                    <form method="post" class="application-form" enctype="multipart/form-data">
                                        <input type="hidden" name="action" value="apply">
                                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                        <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                                        <p class="form-intro">Applying as <?= escape($user['name']) ?> (<?= escape($user['email']) ?>).</p>
                                        <label>
                                            Message
                                            <textarea name="cover_letter" rows="4" required></textarea>
                                        </label>
                                        <label>
                                            Resume or document (PDF, optional; max 5 MB)
                                            <input name="resume_pdf" type="file" accept=".pdf,application/pdf">
                                        </label>
                                        <button type="submit">Submit application</button>
                                    </form>
                                </details>
                            <?php elseif ($user['role'] === 'employer' && (int) $job['employer_id'] === (int) $user['id']): ?>
                                <form
                                    method="post"
                                    class="delete-job-form"
                                    onsubmit="return confirm('Remove this job from public listings? Existing applications will remain saved.');"
                                >
                                    <input type="hidden" name="action" value="remove_job">
                                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                    <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                                    <button class="danger-button" type="submit">Remove job</button>
                                </form>
                            <?php elseif ($user['role'] === 'employer'): ?>
                                <p class="role-hint">Only the employer who posted this job can delete it.</p>
                            <?php else: ?>
                                <p class="role-hint">Applicant accounts can apply for this job.</p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p id="no-results" class="empty-state" hidden>No jobs match your search.</p>
            <?php endif; ?>
        </section>

        <?php if ($user['role'] === 'employer'): ?>
            <section id="post-a-job" class="post-section" aria-labelledby="post-heading">
                <div>
                    <p class="eyebrow">For employers</p>
                    <h2 id="post-heading">Post an opportunity</h2>
                    <p class="form-intro">Share the role, workplace, and details applicants need to know.</p>
                </div>
                <form method="post" class="job-form">
                    <input type="hidden" name="action" value="post_job">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <label>
                        Job title
                        <input name="title" type="text" maxlength="120" placeholder="e.g. Junior Web Developer" required>
                    </label>
                    <div class="form-row">
                        <label>
                            Company
                            <input name="company" type="text" maxlength="120" placeholder="e.g. Northstar Studio" required>
                        </label>
                        <label>
                            Location
                            <input name="location" type="text" maxlength="120" placeholder="e.g. Toronto or Remote" required>
                        </label>
                    </div>
                    <label>
                        Job description
                        <textarea name="description" rows="6" placeholder="Describe the role and how to succeed in it." required></textarea>
                    </label>
                    <button type="submit">Publish job</button>
                </form>
            </section>
        <?php endif; ?>
    </main>

    <footer>
        <p>WorkBoard · Find Jobs Easier With Us</p>
    </footer>
</body>
</html>
