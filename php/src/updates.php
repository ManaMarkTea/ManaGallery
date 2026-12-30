<?php

declare(strict_types=1);

const UPDATE_REPOSITORY = 'ManaMarkTea/ManaGallery';
const UPDATE_MAX_BYTES = 33554432;

function update_directory(): string
{
    $path = dirname(__DIR__, 2) . '/gallery-updates';
    if (!is_dir($path) && !mkdir($path, 0700, true)) {
        throw new RuntimeException('Cannot create private update directory.');
    }

    return $path;
}

function update_state(): array
{
    $file = update_directory() . '/state.json';

    return is_file($file) ? json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR) : [];
}

function update_save(array $state): void
{
    $file = update_directory() . '/state.json';
    $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    if (file_put_contents($file . '.tmp', $json) !== strlen($json) || !rename($file . '.tmp', $file)) {
        throw new RuntimeException('Cannot save update status.');
    }
}

// GitHub allows 60 unsigned API requests an hour per IP address, and shared
// hosting shares that allowance with other sites. An optional read-only token
// gives the updater its own limit; it is only ever sent to api.github.com.
// A token saved from the Updates page lives beside the update state, outside
// the public root and backups, and wins over config.local.php.
function update_token_file(): string
{
    return update_directory() . '/github-token';
}

function update_github_token(): mixed
{
    $file = update_token_file();
    if (is_file($file)) {
        return trim((string)file_get_contents($file));
    }

    return config()['update_github_token'] ?? null;
}

function update_token_valid(mixed $token): bool
{
    return is_string($token) && preg_match('/^[A-Za-z0-9_]{20,255}$/D', $token) === 1;
}

// 'missing', 'invalid' or 'configured', for the Updates page.
function update_github_token_status(): string
{
    $token = update_github_token();
    if ($token === null || $token === '') {
        return 'missing';
    }

    return update_token_valid($token) ? 'configured' : 'invalid';
}

// Set once GitHub refuses the saved token in this request, so the updater
// carries on without it instead of being locked out by an expired token.
function update_token_rejected(?bool $rejected = null): bool
{
    static $state = false;
    if ($rejected !== null) {
        $state = $rejected;
    }

    return $state;
}

function update_request_headers(string $host, ?string $token = null): array
{
    $headers = ['Accept: application/vnd.github+json'];
    $token ??= update_github_token_status() === 'configured' && !update_token_rejected() ? update_github_token() : null;
    if ($host === 'api.github.com' && $token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    return $headers;
}

// Asks GitHub whether it accepts the token: 200 yes, 401 no, 0 unreachable.
function update_token_check(string $token): int
{
    $curl = curl_init('https://api.github.com/rate_limit');
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'ManaGallery-Updater', CURLOPT_HTTPHEADER => update_request_headers('api.github.com', $token)]);
    $ok = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    return $ok === false ? 0 : (int)$status;
}

function update_save_token(string $token): void
{
    $file = update_token_file();
    $old = umask(0077);
    try {
        if (file_put_contents($file . '.tmp', $token) !== strlen($token) || !chmod($file . '.tmp', 0600) || !rename($file . '.tmp', $file)) {
            throw new RuntimeException('Cannot save the GitHub token.');
        }
    } finally {
        umask($old);
    }
}

function update_http_error(int $status, array $headers, ?int $now = null): Throwable
{
    $now ??= time();
    $reset = (int)($headers['x-ratelimit-reset'] ?? 0);
    $retry = $headers['retry-after'] ?? '';
    if (in_array($status, [403, 429], true) && (($headers['x-ratelimit-remaining'] ?? null) === '0' || ctype_digit($retry))) {
        $until = ctype_digit($retry) ? $now + (int)$retry : max($reset, $now);
        $minutes = max(1, (int)ceil(($until - $now) / 60));

        return new DomainException('The GitHub request limit for this server has been reached. Try again after ' . date('H:i T', $until)
            . ' (about ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . '). Nothing was changed.'
            . (update_github_token_status() === 'configured' ? '' : ' Other sites on this server share the same limit; add a GitHub token as shown on this page to give the gallery its own.'));
    }
    if ($status === 401) {
        return new DomainException('GitHub rejected the gallery\'s update token. Paste a new one in the GitHub token box on this page.');
    }

    return new RuntimeException('GitHub returned HTTP ' . $status . '. Try again later.');
}

// HTTPS only. Follow redirects ourselves so a release cannot send requests to
// arbitrary hosts, even if GitHub metadata is malformed.
function update_fetch(string $url, int $limit): string
{
    for ($redirect = 0; $redirect < 5; ++$redirect) {
        $host = parse_url($url, PHP_URL_HOST);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https'
            || !in_array($host, ['api.github.com', 'github.com', 'release-assets.githubusercontent.com', 'objects.githubusercontent.com'], true)
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PORT) !== null) {
            throw new RuntimeException('Untrusted update download address.');
        }
        $body = '';
        $location = '';
        $headers = [];
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 90, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'ManaGallery-Updater', CURLOPT_HTTPHEADER => update_request_headers($host),
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$location, &$headers): int {
                if (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                }
                if (preg_match('/^(x-ratelimit-remaining|x-ratelimit-reset|retry-after):\s*(\S+)/i', $line, $match)) {
                    $headers[strtolower($match[1])] = $match[2];
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, $limit): int {
                if (strlen($body) + strlen($chunk) > $limit) {
                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            }]);
        $ok = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($ok === false) {
            throw new RuntimeException('Update download failed or exceeded its size limit.');
        }
        if (in_array($status, [301, 302, 303, 307, 308], true) && $location !== '') {
            $url = $location;
            continue;
        }
        if ($status === 401 && $host === 'api.github.com' && update_github_token_status() === 'configured' && !update_token_rejected()) {
            update_token_rejected(true);
            --$redirect;
            continue;
        }
        if ($status === 404) {
            throw new DomainException('No published gallery release is available yet.');
        }
        if ($status !== 200) {
            throw update_http_error((int)$status, $headers);
        }

        return $body;
    }
    throw new RuntimeException('Too many update redirects.');
}

function update_latest(): array
{
    $release = json_decode(update_fetch('https://api.github.com/repos/' . UPDATE_REPOSITORY . '/releases/latest', 1048576), true, 64, JSON_THROW_ON_ERROR);
    if (!empty($release['draft']) || !empty($release['prerelease'])) {
        throw new RuntimeException('Release is not stable.');
    }
    foreach ($release['assets'] ?? [] as $asset) {
        if (($asset['name'] ?? '') !== 'managallery-update.zip') {
            continue;
        }
        if (!preg_match('/^sha256:[a-f0-9]{64}$/D', $asset['digest'] ?? '') || ($asset['size'] ?? 0) < 1 || $asset['size'] > UPDATE_MAX_BYTES
            || !str_starts_with($asset['browser_download_url'] ?? '', 'https://github.com/' . UPDATE_REPOSITORY . '/releases/download/')) {
            throw new RuntimeException('Release has no valid verified update package.');
        }

        return ['id' => $release['id'], 'tag' => $release['tag_name'], 'asset' => $asset['id'], 'digest' => substr($asset['digest'], 7),
            'size' => $asset['size'], 'url' => $asset['browser_download_url'], 'checked' => time()];
    }
    throw new DomainException('The latest release does not contain a gallery update package.');
}

function update_extract(string $archive, string $destination): void
{
    $zip = new ZipArchive();
    if ($zip->open($archive) !== true) {
        throw new RuntimeException('Invalid update archive.');
    }
    try {
        $total = 0;
        $seen = [];
        if ($zip->numFiles > 500) {
            throw new RuntimeException('Too many update files.');
        }
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $entry = $zip->statIndex($i);
            $name = $entry['name'];
            if (!preg_match('~^(?:manifest\.json|deploy-shared-host\.php|src/[a-z-]+\.(?:php|json)|templates/[a-z-]+\.php|public/index\.php|public/assets/[A-Za-z0-9._-]+|backup-tools/(?:scripts|src)/[a-z-]+\.php)$~D', $name)
                || str_contains($name, '..') || isset($seen[$name]) || ($total += $entry['size']) > 67108864) {
                throw new RuntimeException('Unsafe update archive entry.');
            }
            $seen[$name] = true;
            $zip->getExternalAttributesIndex($i, $opsys, $attributes);
            if ((($attributes >> 16) & 0170000) === 0120000) {
                throw new RuntimeException('Update links are forbidden.');
            }
            $file = $destination . '/' . $name;
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0700, true);
            }
            $contents = $zip->getFromIndex($i);
            if ($contents === false || file_put_contents($file, $contents) !== strlen($contents)) {
                throw new RuntimeException('Cannot stage update.');
            }
            chmod($file, 0600);
        }
        if (!isset($seen['manifest.json'], $seen['src/code-deploy.php'], $seen['public/index.php'])) {
            throw new RuntimeException('Incomplete update package.');
        }
    } finally {
        $zip->close();
    }
}

function update_targets(): array
{
    $app = dirname(__DIR__);
    $public = realpath(config()['update_public_root'] ?? $app . '/public');
    $tools = config()['update_backup_tools'] ?? null;
    if (!$public) {
        throw new RuntimeException('Update public directory is unavailable.');
    }

    return [$app, $public, $tools];
}

function update_install(array $candidate): array
{
    $latest = update_latest();
    foreach (['id', 'asset', 'digest'] as $key) {
        if (($candidate[$key] ?? null) !== $latest[$key]) {
            throw new DomainException('The release changed. Check for updates again before installing.');
        }
    }
    $root = update_directory() . '/release-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    $archive = $root . '/package.zip';
    try {
        $body = update_fetch($latest['url'], UPDATE_MAX_BYTES);
        if (strlen($body) !== $latest['size'] || !hash_equals($latest['digest'], hash('sha256', $body))) {
            throw new RuntimeException('Release checksum verification failed.');
        }
        file_put_contents($archive, $body);
        unset($body);
        update_extract($archive, $root);
        [$app, $public, $tools] = update_targets();
        // Call the already-installed installer, never code from the download.
        ob_start();
        try {
            deploy_code_release($root, $app, $public, $tools);
        } finally {
            ob_end_clean();
        }
    } catch (Throwable $error) {
        // Preserve recovery copies if a switch or rollback needs attention.
        if (!is_dir($root . '/previous-code')) {
            update_remove_release($root);
        }
        throw $error;
    } finally {
        if (is_file($archive)) {
            unlink($archive);
        }
    }

    return ['tag' => $latest['tag'], 'digest' => $latest['digest'], 'time' => time(), 'directory' => $root];
}

function update_remove_release(string $directory): void
{
    if (dirname($directory) !== update_directory() || !preg_match('/^release-[a-f0-9]{16}$/D', basename($directory)) || is_link($directory)) {
        throw new RuntimeException('Unsafe update cleanup path.');
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($directory);
}

function update_prune(string $current): void
{
    $directories = glob(update_directory() . '/release-*', GLOB_ONLYDIR) ?: [];
    usort($directories, fn ($a, $b) => filemtime($b) <=> filemtime($a));
    $keep = [$current];
    foreach ($directories as $directory) {
        if (in_array($directory, $keep, true)) {
            continue;
        }
        if (count($keep) < 2) {
            $keep[] = $directory;
            continue;
        }
        update_remove_release($directory);
    }
}

function update_action(string $path, ?array $user, $siteLock): never
{
    $user = require_admin($user);
    verify_csrf();
    $lock = fopen(update_directory() . '/update.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        $_SESSION['notice'] = 'Another update is running.';
        redirect_to('/admin/updates');
    }
    $installed = false;
    try {
        $state = update_state();
        if ($path === '/admin/updates/token') {
            take_attempt('update-token', (string)$user['id'], 10, 900);
            $token = is_string($_POST['token'] ?? null) ? trim($_POST['token']) : '';
            if (param($_POST, 'remove') === '1') {
                if (is_file(update_token_file()) && !unlink(update_token_file())) {
                    throw new RuntimeException('Cannot remove the saved GitHub token.');
                }
                log_activity((int)$user['id'], 'Update token removed', 'GitHub');
                $_SESSION['notice'] = 'Removed the saved GitHub token.';
            } else {
                if (!update_token_valid($token)) {
                    throw new DomainException('That does not look like a GitHub token. Copy the whole token, starting github_pat_.');
                }
                $status = update_token_check($token);
                if ($status === 401) {
                    throw new DomainException('GitHub rejected that token. Check it was copied whole and has not expired. Nothing was saved.');
                }
                update_save_token($token);
                log_activity((int)$user['id'], 'Update token saved', 'GitHub');
                $_SESSION['notice'] = $status === 200 ? 'GitHub accepted the token and it is saved.' : 'Saved the token, but GitHub could not be reached to check it. Check for updates to try it.';
            }
        } elseif ($path === '/admin/updates/check') {
            take_attempt('update-check', (string)$user['id'], 60, 3600);
            try {
                $state['candidate'] = update_latest();
            } catch (Throwable $error) {
                // Only checks that return a release count toward the hourly limit.
                refund_attempt('update-check', (string)$user['id']);
                throw $error;
            }
            update_save($state);
            $_SESSION['notice'] = 'Checked GitHub for the latest published release.'
                . (update_token_rejected() ? ' GitHub rejected the saved token, so the check ran without it. Paste a new token below.' : '');
        } else {
            take_attempt('update-password', (string)$user['id'], 5, 900);
            $hash = query('SELECT password FROM users WHERE id=?', [$user['id']])->fetchColumn();
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (strlen($password) > 1024 || !$hash || !password_verify($password, $hash)) {
                throw new DomainException('Confirm your current password to deploy an update.');
            }
            if ($path !== '/admin/updates/install' || empty($state['candidate']) || param($_POST, 'digest') !== $state['candidate']['digest']) {
                throw new DomainException('Check for updates and review the release first.');
            }
            if (($state['installed']['digest'] ?? '') === $state['candidate']['digest']) {
                throw new DomainException('This release is already installed.');
            }
            set_time_limit(240);
            ignore_user_abort(true);
            // The installer needs an exclusive site lock; do not retain the
            // request's shared lock while waiting for it.
            flock($siteLock, LOCK_UN);
            $state['installed'] = update_install($state['candidate']);
            $installed = true;
            update_save($state);
            update_prune($state['installed']['directory']);
            log_activity((int)$user['id'], 'Gallery update installed', $state['installed']['tag']);
            $_SESSION['notice'] = 'Gallery updated to ' . $state['installed']['tag'] . '. Previous code is saved for recovery.';
        }
    } catch (Throwable $error) {
        error_log('Gallery update: ' . $error->getMessage());
        $_SESSION['notice'] = $installed ? 'The update installed, but saving its status or cleaning older copies failed. Check the application log.' : ($error instanceof DomainException ? $error->getMessage() : 'Update failed. Check the application log; recovery copies are preserved if a code switch needs attention.');
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    redirect_to('/admin/updates');
}
