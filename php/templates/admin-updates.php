<?php $update = update_state();
$candidate = $update['candidate'] ?? null;
$installed = $update['installed'] ?? null;
$tokenStatus = update_github_token_status(); ?>
<section class="prototype-panel"><h2>Gallery updates</h2>
<p>Install published ManaGallery releases from GitHub. Your database, artwork and settings stay in place. The current code is saved before replacement, and a failed code switch rolls back automatically.</p>
<?php if ($tokenStatus !== 'configured'): ?>
<div class="update-warning" role="note"><h3><?= $tokenStatus === 'invalid' ? 'The saved GitHub token is not valid' : 'Add a GitHub token so update checks keep working' ?></h3>
<p><?= $tokenStatus === 'invalid' ? 'The saved token is not a GitHub token, so update checks are sent without one.' : 'Without a token, GitHub allows 60 requests an hour per server address. On shared hosting every other site on the same server uses that allowance too, so Check for updates can fail with “request limit reached” even when you rarely use it.' ?> A token gives this gallery its own limit of 5,000 an hour.</p>
<ol><li>On GitHub, open <a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener noreferrer">Settings › Developer settings › Fine-grained tokens ↗</a> and generate a new token.</li>
<li>Under <strong>Repository access</strong>, choose <strong>Public repositories (read-only)</strong>. No other permissions are needed, so the token cannot change anything.</li>
<li>Paste it in the GitHub token box below and select Save token.</li></ol>
<p class="help">The token is only sent to api.github.com. It is kept in the gallery's private update folder, not in the database or backups. This notice disappears once a valid token is saved.</p></div>
<?php endif; ?>
<form class="prototype-form" method="post" action="/admin/updates/token" autocomplete="off"><?= csrf_field() ?>
<label>GitHub token<input type="password" name="token" required maxlength="255" placeholder="<?= $tokenStatus === 'configured' ? 'A token is saved. Paste a new one to replace it' : 'github_pat_...' ?>" spellcheck="false"></label>
<p class="help">GitHub checks the token before it is saved.</p><button>Save token</button></form>
<?php if ($tokenStatus !== 'missing'): ?><form method="post" action="/admin/updates/token"><?= csrf_field() ?><input type="hidden" name="remove" value="1"><button>Remove saved token</button></form><?php endif; ?>
<p>Installed release: <strong><?= e($installed['tag'] ?? 'Not recorded yet') ?></strong></p>
<form method="post" action="/admin/updates/check"><?= csrf_field() ?><button>Check for updates</button></form>
<?php if ($candidate): ?>
<h3><?= e($candidate['tag']) ?></h3><p>Checked <?php render_time($candidate['checked']); ?> · <?= number_format($candidate['size'] / 1048576, 1) ?> MiB</p>
<p><a href="https://github.com/ManaMarkTea/ManaGallery/releases" target="_blank" rel="noopener noreferrer">Read release notes ↗</a></p>
<?php if (($installed['digest'] ?? '') === $candidate['digest']): ?><p>This release is installed.</p>
<?php else: ?><form class="prototype-form" method="post" action="/admin/updates/install"><?= csrf_field() ?><input type="hidden" name="digest" value="<?= e($candidate['digest']) ?>"><label>Confirm your current password<input type="password" name="password" autocomplete="current-password" required maxlength="1024"></label><p class="help">The gallery may pause briefly while files are replaced. Keep this page open until the update completes.</p><button>Deploy <?= e($candidate['tag']) ?></button></form><?php endif; ?>
<?php endif; ?>
</section>
