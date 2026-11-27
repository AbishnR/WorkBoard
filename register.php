<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$errors = [];
$name = '';
$email = '';
$role = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $role = (string) ($_POST['role'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your form session expired. Please try again.';
    }
    if ($name === '' || strlen($name) > 120) {
        $errors[] = 'Enter your name (up to 120 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        $errors[] = 'Enter a valid email address (up to 254 characters).';
    }
    if (!in_array($role, ['employer', 'applicant'], true)) {
        $errors[] = 'Choose an employer or applicant account.';
    }
    if (strlen($password) < 8 || strlen($password) > 72) {
        $errors[] = 'Your password must be between 8 and 72 bytes.';
    }
    if ($password !== $passwordConfirmation) {
        $errors[] = 'The password confirmation does not match.';
    }

    if ($errors === []) {
        $check = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $check->execute(['email' => $email]);

        if ($check->fetch()) {
            $errors[] = 'An account with that email already exists.';
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role)
                 VALUES (:name, :email, :password_hash, :role)'
            );
            try {
                $statement->execute([
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $role,
                ]);
            } catch (PDOException $exception) {
                if ((string) $exception->getCode() !== '23000') {
                    throw $exception;
                }

                $errors[] = 'An account with that email already exists.';
            }

            if ($errors === []) {
                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['user'] = [
                    'id' => (int) $pdo->lastInsertId(),
                    'name' => $name,
                    'email' => $email,
                    'role' => $role,
                ];

                header('Location: index.php');
                exit;
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account | WorkBoard</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="login.php">WorkBoard</a>
        <a class="header-link" href="login.php">Already registered? Log in</a>
    </header>

    <main class="auth-main">
        <section class="auth-panel">
            <p class="eyebrow">Join WorkBoard</p>
            <h1 class="auth-title">Create your account</h1>
            <p class="form-intro">Choose the account type that matches how you’ll use the board.</p>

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
                    Name
                    <input name="name" type="text" maxlength="120" value="<?= escape($name) ?>" autocomplete="name" required>
                </label>
                <label>
                    Email
                    <input name="email" type="email" maxlength="254" value="<?= escape($email) ?>" autocomplete="email" required>
                </label>
                <fieldset class="role-options">
                    <legend>Account type</legend>
                    <label class="role-option">
                        <input name="role" type="radio" value="applicant" <?= $role === 'applicant' ? 'checked' : '' ?> required>
                        Applicant — browse and apply for jobs
                    </label>
                    <label class="role-option">
                        <input name="role" type="radio" value="employer" <?= $role === 'employer' ? 'checked' : '' ?>>
                        Employer — browse and post jobs
                    </label>
                </fieldset>
                <label>
                    Password (8–72 bytes)
                    <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                </label>
                <label>
                    Confirm password
                    <input name="password_confirmation" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                </label>
                <button type="submit">Create account</button>
            </form>

            <p class="auth-switch">Already have an account? <a href="login.php">Log in</a></p>
        </section>
    </main>
</body>
</html>
