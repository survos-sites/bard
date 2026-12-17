<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** The optional TMDB-style snapshot is immutable and exact cosine is cheap at play scale. */
final readonly class PassageSearch
{
    public function __construct(
        private HttpClientInterface $http,
        private LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%/data/bard.duckdb')] private string $file,
        #[Autowire('%env(BARD_OLLAMA_URL)%')] private string $endpoint,
    ) {}

    public function find(string $workId, string $question): array
    {
        if (!is_file($this->file) || !in_array('duckdb', \PDO::getAvailableDrivers(), true)) {
            return [];
        }
        try {
            $db = new \PDO('duckdb:'.$this->file, options: [\PDO::DUCKDB_ATTR_CONFIG => ['access_mode' => 'read_only']]);
            $spec = $db->query('SELECT model, model_digest, query_format, dimensions FROM _embeddings')->fetch(\PDO::FETCH_ASSOC);
            $models = $this->http->request('GET', $this->endpoint.'/api/tags', ['timeout' => 5])->toArray()['models'];
            if ((int) $spec['dimensions'] !== 768 || (array_column($models, 'digest', 'name')[$spec['model']] ?? null) !== $spec['model_digest']) {
                throw new \RuntimeException('The installed embedding model does not match the snapshot.');
            }
            $vector = $this->http->request('POST', $this->endpoint.'/api/embed', ['timeout' => 20, 'json' => [
                'model' => $spec['model'], 'input' => str_replace('{q}', $question, $spec['query_format']), 'truncate' => false,
            ]])->toArray()['embeddings'][0];
            $stmt = $db->prepare("SELECT text, source_url FROM documents WHERE kind = 'passage' AND work_id = ?
                ORDER BY array_cosine_distance(embedding, CAST(? AS FLOAT[768])), id LIMIT 2");
            $stmt->execute([$workId, json_encode($vector, JSON_THROW_ON_ERROR)]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            $this->logger->warning('Bardado Chat used text lookup because the vector search failed: {message}', ['message' => $e->getMessage()]);
            return [];
        }
    }
}
