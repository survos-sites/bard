<?php

declare(strict_types=1);

namespace App\Search;

use App\Service\CharacterSources;
use Doctrine\DBAL\Connection;

final readonly class CharacterDocuments
{
    public function __construct(private Connection $db, private CharacterSources $sources) {}

    public function __invoke(): iterable
    {
        $works = $this->db->fetchAllKeyValue('SELECT id, title FROM bard_work ORDER BY year, title');
        $counts = [];
        foreach ($this->db->iterateAssociative('SELECT * FROM bard_role_count') as $row) {
            $counts[$row['character_id']][$row['work_id']] = ['words' => (int) $row['words'],
                'lines' => (int) $row['lines'], 'speeches' => (int) $row['speeches']];
        }
        $notes = [];
        foreach ([
            ['Juliet_Rom','romeojuliet','sp-0387','Nurse','1.3','Age','Turns fourteen on Lammas Eve.'],
            ['Hermia_MND','midsummer','sp-1351','Helena','3.2','Appearance and temperament','Helena describes Hermia as little and fierce.'],
            ['Tybalt_Rom','romeojuliet','sp-0122','Benvolio','1.1','Temperament','Benvolio calls Tybalt fiery.'],
            ['Falstaff_1H4','merrywives','sp-2084','Mistress Page','4.2','Appearance','Mistress Page calls Falstaff a fat knight.'],
        ] as [$id, $work_id, $paragraph_id, $speaker, $location, $trait, $note]) {
            $notes[$id][] = compact('work_id', 'paragraph_id', 'speaker', 'location', 'trait', 'note');
        }
        $sources = $this->sources->all();
        foreach ($this->db->iterateAssociative("SELECT id,name,description FROM bard_character WHERE lower(id) <> 'xxx'") as $row) {
            $id = $row['id'];
            $source = $sources[$id];
            $roles = array_intersect_key($works, $counts[$id] ?? []);
            $appearances = [];
            foreach ($roles as $work => $title) {
                $appearances[] = ['id' => $work, 'title' => $title] + $counts[$id][$work];
            }
            $age = 'Unspecified';
            if ('Juliet_Rom' === $id) {
                $age = 'Under 14';
            } elseif (preg_match('/^(?:an? |the )?(young|old|elderly)\b/i', $row['description'] ?? '', $m)) {
                $age = 'young' === strtolower($m[1]) ? 'Young' : 'Older';
            }
            $aliases = array_unique([...array_values($source['names'] ?? []), ...($source['wikidata']['aliases'] ?? [])]);
            yield $row + ['aliases' => array_values($aliases), 'wikidata' => $source['wikidata'] ?? null, 'workIds' => array_keys($roles), 'titles' => array_values($roles), 'works' => $appearances,
                'gender' => $source['gender'] ?? 'Unspecified', 'age' => $age,
                'temperament' => ['Hermia_MND' => 'Fierce', 'Tybalt_Rom' => 'Fiery'][$id] ?? 'Unspecified',
                'appearance' => ['Hermia_MND' => 'Little', 'Falstaff_1H4' => 'Heavyset'][$id] ?? 'Unspecified',
                'picture' => isset($source['image']) ? 'Illustrated' : 'No image',
                'coverage' => count($roles) > 1 ? 'Multiple works' : 'One work',
                'voice' => array_sum(array_column($appearances, 'speeches')) ? 'With speeches' : 'No speeches',
                'words' => array_sum(array_column($appearances, 'words')),
                'lines' => array_sum(array_column($appearances, 'lines')),
                'speeches' => array_sum(array_column($appearances, 'speeches')),
                'wikipedia' => $source['wikipedia'] ?? null,
                'identity' => isset($source['qid']) ? 'Linked' : 'Unlinked',
                'profile' => $row['description'] ? 'With description' : 'No description',
                'observations' => $notes[$id] ?? [], 'image' => $source['image'] ?? null, 'qid' => $source['qid'] ?? null,
                'illustrated' => isset($source['image']) ? 1 : 0];
        }
    }
}
