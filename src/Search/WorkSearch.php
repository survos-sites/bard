<?php

declare(strict_types=1);

namespace App\Search;

use Survos\SearchBundle\Attribute\AsSearch;
use Survos\SearchBundle\Search\{AbstractSearch, HitTemplateSearchInterface};
use Survos\SearchBundle\Twig\Components\Facet\RangeInput;

#[AsSearch(index: WorkDocuments::class, name: 'bard_works', adapter: 'es')]
final class WorkSearch extends AbstractSearch implements HitTemplateSearchInterface
{
    public function __construct(private readonly WorkDocuments $documents) {}

    public function getHitTemplate(): string
    {
        return 'work/_hit.html.twig';
    }

    public function build(array $options = []): void
    {
        $this->setAvailableHitsPerPage([24, 48]);
        $this->addAvailableSort(null, 'Relevance');
        $this->addAvailableSort('year:asc', 'Earliest');
        $this->addFacet('genre', 'Genre');
        $this->addRelationFacet('characters', 'Character', 'characters', searchFields: ['name']);
        $fields = ['year' => 'Year', 'characterCount' => 'Cast size', 'lines' => 'Lines', 'words' => 'Words', 'speeches' => 'Speeches'];
        foreach ($fields as $field => $label) {
            $this->addFacet($field, $label, RangeInput::class);
            $this->addAvailableSort($field.':desc', $label.' · highest first');
        }
        $mappings = array_fill_keys(array_keys($fields), ['type' => 'integer'])
            + array_fill_keys(['genre', 'id', 'characters'], ['type' => 'keyword'])
            + array_fill_keys(['title', 'longTitle', 'names'], ['type' => 'text'])
            + ['leaders' => ['type' => 'object', 'enabled' => false]];
        $sort = array_combine(array_keys($fields), array_keys($fields));
        $this->setAdapterParameters([
            'index' => 'works', 'documentProvider' => $this->documents,
            'documentMapper' => static fn (array $row): array => $row,
            'mappings' => $mappings, 'sourceFields' => array_keys($mappings),
            'searchFields' => ['title^6', 'longTitle^3', 'names'],
            'facetFields' => $sort + ['genre' => 'genre', 'characters' => 'characters'],
            'sortFields' => $sort + ['id' => 'id'],
        ]);
    }
}
