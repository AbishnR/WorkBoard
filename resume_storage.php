<?php
declare(strict_types=1);

const MAX_RESUME_SIZE = 5242880;

function validate_resume_upload(array $upload): ?string
{
    $error = $upload['error'] ?? null;
    if (!is_int($error)) {
        return 'The selected PDF could not be uploaded.';
    }

    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($error !== UPLOAD_ERR_OK) {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The PDF is larger than the upload limit.',
            UPLOAD_ERR_PARTIAL => 'The PDF upload was incomplete. Please try again.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION =>
                'The server could not receive the PDF. Contact the site administrator.',
            default => 'The selected PDF could not be uploaded.',
        };
    }

    $temporaryPath = $upload['tmp_name'] ?? '';
    $originalName = $upload['name'] ?? '';
    $size = $upload['size'] ?? null;

    if (
        !is_string($temporaryPath)
        || !is_uploaded_file($temporaryPath)
        || !is_string($originalName)
        || strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'pdf'
        || !is_int($size)
        || $size < 1
        || $size > MAX_RESUME_SIZE
    ) {
        return 'Attach a PDF file no larger than 5 MB.';
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    if ($fileInfo->file($temporaryPath) !== 'application/pdf') {
        return 'The attachment must be a valid PDF file.';
    }

    $handle = fopen($temporaryPath, 'rb');
    if ($handle === false) {
        return 'The selected PDF could not be read.';
    }

    $signature = fread($handle, 5);
    fclose($handle);

    if ($signature !== '%PDF-') {
        return 'The attachment must be a valid PDF file.';
    }

    return null;
}

function resume_storage_directory(): string
{
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($documentRoot === false) {
        throw new RuntimeException('The web document root could not be determined.');
    }

    $configuredDirectory = trim((string) getenv('WORKBOARD_UPLOAD_DIR'));
    $directory = $configuredDirectory !== ''
        ? $configuredDirectory
        : dirname($documentRoot) . DIRECTORY_SEPARATOR . 'Job_Board_OG_uploads';

    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('The private resume directory could not be created.');
    }

    $realDirectory = realpath($directory);
    if ($realDirectory === false) {
        throw new RuntimeException('The private resume directory could not be resolved.');
    }

    $rootPrefix = rtrim(str_replace('\\', '/', $documentRoot), '/') . '/';
    $directoryPrefix = rtrim(str_replace('\\', '/', $realDirectory), '/') . '/';
    if (stripos($directoryPrefix, $rootPrefix) === 0) {
        throw new RuntimeException('Resume files must be stored outside the public web directory.');
    }

    return $realDirectory;
}

function store_resume_upload(array $upload): string
{
    $directory = resume_storage_directory();
    do {
        $storedName = bin2hex(random_bytes(32)) . '.pdf';
        $destination = $directory . DIRECTORY_SEPARATOR . $storedName;
    } while (file_exists($destination));

    if (!move_uploaded_file($upload['tmp_name'], $destination)) {
        throw new RuntimeException('The uploaded resume could not be stored.');
    }

    return $storedName;
}
