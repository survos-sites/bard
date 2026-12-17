<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Character;
use App\Entity\Work;
use Doctrine\ORM\EntityManagerInterface;
use Survos\Slugline\Lantern\CatCharacter;
use Survos\Slugline\Lantern\Catalog;
use Survos\Slugline\Lantern\L;
use Survos\Slugline\Lantern\Lantern;
use Survos\Slugline\Lantern\Line;
use Survos\Slugline\Lantern\Part;
use Survos\Slugline\Lantern\Scene;
use Survos\Slugline\Lantern\Script;
use Survos\Slugline\Lantern\Shot;
use Survos\Slugline\Lantern\Status;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The plays as Lantern (survos/slugline's strict-XML story format), straight from the entities: one script per
 * work with acts as parts, verse kept line by line, and the cast as a Lantern catalog the speakers resolve to.
 */
final class LanternService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CharacterSources $sources,
    ) {}

    #[AsCommand('bard:lantern', 'Write works as Lantern XML, with each cast as a Lantern catalog')]
    public function export(
        SymfonyStyle $io,
        #[Argument('Work ids (hamlet, 12night, …); none means every work')] array $works = [],
        #[Option('Directory for <work>.lantern.xml and <work>.cast.lantern.xml')] string $dir = 'var/lantern',
    ): int {
        $repo = $this->em->getRepository(Work::class);
        $list = [] === $works ? $repo->findBy([], ['id' => 'ASC']) : array_map(fn (string $id) => $repo->find($id) ?? throw new \InvalidArgumentException("No work $id"), $works);
        if (!is_dir($dir) && !mkdir($dir, 0o777, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create $dir");
        }

        $failed = 0;
        $rows = [];
        foreach ($list as $work) {
            [$script, $cast, $verse] = $this->script($work);
            $xml = Lantern::write($script);
            file_put_contents("$dir/{$work->id}.lantern.xml", $xml);
            file_put_contents("$dir/{$work->id}.cast.lantern.xml", Lantern::write($this->cast($work, $cast)));

            $errors = Lantern::validate($xml);
            $unresolved = Lantern::unresolved($script, ['char' => array_fill_keys(array_keys($cast), true)]);
            $ok = [] === $errors && [] === $unresolved && Lantern::isFormatted($xml);
            $failed += $ok ? 0 : 1;
            $rows[] = [$work->id, iterator_count($script->scenes()), \count($cast), $verse, $ok ? 'ok' : ($errors[0] ?? $unresolved[0] ?? 'not stable')];
        }
        $io->table(['work', 'scenes', 'cast', 'verse lines', 'check'], $rows);

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /** @return array{script: string, cast: string} */
    public function documents(Work $work): array
    {
        [$script, $cast] = $this->script($work);
        $documents = ['script' => Lantern::write($script), 'cast' => Lantern::write($this->cast($work, $cast))];
        $errors = array_merge(Lantern::validate($documents['script']), Lantern::validate($documents['cast']),
            Lantern::unresolved($script, ['char' => array_fill_keys(array_keys($cast), true)]));
        if ($errors) {
            throw new \DomainException(implode("\n", $errors));
        }
        return $documents;
    }

    /** @return array{Script, array<string, ?Character>, int} the script, its cast by cue, and how many verse lines it kept */
    private function script(Work $work): array
    {
        $script = new Script();
        $script->vocabulary = 'slugline/1';
        $script->assets = 'bard-'.$work->id;
        $script->status = Status::Final;
        $script->title = $work->longTitle;
        $script->credit = 'William Shakespeare, '.$work->year;
        $script->source = 'Open Source Shakespeare, Eric M. Johnson (CC BY-NC 4.0). '.$work->getOssUrl();

        $cast = [];
        $verse = 0;
        $parts = [];
        $n = 0;
        foreach ($work->chapters as $chapter) {
            $scene = new Scene();
            $scene->id = \sprintf('%02d', ++$n);
            $scene->title = \sprintf('Act %d, Scene %d', $chapter->section, $chapter->scene);
            $scene->heading = $chapter->description ? trim($chapter->description) : null;
            $i = 0;
            foreach ($chapter->paragraphs as $p) {
                $text = trim($p->text);
                if ('' === $text) {
                    continue;
                }
                // [p] breaks a speech into verse lines: each becomes an <l>; a speech without one stays prose
                $lines = array_values(array_filter(array_map(trim(...), preg_split('/\[p\]/', $text) ?: []), fn (string $l) => '' !== $l));
                $prose = trim((string) preg_replace('/\s*\[p\]\s*/', ' ', $text));
                $id = $scene->id.$this->letters($i++);
                if ('xxx' === strtolower((string) $p->speakerCode)) {
                    $shot = new Shot();
                    $shot->id = $id;
                    $shot->content = [$prose];
                    $scene->items[] = $shot;
                    continue;
                }
                $speaker = $this->cue($p->character?->name ?? $p->speakerCode ?? 'UNKNOWN');
                $cast[$speaker] = $p->character;
                $line = new Line();
                $line->id = $id;
                $line->speaker = $speaker;
                if (\count($lines) > 1) {
                    $line->content = array_map(function (string $text) {
                        $l = new L();
                        $l->content = [$text];

                        return $l;
                    }, $lines);
                    $verse += \count($lines);
                } else {
                    $line->content = [$prose];
                }
                $scene->items[] = $line;
            }
            if ([] === $scene->items) {
                continue;
            }
            if (!isset($parts[$chapter->section])) {
                $parts[$chapter->section] = new Part();
                $parts[$chapter->section]->title = 'Act '.$chapter->section;
            }
            $parts[$chapter->section]->scenes[] = $scene;
        }
        // Include listed roles even when they have no dialogue in this work.
        $ids = [];
        foreach ($this->sources->all() as $id => $source) {
            if (in_array($work->id, $source['works'], true)) {
                $ids[] = (string) $id;
            }
        }
        if ($ids) {
            foreach ($this->em->getRepository(Character::class)->findBy(['id' => $ids], ['id' => 'ASC']) as $character) {
                $key = $this->cue($character->name);
                if (isset($cast[$key]) && $cast[$key]->id !== $character->id) {
                    $key .= ' '.$this->cue($character->id);
                }
                $cast[$key] ??= $character;
            }
        }
        $script->body = array_values($parts);

        return [$script, $cast, $verse];
    }

    /** @param array<string, ?Character> $cast */
    private function cast(Work $work, array $cast): Catalog
    {
        $catalog = new Catalog();
        $catalog->id = 'bard-'.$work->id;
        $catalog->title = $work->title.': cast';
        foreach ($cast as $key => $character) {
            $entry = new CatCharacter();
            $entry->key = $key;
            $entry->name = $character?->name ?? $key;
            $entry->wikidata = $character ? ($this->sources->all()[$character->id]['qid'] ?? null) : null;
            $entry->content = $character?->description ? [$character->description] : [];
            $catalog->entries[] = $entry;
        }

        return $catalog;
    }

    /** A cue in the form Lantern accepts: upper case letters, digits, spaces and . ' - */
    private function cue(string $name): string
    {
        return strtoupper(trim((string) preg_replace("/[^A-Za-z0-9 .'-]+/", ' ', $name)));
    }

    /** a … z, aa … zz: the element letters after a scene's number. */
    private function letters(int $i): string
    {
        return $i < 26 ? \chr(97 + $i) : \chr(97 + intdiv($i, 26) - 1).\chr(97 + $i % 26);
    }
}
