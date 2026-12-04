<?php

declare(strict_types=1);
require dirname(__DIR__) . '/src/gallery.php';
require dirname(__DIR__) . '/src/ads.php';
function check_ads(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
$settings = ['adsEnabled' => true, 'adsensePublisherId' => 'pub-1234567890123456', 'adsGallery' => true, 'adsGallerySlot' => '1111111111', 'adsArtwork' => true, 'adsArtworkSlot' => '2222222222'];
$gallery = ad_placement($settings, '/', null, false, true);
check_ads($gallery === ['placement' => 'gallery', 'client' => 'ca-pub-1234567890123456', 'slot' => '1111111111', 'live' => true], 'Gallery placement for signed-out visitors');
check_ads(ad_placement($settings, '/art/12', null, false, false)['slot'] === '2222222222', 'Artwork placement');
check_ads(ad_placement($settings, '/', ['id' => 1, 'role' => 'member'], false, true) === null, 'Members never see ads');
check_ads(ad_placement($settings, '/art/12', null, true, true) === null, 'No ads on missing pages');
foreach (['/about', '/privacy', '/login', '/register', '/upload', '/account', '/admin', '/art/12/edit', '/art/0'] as $path) {
    check_ads(ad_placement($settings, $path, null, false, true) === null, 'No ads on ' . $path);
}
check_ads(ad_placement(['adsEnabled' => false] + $settings, '/', null, false, true) === null, 'Ads switch');
check_ads(ad_placement(['adsGallery' => false] + $settings, '/', null, false, true) === null, 'Gallery spot switch');
check_ads(ad_placement(['adsArtworkSlot' => ''] + $settings, '/art/12', null, false, true) === null, 'Spot needs an ad unit');
check_ads(ad_placement(['adsensePublisherId' => ''] + $settings, '/', null, false, true) === null, 'Ads need a publisher ID');
check_ads(valid_ad_slot('1234567890') && !valid_ad_slot('12ab') && !valid_ad_slot('1234567890\n'), 'Ad unit IDs are digits');
$policy = ads_content_security_policy('abc123');
check_ads(str_contains($policy, "script-src 'nonce-abc123' 'strict-dynamic'"), 'Ad pages only run nonce-tagged scripts and what they load');
foreach (["object-src 'none'", "base-uri 'none'", "frame-ancestors 'none'", "form-action 'self'"] as $directive) {
    check_ads(str_contains($policy, $directive), 'Ad policy keeps ' . $directive);
}
$GLOBALS['scriptNonce'] = 'a"b';
check_ads(script_nonce_attribute() === ' nonce="a&quot;b"', 'Nonce attribute is escaped');
$GLOBALS['scriptNonce'] = '';
check_ads(script_nonce_attribute() === '', 'No nonce attribute without ads');
echo "Passed advertising placement and policy checks.\n";
