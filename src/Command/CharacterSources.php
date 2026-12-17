<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\{DelimitedTableReader, OssArchive};
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand('bard:characters', 'Match OSS roles to Folger characters within each work and refresh reference images')]
final readonly class CharacterSources
{
    public function __construct(private OssArchive $archive, private DelimitedTableReader $reader,
        private HttpClientInterface $http, #[Autowire('%kernel.project_dir%/resources')] private string $resources) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $this->archive->ensure($io);
        $manifest = json_decode(file_get_contents($this->resources.'/dracor/index.json'), true, flags: JSON_THROW_ON_ERROR);
        $names = $sex = [];
        foreach ($manifest['plays'] as $work => $play) {
            $doc = new \DOMDocument();
            $doc->loadXML(gzdecode(file_get_contents($this->resources."/dracor/$work.xml.gz")), LIBXML_NONET);
            $xpath = new \DOMXPath($doc);
            $xpath->registerNamespace('t', 'http://www.tei-c.org/ns/1.0');
            foreach ($xpath->query('//t:listPerson/t:person') as $person) {
                $name = mb_strtolower(trim($xpath->evaluate('string(t:persName)', $person)));
                if (in_array($person->getAttribute('sex'), ['MALE', 'FEMALE'], true)) {
                    $sex[$work][$name][] = ucfirst(strtolower($person->getAttribute('sex')));
                }
                if (preg_match('~/entity/(Q\d+)$~', $person->getAttribute('ana'), $m)) {
                    $names[$work][$name][] = $m[1];
                }
            }
        }
        $rows = $ids = [];
        foreach ($this->reader->read($this->archive->entry('Characters.txt')) as $row) {
            if ('xxx' === strtolower($row['CharID'])) {
                continue;
            }
            $works = array_map('trim', explode(',', $row['Works']));
            $matches = $genders = [];
            foreach ($works as $work) {
                $name = mb_strtolower($row['CharName']);
                $aliases = ['falstaff' => 'sir john falstaff', 'claudius' => 'king claudius'];
                $candidates = $names[$work][$name] ?? $names[$work][$aliases[$name] ?? ''] ?? [];
                array_push($matches, ...$candidates);
                array_push($genders, ...($sex[$work][$name] ?? $sex[$work][$aliases[$name] ?? ''] ?? []));
            }
            $entry = ['works' => $works];
            if (count(array_unique($genders)) === 1) {
                $entry['gender'] = $genders[0];
            }
            if (count(array_unique($matches)) === 1) {
                $entry['qid'] = $matches[0];
                $ids[$matches[0]] = true;
            }
            $rows[$row['CharID']] = $entry;
        }
        $io->writeln(count($rows).' roles, '.count($ids).' distinct Wikidata matches');
        $files = $wikidataGender = [];
        foreach (array_chunk(array_keys($ids), 50) as $batch) {
            $entities = $this->api('www.wikidata.org', ['action' => 'wbgetentities', 'ids' => implode('|', $batch),
                'props' => 'claims|sitelinks/urls', 'sitefilter' => 'enwiki']);
            foreach ($entities['entities'] as $qid => $entity) {
                $articles[$qid] = $entity['sitelinks']['enwiki']['url'] ?? null;
                $gender = $entity['claims']['P21'][0]['mainsnak']['datavalue']['value']['id'] ?? null;
                $wikidataGender[$qid] = ['Q6581097' => 'Male', 'Q6581072' => 'Female'][$gender] ?? null;
                foreach ($entity['claims']['P18'] ?? [] as $claim) {
                    $file = $claim['mainsnak']['datavalue']['value'] ?? null;
                    if ($file && 'deprecated' !== $claim['rank'] && preg_match('/\.(jpe?g|png)$/i', $file)) {
                        $files['File:'.$file][] = $qid;
                        break;
                    }
                }
            }
        }
        $images = [];
        foreach (array_chunk(array_keys($files), 25) as $batch) {
            $result = $this->api('commons.wikimedia.org', ['action' => 'query', 'titles' => implode('|', $batch),
                'prop' => 'imageinfo', 'iiprop' => 'url|extmetadata', 'iiurlwidth' => 250,
                'iiextmetadatafilter' => 'Artist|LicenseShortName|LicenseUrl']);
            foreach ($result['query']['pages'] as $page) {
                $info = $page['imageinfo'][0] ?? [];
                $meta = $info['extmetadata'] ?? [];
                if (($meta['LicenseShortName']['value'] ?? '') !== 'Public domain' || empty($info['thumburl'])) {
                    continue;
                }
                foreach ($files[$page['title']] ?? [] as $qid) {
                    $images[$qid] = ['url' => explode('?', $info['thumburl'])[0], 'source' => $info['descriptionurl'],
                        'artist' => trim(strip_tags($meta['Artist']['value'] ?? '')), 'license' => 'Public domain'];
                }
            }
        }
        foreach ($rows as $id => $row) {
            $rows[$id]['gender'] ??= $wikidataGender[$row['qid'] ?? ''] ?? 'Unspecified';
            if (isset($articles[$row['qid'] ?? ''])) {
                $rows[$id]['wikipedia'] = $articles[$row['qid']];
            }
            if (isset($images[$row['qid'] ?? ''])) {
                $rows[$id]['image'] = $images[$row['qid']];
            }
        }
        (new Filesystem())->dumpFile($this->resources.'/characters.json', json_encode($rows,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
        $io->success(count($images).' reference images');
        return 0;
    }

    private function api(string $host, array $query): array
    {
        usleep(300000);
        $result = $this->http->request('GET', "https://$host/w/api.php", [
            'headers' => ['User-Agent' => 'BardReader/1.0 (https://github.com/survos-sites/bard)'],
            'query' => $query + ['format' => 'json', 'formatversion' => 2],
        ])->toArray();
        if (isset($result['error'])) {
            throw new \RuntimeException($result['error']['info']);
        }
        return $result;
    }
}
