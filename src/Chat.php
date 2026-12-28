<?php
namespace usualtool\Rag;
use RuntimeException;
class Chat{
    private string $apiBase;
    private string $apiKey;
    private string $model;
    private int $timeout;
    public function __construct(string $apiBase, string $apiKey, string $model, int $timeout = 120){
        $this->apiBase = rtrim($apiBase, '/');
        $this->apiKey = $apiKey;
        $this->model = $model;
        $this->timeout = $timeout;
    }
    public function stream(string $question, array $contexts, ?callable $onDelta = null): string{
        $payload = json_encode([
            'model' => $this->model,
            'stream' => true,
            'messages' => [
                ['role' => 'system', 'content' => $this->systemPrompt($contexts)],
                ['role' => 'user', 'content' => $question],
            ],
        ], JSON_UNESCAPED_UNICODE);
        $answer = '';
        $collect = function (string $delta) use (&$answer, $onDelta): void {
            $answer .= $delta;
            if ($onDelta !== null) {
                $onDelta($delta);
            }
        };
        $ch = curl_init($this->apiBase . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
                'Accept: text/event-stream',
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_WRITEFUNCTION => function ($ch, string $data) use ($collect): int {
                foreach (explode("\n", $data) as $line) {
                    $line = trim($line);
                    if (!str_starts_with($line, 'data:')) {
                        continue;
                    }
                    $json = trim(substr($line, 5));
                    if ($json === '' || $json === '[DONE]') {
                        continue;
                    }
                    $obj = json_decode($json, true);
                    $delta = $obj['choices'][0]['delta']['content'] ?? '';
                    if ($delta !== '') {
                        $collect($delta);
                    }
                }
                return strlen($data);
            },
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        if ($errno) {
            throw new RuntimeException('chat stream failed: ' . $error);
        }
        return $answer;
    }
    private function systemPrompt(array $contexts): string{
        $ctx = '';
        foreach ($contexts as $i => $row) {
            $ctx .= "【片段" . ($i + 1) . "】" . $row['content'] . "\n\n";
        }
        return '你是知识库问答助手，仅依据下列知识库片段回答问题；片段中没有的信息直接回答不知道，不要编造。'
            . "\n\n" . $ctx;
    }
}