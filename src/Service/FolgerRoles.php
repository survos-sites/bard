<?php

declare(strict_types=1);

namespace App\Service;

/** Full TEI identifiers are shared across plays. Display names and QIDs are not unique. */
final readonly class FolgerRoles
{
    public function __construct(private PlayEdition $edition) {}

    public static function who(\DOMElement $node): array
    {
        return preg_split('/[\s#]+/', $node->getAttribute('who'), flags: PREG_SPLIT_NO_EMPTY);
    }

    public static function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    public function all(): array
    {
        $rows = $links = $owners = [];
        foreach ($this->edition->works() as $work) {
            $xp = $this->edition->tei($work);
            foreach ($xp->query('//t:listPerson/*[@xml:id] | //t:body//t:sp | //t:body//t:stage[@who]') as $node) {
                $person = in_array($node->localName, ['person', 'personGrp'], true);
                $ids = $person ? [$node->getAttribute('xml:id')] : self::who($node);
                foreach ($ids as $id) {
                    $rows[$id]['works'][$work] = $work;
                    if (!$person) {
                        continue;
                    }
                    $name = self::clean($xp->evaluate('string(t:persName)', $node));
                    // Henry VIII repeats the entire ensemble list as two servant names.
                    $name = match ($id) {
                        'SERVANTS.X.1_H8' => 'Servant',
                        'SERVANTS.LARDER.1_H8' => 'First Larder Servant',
                        default => $name,
                    };
                    if ($name !== '') {
                        $rows[$id]['names'][$work] = $name;
                    }
                    if (in_array($node->getAttribute('sex'), ['MALE','FEMALE'], true)) {
                        $rows[$id]['gender'] = ucfirst(strtolower($node->getAttribute('sex')));
                    }
                    if (preg_match('~/entity/(Q\d+)$~', $node->getAttribute('ana'), $m)) {
                        // Reviewed ShakeDraCor misattributions. See docs/import.md.
                        $qid = match ([$id, $m[1]]) {
                            ['Romeo_Rom', 'Q15829750'] => 'Q673361',
                            ['Bianca_Oth', 'Q5371628'] => 'Q4902480',
                            default => $m[1],
                        };
                        $links[$id][$qid] = true;
                        $owners[$qid][$id] = true;
                    }
                }
            }
            foreach ($xp->query('//t:castItem[@sameAs]') as $item) {
                $id = ltrim($item->getAttribute('sameAs'), '#');
                $desc = self::clean($item->textContent);
                if (isset($rows[$id]) && $desc && $desc !== ($rows[$id]['names'][$work] ?? null)) {
                    $rows[$id]['descriptions'][$work] = $desc;
                }
            }
        }
        foreach ($rows as $id => &$row) {
            $row['works'] = array_values($row['works']);
            $row['name'] = array_values($row['names'] ?? [])[0] ?? str_replace('.', ' ', explode('_', $id)[0]);
            $candidates = array_keys($links[$id] ?? []);
            if (count($candidates) === 1 && count($owners[$candidates[0]]) === 1) {
                $row['qid'] = $candidates[0];
            } elseif ($candidates) {
                $row['reviewQids'] = $candidates;
            }
        }
        unset($row);
        ksort($rows);
        return $rows;
    }
}
