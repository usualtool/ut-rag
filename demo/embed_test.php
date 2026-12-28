<?php
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'usualtool\\Rag\\')) {
        require dirname(__DIR__) . '/src/' . substr($class, strlen('usualtool\\Rag\\')) . '.php';
    }
});
use usualtool\Rag\Embed;
$config = [
    'api_base' => getenv('RAG_API_BASE') ?: 'https://api.openai.com/v1',
    'api_key'  => getenv('RAG_API_KEY') ?: '',
    'model'    => getenv('RAG_EMBED_MODEL') ?: 'text-embedding-3-small',
];
if ($config['api_key'] === '') {
    echo "usage: RAG_API_BASE=xxx RAG_API_KEY=xxx RAG_EMBED_MODEL=xxx php embed_test.php\n";
    exit(1);
}
$embed = new Embed($config['api_base'], $config['api_key'], $config['model']);
$vecs = $embed->embed(['UTRAG 支持 OpenAI 兼容接口', '知识库支持将 MySQL 数据表接入检索']);
echo "count: " . count($vecs) . "\n";
echo "dim: " . count($vecs[0]) . "\n";
$cos = 0;
$a = $b = 0;
for ($i = 0; $i < count($vecs[0]); $i++) {
    $cos += $vecs[0][$i] * $vecs[1][$i];
    $a += $vecs[0][$i] ** 2;
    $b += $vecs[1][$i] ** 2;
}
echo "cosine similarity: " . round($cos / (sqrt($a) * sqrt($b)), 4) . "\n";
echo "EMBED PASS\n";