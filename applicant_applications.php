<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$user = require_login();

if ($user['role'] !== 'applicant') {
    http_response_code(403);
    exit('Only applicant accounts can view applied jobs.');
}

$historyView = ($_GET['view'] ?? '') === 'history';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        $errors[] = 'Your form session expired. Reload the page and try again.';
    } elseif (($_POST['action'] ?? '') !== 'hide_rejected') {
        http_response_code(400);
        $errors[] = 'Unknown form submission.';
    } else {
        $applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT);

        if ($applicationId === false || $applicationId === null || $applicationId < 1) {
            $errors[] = 'Choose a valid application.';
        } else {
            $hideApplication = $pdo->prepare(
                "UPDATE applications
                 SET applicant_hidden = 1
                 WHERE id = :application_id
                   AND applicant_id = :applicant_id
                   AND status = 'rejected'
                   AND applicant_hidden = 0"
            );
            $hideApplication->execute([
                'application_id' => $applicationId,
                'applicant_id' => $user['id'],
            ]);

            if ($hideApplication->rowCount() !== 1) {
                $errors[] = 'Only a rejected application on your account can be removed from Applied.';
            } else {
                header('Location: applicant_applications.php?view=history&removed=1');
                exit;
            }
        }
    }
}

$hiddenValue = $historyView ? 1 : 0;
$statement = $pdo->prepare(
    'SELECT a.id, a.cover_letter, a.created_at, a.status AS application_status,
            a.employer_message, j.title AS job_title, j.company, j.location,
            j.status AS job_status
     FROM applications AS a
     INNER JOIN jobs AS j ON j.id = a.job_id
     WHERE a.applicant_id = :applicant_id AND a.applicant_hidden = :applicant_hidden
     ORDER BY a.created_at DESC, a.id DESC'
);
$statement->execute([
    'applicant_id' => $user['id'],
    'applicant_hidden' => $hiddenValue,
]);
$applications = $statement->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Applied | WorkBoard</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="index.php">WorkBoard</a>
        <div class="account-actions">
            <a class="account-nav-button" href="index.php">Browse Jobs</a>
            <a class="account-nav-button" href="applicant_applications.php">Applied</a>
            <span class="signed-in">Signed in as <?= escape($user['name']) ?> (Applicant)</span>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <button class="secondary-button" type="submit">Log out</button>
            </form>
        </div>
    </header>

    <main>
        <section class="hero">
            <p class="eyebrow">Applicant dashboard</p>
            <h1><?= $historyView ? 'Application History' : 'Applied' ?></h1>
            <p><?= $historyView ? 'Review rejected applications you removed from your active list.' : 'Track the jobs you have applied to and read messages from employers.' ?></p>
        </section>

        <nav class="application-tabs" aria-label="Application views">
            <a class="account-nav-button" href="applicant_applications.php" <?= $historyView ? '' : 'aria-current="page"' ?>>Applied</a>
            <a class="account-nav-button" href="applicant_applications.php?view=history" <?= $historyView ? 'aria-current="page"' : '' ?>>Application History</a>
        </nav>

        <?php if (isset($_GET['removed'])): ?>
            <p class="notice" role="status">The rejected application was removed from Applied and saved in Application History.</p>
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
                <h2 id="applications-heading"><?= $historyView ? 'Saved application history' : 'Your applications' ?></h2>
                <p class="results-count"><?= count($applications) ?> applications</p>
            </div>

            <?php if ($applications === []): ?>
                <p class="empty-state">
                    <?= $historyView ? 'No rejected applications have been moved to history.' : 'You have not applied to any jobs yet.' ?>
                </p>
            <?php else: ?>
                <div class="application-list">
                    <?php foreach ($applications as $application): ?>
                        <?php $statusLabel = $application['application_status'] === 'rejected' ? 'Not selected' : ucfirst($application['application_status']); ?>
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
                                Status:
                                <strong class="status-badge status-<?= escape($application['application_status']) ?>">
                                    <?= escape($statusLabel) ?>
                                </strong>
                            </p>
                            <div class="cover-letter">
                                <h4>Your application message</h4>
                                <p><?= nl2br(escape($application['cover_letter'])) ?></p>
                            </div>
                            <?php if ($application['application_status'] === 'hired' || $application['application_status'] === 'rejected'): ?>
                                <div class="employer-message">
                                    <h4>Message from the employer</h4>
                                    <p><?= nl2br(escape($application['employer_message'] ?? '')) ?></p>
                                </div>
                            <?php elseif ($application['job_status'] !== 'open'): ?>
                                <p class="role-hint">
                                    The posting <?= $application['job_status'] === 'filled' ? 'has been filled' : 'was removed' ?>;
                                    your application remains pending.
                                </p>
                            <?php endif; ?>
                            <?php if (!$historyView && $application['application_status'] === 'rejected'): ?>
                                <p class="role-hint">You can remove this application from Applied. It will remain saved in Application History.</p>
                                <form
                                    method="post"
                                    class="archive-form"
                                    onsubmit="return confirm('Remove this rejected application from Applied? It will remain in Application History.');"
                                >
                                    <input type="hidden" name="action" value="hide_rejected">
                                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $application['id'] ?>">
                                    <button class="danger-button" type="submit">Remove from Applied</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer>
        <p>Only you can view the applications submitted by your account.</p>
    </footer>
</body>
</html>
