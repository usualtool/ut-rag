<?php
namespace usualtool\Rag;
use RuntimeException;
class Embed{
    private string $apiBase;
    private string $apiKey;
    private string $model;
    private int $timeout;
    public function __construct(string $apiBase, string $apiKey, string $model, int $timeout = 60){
        $this->apiBase = rtrim($apiBase, '/');
        $this->apiKey = $apiKey;
        $this->model = $model;
        $this->timeout = $timeout;
    }
    public function embed(array $texts): array{
        if ($texts === []) {
            return [];
        }
        $payload = json_encode([
            'model' => $this->model,
            'input' => array_values($texts),
        ], JSON_UNESCAPED_UNICODE);
        $ch = curl_init($this->apiBase . '/embeddings');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => $this->timeout,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        if ($errno) {
            throw new RuntimeException('embeddings request failed: ' . $error);
        }
        $data = json_decode((string)$body, true);
        if (!isset($data['data']) || !is_array($data['data'])) {
            throw new RuntimeException('embeddings response invalid: ' . substr((string)$body, 0, 300));
        }
        usort($data['data'], fn($a, $b) => $a['index'] <=> $b['index']);
        return array_map(fn($item) => array_map('floatval', $item['embedding']), $data['data']);
    }
    public function embedOne(string $text): array{
        $vecs = $this->embed([$text]);
        return $vecs[0];
    }
}