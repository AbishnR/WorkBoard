<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$errors = [];
$resetComplete = false;
$tokenIsValid = false;

if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    http_response_code(400);
    $errors[] = 'This reset link is invalid or has expired. Request a new one.';
} else {
    $tokenHash = hash('sha256', $token);
    $statement = $pdo->prepare(
        'SELECT id FROM password_reset_tokens
         WHERE token_hash = :token_hash AND expires_at > CURRENT_TIMESTAMP'
    );
    $statement->execute(['token_hash' => $tokenHash]);
    $tokenIsValid = (bool) $statement->fetch();

    if (!$tokenIsValid) {
        http_response_code(400);
        $errors[] = 'This reset link is invalid or has expired. Request a new one.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenIsValid) {
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your form session expired. Reload the page and try again.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $errors[] = 'Your password must be between 8 and 72 bytes.';
    } elseif ($password !== $passwordConfirmation) {
        $errors[] = 'The password confirmation does not match.';
    } else {
        $pdo->beginTransaction();

        try {
            $lock = $pdo->prepare(
                'SELECT user_id FROM password_reset_tokens
                 WHERE token_hash = :token_hash AND expires_at > CURRENT_TIMESTAMP
                 FOR UPDATE'
            );
            $lock->execute(['token_hash' => $tokenHash]);
            $reset = $lock->fetch();

            if (!$reset) {
                $pdo->rollBack();
                $errors[] = 'This reset link is invalid or has expired. Request a new one.';
                $tokenIsValid = false;
            } else {
                $update = $pdo->prepare(
                    'UPDATE users SET password_hash = :password_hash WHERE id = :user_id'
                );
                $update->execute([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'user_id' => $reset['user_id'],
                ]);

                $delete = $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id');
                $delete->execute(['user_id' => $reset['user_id']]);
                $pdo->commit();

                $resetComplete = true;
                $tokenIsValid = false;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset password | WorkBoard</title>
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
            <h1 class="auth-title">Reset your password</h1>

            <?php if ($resetComplete): ?>
                <p class="notice" role="status">Your password has been updated. <a href="login.php">Log in</a>.</p>
            <?php elseif ($tokenIsValid): ?>
                <p class="form-intro">Choose a new password. This link can be used only once.</p>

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
                    <input type="hidden" name="token" value="<?= escape($token) ?>">
                    <label>
                        New password (8–72 bytes)
                        <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                    </label>
                    <label>
                        Confirm new password
                        <input name="password_confirmation" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                    </label>
                    <button type="submit">Update password</button>
                </form>
            <?php else: ?>
                <div class="error-box" role="alert">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= escape($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <p class="auth-switch"><a href="forgotpassword.php">Request a new reset link</a></p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
