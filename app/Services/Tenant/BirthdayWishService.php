<?php

declare(strict_types=1);

namespace App\Services\Tenant;

class BirthdayWishService
{
    public function __construct(private readonly BirthdayQuoteService $birthdayQuoteService)
    {
    }

    /**
     * @return list<string>
     */
    public function wishesFor(int $count): array
    {
        return array_map(
            static function (array $quote): string {
                return $quote['quote'].($quote['author'] ? ' - '.$quote['author'] : '');
            },
            $this->birthdayQuoteService->quotesFor($count),
        );
    }
}