<?php

declare(strict_types=1);

const SESSION_LIFETIME = 2592000;

function start_session(bool $readOnly = false): void
{
    $directory = private_directory() . '/sessions';
    if (!is_dir($directory) && !mkdir($directory, 0700) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create session storage');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
    // Many shared hosts ship gc_probability=0 and rely on a system cron that
    // only cleans the default save path, so expired files in this private
    // directory are never removed. Run PHP's own cleanup on ~1% of requests.
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    session_save_path($directory);
    session_name('rendergallery_php_session');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
    if (!session_start($readOnly ? ['read_and_close' => true] : [])) {
        throw new RuntimeException('Could not start session');
    }
    if (isset($_SESSION['issued']) && (int)$_SESSION['issued'] < time() - SESSION_LIFETIME) {
        $_SESSION = [];
    }
    if (!$readOnly) {
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function verify_csrf(): void
{
    $value = param($_POST, 'csrf');
    if (!$value || !hash_equals($_SESSION['csrf'] ?? '', $value)) {
        http_response_code(403);
        exit('This form expired. Reload the page and try again.');
    }
    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $origin = (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off' ? 'http://' : 'https://') . $_SERVER['HTTP_HOST'];
        if ($_SERVER['HTTP_ORIGIN'] !== $origin) {
            http_response_code(403);
            exit('Cross-origin forms are not accepted.');
        }
    }
}
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $user = query('SELECT id,username,role,disabled,auto_approve,created,last_login,last_seen,login_count FROM users WHERE id=?', [(int)$_SESSION['user_id']])->fetch();
    $version = query('SELECT value FROM settings WHERE key=?', ['credential:' . (int)$_SESSION['user_id']])->fetchColumn() ?: '';
    if (!hash_equals($version, $_SESSION['credential'] ?? '')) {
        unset($_SESSION['user_id']);

        return null;
    }
    if (!$user || $user['disabled']) {
        unset($_SESSION['user_id']);

        return null;
    }
    if ((int)($user['last_seen'] ?? 0) < time() - 60) {
        query('UPDATE users SET last_seen=? WHERE id=? AND (last_seen IS NULL OR last_seen < ?)', [time(), $user['id'], time() - 60]);
    }
    // Each signed-in visit restarts the sign-in window; read-only media requests have already closed the session.
    if (session_status() === PHP_SESSION_ACTIVE) {
        if ((int)($_SESSION['issued'] ?? 0) < time() - 60) {
            $_SESSION['issued'] = time();
        }
        $cookie = session_get_cookie_params();
        setcookie(session_name(), session_id(), ['expires' => time() + SESSION_LIFETIME, 'path' => '/', 'secure' => $cookie['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }

    return $user;
}
function redirect_to(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}
function require_user(?array $user): array
{
    if (!$user) {
        redirect_to(($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' ? '/login?next=' . rawurlencode($_SERVER['REQUEST_URI']) : '/login');
    }

    return $user;
}
function require_admin(?array $user): array
{
    $user = require_user($user);
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Administrator access required.');
    }

    return $user;
}
function sign_in(array $user, bool $count = true): void
{
    session_regenerate_id(true);
    $_SESSION = ['user_id' => (int)$user['id'], 'issued' => time(), 'csrf' => bin2hex(random_bytes(32)),
        'credential' => query('SELECT value FROM settings WHERE key=?', ['credential:' . $user['id']])->fetchColumn() ?: ''];
    if ($count) {
        query('UPDATE users SET last_login=?,last_seen=?,login_count=login_count+1 WHERE id=?', [time(), time(), $user['id']]);
    }
}
function attempt_key(string $kind, string $identity): string
{
    $secret = query("SELECT value FROM settings WHERE key='throttle_secret'")->fetchColumn();

    return hash_hmac('sha256', $kind . ':' . $identity, $secret);
}
function take_attempt(string $kind, string $identity, int $limit, int $seconds): void
{
    $key = attempt_key($kind, $identity);
    $count = with_write(function () use ($key, $seconds) {
        query('DELETE FROM attempts WHERE expires < ?', [time()]);
        $row = query('SELECT count,expires FROM attempts WHERE key=?', [$key])->fetch();
        if (!$row) {
            query('INSERT INTO attempts(key,count,expires) VALUES (?,1,?)', [$key, time() + $seconds]);

            return 1;
        }
        query('UPDATE attempts SET count=count+1 WHERE key=?', [$key]);

        return (int)$row['count'] + 1;
    });
    if ($count > $limit) {
        throw new DomainException('Too many attempts. Please try again later.');
    }
}
// Give back an attempt that did not do the work it was limiting, such as an
// update check that never reached GitHub. Never use this for sign-in failures.
function refund_attempt(string $kind, string $identity): void
{
    $key = attempt_key($kind, $identity);
    with_write(function () use ($key) {
        query('DELETE FROM attempts WHERE key=? AND count<=1', [$key]);
        query('UPDATE attempts SET count=count-1 WHERE key=? AND count>1', [$key]);
    });
}
function password_algorithm(): string|int
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}
function validate_password(string $password): void
{
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Use a password between 12 and 72 bytes.');
    }
}
function username_error(string $name, array $archive): ?string
{
    if (!preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9 _.-]{1,30})[A-Za-z0-9]$/D', $name)) {
        return 'Use 3–32 letters, numbers, spaces, dots, underscores or hyphens; start and end with a letter or number.';
    }
    if (query('SELECT 1 FROM imported_names WHERE username_key=?', [strtolower($name)])->fetchColumn()) {
        return 'That name belongs to an existing gallery account. Sign in with its existing password.';
    }
    foreach ($archive['items'] as $item) {
        if (strcasecmp($name, trim($item['author'] ?? '')) === 0) {
            return 'That name belongs to an archived artist. Sign in with your existing community account instead.';
        }
    }

    return null;
}
