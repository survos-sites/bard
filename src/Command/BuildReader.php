<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand('bard:build', 'Publish a read-only DuckDB reader from the Folger database and bundled play sources')]
final readonly class BuildReader
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private string $root,
        private Connection $source, private HttpClientInterface $http,
        #[Autowire('%env(BARD_OLLAMA_URL)%')] private string $ollama) {}

    public function __invoke(SymfonyStyle $io, #[Option('Fetch Wikidata labels and descriptions')] bool $wikidata = false,
        #[Option('Embed only the play introductions with local Nomic')] bool $embed = false): int
    {
        $dir = $this->root.'/data';
        $fs = new Filesystem();
        $stage = $dir.'/.build-'.bin2hex(random_bytes(6));
        $fs->mkdir($stage);
        try {
            $file = $stage.'/reader.duckdb';
            $db = new \PDO('duckdb:'.$file);
            $this->copyCorpus($db);
            $this->addSources($db);
            if ($wikidata) {
                $this->wikidata($db);
            }
            if ($embed) {
                $this->embed($db);
            }
            $db = null;
            $fs->rename($file, $dir.'/reader.duckdb', true);
            $io->success('Published data/reader.duckdb');
            return Command::SUCCESS;
        } finally {
            $fs->remove($stage);
        }
    }

    private function wikidata(\PDO $db): void
    {
        $plays = $db->query('SELECT wikidata, wikipedia_url FROM plays')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $entities = $this->http->request('GET', 'https://www.wikidata.org/w/api.php', [
            'headers' => ['User-Agent' => 'Bardado/1.0 (https://github.com/survos-sites/bard)'],
            'query' => ['action' => 'wbgetentities', 'format' => 'json', 'ids' => implode('|', array_keys($plays)),
                'props' => 'info|labels|descriptions|sitelinks', 'languages' => 'en', 'sitefilter' => 'enwiki'],
        ])->toArray()['entities'];
        $db->exec('CREATE TABLE wikidata(qid VARCHAR PRIMARY KEY, label VARCHAR, description VARCHAR, revision BIGINT)');
        $insert = $db->prepare('INSERT INTO wikidata VALUES (?, ?, ?, ?)');
        foreach ($plays as $qid => $url) {
            $entity = $entities[$qid];
            $title = str_replace('_', ' ', rawurldecode(substr(parse_url($url, PHP_URL_PATH), 6)));
            if (($entity['sitelinks']['enwiki']['title'] ?? null) !== $title) {
                throw new \RuntimeException("Check Wikidata link for $qid and $title");
            }
            $insert->execute([$qid, $entity['labels']['en']['value'], $entity['descriptions']['en']['value'] ?? null, $entity['lastrevid']]);
        }
    }

    private function embed(\PDO $db): void
    {
        $model = 'nomic-embed-text:v1.5';
        $models = $this->http->request('GET', $this->ollama.'/api/tags')->toArray()['models'];
        $digest = array_column($models, 'digest', 'name')[$model] ?? throw new \RuntimeException("Install $model first.");
        $db->exec('CREATE TABLE play_vectors(work_id VARCHAR PRIMARY KEY, model VARCHAR, digest VARCHAR, embedding FLOAT[768] NOT NULL)');
        $insert = $db->prepare('INSERT INTO play_vectors VALUES (?, ?, ?, CAST(? AS FLOAT[768]))');
        foreach ($db->query('SELECT work_id,title,summary FROM plays')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $vector = $this->http->request('POST', $this->ollama.'/api/embed', ['json' => [
                'model' => $model, 'input' => 'search_document: '.$row['title']."\n".$row['summary'], 'truncate' => false,
            ]])->toArray()['embeddings'][0];
            $insert->execute([$row['work_id'], $model, $digest, json_encode($vector, JSON_THROW_ON_ERROR)]);
        }
    }

    private function copyCorpus(\PDO $db): void
    {
        $db->beginTransaction();
        $schema = $this->source->createSchemaManager();
        foreach (['bard_work', 'bard_character', 'bard_chapter', 'bard_paragraph', 'bard_role_count'] as $table) {
            $names = $columns = [];
            foreach ($schema->introspectTable($table)->getColumns() as $column) {
                $name = $this->source->quoteIdentifier($column->getName());
                $names[] = $name;
                $columns[] = $name.($column->getType() instanceof \Doctrine\DBAL\Types\IntegerType ? ' INTEGER' : ' VARCHAR');
            }
            $db->exec("CREATE TABLE $table (".implode(', ', $columns).')');
            $insert = $db->prepare("INSERT INTO $table VALUES (".implode(',', array_fill(0, count($columns), '?')).')');
            foreach ($this->source->iterateNumeric('SELECT '.implode(',', $names)." FROM $table") as $row) {
                $insert->execute($row);
            }
        }
        $db->commit();
    }

    private function addSources(\PDO $db): void
    {
        $resources = $this->root.'/resources';
        $wiki = json_decode(file_get_contents($resources.'/wikipedia/plays.json'), true, flags: JSON_THROW_ON_ERROR);
        $manifest = json_decode(file_get_contents($resources.'/dracor/index.json'), true, flags: JSON_THROW_ON_ERROR);
        $db->exec('CREATE TABLE plays(work_id VARCHAR PRIMARY KEY, wikidata VARCHAR UNIQUE NOT NULL,
            title VARCHAR, summary VARCHAR, wikipedia_url VARCHAR, revision BIGINT, tei_url VARCHAR)');
        $insert = $db->prepare('INSERT INTO plays VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($manifest['plays'] as $id => $play) {
            $page = $wiki[$id];
            $xml = new \DOMDocument();
            $xml->loadXML(gzdecode(file_get_contents("$resources/dracor/$id.xml.gz")), LIBXML_NONET);
            $xpath = new \DOMXPath($xml);
            $xpath->registerNamespace('t', 'http://www.tei-c.org/ns/1.0');
            $targets = [];
            foreach ($xpath->query('//t:relation[@name="wikidata"]/@passive') as $attr) {
                preg_match_all('/\bQ\d+\b/', $attr->value, $matches);
                array_push($targets, ...$matches[0]);
            }
            if (!in_array($page['wikidata'], $targets, true) || $xpath->evaluate('string(/*/@xml:id)') !== $play['id']) {
                throw new \RuntimeException("Mismatched TEI identity for $id");
            }
            $insert->execute([$id, $page['wikidata'], $page['title'], $page['summary'], $page['url'], $page['revision'],
                "https://raw.githubusercontent.com/dracor-org/shakedracor/{$manifest['commit']}/tei/{$play['slug']}.xml"]);
        }
        if (count($wiki) !== count($manifest['plays']) || $db->query("SELECT count(*) FROM plays FULL JOIN
            (SELECT id FROM bard_work WHERE genre IN ('c','h','t')) w ON work_id = id
            WHERE id IS NULL OR work_id IS NULL")->fetchColumn()) {
            throw new \RuntimeException('Database, Wikipedia and TEI play coverage differs.');
        }
    }
}
