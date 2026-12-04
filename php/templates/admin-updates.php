<?php $update = update_state();
$candidate = $update['candidate'] ?? null;
$installed = $update['installed'] ?? null;
$tokenStatus = update_github_token_status(); ?>
<section class="prototype-panel"><h2>Gallery updates</h2>
<p>Install published ManaGallery releases from GitHub. Your database, artwork and settings stay in place. The current code is saved before replacement, and a failed code switch rolls back automatically.</p>
<?php if ($tokenStatus !== 'configured'): ?>
<div class="update-warning" role="note"><h3><?= $tokenStatus === 'invalid' ? 'The GitHub token in config.local.php is not valid' : 'Add a GitHub token so update checks keep working' ?></h3>
<p><?= $tokenStatus === 'invalid' ? 'The update_github_token value is not a GitHub token, so update checks are sent without one.' : 'Without a token, GitHub allows 60 requests an hour per server address. On shared hosting every other site on the same server uses that allowance too, so Check for updates can fail with “request limit reached” even when you rarely use it.' ?> A token gives this gallery its own limit of 5,000 an hour.</p>
<ol><li>On GitHub, open <a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener noreferrer">Settings › Developer settings › Fine-grained tokens ↗</a> and generate a new token.</li>
<li>Under <strong>Repository access</strong>, choose <strong>Public repositories (read-only)</strong>. No other permissions are needed, so the token cannot change anything.</li>
<li>Add this line to <code>config.local.php</code> in the gallery's app folder, alongside the other settings:<br><code>'update_github_token' =&gt; 'github_pat_...',</code></li></ol>
<p class="help">The token is only sent to api.github.com. It stays in the private config file, not in the database or backups. This notice disappears once a valid token is set.</p></div>
<?php endif; ?>
<p>Installed release: <strong><?= e($installed['tag'] ?? 'Not recorded yet') ?></strong></p>
<form method="post" action="/admin/updates/check"><?= csrf_field() ?><button>Check for updates</button></form>
<?php if ($candidate): ?>
<h3><?= e($candidate['tag']) ?></h3><p>Checked <?php render_time($candidate['checked']); ?> · <?= number_format($candidate['size'] / 1048576, 1) ?> MiB</p>
<p><a href="https://github.com/ManaMarkTea/ManaGallery/releases" target="_blank" rel="noopener noreferrer">Read release notes ↗</a></p>
<?php if (($installed['digest'] ?? '') === $candidate['digest']): ?><p>This release is installed.</p>
<?php else: ?><form class="prototype-form" method="post" action="/admin/updates/install"><?= csrf_field() ?><input type="hidden" name="digest" value="<?= e($candidate['digest']) ?>"><label>Confirm your current password<input type="password" name="password" autocomplete="current-password" required maxlength="1024"></label><p class="help">The gallery may pause briefly while files are replaced. Keep this page open until the update completes.</p><button>Deploy <?= e($candidate['tag']) ?></button></form><?php endif; ?>
<?php endif; ?>
</section>
