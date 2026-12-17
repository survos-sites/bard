<?php

declare(strict_types=1);

namespace App\Search;

use Survos\SearchBundle\Attribute\AsSearch;
use Survos\SearchBundle\Search\AbstractSearch;

#[AsSearch(index: CharacterDocuments::class, name: 'bard_characters', adapter: 'es')]
final class CharacterSearch extends AbstractSearch implements \Survos\SearchBundle\Search\HitTemplateSearchInterface
{
    public function __construct(private readonly CharacterDocuments $documents) {}

    public function getHitTemplate(): string
    {
        return 'character/_hit.html.twig';
    }

    public function build(array $options = []): void
    {
        $this->setAvailableHitsPerPage([24, 48, 96]);
        $facets = ['titles' => 'Work', 'gender' => 'Gender', 'age' => 'Age', 'temperament' => 'Temperament',
            'appearance' => 'Appearance', 'picture' => 'Reference image', 'coverage' => 'Works listed',
            'voice' => 'Speaking role', 'identity' => 'Wikidata', 'profile' => 'Description'];
        foreach ($facets as $field => $label) {
            $this->addFacet($field, $label);
        }
        $this->addAvailableSort(null, 'Relevance');
        $this->addAvailableSort('illustrated:desc', 'Illustrated first');
        foreach (['words', 'lines', 'speeches'] as $field) {
            $this->addAvailableSort($field.':desc', 'Most '.$field.' across works');
        }
        $mappings = [
            'id' => ['type' => 'keyword'], 'workIds' => ['type' => 'keyword'], 'qid' => ['type' => 'keyword'],
            'aliases' => ['type' => 'text'], 'wikidata' => ['type' => 'object', 'enabled' => false],
            'name' => ['type' => 'text'], 'description' => ['type' => 'text'],
            'illustrated' => ['type' => 'integer'], 'works' => ['type' => 'object', 'enabled' => false],
            'image' => ['type' => 'object', 'enabled' => false], 'observations' => ['type' => 'object', 'enabled' => false],
        ];
        $mappings += array_fill_keys(array_keys($facets), ['type' => 'keyword']);
        $mappings['wikipedia'] = ['type' => 'keyword', 'index' => false];
        $mappings += array_fill_keys(['words','lines','speeches'], ['type' => 'integer']);
        $this->setAdapterParameters([
            'index' => 'characters', 'documentProvider' => $this->documents,
            'documentMapper' => static fn (array $row): array => $row,
            'mappings' => $mappings, 'sourceFields' => array_keys($mappings),
            'searchFields' => ['name^6', 'aliases^4', 'id^3', 'description'],
            'facetFields' => array_combine(array_keys($facets), array_keys($facets)) + ['workIds' => 'workIds'],
            'sortFields' => ['illustrated' => 'illustrated', 'id' => 'id', 'words' => 'words', 'lines' => 'lines', 'speeches' => 'speeches'],
        ]);
    }
}
