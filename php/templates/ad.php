<?php if ($ad): ?>
<aside class="ad-slot ad-slot-<?= e($ad['placement']) ?>" aria-label="Advertisement"><p class="ad-label">Advertisement</p><?php if ($ad['live']): ?><ins class="adsbygoogle" data-ad-client="<?= e($ad['client']) ?>" data-ad-slot="<?= e($ad['slot']) ?>" data-ad-format="horizontal" data-full-width-responsive="false"></ins><?php else: ?><div class="ad-preview">Ad space. Shown to signed-out visitors on the live site.</div><?php endif; ?></aside>
<?php endif; ?>
