<?php

namespace Tests\Unit;

use App\Services\Tenant\BirthdayQuoteService;
use App\Services\Tenant\BirthdayWishService;
use Tests\TestCase;

class BirthdayWishServiceTest extends TestCase
{
    public function test_it_adds_authors_to_api_wishes_and_preserves_quote_text(): void
    {
        $quoteService = $this->createMock(BirthdayQuoteService::class);
        $quoteService->expects($this->once())
            ->method('quotesFor')
            ->with(2)
            ->willReturn([
                [
                    'quote' => 'A joyful year is waiting for you.',
                    'author' => 'API Author One',
                    'source_url' => 'https://zenquotes.io/',
                ],
                [
                    'quote' => 'Wishing you a day full of smiles.',
                    'author' => null,
                    'source_url' => 'https://zenquotes.io/',
                ],
            ]);

        $wishes = (new BirthdayWishService($quoteService))->wishesFor(2);

        $this->assertSame([
            'A joyful year is waiting for you. - API Author One',
            'Wishing you a day full of smiles.',
        ], $wishes);
    }
}