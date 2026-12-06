<?php
/** Uploaded files (business documents, payment proofs) are kept in storage/, which Apache never serves directly. */

const UPLOAD_TYPES_DOCS = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg'];
const UPLOAD_TYPES_IMAGES = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

/**
 * Save one uploaded file ($_FILES entry). Returns [object_key, mime, original_filename] or null when nothing was uploaded.
 */
function save_upload(?array $file, array $allowed, string $folder, string $prefix = ''): ?array
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        fail('The file could not be uploaded. Try a smaller file (up to 5 MB).');
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        fail('Files must be 5 MB or smaller.');
    }
    $mime = detect_mime($file['tmp_name'], (string) ($file['name'] ?? ''));
    if (!isset($allowed[$mime])) {
        fail('Upload a ' . strtoupper(implode(', ', array_unique(array_values($allowed)))) . ' file.');
    }
    $dir = APP_ROOT . '/storage/' . $folder;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $key = $folder . '/' . $prefix . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], APP_ROOT . '/storage/' . $key)) {
        fail('The file could not be saved.');
    }
    return [$key, $mime, basename((string) $file['name'])];
}

/** Real file type from its content (fileinfo), with a magic-byte fallback when the extension is switched off. */
function detect_mime(string $path, string $name): string
{
    if (class_exists('finfo')) {
        return (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
    }
    $head = (string) file_get_contents($path, false, null, 0, 8);
    if (strncmp($head, "\x89PNG", 4) === 0) {
        return 'image/png';
    }
    if (strncmp($head, "\xFF\xD8\xFF", 3) === 0) {
        return 'image/jpeg';
    }
    return strncmp($head, '%PDF', 4) === 0 ? 'application/pdf' : '';
}

/** Stream a stored file to the browser (after the caller has checked permissions). */
function send_stored_file(string $key, string $mime, string $downloadName): void
{
    $path = realpath(APP_ROOT . '/storage/' . $key);
    $root = realpath(APP_ROOT . '/storage');
    if (!$path || !$root || strpos($path, $root) !== 0 || !is_file($path)) {
        // Demo applications reference documents that were never uploaded: show a placeholder instead.
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>' . e($downloadName) . '</title><div style="font-family:system-ui;max-width:560px;margin:80px auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px">'
            . '<h2>' . e($downloadName) . '</h2><p>This sample document is part of the demo data, so there is no real file to show. Files uploaded through the registration form open here.</p></div>';
        exit;
    }
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . str_replace('"', '', $downloadName) . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}
