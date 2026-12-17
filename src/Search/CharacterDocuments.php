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
        foreach ($this->db->fetchAllAssociative('SELECT p.id, p.work_id, c.section, c.scene, s.name AS speaker
            FROM bard_paragraph p JOIN bard_chapter c ON c.id=p.chapter_id JOIN bard_character s ON s.id=p.character_id
            WHERE p.id IN (658908,653214,658816,652648)') as $row) {
            [$id, $trait, $note] = match ((int) $row['id']) {
                658908 => ['juliet', 'Age', 'Turns fourteen on Lammas Eve.'],
                653214 => ['Hermia', 'Appearance and temperament', 'Helena describes Hermia as little and fierce.'],
                658816 => ['tybalt', 'Temperament', 'Benvolio calls Tybalt fiery.'],
                652648 => ['falstaff', 'Appearance', 'Mistress Page calls Falstaff a fat knight.'],
            };
            $notes[$id][] = $row + ['paragraph_id' => $row['id'], 'trait' => $trait, 'note' => $note];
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
            if ('juliet' === $id) {
                $age = 'Under 14';
            } elseif (preg_match('/^(?:an? |the )?(young|old|elderly)\b/i', $row['description'] ?? '', $m)) {
                $age = 'young' === strtolower($m[1]) ? 'Young' : 'Older';
            }
            yield $row + ['workIds' => array_keys($roles), 'titles' => array_values($roles), 'works' => $appearances,
                'gender' => $source['gender'] ?? 'Unspecified', 'age' => $age,
                'temperament' => ['Hermia' => 'Fierce', 'tybalt' => 'Fiery'][$id] ?? 'Unspecified',
                'appearance' => ['Hermia' => 'Little', 'falstaff' => 'Heavyset'][$id] ?? 'Unspecified',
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
