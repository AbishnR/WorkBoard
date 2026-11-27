<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mail.php';

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

header('Cache-Control: no-store, private');

$errors = [];
$email = '';
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your form session expired. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        $errors[] = 'Enter a valid email address.';
    } else {
        try {
            $mailSettings = password_reset_mail_settings();
        } catch (RuntimeException $exception) {
            error_log('WorkBoard password-reset email configuration error: ' . $exception->getMessage());
            $errors[] = 'Password-reset email is not configured. Contact the site administrator.';
        }

        if ($errors === []) {
            $token = '';
            $tokenHash = '';
            $accountId = null;
            $pdo->beginTransaction();

            try {
                $statement = $pdo->prepare('SELECT id FROM users WHERE email = :email FOR UPDATE');
                $statement->execute(['email' => $email]);
                $account = $statement->fetch();

                if ($account) {
                    $accountId = (int) $account['id'];
                    $recentToken = $pdo->prepare(
                        'SELECT id FROM password_reset_tokens
                         WHERE user_id = :user_id
                           AND created_at > DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 MINUTE)'
                    );
                    $recentToken->execute(['user_id' => $accountId]);

                    if (!$recentToken->fetch()) {
                        $token = bin2hex(random_bytes(32));
                        $tokenHash = hash('sha256', $token);
                        $delete = $pdo->prepare(
                            'DELETE FROM password_reset_tokens
                             WHERE user_id = :user_id OR expires_at <= CURRENT_TIMESTAMP'
                        );
                        $delete->execute(['user_id' => $accountId]);

                        $insert = $pdo->prepare(
                            'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                             VALUES (:user_id, :token_hash, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE))'
                        );
                        $insert->execute([
                            'user_id' => $accountId,
                            'token_hash' => $tokenHash,
                        ]);
                    }
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            if ($token !== '') {
                $resetLink = $mailSettings['base_url']
                    . '/resetpassword.php?token=' . rawurlencode($token);

                try {
                    send_password_reset_email($email, $resetLink, $mailSettings);
                } catch (PHPMailer\PHPMailer\Exception $exception) {
                    $delete = $pdo->prepare(
                        'DELETE FROM password_reset_tokens WHERE user_id = :user_id AND token_hash = :token_hash'
                    );
                    $delete->execute([
                        'user_id' => $accountId,
                        'token_hash' => $tokenHash,
                    ]);
                    error_log('WorkBoard password-reset email failed: ' . $exception->getMessage());
                    $errors[] = 'The reset email could not be sent. Check the email configuration and try again.';
                }
            }

            $submitted = true;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot password | WorkBoard</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="login.php">WorkBoard</a>
        <a class="header-link" href="register.php">Create an account</a>
    </header>

    <main class="auth-main">
        <section class="auth-panel">
            <p class="eyebrow">Account recovery</p>
            <h1 class="auth-title">Forgot your password?</h1>
            <p class="form-intro">Enter your account email and we’ll send you a password-reset link.</p>

            <?php if ($submitted && $errors === []): ?>
                <p class="notice" role="status">
                    If an account exists for that email, a reset link has been sent. It expires in 15 minutes.
                </p>
            <?php endif; ?>

            <?php if ($errors !== []): ?>
                <div class="error-box" role="alert">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= escape($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <label>
                    Email
                    <input name="email" type="email" maxlength="254" value="<?= escape($email) ?>" autocomplete="email" required>
                </label>
                <button type="submit">Send reset link</button>
            </form>

            <p class="auth-switch">Remembered your password? <a href="login.php">Back to log in</a></p>
        </section>
    </main>
</body>
</html>
