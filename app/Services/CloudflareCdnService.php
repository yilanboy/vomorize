<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

readonly class CloudflareCdnService
{
    public const string DEFAULT_ASSETS_URL = 'https://assets.vomorize.com';

    private const int MAX_PREFIXES_PER_REQUEST = 100;

    public static function assetsBaseUrl(): string
    {
        $configuredUrl = config('filesystems.disks.r2.url');
        $baseUrl = is_string($configuredUrl) && $configuredUrl !== ''
            ? $configuredUrl
            : self::DEFAULT_ASSETS_URL;

        return rtrim($baseUrl, '/');
    }

    /**
     * @return array{
     *     correct_audio_url: string,
     *     wrong_audio_url: string,
     * }
     */
    public static function quizAudioUrls(): array
    {
        $cdnUrl = self::assetsBaseUrl();

        return [
            'correct_audio_url' => "{$cdnUrl}/quiz/correct.mp3",
            'wrong_audio_url' => "{$cdnUrl}/quiz/wrong.mp3",
        ];
    }

    /**
     * Purge Cloudflare CDN cache by URL prefixes.
     * Cloudflare allows up to 100 prefixes per API request.
     *
     * @param  array<int, string>  $prefixes
     *
     * @throws RuntimeException
     */
    public function purge(array $prefixes): void
    {
        $uniquePrefixes = array_values(array_unique($prefixes));

        if ($uniquePrefixes === []) {
            return;
        }

        [$key, $zoneId] = $this->getCredentials();

        foreach (array_chunk($uniquePrefixes, self::MAX_PREFIXES_PER_REQUEST) as $chunk) {
            $response = Http::withToken($key)
                ->asJson()
                ->post("https://api.cloudflare.com/client/v4/zones/{$zoneId}/purge_cache", [
                    'prefixes' => $chunk,
                ]);

            if (! $response->successful() || ! ($response->json('success') ?? false)) {
                $this->handleFailure($response);
            }
        }
    }

    /**
     * Retrieve and validate Cloudflare credentials.
     *
     * @return array{0: string, 1: string}
     *
     * @throws RuntimeException
     */
    private function getCredentials(): array
    {
        $key = config('services.cloudflare.key');
        $zoneId = config('services.cloudflare.zone_id');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Cloudflare API key is not configured (CLOUDFLARE_KEY).');
        }

        if (! is_string($zoneId) || $zoneId === '') {
            throw new RuntimeException('Cloudflare Zone ID is not configured (CLOUDFLARE_ZONE_ID).');
        }

        return [$key, $zoneId];
    }

    /**
     * Extract error details and throw a RuntimeException.
     *
     * @throws RuntimeException
     */
    private function handleFailure(Response $response): never
    {
        $errors = $response->json('errors');
        /** @var array<int, string> $messages */
        $messages = collect(is_array($errors) ? $errors : [])
            ->pluck('message')
            ->filter(static fn (mixed $message): bool => is_string($message))
            ->values()
            ->all();

        $summary = $messages !== [] ? implode('; ', $messages) : $response->body();

        throw new RuntimeException("Cloudflare CDN purge failed (Status {$response->status()}): {$summary}");
    }
}
