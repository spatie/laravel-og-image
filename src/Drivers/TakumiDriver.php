<?php

namespace Spatie\OgImage\Drivers;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Spatie\LaravelScreenshot\Drivers\ScreenshotDriver;
use Spatie\LaravelScreenshot\ScreenshotOptions;
use Symfony\Component\Process\Process;

class TakumiDriver implements ScreenshotDriver
{
    /** @param array<int, string> $allowedDirectories */
    public function __construct(
        protected string $binaryPath = 'takumi',
        protected array $allowedDirectories = [],
        protected int $timeout = 60,
    ) {}

    public function generateScreenshot(string $input, bool $isHtml, ScreenshotOptions $options): string
    {
        foreach (['fullPage', 'selector', 'clip', 'omitBackground', 'waitForTimeout', 'waitForSelector'] as $option) {
            if ($options->{$option}) {
                throw new InvalidArgumentException("The Takumi driver does not support the {$option} option.");
            }
        }

        if (! $isHtml) {
            if (! in_array(parse_url($input, PHP_URL_SCHEME), ['http', 'https'], true)) {
                throw new InvalidArgumentException('The Takumi preview URL must use HTTP or HTTPS.');
            }

            $response = Http::timeout($this->timeout)->withoutRedirecting()->get($input);

            if (! $response->successful()) {
                throw new RuntimeException("Could not fetch the Takumi preview: HTTP {$response->status()}.");
            }

            $input = $response->body();
        }

        $command = [
            $this->binaryPath, 'image', '-', '-o', '-',
            '--format', $options->type->value ?? 'png',
            '--width', (string) ($options->width ?? 1200),
            '--height', (string) ($options->height ?? 630),
            '--dpr', (string) ($options->deviceScaleFactor ?? 1),
            '--deny-warnings',
        ];

        if ($options->quality !== null) {
            array_push($command, '--quality', (string) $options->quality);
        }

        foreach ($this->allowedDirectories as $directory) {
            array_push($command, '--allow-read', $directory);
        }

        $process = new Process($command, input: $input, timeout: $this->timeout);
        $process->mustRun();

        return $process->getOutput();
    }

    public function saveScreenshot(string $input, bool $isHtml, ScreenshotOptions $options, string $path): void
    {
        file_put_contents($path, $this->generateScreenshot($input, $isHtml, $options));
    }
}
