<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

// DIRECTORY-GEO.md "Pretraga": "Sortiranje: relevantnost (default), distanca, ocjena."
enum PracticeSearchSort: string
{
    case Relevance = 'relevance';
    case Distance = 'distance';
    case Rating = 'rating';
}
