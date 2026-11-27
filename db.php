<?php
declare(strict_types=1);

$host = '127.0.0.1';
$database = 'job_board';
$username = 'root';
$password = '';

$dsn = "mysql:host={$host};dbname={$database};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $exception) {
    http_response_code(500);
    exit('Could not connect to MySQL. Start MySQL in XAMPP, import schema.sql, and check the credentials in db.php.');
}
