<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BirthdayQuoteService
{
    public const CACHE_KEY = 'dashboard.birthday-quotes.zenquotes.v2';

    private const API_URL = 'https://zenquotes.io/api/quotes';

    private const CACHE_TTL_SECONDS = 7200;

    private const FAILURE_CACHE_TTL_SECONDS = 60;

    /**
     * @return array<int, array{quote: string, author: ?string, source_url: ?string}>
     */
    public function quotesFor(int $count): array
    {
        if ($count < 1) {
            return [];
        }

        $cache = Cache::store('file');
        $cacheKey = self::CACHE_KEY.'.'.app()->environment();
        $quoteBatch = $cache->get($cacheKey);
        if (!is_array($quoteBatch) || !isset($quoteBatch['quotes'], $quoteBatch['source_url'])) {
            $quoteBatch = $this->fetchQuoteBatch();
            $cache->put(
                $cacheKey,
                $quoteBatch,
                now()->addSeconds($quoteBatch['source_url'] === null
                    ? self::FAILURE_CACHE_TTL_SECONDS
                    : self::CACHE_TTL_SECONDS),
            );
        }

        $quotes = $quoteBatch['quotes'];
        if (!is_array($quotes) || $quotes === []) {
            Log::warning('Birthday quote cache contained no usable quotes.');
            $quoteBatch = $this->fallbackQuoteBatch();
            $quotes = $quoteBatch['quotes'];
        }

        $quotes = array_values($quotes);
        shuffle($quotes);

        $selectedQuotes = [];
        for ($index = 0; $index < $count; $index++) {
            $quote = $quotes[$index % count($quotes)];
            $selectedQuotes[] = [
                'quote' => $quote['quote'],
                'author' => $quote['author'],
                'source_url' => $quoteBatch['source_url'],
            ];
        }

        return $selectedQuotes;
    }

    /**
     * @return array{quotes: array<int, array{quote: string, author: ?string}>, source_url: ?string}
     */
    private function fetchQuoteBatch(): array
    {
        try {
            $response = Http::acceptJson()
                ->withOptions(['verify' => $this->caBundlePath() ?? true])
                ->connectTimeout(3)
                ->timeout(5)
                ->get(self::API_URL);
        } catch (ConnectionException $exception) {
            Log::warning('Unable to connect to the ZenQuotes API for birthday quotes.', [
                'exception' => $exception->getMessage(),
            ]);

            return $this->fallbackQuoteBatch();
        }

        if (!$response->successful()) {
            Log::warning('ZenQuotes API returned an unsuccessful response for birthday quotes.', [
                'status' => $response->status(),
            ]);

            return $this->fallbackQuoteBatch();
        }

        $payload = $response->json();
        if (!is_array($payload)) {
            Log::warning('ZenQuotes API returned an invalid birthday quote response.');

            return $this->fallbackQuoteBatch();
        }

        $quotes = [];
        foreach ($payload as $item) {
            if (!is_array($item) || !is_string($item['q'] ?? null)) {
                continue;
            }

            $quote = trim($item['q']);
            if ($quote === '' || strlen($quote) > 400) {
                continue;
            }

            $author = is_string($item['a'] ?? null) ? trim($item['a']) : '';
            $quotes[] = [
                'quote' => $quote,
                'author' => $author !== '' ? $author : null,
            ];
        }

        if ($quotes === []) {
            Log::warning('ZenQuotes API response did not contain usable birthday quotes.');

            return $this->fallbackQuoteBatch();
        }

        return [
            'quotes' => $quotes,
            'source_url' => 'https://zenquotes.io/',
        ];
    }

    /**
     * @return array{quotes: array<int, array{quote: string, author: ?string}>, source_url: null}
     */
    private function fallbackQuoteBatch(): array
    {
        return [
            'quotes' => [
                [
                    'quote' => 'Wishing you a day filled with laughter and a year filled with happiness.',
                    'author' => null,
                ],
                [
                    'quote' => 'May this new year of your life bring fresh adventures and bright memories.',
                    'author' => null,
                ],
                [
                    'quote' => 'Hope your birthday brings you all the little things that make you smile.',
                    'author' => null,
                ],
                [
                    'quote' => 'Wishing you friendship, fun, and many wonderful moments today.',
                    'author' => null,
                ],
                [
                    'quote' => 'May the year ahead be full of exciting opportunities and happy surprises.',
                    'author' => null,
                ],
                [
                    'quote' => 'Celebrate today and look forward to all the good things still to come.',
                    'author' => null,
                ],
                [
                    'quote' => 'Sending warm wishes for a joyful birthday and a fantastic year ahead.',
                    'author' => null,
                ],
                [
                    'quote' => 'May your special day be as kind and wonderful as you are.',
                    'author' => null,
                ],
            ],
            'source_url' => null,
        ];
    }

    private function caBundlePath(): ?string
    {
        $configuredPath = config('services.birthday_quotes.ca_bundle');
        if (is_string($configuredPath) && $configuredPath !== '') {
            if (is_file($configuredPath) && is_readable($configuredPath)) {
                return $configuredPath;
            }

            Log::warning('The configured birthday quote CA bundle is not readable.', [
                'path' => $configuredPath,
            ]);
        }

        foreach ([ini_get('curl.cainfo'), ini_get('openssl.cafile')] as $path) {
            if (is_string($path) && $path !== '' && is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        $candidates = PHP_OS_FAMILY === 'Windows'
            ? [
                rtrim((string) getenv('ProgramFiles'), '\\/')
                    .DIRECTORY_SEPARATOR.'Git'
                    .DIRECTORY_SEPARATOR.'usr'
                    .DIRECTORY_SEPARATOR.'ssl'
                    .DIRECTORY_SEPARATOR.'cert.pem',
            ]
            : [
                '/etc/ssl/certs/ca-certificates.crt',
                '/etc/pki/tls/certs/ca-bundle.crt',
                '/etc/ssl/cert.pem',
            ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }
}
