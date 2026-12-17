<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\{Chapter, Character, Paragraph, Work};
use App\Enum\Genre;
use Survos\Tei\Stage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\{AsCommand, Option};
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class AppService
{
    public function __construct(
        private EntityManagerInterface $em,
        private FolgerPlay $plays,
        private PlayEdition $edition,
        private TokenCounter $tokens,
        private CharacterSources $sources,
        private RoleCounts $counts,
        #[Autowire('%kernel.project_dir%/resources/play-metadata.json')] private string $metadata,
    ) {}

    #[AsCommand('app:load', 'Load the pinned Folger plays, characters and role counts')]
    public function load(SymfonyStyle $io, #[Option('Replace the loaded corpus in one transaction')] bool $force = false): int
    {
        $db = $this->em->getConnection();
        if (!$force && $db->fetchOne('SELECT COUNT(*) FROM bard_work')) {
            $io->warning('Corpus already loaded. Use --force to replace it.');
            return 0;
        }
        $meta = json_decode(file_get_contents($this->metadata), true, flags: JSON_THROW_ON_ERROR);
        $db->transactional(function () use ($db, $meta, $io): void {
            foreach (['bard_paragraph','bard_chapter','bard_character','bard_work'] as $table) {
                $db->executeStatement("DELETE FROM $table");
            }
            $names = [];
            foreach ($this->sources->all() as $id => $profile) {
                $names[$id] = $profile['name'];
                $desc = implode(' · ', array_unique($profile['descriptions'] ?? [])) ?: ($profile['wikidata']['description'] ?? null);
                $this->em->persist(new Character($id, $profile['name'], null, $desc ? mb_substr($desc, 0, 255) : null, 0));
            }
            $this->em->flush();
            $this->em->clear();
            $chapter = $paragraph = 0;
            foreach ($this->edition->works() as $id) {
                $play = $this->plays->read($id);
                $work = new Work($id, $play['title'], $play['title'], $meta[$id]['year'],
                    Genre::from($meta[$id]['genre']), 'Folger / ShakeDraCor', 0, 0);
                $this->em->persist($work);
                $text = [];
                foreach ($play['scenes'] as $i => $scene) {
                    $section = new Chapter(++$chapter, $work, $scene['act'], $scene['number'] ?: 1000 + $i, $scene['heading']);
                    $this->em->persist($section);
                    foreach ($scene['items'] as $item) {
                        $stage = $item instanceof Stage;
                        $people = $stage ? [] : $item['who'];
                        $role = count($people) === 1 ? $this->em->getReference(Character::class, $people[0]) : null;
                        $speaker = $stage ? null : (implode(' & ', array_map(static fn ($key) => $names[$key], $people)) ?: 'Unattributed');
                        $value = $stage ? $item->text() : implode($item['verse'] ? "\n" : ' ', $item['lines']);
                        $words = $stage ? 0 : FolgerPlay::words($value);
                        $work->totalWords += $words;
                        $text[] = $value;
                        $this->em->persist(new Paragraph(++$paragraph, $work, $section, $role, ++$work->totalParagraphs,
                            $speaker ? mb_substr($speaker, 0, 64) : null, $value, $stage ? 's' : 'b', mb_strlen($value), $words));
                    }
                }
                $work->tokenCount = $this->tokens->count(implode("\n", $text));
                $this->em->flush();
                $this->em->clear();
                $io->writeln($play['title']);
            }
            $this->counts->rebuild($io);
            $io->success(sprintf('Loaded %d plays, %d scenes, %d roles and %d passages.', count($meta), $chapter, count($names), $paragraph));
        });
        return 0;
    }
}
