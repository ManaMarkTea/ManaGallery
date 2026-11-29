<?php
// Copy to config.local.php; all paths are private and outside public/.
return [
    // Optional static copies of published thumbnails; originals remain private.
    'public_preview_directory' => '',
    'public_preview_url' => '/previews',
    // Canonical HTTPS address for passkeys; use the same hostname permanently.
    // Local development on http://localhost works without this setting.
    'passkey_origin' => '',
    // Use WAL only when the database is on local storage, never NFS.
    'sqlite_journal_mode' => 'DELETE',
    // Enable only on the production installation after mail transport is configured.
    'notification_mail_enabled' => false,
    'notification_origin' => 'https://gallery.example.com',
    'notification_from' => 'notifications@gallery.example.com',
    // 'discord_webhook' belongs only in config.local.php, never in Git.
    // Optional starting value; editable in Admin > Settings.
    'discord_invite' => '',
    // Native backup folder for Admin > Health cleanup. Empty uses a
    // native-backups folder beside the app directory when one exists.
    'backup_directory' => '',
    // For split shared-host layouts, set these in config.local.php.
    'update_public_root' => __DIR__ . '/public',
    'update_backup_tools' => null,
    // Optional fine-grained GitHub token (public repositories, read-only) so
    // update checks do not share the 60-an-hour limit with other sites.
    'update_github_token' => null,
    // Optional absolute account home to include other sites in storage scans.
    'storage_account_root' => null,
    'catalogue' => __DIR__ . '/storage/gallery.json',
    'media_root' => __DIR__ . '/storage/archive',
];
