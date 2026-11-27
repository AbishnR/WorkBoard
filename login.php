<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your form session expired. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $errors[] = 'The email or password is incorrect.';
    } else {
        $statement = $pdo->prepare(
            'SELECT id, name, email, password_hash, role FROM users WHERE email = :email'
        );
        $statement->execute(['email' => $email]);
        $account = $statement->fetch();

        if (!$account || !password_verify($password, $account['password_hash'])) {
            $errors[] = 'The email or password is incorrect.';
        } else {
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['user'] = [
                'id' => (int) $account['id'],
                'name' => $account['name'],
                'email' => $account['email'],
                'role' => $account['role'],
            ];

            header('Location: index.php');
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in | WorkBoard</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="login.php">WorkBoard</a>
    </header>

    <main class="auth-main">
        <section class="auth-panel">
            <p class="eyebrow">Welcome back</p>
            <h1 class="auth-title">Log in to WorkBoard</h1>
            <p class="form-intro">Sign in to browse the job board and use the features for your account type.</p>

            <?php if (isset($_GET['logged_out'])): ?>
                <p class="notice" role="status">You have been logged out.</p>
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
                <label>
                    Password
                    <input name="password" type="password" autocomplete="current-password" required>
                </label>
                <button type="submit">Log in</button>
            </form>

            <p class="auth-switch"><a href="forgotpassword.php">Forgot your password?</a></p>
            <p class="auth-switch">New to WorkBoard? <a href="register.php">Create an account</a></p>
        </section>
    </main>
</body>
</html>
