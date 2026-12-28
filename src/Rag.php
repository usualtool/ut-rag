<?php
namespace usualtool\Rag;
use RuntimeException;
class Rag{
    private Vector $vec;
    private ?Embed $embed;
    private $embedder;
    public function __construct(array $config){
        $dbFile = $config['db_path'] ?? throw new RuntimeException('config db_path required');
        $dim = (int)($config['dim'] ?? 1024);
        $this->vec = new Vector($dbFile, $dim, $config['ext_path'] ?? null);
        $this->embed = null;
        if (isset($config['api_base'], $config['api_key'], $config['embed_model'])) {
            $this->embed = new Embed(
                $config['api_base'],
                $config['api_key'],
                $config['embed_model'],
                (int)($config['timeout'] ?? 60)
            );
        }
        $this->embedder = null;
    }
    public function setEmbedder(callable $embedder): void{
        $this->embedder = $embedder;
    }
    public function ingestFile(string $path, int $chunkSize = 512, int $overlap = 64): int{
        $text = Doc::load($path);
        $source = basename($path);
        return $this->ingestText($text, $source, $chunkSize, $overlap);
    }
    public function ingestText(string $text, string $source = '', int $chunkSize = 512, int $overlap = 64): int{
        $chunks = Doc::chunk($text, $chunkSize, $overlap);
        if ($chunks === []) {
            return 0;
        }
        $vectors = $this->doEmbed($chunks);
        $count = 0;
        foreach ($chunks as $i => $chunk) {
            $this->vec->insert($chunk, $vectors[$i], $source);
            $count++;
        }
        return $count;
    }
    public function ingestFiles(array $paths, int $chunkSize = 512, int $overlap = 64): array{
        $stats = [];
        foreach ($paths as $path) {
            $stats[$path] = $this->ingestFile($path, $chunkSize, $overlap);
        }
        return $stats;
    }
    public function search(string $query, int $k = 5): array{
        $vector = $this->doEmbed([$query])[0];
        return $this->vec->search($vector, $k);
    }
    public function deleteSource(string $source): int{
        return $this->vec->deleteBySource($source);
    }
    public function count(): int{
        return $this->vec->count();
    }
    public function sources(): array{
        return $this->vec->sources();
    }
    public function close(): void{
        $this->vec->close();
    }
    private function doEmbed(array $texts): array{
        if ($this->embedder !== null) {
            return ($this->embedder)($texts);
        }
        if ($this->embed === null) {
            throw new RuntimeException('no embedder configured: set api_base/api_key/embed_model in config, or call setEmbedder()');
        }
        return $this->embed->embed($texts);
    }
}