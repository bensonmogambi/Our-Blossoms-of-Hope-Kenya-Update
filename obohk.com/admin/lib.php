<?php
/**
 * Gallery admin - shared helpers.
 * Our Blossoms of Hope Kenya
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'lib.php') {
    http_response_code(404);
    exit;
}

const SITE_ROOT      = __DIR__ . '/..';
const GALLERY_FILE   = SITE_ROOT . '/data/gallery.json';
const UPLOAD_DIR     = SITE_ROOT . '/uploads/gallery';
const UPLOAD_URL     = 'uploads/gallery';            // relative to the site root
const STORAGE_DIR    = __DIR__ . '/storage';
const AUTH_FILE      = STORAGE_DIR . '/auth.php';
const ATTEMPTS_FILE  = STORAGE_DIR . '/attempts.php';

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;           // 10 MB per photo
const MAX_IMAGE_EDGE   = 1600;                       // longest side after resize (px)
const JPEG_QUALITY     = 82;
const MAX_LOGIN_TRIES  = 5;                          // per IP ...
const LOCKOUT_SECONDS  = 15 * 60;                    // ... per 15 minutes
const SESSION_TIMEOUT  = 2 * 60 * 60;                // auto logout after 2h idle

const ALLOWED_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

/* ------------------------------------------------------------------ */
/* Session & security                                                  */
/* ------------------------------------------------------------------ */

function start_session(): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_name('obohk_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');

    if (!empty($_SESSION['user']) && time() - ($_SESSION['last_seen'] ?? 0) > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    if (!hash_equals(csrf_token(), post('csrf'))) {
        http_response_code(400);
        exit('Your session expired. Please go back and try again.');
    }
}

/** Read a text field from the posted form (never an array). */
function post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $to = 'index.php'): never
{
    header('Location: ' . $to);
    exit;
}

/* ------------------------------------------------------------------ */
/* Small "protected" storage: PHP files that print nothing if opened.  */
/* ------------------------------------------------------------------ */

function storage_read(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $raw = (string) file_get_contents($file);
    $json = substr($raw, strpos($raw, "\n") + 1);
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function storage_write(string $file, array $data): void
{
    if (!is_dir(STORAGE_DIR)) {
        mkdir(STORAGE_DIR, 0750, true);
    }
    $body = "<?php http_response_code(404); exit; ?>\n" . json_encode($data, JSON_PRETTY_PRINT);
    if (file_put_contents($file, $body, LOCK_EX) === false) {
        throw new RuntimeException('Cannot write to admin/storage. Check folder permissions.');
    }
}

/* ------------------------------------------------------------------ */
/* Authentication                                                      */
/* ------------------------------------------------------------------ */

function is_set_up(): bool
{
    return !empty(storage_read(AUTH_FILE)['hash']);
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect('index.php');
    }
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

function login_locked_for(): int
{
    $a = storage_read(ATTEMPTS_FILE)[client_ip()] ?? null;
    if (!$a) {
        return 0;
    }
    $elapsed = time() - $a['first'];
    if ($a['count'] >= MAX_LOGIN_TRIES && $elapsed < LOCKOUT_SECONDS) {
        return LOCKOUT_SECONDS - $elapsed;
    }
    return 0;
}

function record_login_failure(): void
{
    $all = storage_read(ATTEMPTS_FILE);
    $ip = client_ip();
    $now = time();
    // forget old entries
    foreach ($all as $k => $v) {
        if ($now - $v['first'] > LOCKOUT_SECONDS) {
            unset($all[$k]);
        }
    }
    $all[$ip] = isset($all[$ip])
        ? ['first' => $all[$ip]['first'], 'count' => $all[$ip]['count'] + 1]
        : ['first' => $now, 'count' => 1];
    storage_write(ATTEMPTS_FILE, $all);
}

function clear_login_failures(): void
{
    $all = storage_read(ATTEMPTS_FILE);
    unset($all[client_ip()]);
    storage_write(ATTEMPTS_FILE, $all);
}

function set_credentials(string $username, string $password): void
{
    storage_write(AUTH_FILE, [
        'user' => $username,
        'hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);
}

function verify_credentials(string $username, string $password): bool
{
    $auth = storage_read(AUTH_FILE);
    if (empty($auth['hash'])) {
        return false;
    }
    $userOk = hash_equals((string) $auth['user'], $username);
    $passOk = password_verify($password, $auth['hash']);
    return $userOk && $passOk;
}

function password_problem(string $p): ?string
{
    if (strlen($p) < 10) {
        return 'Password must be at least 10 characters.';
    }
    return null;
}

/* ------------------------------------------------------------------ */
/* Gallery data                                                        */
/* ------------------------------------------------------------------ */

function gallery_load(): array
{
    $data = json_decode((string) @file_get_contents(GALLERY_FILE), true);
    if (!is_array($data)) {
        $data = [];
    }
    $data['categories'] ??= ['basketball' => 'Basketball', 'football' => 'Football', 'community' => 'Community'];
    $data['items'] ??= [];
    return $data;
}

function gallery_save(array $data): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $tmp = GALLERY_FILE . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false || !rename($tmp, GALLERY_FILE)) {
        throw new RuntimeException('Cannot save data/gallery.json. Check folder permissions.');
    }
}

function clean_text(string $s, int $max): string
{
    $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)) ?? '');
    return mb_substr($s, 0, $max);
}

/* ------------------------------------------------------------------ */
/* Image upload                                                        */
/* ------------------------------------------------------------------ */

function upload_error_text(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'the file is too large for the server',
        UPLOAD_ERR_PARTIAL => 'the upload was interrupted',
        UPLOAD_ERR_NO_FILE => 'no file was chosen',
        default => 'the server could not receive it (error ' . $code . ')',
    };
}

/**
 * Validate an uploaded image, re-encode it (which strips EXIF/GPS data and
 * anything hidden in the file), resize it, and save it with a random name.
 * Returns the public path, relative to the site root.
 */
function save_uploaded_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException(upload_error_text((int) ($file['error'] ?? -1)));
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('invalid upload');
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        throw new RuntimeException('larger than ' . (MAX_UPLOAD_BYTES / 1024 / 1024) . ' MB');
    }

    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 1 || $info[1] < 1) {
        throw new RuntimeException('the file is not a valid image');
    }
    $mime = class_exists('finfo')
        ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])
        : (string) $info['mime'];
    if (!isset(ALLOWED_TYPES[$mime]) || $info['mime'] !== $mime) {
        throw new RuntimeException('only JPG, PNG and WEBP photos are allowed');
    }
    if ($info[0] * $info[1] > 50_000_000) {
        throw new RuntimeException('the image dimensions are too large');
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        throw new RuntimeException('cannot create the uploads/gallery folder');
    }

    $name = date('Ymd') . '-' . bin2hex(random_bytes(8));

    $reader = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'][$mime];

    if (!extension_loaded('gd') || !function_exists($reader)) {
        // Fallback when the host has no GD: keep the verified original.
        $ext = ALLOWED_TYPES[$mime];
        $dest = UPLOAD_DIR . "/$name.$ext";
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            throw new RuntimeException('could not save the file');
        }
        return UPLOAD_URL . "/$name.$ext";
    }

    $src = @$reader($file['tmp_name']);
    if (!$src) {
        throw new RuntimeException('the image could not be read');
    }

    // Phone photos are often stored sideways with an "orientation" flag.
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($file['tmp_name']);
        $rot = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
        if ($rot) {
            $rotated = imagerotate($src, $rot, 0);
            if ($rotated) {
                $src = $rotated;
            }
        }
    }

    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, MAX_IMAGE_EDGE / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));

    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // flatten transparency
    imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imageinterlace($out, true); // progressive JPEG: shows sooner on slow connections

    $dest = UPLOAD_DIR . "/$name.jpg";
    $ok = imagejpeg($out, $dest, JPEG_QUALITY);
    if (!$ok) {
        throw new RuntimeException('could not save the file');
    }
    return UPLOAD_URL . "/$name.jpg";
}

/** Delete a photo file, but only if it lives in the uploads folder. */
function delete_uploaded_file(string $src): void
{
    if (!str_starts_with($src, UPLOAD_URL . '/')) {
        return; // original site photos in assets/ are left on disk
    }
    $path = realpath(SITE_ROOT . '/' . $src);
    $dir = realpath(UPLOAD_DIR);
    if ($path && $dir && str_starts_with($path, $dir . DIRECTORY_SEPARATOR) && is_file($path)) {
        unlink($path);
    }
}
