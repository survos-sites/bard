<?php

declare(strict_types=1);

namespace App\Service;

use App\Search\CharacterSearch;
use Survos\SearchBundle\Search\Filter\TermFilter;
use Survos\SearchBundle\Search\Searcher;

final readonly class CharacterDirectory
{
    public function __construct(private CharacterSearch $search, private Searcher $searcher) {}

    public function search(string $query = '', string $workId = '', int $page = 1): array
    {
        $page = max(1, min(250, $page));
        $search = $this->search->create();
        $request = $search->createQuery()->setQueryString(trim($query))->setCurrentPage($page)->setActiveHitsPerPage(40);
        if ('' === trim($query)) {
            $request->setActiveSort('illustrated:desc');
        }
        if ('' !== $workId) {
            $request->addActiveFilter(new TermFilter('workIds', [$workId]));
        }
        $result = $this->searcher->search($request, $search);
        return ['characters' => array_map(static fn ($hit) => $hit->getData(), $result->getHits()),
            'total' => $result->getTotalResults(), 'page' => $page];
    }
}
