<?php

declare(strict_types=1);

namespace App\Search;

use App\Repository\WorkRepository;
use App\Service\RoleCounts;

final readonly class WorkDocuments
{
    public function __construct(private WorkRepository $works, private RoleCounts $counts) {}

    public function __invoke(): iterable
    {
        $casts = $this->counts->ranked();
        foreach ($this->works->findForIndex() as $work) {
            $cast = $casts[$work->id] ?? [];
            yield [
                'id' => $work->id, 'title' => $work->title, 'longTitle' => $work->longTitle,
                'year' => $work->year, 'genre' => $work->genre->label(), 'words' => $work->totalWords,
                'lines' => array_sum(array_column($cast, 'lines')), 'speeches' => array_sum(array_column($cast, 'speeches')),
                'characterCount' => count($cast), 'characters' => array_column($cast, 'id'),
                'names' => array_column($cast, 'name'), 'leaders' => array_slice($cast, 0, 3),
            ];
        }
    }
}
