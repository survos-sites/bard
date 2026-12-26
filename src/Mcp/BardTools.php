<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Repository\WorkRepository;
use App\Service\PlayEdition;
use Mcp\Server\Capability\Attribute\McpTool;

final readonly class BardTools
{
    public function __construct(private \App\Service\LanternService $lantern, private WorkRepository $works, private PlayEdition $edition,
        private \App\Service\CharacterDirectory $directory, private \App\Service\RoleCounts $counts) {}

    #[McpTool(name: 'get_staging', description: 'Folger cues in document order with TEI identifiers, Lantern shot IDs, targets and onStage after each direction. Optional scene is a Lantern scene id such as 01. Roles map Lantern cues to TEI IDs. Optional casting.roles gives editorial briefs by full TEI ID and playing ages from a named production.')]
    public function staging(string $workId, string $scene = ''): array
    {
        $data = $this->lantern->documents($workId)['staging'];
        if ('' !== $scene) {
            $data['events'] = array_values(array_filter($data['events'], static fn ($e) => $e['scene'] === $scene));
        }
        return $data;
    }

    #[McpTool(name: 'rank_cast', description: 'List the cast in a work by descending words, lines or speeches. Lines use Folger line identifiers. Includes silent roles.')]
    public function rankCast(string $workId, string $sort = 'words', int $limit = 100): array
    {
        $roles = $this->counts->ranked($sort, $workId)[$workId] ?? throw new \InvalidArgumentException('Unknown work.');
        return ['workId' => $workId, 'characterCount' => count($roles), 'sort' => $sort,
            'roles' => array_slice($roles, 0, max(1, min(100, $limit)))];
    }

    #[McpTool(name: 'search_characters', description: 'Search Folger names, Wikidata aliases and descriptions, optionally by workId. Returns all associated works, speech counts and selected sourced observations. Pages start at 1, 40 characters per page.')]
    public function characters(string $query = '', string $workId = '', int $page = 1): array
    {
        return $this->directory->search($query, $workId, $page);
    }

    #[McpTool(name: 'list_plays', description: 'List Shakespeare plays with work IDs, OSS dates and Wikidata links.')]
    public function plays(string $sort = 'words'): array
    {
        $plays = [];
        $casts = $this->counts->ranked($sort);
        foreach ($this->works->findForIndex() as $work) {
            if ($work->isPlay()) {
                $article = $this->edition->sources($work->id)['article'];
                $plays[] = ['workId' => $work->id, 'title' => $work->title, 'year' => $work->year,
                    'characterCount' => count($casts[$work->id]), 'leaders' => array_map(
                        static fn ($role) => array_diff_key($role, ['image' => true]), array_slice($casts[$work->id], 0, 3)),
                    'wikidata' => 'https://www.wikidata.org/wiki/'.$article['wikidata'], 'oss' => $work->getOssUrl()];
            }
        }
        return ['plays' => $plays];
    }

    #[McpTool(name: 'get_play', description: 'Get sources, introduction and relative Lantern script and cast URLs for a play. Resolve URLs against the Bardado server.')]
    public function play(string $workId): array
    {
        $sources = $this->edition->sources($workId) ?? throw new \InvalidArgumentException('Unknown play.');
        return ['workId' => $workId, 'script' => "/works/$workId.lantern.xml",
            'cast' => "/works/$workId.cast.lantern.xml", 'edition' => 'folger', 'stagingTool' => 'get_staging', 'sources' => $sources];
    }
}
