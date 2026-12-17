<?php

declare(strict_types=1);

namespace App\Service;

use Survos\Tei\{Division, Heading, Reader, Speech, Stage, Verse};

/** One ordered source for the database, role counts and Lantern. */
final class FolgerPlay
{
    public function __construct(private readonly PlayEdition $edition, private readonly Reader $reader = new Reader()) {}

    public function read(string $work): array
    {
        $xp = $this->edition->tei($work);
        $body = $this->reader->body($xp->query('//t:text/t:body')->item(0));
        $title = $xp->evaluate('string(//t:titleStmt/t:title[1])');
        $scenes = $counts = [];
        $ordinal = 0;
        foreach ($body->content as $part) {
            if (!$part instanceof Division) {
                continue;
            }
            $act = $part->type === 'act' ? (int) $part->n : 0;
            $divisions = array_filter($part->content, static fn ($item) => $item instanceof Division);
            foreach ($divisions ?: [$part] as $div) {
                $number = 'scene' === $div->type ? (int) $div->n : 0;
                $heading = $number ? "Act $act, Scene $number" : ucfirst($div->type).' '.$div->n;
                $items = [];
                foreach ($div->content as $node) {
                    if ($node instanceof Heading) {
                        array_push($items, ...$node->directions());
                    } elseif ($node instanceof Stage) {
                        $items[] = $node;
                    } elseif ($node instanceof Speech) {
                        ++$ordinal;
                        $this->speech($node, $ordinal, $items, $counts);
                    }
                }
                if ($items) {
                    $scenes[] = compact('act', 'number', 'heading', 'items');
                }
            }
        }
        if ($ordinal !== $xp->query('//t:body//t:sp')->length) {
            throw new \LogicException("Unmapped speech in $work");
        }
        return compact('title', 'scenes', 'counts');
    }

    public static function words(string $text): int
    {
        return preg_match_all("/[\\p{L}\\p{N}]+(?:[’'-][\\p{L}\\p{N}]+)*/u", $text);
    }

    private function speech(Speech $speech, int $ordinal, array &$items, array &$counts): void
    {
        $who = $speech->people();
        $ref = $speech->id ?? "anonymous-$ordinal";
        $segment = $words = 0;
        $seen = $lines = [];
        $verse = $within = false;
        $flush = static function () use (&$lines, &$items, &$segment, &$verse, &$within, $ref, $who): void {
            if (!$lines) {
                return;
            }
            $id = $ref.(++$segment > 1 ? "-$segment" : '');
            $items[] = compact('id', 'ref', 'who', 'lines', 'verse', 'within');
            $lines = [];
        };
        foreach ($speech->fragments() as $fragment) {
            if ($fragment instanceof Stage) {
                $flush();
                $items[] = $fragment;
                if ('location' === $fragment->type && 'within' === strtolower(trim($fragment->text(), ' ,.'))) {
                    $within = true;
                }
                continue;
            }
            [$line, $text] = $fragment;
            if ($lines && $verse !== ($line instanceof Verse)) {
                $flush();
            }
            $verse = $line instanceof Verse;
            $key = $line?->id ?? $ref;
            $seen[$key] = true;
            if (!$verse) {
                $key = 'prose';
            }
            $lines[$key] = trim(($lines[$key] ?? '').' '.$text);
            $words += self::words($text);
        }
        $flush();
        foreach ($who as $id) {
            $counts[$id] ??= ['speeches' => 0, 'lines' => 0, 'words' => 0];
            ++$counts[$id]['speeches'];
            $counts[$id]['lines'] += count($seen);
            $counts[$id]['words'] += $words;
        }
    }
}
