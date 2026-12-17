<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\RoleCount;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class RoleCounts
{
    public function __construct(private Connection $db, private CharacterSources $sources) {}

    #[AsCommand('bard:counts', 'Rebuild persisted role counts from imported paragraphs and OSS cast lists')]
    public function rebuild(SymfonyStyle $io): int
    {
        $roles = [];
        $works = array_flip($this->db->fetchFirstColumn('SELECT id FROM bard_work'));
        foreach ($this->sources->all() as $id => $source) {
            foreach ($source['works'] as $work) {
                if (isset($works[$work])) {
                    $roles[$work][$id] = new RoleCount($work, (string) $id);
                }
            }
        }
        $rows = $this->db->iterateAssociative("SELECT work_id, character_id, text, word_count FROM bard_paragraph
            WHERE character_id IS NOT NULL AND lower(character_id) <> 'xxx'");
        foreach ($rows as $row) {
            $work = $row['work_id'];
            $id = $row['character_id'];
            $roles[$work][$id] ??= new RoleCount($work, $id);
            $roles[$work][$id]->addSpeech($row['text'], (int) $row['word_count']);
        }
        if (!$roles || !$works) {
            throw new \RuntimeException('Load the OSS corpus first.');
        }
        $this->db->transactional(function (Connection $db) use ($roles): void {
            $db->executeStatement('DELETE FROM bard_role_count');
            $insert = 'INSERT INTO bard_role_count (work_id, character_id, words, lines, speeches) VALUES (?,?,?,?,?)';
            foreach ($roles as $cast) {
                foreach ($cast as $role) {
                    $db->executeStatement($insert, [$role->workId, $role->characterId, $role->words, $role->lines, $role->speeches]);
                }
            }
        });
        $io->success(sprintf('Stored counts for %d roles.', array_sum(array_map('count', $roles))));
        return 0;
    }

    public function ranked(string $sort = 'words', ?string $workId = null): array
    {
        if (!in_array($sort, ['words', 'lines', 'speeches'], true)) {
            throw new \InvalidArgumentException('Sort by words, lines or speeches.');
        }
        $sql = 'SELECT r.*, c.name FROM bard_role_count r JOIN bard_character c ON c.id=r.character_id';
        if (null !== $workId) {
            $sql .= ' WHERE r.work_id = ?';
        }
        $sources = $this->sources->all();
        $casts = [];
        foreach ($this->db->iterateAssociative($sql." ORDER BY r.work_id, r.$sort DESC, r.character_id", null === $workId ? [] : [$workId]) as $row) {
            $id = $row['character_id'];
            $casts[$row['work_id']][] = ['id' => $id, 'name' => $row['name'], 'words' => (int) $row['words'],
                'lines' => (int) $row['lines'], 'speeches' => (int) $row['speeches'], 'image' => $sources[$id]['image'] ?? null];
        }
        return $casts;
    }
}
