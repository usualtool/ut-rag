<?php
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'usualtool\\Rag\\')) {
        require dirname(__DIR__) . '/src/' . substr($class, strlen('usualtool\\Rag\\')) . '.php';
    }
});
use usualtool\Rag\Rag;
$config = [
    'db_path' => __DIR__ . '/rag_demo.db',
    'dim' => 1024,
];
if (DIRECTORY_SEPARATOR !== '\\') {
    $config['ext_path'] = dirname(__DIR__) . '/ext/vec0-linux-x86_64.so';
}
if (is_file($config['db_path'])) {
    unlink($config['db_path']);
}
$rag = new Rag($config);
$rag->setEmbedder(function (array $texts): array {
    $vecs = [];
    foreach ($texts as $text) {
        $seed = md5($text);
        $vec = [];
        for ($i = 0; $i < 1024; $i++) {
            $h = md5($seed . $i);
            $vec[] = ((hexdec(substr($h, 0, 4)) / 65535) - 0.5) * 2;
        }
        $vecs[] = $vec;
    }
    return $vecs;
});
$demoText = "# 支付配置\nUTRAG 支持 OpenAI 兼容接口配置模型服务，填入 api_base 与 api_key 即可。\n\n# 数据库接入\n知识库支持将 MySQL 数据表接入检索，自动同步表内容生成向量。\n\n# 部署要求\n最低配置 2核2G 内存即可运行，支持 Docker 与 systemd 两种部署方式。\n\n# 权限体系\n后台基于角色控制权限，支持审计日志记录全部操作。\n";
$n = $rag->ingestText($demoText, 'demo.md');
echo "ingested chunks: {$n}\n";
foreach (['部署方式有哪些', '如何配置模型服务', '权限怎么控制'] as $q) {
    echo "\nQ: {$q}\n";
    $rows = $rag->search($q, 2);
    foreach ($rows as $row) {
        echo "  [dist=" . round($row['distance'], 3) . "] " . mb_substr($row['content'], 0, 40) . "...\n";
    }
}
echo "\ntotal chunks: " . $rag->count() . "\n";
$rag->close();
echo "DEMO PASS\n";