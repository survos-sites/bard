<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\FolgerRoles;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand('bard:characters', 'Refresh Folger roles, Wikidata profiles and public-domain images')]
final readonly class CharacterSources
{
    public function __construct(private FolgerRoles $roles,
        private HttpClientInterface $http, #[Autowire('%kernel.project_dir%/resources')] private string $resources) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $rows = $this->roles->all();
        $ids = array_flip(array_column($rows, 'qid'));
        $profiles = [];
        $io->writeln(count($rows).' roles, '.count($ids).' distinct Wikidata matches');
        $files = $articles = $wikidataGender = [];
        if (!$ids) {
            throw new \RuntimeException('No TEI Wikidata references. Refusing to replace character profiles.');
        }
        foreach (array_chunk(array_keys($ids), 50) as $batch) {
            $entities = $this->api('www.wikidata.org', ['action' => 'wbgetentities', 'ids' => implode('|', $batch),
                'props' => 'labels|aliases|descriptions|claims|sitelinks/urls', 'languages' => 'en', 'sitefilter' => 'enwiki']);
            foreach ($entities['entities'] as $qid => $entity) {
                $profiles[$qid] = array_filter([
                    'label' => $entity['labels']['en']['value'] ?? null,
                    'description' => $entity['descriptions']['en']['value'] ?? null,
                    'aliases' => array_column($entity['aliases']['en'] ?? [], 'value'),
                ]);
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
            if (isset($row['qid'])) {
                $rows[$id]['wikidata'] = $profiles[$row['qid']] ?? [];
            }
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
            'headers' => ['User-Agent' => 'Bardado/1.0 (https://github.com/survos-sites/bard)'],
            'query' => $query + ['format' => 'json', 'formatversion' => 2],
        ])->toArray();
        if (isset($result['error'])) {
            throw new \RuntimeException($result['error']['info']);
        }
        return $result;
    }
}
