<?php

namespace Tests\Unit;

use App\Services\Tenant\BirthdayQuoteService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class BirthdayQuoteServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::store('file')->forget(BirthdayQuoteService::CACHE_KEY.'.'.app()->environment());
    }

    public function test_it_caches_api_quotes_and_returns_the_requested_count(): void
    {
        Http::fake([
            'https://zenquotes.io/api/quotes' => Http::response([
                ['q' => 'A joyful year is waiting for you.', 'a' => 'API Author One'],
                ['q' => 'Celebrate every wonderful moment.', 'a' => 'API Author Two'],
                ['q' => 'May your day be full of smiles.', 'a' => 'API Author Three'],
            ]),
        ]);

        $service = new BirthdayQuoteService();
        $quotes = $service->quotesFor(2);
        $service->quotesFor(1);

        $this->assertCount(2, $quotes);
        $this->assertContains($quotes[0]['quote'], [
            'A joyful year is waiting for you.',
            'Celebrate every wonderful moment.',
            'May your day be full of smiles.',
        ]);
        $this->assertSame('https://zenquotes.io/', $quotes[0]['source_url']);
        Http::assertSentCount(1);
    }

    public function test_it_logs_api_errors_and_returns_local_fallback_quotes(): void
    {
        Http::fake([
            'https://zenquotes.io/api/quotes' => Http::response([], 503),
        ]);
        Log::shouldReceive('warning')->once();

        $quotes = (new BirthdayQuoteService())->quotesFor(1);

        $this->assertCount(1, $quotes);
        $this->assertContains($quotes[0]['quote'], [
            'Wishing you a day filled with laughter and a year filled with happiness.',
            'May this new year of your life bring fresh adventures and bright memories.',
            'Hope your birthday brings you all the little things that make you smile.',
            'Wishing you friendship, fun, and many wonderful moments today.',
            'May the year ahead be full of exciting opportunities and happy surprises.',
            'Celebrate today and look forward to all the good things still to come.',
            'Sending warm wishes for a joyful birthday and a fantastic year ahead.',
            'May your special day be as kind and wonderful as you are.',
        ]);
        $this->assertNull($quotes[0]['source_url']);
    }
}
