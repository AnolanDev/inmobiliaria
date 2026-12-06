<?php

use App\Enums\SocialNetwork;

it('accepts https links to a page of the network', function (SocialNetwork $network, string $url) {
    expect($network->accepts($url))->toBeTrue();
})->with([
    [SocialNetwork::Instagram, 'https://www.instagram.com/asesor.inventado/'],
    [SocialNetwork::Facebook, 'https://facebook.com/asesor.inventado'],
    [SocialNetwork::LinkedIn, 'https://co.linkedin.com/in/asesor-inventado'],
    [SocialNetwork::TikTok, 'https://www.tiktok.com/@asesor.inventado'],
    [SocialNetwork::X, 'https://x.com/asesor_inventado'],
]);

it('rejects links elsewhere, without https or to the home page', function (string $url) {
    expect(SocialNetwork::Instagram->accepts($url))->toBeFalse();
})->with([
    'other site' => 'https://example.com/asesor.inventado',
    'look-alike domain' => 'https://instagram.com.example.com/asesor.inventado',
    'credentials before another host' => 'https://instagram.com@example.com/asesor.inventado',
    'another network' => 'https://www.facebook.com/asesor.inventado',
    'http' => 'http://www.instagram.com/asesor.inventado',
    'javascript' => 'javascript:alert(1)//www.instagram.com/x',
    'home page' => 'https://www.instagram.com/',
]);
