<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\RoleCount;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class RoleCounts
{
    public function __construct(private Connection $db, private CharacterSources $sources, private FolgerPlay $plays) {}

    #[AsCommand('bard:counts', 'Rebuild persisted counts from Folger speeches and line identifiers')]
    public function rebuild(SymfonyStyle $io): int
    {
        $roles = [];
        $works = array_flip($this->db->fetchFirstColumn('SELECT id FROM bard_work'));
        foreach ($this->sources->all() as $id => $source) {
            foreach ($source['works'] as $work) {
                if (isset($works[$work])) {
                    $roles[$work][$id] = new RoleCount($work, $id);
                }
            }
        }
        if (!$roles || !$this->db->fetchOne("SELECT COUNT(*) FROM bard_work WHERE source='Folger / ShakeDraCor'")) {
            throw new \RuntimeException('Load the Folger corpus first.');
        }
        foreach (array_keys($roles) as $work) {
            foreach ($this->plays->read($work)['counts'] as $id => $counts) {
                if (!isset($roles[$work][$id])) {
                    throw new \RuntimeException("Refresh the character index for $work / $id.");
                }
                $roles[$work][$id] = new RoleCount($work, $id, ...$counts);
            }
        }
        $this->db->transactional(function (Connection $db) use ($roles): void {
            $db->executeStatement('DELETE FROM bard_role_count');
            $insert = 'INSERT INTO bard_role_count (work_id, character_id, words, lines, speeches) VALUES (?,?,?,?,?)';
            foreach ($roles as $cast) {
                foreach ($cast as $role) {
                    $db->executeStatement($insert, [$role->workId, $role->characterId, $role->words, $role->lines, $role->speeches]);
                }
            }
            $db->executeStatement('UPDATE bard_character SET speech_count = COALESCE((SELECT SUM(speeches) FROM bard_role_count WHERE character_id = bard_character.id), 0)');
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
                'lines' => (int) $row['lines'], 'speeches' => (int) $row['speeches'], 'qid' => $sources[$id]['qid'] ?? null, 'image' => $sources[$id]['image'] ?? null];
        }
        return $casts;
    }
}
