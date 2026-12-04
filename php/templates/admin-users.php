<?php
$memberActive = fn (array $u): int => max((int)$u['last_seen'], (int)$u['last_login']);
$memberSignedIn = fn (array $u): bool => (int)$u['login_count'] > 0 || (int)$u['last_login'] > 0;
$memberFilters = [
    'role' => ['Filter role', ['' => 'All roles', 'admin' => 'Administrators', 'member' => 'Members']],
    'status' => ['Filter access', ['' => 'All access', 'active' => 'Active', 'disabled' => 'Disabled']],
    'signin' => ['Filter sign-ins', ['' => 'Any sign-in history', 'ever' => 'Signed in at least once', 'never' => 'Never signed in']],
    'seen' => ['Filter recent activity', ['' => 'Any last activity', '1' => 'Active in the last day', '7' => 'Active in the last 7 days', '30' => 'Active in the last 30 days', '90' => 'Active in the last 90 days', '365' => 'Active in the last year', 'stale' => 'Not active in over a year']],
    'source' => ['Filter account type', ['' => 'All account types', 'local' => 'New gallery accounts', 'migrated' => 'Migrated accounts', 'imported' => 'Imported, not signed in yet']],
    'content' => ['Filter artwork', ['' => 'Any artwork', 'uploads' => 'Has uploads', 'archive' => 'Has archived artwork', 'any' => 'Has any artwork', 'none' => 'No artwork']],
    'publishing' => ['Filter publishing', ['' => 'Any publishing', 'auto' => 'Auto upload on', 'review' => 'Uploads reviewed']],
    'review' => ['Filter name review', ['' => 'All names', 'flagged' => 'Names needing review']],
    'sort' => ['Sort members', ['' => 'Name A–Z', 'name-desc' => 'Name Z–A', 'active' => 'Most recently active', 'active-old' => 'Least recently active', 'login' => 'Most recent sign-in', 'created' => 'Newest accounts', 'created-old' => 'Oldest accounts', 'signins' => 'Most sign-ins', 'uploads' => 'Most uploads', 'archive' => 'Most archived artwork']],
];
$memberChoice = function (string $key) use ($memberFilters): string {
    $value = param($_GET, $key);

    return isset($memberFilters[$key][1][$value]) ? $value : '';
};
$seen = $memberChoice('seen');
$members = array_filter(managed_accounts(), function ($u) use ($memberChoice, $memberActive, $memberSignedIn, $seen) {
    $source = $u['id'] === null ? 'imported' : ($u['source'] === 'Migrated gallery account' ? 'migrated' : 'local');
    $artwork = $u['uploads'] + $u['archive'];
    $hasContent = match ($memberChoice('content')) {
        'uploads' => $u['uploads'] > 0,
        'archive' => $u['archive'] > 0,
        'any' => $artwork > 0,
        'none' => $artwork === 0,
        default => true,
    };

    return (!param($_GET, 'q') || mb_stripos($u['username'], param($_GET, 'q')) !== false)
      && ($memberChoice('review') !== 'flagged' || !preg_match('/[\p{L}\p{N}]/u', $u['username']) || str_contains($u['username'], '�'))
      && (!$memberChoice('role') || $u['role'] === $memberChoice('role'))
      && (!$memberChoice('status') || (bool)$u['disabled'] === ($memberChoice('status') === 'disabled'))
      && (!$memberChoice('signin') || $memberSignedIn($u) === ($memberChoice('signin') === 'ever'))
      && ($seen === '' || ($seen === 'stale' ? $memberActive($u) < time() - 365 * 86400 : $memberActive($u) >= time() - (int)$seen * 86400))
      && (!$memberChoice('source') || $source === $memberChoice('source'))
      && $hasContent
      && (!$memberChoice('publishing') || (bool)$u['auto_approve'] === ($memberChoice('publishing') === 'auto'));
});
$memberSort = [
    'name-desc' => fn ($a, $b) => strcasecmp($b['username'], $a['username']),
    'active' => fn ($a, $b) => $memberActive($b) <=> $memberActive($a),
    'active-old' => fn ($a, $b) => $memberActive($a) <=> $memberActive($b),
    'login' => fn ($a, $b) => (int)$b['last_login'] <=> (int)$a['last_login'],
    'created' => fn ($a, $b) => (int)$b['created'] <=> (int)$a['created'],
    'created-old' => fn ($a, $b) => (int)$a['created'] <=> (int)$b['created'],
    'signins' => fn ($a, $b) => (int)$b['login_count'] <=> (int)$a['login_count'],
    'uploads' => fn ($a, $b) => $b['uploads'] <=> $a['uploads'],
    'archive' => fn ($a, $b) => $b['archive'] <=> $a['archive'],
][$memberChoice('sort')] ?? fn () => 0;
usort($members, fn ($a, $b) => $memberSort($a, $b) ?: strcasecmp($a['username'], $b['username']));
[$members,$page,$pages,$total] = admin_page($members);
$filtered = array_filter(array_keys($memberFilters), fn ($key) => $key !== 'sort' && $memberChoice($key) !== '') || param($_GET, 'q') !== '';
?>
<form class="admin-filter-form" action="/admin/users"><input type="search" name="q" aria-label="Search members" value="<?= e(param($_GET, 'q')) ?>" placeholder="Search community members"><?php foreach ($memberFilters as $name => [$label, $options]): ?><select name="<?= $name ?>" aria-label="<?= e($label) ?>"><?php foreach ($options as $key => $text): ?><option value="<?= e((string)$key) ?>" <?= $memberChoice($name) === (string)$key ? 'selected' : '' ?>><?= e($text) ?></option><?php endforeach; ?></select><?php endforeach; ?><button>Search members</button><?php if ($filtered || $memberChoice('sort')): ?><a href="/admin/users">Clear filters</a><?php endif; ?></form><p class="help"><?= number_format($total) ?> <?= $total === 1 ? 'member' : 'members' ?>. Imported accounts can be managed before their first sign-in.</p>
<div class="table-scroll prototype-panel"><table class="member-table"><thead><tr><th>Member</th><th>Created / Last login</th><th>Activity</th><th>Publishing</th><th>Access / Role</th></tr></thead><tbody><?php foreach ($members as $m): ?><tr><td><strong><?= e($m['username']) ?></strong><br><span class="help"><?= e($m['source']) ?></span><?php if (!preg_match('/[\p{L}\p{N}]/u', $m['username']) || str_contains($m['username'], '�')): ?><p class="status-pill">Name needs review</p><?php endif; ?><p class="help"><?= (int)$m['archive'] ?> archived · <?= (int)$m['uploads'] ?> uploads</p></td><td><?php render_time((int)$m['created']); ?><br><?php render_time($m['last_login'] ? (int)$m['last_login'] : null); ?></td><td><?= (int)$m['login_count'] ?> sign-ins<br><?php render_time($m['last_seen'] ? (int)$m['last_seen'] : null); ?></td><td><form action="/admin/member" method="post"><?= csrf_field() ?><input type="hidden" name="account" value="<?= e($m['key']) ?>"><input type="hidden" name="action" value="trust"><button class="quiet-button" aria-pressed="<?= $m['auto_approve'] ? 'true' : 'false' ?>"><?= $m['auto_approve'] ? 'Auto upload: on' : 'Auto upload: off' ?></button></form></td><td><strong><?= e($m['role']) ?></strong> · <?= $m['disabled'] ? 'Disabled' : 'Active' ?><?php if ($m['id'] !== (int)$user['id']): ?><div class="member-actions"><?php foreach (['access' => $m['disabled'] ? 'Enable account' : 'Disable account', 'role' => $m['role'] === 'admin' ? 'Make member' : 'Make admin'] as $action => $label): ?><form action="/admin/member" method="post"><?= csrf_field() ?><input type="hidden" name="account" value="<?= e($m['key']) ?>"><input type="hidden" name="action" value="<?= $action ?>"><button class="quiet-button"><?= e($label) ?></button></form><?php endforeach; ?></div><?php else: ?><p class="help">Your administrator account</p><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php admin_pagination('/admin/users', $page, $pages); ?>
