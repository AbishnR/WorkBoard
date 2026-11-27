<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$user = require_login();

if ($user['role'] !== 'employer') {
    http_response_code(403);
    exit('Only employer accounts can view applications.');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        $errors[] = 'Your form session expired. Reload the page and try again.';
    } elseif (!in_array($action, ['hire_application', 'reject_application'], true)) {
        http_response_code(400);
        $errors[] = 'Unknown form submission.';
    } else {
        $applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT);
        $employerMessage = trim((string) ($_POST['employer_message'] ?? ''));

        if ($applicationId === false || $applicationId === null || $applicationId < 1) {
            $errors[] = 'Choose a valid application.';
        } elseif ($action === 'hire_application' && $employerMessage === '') {
            $errors[] = 'Write a message to the applicant before hiring them.';
        } else {
            $pdo->beginTransaction();
            try {
                $statement = $pdo->prepare(
                    'SELECT a.status AS application_status, a.applicant_name,
                            j.id AS job_id, j.title AS job_title, j.status AS job_status
                     FROM applications AS a
                     INNER JOIN jobs AS j ON j.id = a.job_id
                     WHERE a.id = :application_id AND j.employer_id = :employer_id
                     FOR UPDATE'
                );
                $statement->execute([
                    'application_id' => $applicationId,
                    'employer_id' => $user['id'],
                ]);
                $application = $statement->fetch();

                if (!$application) {
                    $pdo->rollBack();
                    $errors[] = 'That application was not found for one of your jobs.';
                } elseif ($application['application_status'] !== 'pending') {
                    $pdo->rollBack();
                    $errors[] = 'This application has already been resolved.';
                } elseif ($action === 'hire_application' && $application['job_status'] !== 'open') {
                    $pdo->rollBack();
                    $errors[] = 'This job has already been filled.';
                } else {
                    $status = $action === 'hire_application' ? 'hired' : 'rejected';
                    if ($action === 'reject_application') {
                        $employerMessage = sprintf(
                            'Hello %s, you have not been hired for "%s". Thank you for taking the time to apply.',
                            $application['applicant_name'],
                            $application['job_title']
                        );
                    }

                    $updateApplication = $pdo->prepare(
                        "UPDATE applications
                         SET status = :status, employer_message = :employer_message,
                             applicant_hidden = 0
                         WHERE id = :application_id AND status = 'pending'"
                    );
                    $updateApplication->execute([
                        'status' => $status,
                        'employer_message' => $employerMessage,
                        'application_id' => $applicationId,
                    ]);

                    if ($updateApplication->rowCount() !== 1) {
                        $pdo->rollBack();
                        $errors[] = 'This application has already been resolved.';
                    } else {
                        if ($action === 'hire_application') {
                            $updateJob = $pdo->prepare(
                                "UPDATE jobs
                                 SET status = 'filled'
                                 WHERE id = :job_id AND employer_id = :employer_id AND status = 'open'"
                            );
                            $updateJob->execute([
                                'job_id' => $application['job_id'],
                                'employer_id' => $user['id'],
                            ]);

                            if ($updateJob->rowCount() !== 1) {
                                $pdo->rollBack();
                                $errors[] = 'The job could not be marked as filled. Reload and try again.';
                            } else {
                                $pdo->commit();
                                header('Location: employer_applications.php?hired=1');
                                exit;
                            }
                        } else {
                            $pdo->commit();
                            header('Location: employer_applications.php?rejected=1');
                            exit;
                        }
                    }
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        }
    }
}

$statement = $pdo->prepare(
    'SELECT a.id, a.applicant_name, a.applicant_email, a.cover_letter, a.resume_file, a.created_at,
            a.status AS application_status, a.employer_message,
            j.title AS job_title, j.company, j.location, j.status AS job_status
     FROM applications AS a
     INNER JOIN jobs AS j ON j.id = a.job_id
     WHERE j.employer_id = :employer_id
     ORDER BY a.created_at DESC, a.id DESC'
);
$statement->execute(['employer_id' => $user['id']]);
$applications = $statement->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Applications | WorkBoard</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="index.php">WorkBoard</a>
        <div class="account-actions">
            <a class="account-nav-button" href="index.php">Back to Jobs</a>
            <span class="signed-in">Signed in as <?= escape($user['name']) ?> (Employer)</span>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <button class="secondary-button" type="submit">Log out</button>
            </form>
        </div>
    </header>

    <main>
        <section class="hero">
            <p class="eyebrow">Employer dashboard</p>
            <h1>Applications</h1>
            <p>Review applicants for jobs posted by your account.</p>
        </section>

        <?php if (isset($_GET['hired'])): ?>
            <p class="notice" role="status">The applicant was hired, and the job is no longer listed.</p>
        <?php elseif (isset($_GET['rejected'])): ?>
            <p class="notice" role="status">The applicant was rejected and sent an automatic message.</p>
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

        <section class="applications-section" aria-labelledby="applications-heading">
            <div class="section-heading">
                <h2 id="applications-heading">Received applications</h2>
                <p class="results-count"><?= count($applications) ?> applications</p>
            </div>

            <?php if ($applications === []): ?>
                <p class="empty-state">You haven’t received any applications for your jobs yet.</p>
            <?php else: ?>
                <div class="application-list">
                    <?php foreach ($applications as $application): ?>
                        <article class="application-card">
                            <div class="application-card-heading">
                                <div>
                                    <h3><?= escape($application['job_title']) ?></h3>
                                    <p class="job-meta"><?= escape($application['company']) ?> <span aria-hidden="true">·</span> <?= escape($application['location']) ?></p>
                                </div>
                                <time datetime="<?= escape(date(DATE_ATOM, strtotime($application['created_at']))) ?>">
                                    Applied <?= escape(date('M j, Y', strtotime($application['created_at']))) ?>
                                </time>
                            </div>
                            <p class="application-status">
                                Application status:
                                <strong class="status-badge status-<?= escape($application['application_status']) ?>">
                                    <?= escape(ucfirst($application['application_status'])) ?>
                                </strong>
                                · Job <?= escape(ucfirst($application['job_status'])) ?>
                            </p>
                            <div class="applicant-details">
                                <h4><?= escape($application['applicant_name']) ?></h4>
                                <p class="applicant-email"><?= escape($application['applicant_email']) ?></p>
                            </div>
                            <div class="cover-letter">
                                <h4>Applicant message</h4>
                                <p><?= nl2br(escape($application['cover_letter'])) ?></p>
                            </div>
                            <?php if ($application['resume_file'] !== null): ?>
                                <section class="resume-preview" aria-label="Applicant PDF">
                                    <h4>Applicant PDF</h4>
                                    <iframe
                                        src="view_application_resume.php?id=<?= (int) $application['id'] ?>"
                                        title="PDF attachment from <?= escape($application['applicant_name']) ?>"
                                        loading="lazy"
                                    >Your browser cannot display PDFs inline. <a href="view_application_resume.php?id=<?= (int) $application['id'] ?>" target="_blank" rel="noopener">Open the PDF</a>.</iframe>
                                    <p>
                                        <a href="view_application_resume.php?id=<?= (int) $application['id'] ?>" target="_blank" rel="noopener">Open PDF in a separate tab</a>
                                    </p>
                                </section>
                            <?php else: ?>
                                <p class="role-hint">No PDF was attached to this application.</p>
                            <?php endif; ?>
                            <?php if ($application['application_status'] === 'hired' || $application['application_status'] === 'rejected'): ?>
                                <div class="employer-message">
                                    <h4>Message sent to applicant</h4>
                                    <p><?= nl2br(escape($application['employer_message'] ?? '')) ?></p>
                                </div>
                            <?php elseif ($application['job_status'] === 'open'): ?>
                                <form
                                    method="post"
                                    class="hire-form"
                                    onsubmit="return confirm('Hire this applicant and remove the job from public listings? Other applications will remain pending.');"
                                >
                                    <input type="hidden" name="action" value="hire_application">
                                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $application['id'] ?>">
                                    <label>
                                        Message to the applicant
                                        <textarea name="employer_message" rows="3" required></textarea>
                                    </label>
                                    <button type="submit">Hire applicant</button>
                                </form>
                            <?php else: ?>
                                <p class="role-hint">
                                    This job <?= $application['job_status'] === 'filled' ? 'has been filled' : 'was removed from public listings' ?>.
                                    This application remains pending.
                                </p>
                            <?php endif; ?>
                            <?php if ($application['application_status'] === 'pending'): ?>
                                <form
                                    method="post"
                                    class="reject-form"
                                    onsubmit="return confirm('Reject this applicant and send an automatic message?');"
                                >
                                    <input type="hidden" name="action" value="reject_application">
                                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $application['id'] ?>">
                                    <button class="danger-button" type="submit">Reject</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer>
        <p>Applicant contact details are personal information. Use them only for hiring related to the job.</p>
    </footer>
</body>
</html>
