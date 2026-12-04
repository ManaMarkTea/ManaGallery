<?php

declare(strict_types=1);

function valid_ad_slot(string $slot): bool
{
    return (bool)preg_match('/^[0-9]{6,20}$/D', $slot);
}

// One manual ad unit per page, only for signed-out visitors on the public
// gallery and artwork pages. Auto ads are never requested.
function ad_placement(array $settings, string $path, ?array $user, bool $notFound, bool $live): ?array
{
    if (!$settings['adsEnabled'] || $settings['adsensePublisherId'] === '' || $user || $notFound) {
        return null;
    }
    $placement = match (true) {
        $path === '/' && $settings['adsGallery'] => 'gallery',
        (bool)preg_match('~^/art/[1-9][0-9]*$~D', $path) && $settings['adsArtwork'] => 'artwork',
        default => null,
    };
    $slot = $placement ? $settings['ads' . ucfirst($placement) . 'Slot'] : '';
    if (!$placement || !valid_ad_slot($slot)) {
        return null;
    }

    return ['placement' => $placement, 'client' => 'ca-' . $settings['adsensePublisherId'], 'slot' => $slot, 'live' => $live];
}

// Google's recommended policy for AdSense: a per-response nonce with
// strict-dynamic, so only our own tagged scripts and the scripts they load run.
// Ad creatives come from many hosts, so images, frames and connections are
// opened to HTTPS on these pages only.
function ads_content_security_policy(string $nonce): string
{
    return "default-src 'self'; script-src 'nonce-" . $nonce . "' 'strict-dynamic' 'unsafe-eval' https: 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' blob: data: https:; font-src 'self' data: https:; connect-src 'self' blob: https:; frame-src https:; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'";
}

function script_nonce_attribute(): string
{
    $nonce = $GLOBALS['scriptNonce'] ?? '';

    return $nonce === '' ? '' : ' nonce="' . e($nonce) . '"';
}
