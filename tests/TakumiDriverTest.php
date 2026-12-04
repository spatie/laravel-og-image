<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelScreenshot\Enums\ImageType;
use Spatie\LaravelScreenshot\ScreenshotOptions;
use Spatie\OgImage\Drivers\TakumiDriver;
use Spatie\OgImage\OgImageGenerator;
use Spatie\TemporaryDirectory\TemporaryDirectory;
use Symfony\Component\Process\Exception\ProcessFailedException;

it('renders HTML in each image format at the requested size and scale', function (ImageType $type) {
    $image = (new TakumiDriver)->generateScreenshot(
        '<style>body { margin: 0; background: #e53e3e; }</style><h1>Hello Takumi</h1>',
        true,
        new ScreenshotOptions(width: 157, height: 89, type: $type, quality: 80, deviceScaleFactor: 2),
    );

    $size = getimagesizefromstring($image);

    expect($size[0])->toBe(314)
        ->and($size[1])->toBe(178)
        ->and($size['mime'])->toBe($type->contentType());
})->with(ImageType::cases());

it('applies the configured JPEG quality', function () {
    $html = '<style>body { background: linear-gradient(37deg, #e53e3e, #123456); }</style><h1>Quality test</h1>';
    $driver = new TakumiDriver;

    $lowQuality = $driver->generateScreenshot($html, true, new ScreenshotOptions(type: ImageType::Jpeg, quality: 10));
    $highQuality = $driver->generateScreenshot($html, true, new ScreenshotOptions(type: ImageType::Jpeg, quality: 95));

    expect(strlen($lowQuality))->toBeLessThan(strlen($highQuality));
});

it('generates and stores an OG image from the preview URL', function () {
    Storage::fake('public');
    Http::preventStrayRequests();
    Http::fake([
        'https://example.com/post?ogimage' => Http::response('<h1>Preview content</h1>'),
    ]);

    (new OgImageGenerator)->useDriver(new TakumiDriver)->generate(
        'https://example.com/post?ogimage', 'og-images/takumi.webp', 230, 120,
    );

    $size = getimagesizefromstring(Storage::disk('public')->get('og-images/takumi.webp'));

    expect($size[0])->toBe(460)
        ->and($size[1])->toBe(240)
        ->and($size['mime'])->toBe('image/webp');
});

it('rejects failed previews and redirects', function (int $status) {
    Http::fake(['https://example.com/preview' => Http::response('', $status, ['Location' => 'https://other.example'])]);

    expect(fn () => (new TakumiDriver)->generateScreenshot(
        'https://example.com/preview', false, new ScreenshotOptions,
    ))->toThrow(RuntimeException::class, "HTTP {$status}");

    Http::assertSentCount(1);
})->with([302, 404, 500]);

it('does not fetch non HTTP preview URLs', function () {
    Http::preventStrayRequests();

    expect(fn () => (new TakumiDriver)->generateScreenshot(
        'file:///etc/passwd', false, new ScreenshotOptions,
    ))->toThrow(InvalidArgumentException::class, 'HTTP or HTTPS');

    Http::assertNothingSent();
});

it('loads stylesheets and images only from explicitly allowed directories', function () {
    $directory = (new TemporaryDirectory)->create();

    try {
        file_put_contents($directory->path('card.css'), 'body { margin: 0; background: #123456; }');
        file_put_contents($directory->path('pixel.png'), base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABAQMAAAAl21bKAAAAA1BMVEX/AAAZ4gk3AAAACklEQVQI12NgAAAAAgAB4iG8MwAAAABJRU5ErkJggg=='));
        $html = '<link rel="stylesheet" href="file://'.$directory->path('card.css').'">'
            .'<img src="file://'.$directory->path('pixel.png').'">';

        expect(fn () => (new TakumiDriver)->generateScreenshot($html, true, new ScreenshotOptions))
            ->toThrow(ProcessFailedException::class);

        $image = (new TakumiDriver(allowedDirectories: [$directory->path()]))
            ->generateScreenshot($html, true, new ScreenshotOptions(width: 77, height: 43));

        expect(getimagesizefromstring($image)[0])->toBe(77);
    } finally {
        $directory->delete();
    }
});

it('fails rather than silently omitting network resources', function (string $html) {
    expect(fn () => (new TakumiDriver)->generateScreenshot($html, true, new ScreenshotOptions))
        ->toThrow(ProcessFailedException::class, 'network');
})->with([
    '<link rel="stylesheet" href="https://example.com/style.css"><h1>Hello</h1>',
    '<img src="https://example.com/photo.png">',
    '<style>@font-face { font-family: Remote; src: url(https://example.com/font.woff2); } body { font-family: Remote; }</style>Hello',
]);

it('does not allow a symlink to escape an allowed directory', function () {
    $directory = (new TemporaryDirectory)->create();
    $outside = (new TemporaryDirectory)->create();

    try {
        file_put_contents($outside->path('secret.css'), 'body { background: red; }');
        symlink($outside->path('secret.css'), $directory->path('linked.css'));

        expect(fn () => (new TakumiDriver(allowedDirectories: [$directory->path()]))->generateScreenshot(
            '<link rel="stylesheet" href="file://'.$directory->path('linked.css').'">', true, new ScreenshotOptions,
        ))->toThrow(ProcessFailedException::class);
    } finally {
        $directory->delete();
        $outside->delete();
    }
});

it('rejects unsupported browser options', function () {
    expect(fn () => (new TakumiDriver)->generateScreenshot(
        '<h1>Hello</h1>', true, new ScreenshotOptions(waitForSelector: '#ready'),
    ))->toThrow(InvalidArgumentException::class, 'waitForSelector');
});
