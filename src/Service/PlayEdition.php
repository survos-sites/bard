<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** A read-only view of the original Folger/DraCor TEI. Work IDs join through Wikidata. */
final class PlayEdition
{
    public function __construct(#[Autowire('%kernel.project_dir%/resources')] private readonly string $resources) {}

    public function sources(string $workId): ?array
    {
        $manifest = json_decode(file_get_contents($this->resources.'/dracor/index.json'), true, flags: JSON_THROW_ON_ERROR);
        $play = $manifest['plays'][$workId] ?? null;
        if (!$play) {
            return null;
        }
        $articles = json_decode(file_get_contents($this->resources.'/wikipedia/plays.json'), true, flags: JSON_THROW_ON_ERROR);
        return [
            'article' => $articles[$workId],
            'dracor' => 'https://dracor.org/shake/'.$play['slug'],
            'tei' => sprintf('https://raw.githubusercontent.com/dracor-org/shakedracor/%s/tei/%s.xml', $manifest['commit'], $play['slug']),
            'slug' => $play['slug'],
        ];
    }

    public function works(): array
    {
        return array_keys(json_decode(file_get_contents($this->resources.'/dracor/index.json'), true, flags: JSON_THROW_ON_ERROR)['plays']);
    }

    public function tei(string $workId): \DOMXPath
    {
        if (!in_array($workId, $this->works(), true)) {
            throw new \InvalidArgumentException("Unknown Folger play $workId");
        }
        $xml = new \DOMDocument();
        $xml->loadXML(gzdecode(file_get_contents($this->resources.'/dracor/'.$workId.'.xml.gz')), LIBXML_NONET);
        $xpath = new \DOMXPath($xml);
        $xpath->registerNamespace('t', 'http://www.tei-c.org/ns/1.0');
        return $xpath;
    }

    public function passages(string $workId): array
    {
        $xpath = $this->tei($workId);
        $rows = [];
        $location = '';
        foreach ($xpath->query('//t:body//t:head | //t:body//t:sp | //t:body//t:stage[not(ancestor::t:sp)]') as $node) {
            if ('head' === $node->localName) {
                $act = $xpath->evaluate('string(ancestor::t:div[@type="act"][1]/@n)', $node);
                $location = trim($node->textContent);
                if ($act !== '' && $node->parentNode->getAttribute('type') !== 'act') {
                    $location = 'Act '.$act.' · '.$location;
                }
                $rows[] = ['kind' => 'heading', 'text' => $location];
                continue;
            }
            $speech = 'sp' === $node->localName;
            $lines = [];
            foreach ($node->childNodes as $child) {
                $line = trim(preg_replace('/\s+/u', ' ', $child->textContent));
                if ($child->localName !== 'speaker' && $line !== '') {
                    $lines[] = $line;
                }
            }
            $rows[] = [
                'kind' => $speech ? 'speech' : 'stage',
                'id' => $xpath->evaluate('string((descendant-or-self::*/@xml:id)[1])', $node),
                'location' => $location,
                'speaker' => $speech ? trim($xpath->evaluate('string(t:speaker)', $node)) : null,
                'text' => implode("\n", $lines),
            ];
        }
        return $rows;
    }
}
