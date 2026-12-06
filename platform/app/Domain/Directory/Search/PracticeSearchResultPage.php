<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

final readonly class PracticeSearchResultPage
{
    /**
     * @param  list<PracticeSearchResult>  $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}
}
