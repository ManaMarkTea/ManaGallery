<?php

declare(strict_types=1);
require dirname(__DIR__) . '/src/gallery.php';
require dirname(__DIR__) . '/src/updates.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir() . '/gallery-update-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
try {
    foreach (['../config.local.php', '/tmp/escape', 'src/../../escape', 'storage/php-gallery.sqlite', 'public/assets/../index.php'] as $name) {
        $archive = $root . '/bad.zip';
        $zip = new ZipArchive();
        $zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString($name, 'untrusted');
        $zip->close();
        try {
            update_extract($archive, $root . '/staged');
            throw new LogicException('Accepted unsafe entry: ' . $name);
        } catch (RuntimeException $error) {
            check(str_contains($error->getMessage(), 'Unsafe'), $error->getMessage());
        }
    }
    $archive = $root . '/valid.zip';
    $zip = new ZipArchive();
    $zip->open($archive, ZipArchive::CREATE);
    foreach (['manifest.json' => '{}', 'src/code-deploy.php' => '<?php', 'public/index.php' => '<?php'] as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();
    update_extract($archive, $root . '/valid');
    check(is_file($root . '/valid/src/code-deploy.php'), 'Valid package was not staged');
    foreach (['http://github.com/a', 'https://example.com/a', 'https://github.com:443/a', 'https://user@github.com/a'] as $url) {
        try {
            update_fetch($url, 100);
            throw new LogicException('Accepted unsafe URL');
        } catch (RuntimeException $error) {
            check(str_contains($error->getMessage(), 'Untrusted'), $error->getMessage());
        }
    }
    $limited = update_http_error(403, ['x-ratelimit-remaining' => '0', 'x-ratelimit-reset' => '1000600'], 1000000);
    check($limited instanceof DomainException && str_contains($limited->getMessage(), 'about 10 minutes'), 'Rate limit was not explained: ' . $limited->getMessage());
    $secondary = update_http_error(429, ['retry-after' => '60'], 1000000);
    check($secondary instanceof DomainException && str_contains($secondary->getMessage(), 'about 1 minute)'), 'Retry-After was not explained');
    check(update_http_error(403, ['x-ratelimit-remaining' => '12'], 1000000) instanceof RuntimeException, 'Ordinary 403 was treated as a rate limit');
    check(update_http_error(401, []) instanceof DomainException, 'Rejected token was not explained');
    check(update_http_error(500, []) instanceof RuntimeException, 'Server error was not a runtime failure');
    check(!preg_grep('/^Authorization/', update_request_headers('api.github.com')), 'Token header sent without a configured token');
    check(update_github_token_status() === 'missing', 'Missing token was not reported');
    check(in_array('Authorization: Bearer github_pat_' . str_repeat('a', 30), update_request_headers('api.github.com', 'github_pat_' . str_repeat('a', 30)), true), 'Token being checked was not sent to GitHub');
    check(!preg_grep('/^Authorization/', update_request_headers('github.com', 'github_pat_' . str_repeat('a', 30))), 'Token sent to a download host');
    update_token_rejected(true);
    check(!preg_grep('/^Authorization/', update_request_headers('api.github.com')), 'Rejected token was sent again');
    update_token_rejected(false);
    check(!update_token_valid('not a token!') && update_token_valid('github_pat_' . str_repeat('a', 30)), 'Token format check is wrong');
    check(str_contains($limited->getMessage(), 'add a GitHub token'), 'Rate limit did not point to the token instructions');
    echo "Update archive traversal, runtime-file and download-host checks passed.\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($root);
}
