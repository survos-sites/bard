<?php

declare(strict_types=1);

namespace App\Service;

use Survos\Tei\Stage;
use Survos\Slugline\Lantern\{Catalog, CatCharacter, Ext, L, Lantern, Line, Part, Scene, Script, Shot, Status};
use Symfony\Component\Console\Attribute\{Argument, AsCommand, Option};
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

final readonly class LanternService
{
    public function __construct(private PlayEdition $edition, private FolgerPlay $plays, private CharacterSources $sources) {}

    #[AsCommand('bard:lantern', 'Export Folger Lantern scripts, casts and staging')]
    public function export(SymfonyStyle $io,
        #[Argument('Play IDs, defaults to all Folger plays')] array $works = [],
        #[Option('Output directory')] string $dir = 'var/lantern',
    ): int {
        $fs = new Filesystem();
        foreach ($works ?: $this->edition->works() as $work) {
            $docs = $this->documents($work);
            $fs->dumpFile("$dir/$work.lantern.xml", $docs['script']);
            $fs->dumpFile("$dir/$work.cast.lantern.xml", $docs['cast']);
            $fs->dumpFile("$dir/$work.staging.json", json_encode($docs['staging'], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            $io->writeln(sprintf('%s: %d stage directions', $work, count($docs['staging']['events'])));
        }
        return 0;
    }

    public function documents(string $workId): array
    {
        $source = $this->edition->sources($workId) ?? throw new \InvalidArgumentException('Unknown Folger play.');
        $play = $this->plays->read($workId);
        $script = new Script();
        $script->vocabulary = 'slugline/1';
        $script->assets = 'bard-'.$workId;
        $script->title = $play['title'];
        $script->author = 'William Shakespeare';
        $script->status = Status::Final;
        $script->source = 'Folger Shakespeare Library, ed. Barbara A. Mowat and Paul Werstine, via ShakeDraCor. '.$source['tei'];
        $script->license = 'CC BY-NC 3.0 https://creativecommons.org/licenses/by-nc/3.0/';
        $cast = new Catalog();
        $cast->id = $script->assets;
        $cast->title = $script->title.': cast';
        $roles = $events = $present = $keys = [];
        foreach ($this->sources->all() as $id => $row) {
            if (!in_array($workId, $row['works'], true)) {
                continue;
            }
            $entry = new CatCharacter();
            $key = strtoupper(explode('_', $id)[0]);
            if (isset($roles[$key])) {
                $key = strtoupper(str_replace('_', '-', $id));
            }
            $keys[$id] = $entry->key = $key;
            $roles[$key] = [$id];
            $entry->name = $row['names'][$workId] ?? $row['name'];
            $entry->wikidata = $row['qid'] ?? null;
            $entry->content = isset($row['descriptions'][$workId]) ? [$row['descriptions'][$workId]] : [];
            $cast->entries[] = $entry;
        }
        $part = null;
        foreach ($play['scenes'] as $i => $section) {
            $scene = new Scene();
            $scene->id = sprintf('%02d', $i + 1);
            $scene->title = $section['heading'];
            $act = 'Act '.$section['act'];
            if (!$section['act']) {
                $script->body[] = $scene;
                $part = null;
            } else {
                if ($part?->title !== $act) {
                    $script->body[] = $part = new Part();
                    $part->title = $act;
                }
                $part->scenes[] = $scene;
            }
            foreach ($section['items'] as $item) {
                if ($item instanceof Stage) {
                    $shot = new Shot();
                    $shot->id = str_replace('.', '-', $item->id);
                    $shot->content = [$item->text()];
                    $shot->note = 'Folger '.$item->type.' '.$item->id;
                    $scene->items[] = $shot;
                    foreach ($item->directions() as $cue) {
                        $targets = array_map(static fn ($id) => $keys[$id], $cue->people());
                        foreach ($targets as $key) {
                            if ('entrance' === $cue->type) {
                                $present[$key] = true;
                            } elseif ('exit' === $cue->type) {
                                unset($present[$key]);
                            }
                        }
                        $events[] = ['scene' => $scene->id, 'shot' => $shot->id, 'id' => $cue->id,
                            'type' => $cue->type, 'who' => $targets, 'text' => $cue->text(),
                            'onStage' => array_keys($present)];
                    }
                    continue;
                }
                $line = new Line();
                $line->id = str_replace('.', '-', $item['id']);
                $who = $item['who'];
                $key = $who ? implode(' AND ', array_map(static fn ($id) => $keys[$id], $who)) : 'UNATTRIBUTED';
                if (!isset($roles[$key])) {
                    $roles[$key] = $who;
                    $entry = new CatCharacter();
                    $entry->key = $entry->name = $key;
                    $cast->entries[] = $entry;
                }
                $line->speaker = $key;
                $line->ext = $item['within'] ? Ext::OffScreen : null;
                $line->content = $item['verse'] ? array_map(static function ($text) {
                    $l = new L();
                    $l->content = [$text];
                    return $l;
                }, array_values($item['lines'])) : [implode(' ', $item['lines'])];
                $scene->items[] = $line;
            }
        }
        $xml = Lantern::write($script);
        $catalog = Lantern::write($cast);
        $errors = array_merge(Lantern::validate($xml), Lantern::validate($catalog),
            Lantern::unresolved($script, ['char' => array_fill_keys(array_keys($roles), true)]));
        if ($errors) {
            throw new \DomainException(implode("\n", $errors));
        }
        $staging = ['workId' => $workId, 'edition' => 'folger', 'workQid' => $source['article']['wikidata'], 'source' => $source['tei'],
            'scriptSha256' => hash('sha256', $xml), 'castSha256' => hash('sha256', $catalog),
            'roles' => $roles, 'events' => $events];
        if ($casting = $this->sources->casting($workId)) {
            $staging['casting'] = $casting;
        }
        return ['script' => $xml, 'cast' => $catalog, 'staging' => $staging];
    }
}
