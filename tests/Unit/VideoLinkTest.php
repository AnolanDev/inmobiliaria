<?php

use App\Support\VideoLink;

it('recognizes YouTube and Vimeo video links', function (string $url, string $provider, string $id) {
    $link = VideoLink::parse($url);

    expect($link?->provider)->toBe($provider)
        ->and($link?->id)->toBe($id);
})->with([
    'watch' => ['https://www.youtube.com/watch?v=AbCdEfGhIj0', 'youtube', 'AbCdEfGhIj0'],
    'watch with more parameters' => ['https://youtube.com/watch?feature=share&v=AbCdEfGhIj0&t=42', 'youtube', 'AbCdEfGhIj0'],
    'mobile' => ['https://m.youtube.com/watch?v=AbCdEfGhIj0', 'youtube', 'AbCdEfGhIj0'],
    'short link' => ['https://youtu.be/AbCdEfGhIj0?si=xyz', 'youtube', 'AbCdEfGhIj0'],
    'shorts' => ['https://www.youtube.com/shorts/AbCdEfGhIj0', 'youtube', 'AbCdEfGhIj0'],
    'embed' => ['https://www.youtube-nocookie.com/embed/AbCdEfGhIj0', 'youtube', 'AbCdEfGhIj0'],
    'live' => ['https://www.youtube.com/live/AbCdEfGhIj0', 'youtube', 'AbCdEfGhIj0'],
    'http and spaces' => ['  http://www.youtube.com/watch?v=AbCdEfGhIj0  ', 'youtube', 'AbCdEfGhIj0'],
    'vimeo' => ['https://vimeo.com/123456789', 'vimeo', '123456789'],
    'vimeo unlisted' => ['https://vimeo.com/123456789/abcdef1234', 'vimeo', '123456789/abcdef1234'],
    'vimeo player' => ['https://player.vimeo.com/video/123456789', 'vimeo', '123456789'],
]);

it('rejects anything else', function (string $url) {
    expect(VideoLink::parse($url))->toBeNull();
})->with([
    'other site' => 'https://videos.example.com/watch?v=AbCdEfGhIj0',
    'look-alike domain' => 'https://youtube.com.example.com/watch?v=AbCdEfGhIj0',
    'look-alike subdomain' => 'https://www.youtube.com.example.com/watch?v=AbCdEfGhIj0',
    'credentials before an other host' => 'https://www.youtube.com@example.com/watch?v=AbCdEfGhIj0',
    'javascript' => 'javascript:alert(1)//https://youtu.be/AbCdEfGhIj0',
    'data' => 'data:text/html,https://youtu.be/AbCdEfGhIj0',
    'channel page' => 'https://www.youtube.com/@canal-inventado',
    'id too short' => 'https://youtu.be/AbCdEf',
    'id with invalid characters' => 'https://www.youtube.com/watch?v=AbCdEf"><x>',
    'vimeo channel' => 'https://vimeo.com/channels/inventado',
    'not a link' => 'recorrido del proyecto',
]);

it('builds privacy-friendly player links and the public page link', function () {
    $youtube = new VideoLink(VideoLink::YOUTUBE, 'AbCdEfGhIj0');
    $vimeo = new VideoLink(VideoLink::VIMEO, '123456789/abcdef1234');

    expect($youtube->embedUrl())->toBe('https://www.youtube-nocookie.com/embed/AbCdEfGhIj0?autoplay=1&rel=0')
        ->and($youtube->watchUrl())->toBe('https://www.youtube.com/watch?v=AbCdEfGhIj0')
        ->and($vimeo->embedUrl())->toBe('https://player.vimeo.com/video/123456789?autoplay=1&dnt=1&h=abcdef1234')
        ->and($vimeo->watchUrl())->toBe('https://vimeo.com/123456789/abcdef1234');
});
