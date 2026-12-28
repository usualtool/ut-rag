<?php
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'usualtool\\Rag\\')) {
        require dirname(__DIR__) . '/src/' . substr($class, strlen('usualtool\\Rag\\')) . '.php';
    }
});
use usualtool\Rag\Chat;
use usualtool\Rag\Rag;
$base = getenv('RAG_API_BASE') ?: '';
$key = getenv('RAG_API_KEY') ?: '';
$embedModel = getenv('RAG_EMBED_MODEL') ?: '';
$chatModel = getenv('RAG_CHAT_MODEL') ?: '';
$dim = (int)(getenv('RAG_DIM') ?: 2048);
if ($base === '' || $key === '' || $embedModel === '' || $chatModel === '') {
    echo "usage: RAG_API_BASE=xxx RAG_API_KEY=xxx RAG_EMBED_MODEL=xxx RAG_CHAT_MODEL=xxx [RAG_DIM=2048] php real_demo.php\n";
    exit(1);
}
$config = [
    'db_path' => __DIR__ . '/real_demo.db',
    'dim' => $dim,
    'api_base' => $base,
    'api_key' => $key,
    'embed_model' => $embedModel,
];
if (DIRECTORY_SEPARATOR !== '\\') {
    $config['ext_path'] = dirname(__DIR__) . '/ext/vec0-linux-x86_64.so';
}
if (is_file($config['db_path'])) {
    unlink($config['db_path']);
}
$rag = new Rag($config);
$docs = [
    'demo支付.md' => "# 支付配置\nUTRAG 支持 OpenAI 兼容接口配置模型服务，填入 api_base 与 api_key 即可启用向量化和对话能力。\n\n# 支付流程\n后台发起收款后，用户扫码完成支付，回调地址验证签名后自动发货。",
    'demo部署.md' => "# 部署要求\n最低配置 2核2G 内存即可运行，支持 systemd 与 Docker 两种部署方式，默认监听端口 20269。\n\n# 反向代理\n生产环境建议 Nginx 反代并配置 HTTPS，流式接口需要关闭 proxy_buffering。",
];
foreach ($docs as $name => $text) {
    $n = $rag->ingestText($text, $name);
    echo "ingested {$name}: {$n} chunks\n";
}
echo "total chunks: " . $rag->count() . "\n\n";
$question = '知识库部署需要什么配置？用什么端口？';
echo "Q: {$question}\n";
echo "检索片段:\n";
$rows = $rag->search($question, 2);
foreach ($rows as $i => $row) {
    echo "  [" . ($i + 1) . " dist=" . round($row['distance'], 3) . " src=" . $row['source'] . "] "
        . mb_substr($row['content'], 0, 36) . "...\n";
}
echo "\nA: ";
$chat = new Chat($base, $key, $chatModel);
$answer = $chat->stream($question, $rows, function (string $delta): void {
    echo $delta;
    flush();
});
echo "\n\nanswer length: " . mb_strlen($answer) . " chars\n";
$rag->close();
echo "REAL PASS\n";