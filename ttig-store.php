<?php
declare(strict_types=1);

const TTIG_APP_FILE = __DIR__.'/data/applications.json';
const TTIG_UPLOAD_DIR = __DIR__.'/data/uploads';
const TTIG_ADMIN_CONFIG = __DIR__.'/data/admin-config.php';

function ttigEnsureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function ttigCsrfToken(): string
{
    ttigEnsureSession();
    if (empty($_SESSION['ttig_csrf'])) {
        $_SESSION['ttig_csrf'] = bin2hex(random_bytes(24));
    }
    return (string) $_SESSION['ttig_csrf'];
}

function ttigVerifyCsrf(?string $token): bool
{
    ttigEnsureSession();
    return is_string($token)
        && isset($_SESSION['ttig_csrf'])
        && hash_equals((string) $_SESSION['ttig_csrf'], $token);
}

function ttigStatuses(): array
{
    return ['Submitted', 'Scrutinized', 'Inspected', 'Ratified', 'Allotted', 'Rejected'];
}

function ttigLoadApplications(): array
{
    if (!is_file(TTIG_APP_FILE)) {
        return [];
    }
    $fp = fopen(TTIG_APP_FILE, 'rb');
    if ($fp === false) {
        return [];
    }
    try {
        flock($fp, LOCK_SH);
        $raw = stream_get_contents($fp);
        flock($fp, LOCK_UN);
    } finally {
        fclose($fp);
    }
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : [];
}

function ttigSaveApplications(array $apps): bool
{
    if (!is_dir(__DIR__.'/data')) {
        mkdir(__DIR__.'/data', 0755, true);
    }
    $json = json_encode(array_values($apps), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $tmp = TTIG_APP_FILE.'.tmp.'.bin2hex(random_bytes(4));
    $fp = fopen($tmp, 'wb');
    if ($fp === false) {
        return false;
    }
    $ok = false;
    if (flock($fp, LOCK_EX)) {
        $ok = fwrite($fp, $json) !== false;
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    if (!$ok) {
        @unlink($tmp);
        return false;
    }
    return rename($tmp, TTIG_APP_FILE);
}

function ttigFindApplication(string $refId): ?array
{
    foreach (ttigLoadApplications() as $app) {
        if (($app['ref_id'] ?? '') === $refId) {
            return $app;
        }
    }
    return null;
}

function ttigGenerateRefId(array $existing): string
{
    $year = date('Y');
    $max = 0;
    $prefix = 'TTIG-'.$year.'-';
    foreach ($existing as $app) {
        $id = (string) ($app['ref_id'] ?? '');
        if (str_starts_with($id, $prefix)) {
            $num = (int) substr($id, strlen($prefix));
            if ($num > $max) {
                $max = $num;
            }
        }
    }
    return sprintf('%s%04d', $prefix, $max + 1);
}

function ttigSaveUploadedDoc(?array $file, string $refId, string $slot): ?array
{
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        return ['error' => 'Upload failed for '.$slot.'. Please try again.'];
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['error' => $slot.' exceeds the 5 MB limit.'];
    }

    $allowedMime = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file((string) $file['tmp_name']);
    if (!isset($allowedMime[$mime])) {
        return ['error' => $slot.' must be a PDF, JPG, PNG, or WEBP file.'];
    }

    $safeRef = preg_replace('/[^A-Za-z0-9\-]/', '', $refId);
    $safeSlot = preg_replace('/[^a-z0-9_]/', '', strtolower($slot));
    $targetDir = TTIG_UPLOAD_DIR.'/'.$safeRef;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $ext = $allowedMime[$mime];
    $storedName = $safeSlot.'_'.bin2hex(random_bytes(5)).'.'.$ext;
    $dest = $targetDir.'/'.$storedName;
    if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
        return ['error' => 'Could not store '.$slot.'.'];
    }

    return [
        'slot' => $slot,
        'original_name' => basename((string) ($file['name'] ?? $storedName)),
        'stored_path' => $safeRef.'/'.$storedName,
        'mime' => $mime,
    ];
}

function ttigAdminAuthCheck(): bool
{
    ttigEnsureSession();
    return !empty($_SESSION['ttig_admin_user']);
}

function ttigAdminLoadConfig(): ?array
{
    $cfg = is_file(TTIG_ADMIN_CONFIG) ? require TTIG_ADMIN_CONFIG : null;
    return is_array($cfg) ? $cfg : null;
}

function ttigAdminSaveConfig(array $cfg): bool
{
    $php = "<?php\ndeclare(strict_types=1);\n\nreturn ".var_export($cfg, true).";\n";
    return file_put_contents(TTIG_ADMIN_CONFIG, $php, LOCK_EX) !== false;
}

function ttigAdminVerifyCredentials(string $username, string $password): bool
{
    $cfg = ttigAdminLoadConfig();
    if (!$cfg || empty($cfg['username']) || empty($cfg['password_hash'])) {
        return false;
    }
    return hash_equals((string) $cfg['username'], $username)
        && password_verify($password, (string) $cfg['password_hash']);
}

function ttigAdminVerifyRecoveryKey(string $username, string $recoveryKey): bool
{
    $cfg = ttigAdminLoadConfig();
    if (!$cfg || empty($cfg['username']) || empty($cfg['recovery_key_hash'])) {
        return false;
    }
    return hash_equals((string) $cfg['username'], $username)
        && password_verify(trim($recoveryKey), (string) $cfg['recovery_key_hash']);
}

function ttigAdminUpdatePassword(string $newPassword): bool
{
    $cfg = ttigAdminLoadConfig() ?? ['username' => 'admin'];
    $cfg['username'] = !empty($cfg['username']) ? (string) $cfg['username'] : 'admin';
    $cfg['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
    return ttigAdminSaveConfig($cfg);
}

function ttigAdminRegenerateRecoveryKey(): ?string
{
    $cfg = ttigAdminLoadConfig() ?? ['username' => 'admin'];
    $plainKey = 'TTIG-'.strtoupper(bin2hex(random_bytes(2))).'-'.strtoupper(bin2hex(random_bytes(2))).'-'.strtoupper(bin2hex(random_bytes(2)));
    $cfg['recovery_key_hash'] = password_hash($plainKey, PASSWORD_DEFAULT);
    return ttigAdminSaveConfig($cfg) ? $plainKey : null;
}
