# ut-rag

UT Framework RAG 知识库依赖包：本地文档向量化入库、私有向量库检索、流式问答。基于 sqlite-vec，无需独立向量服务，2核2G 即可运行。

## 环境要求

- PHP >= 8.1，扩展：sqlite3、zip、curl、json
- sqlite-vec v0.1.6 可加载扩展，随包 `ext/` 目录分发（Linux x86_64/ARM64、macOS x86_64/ARM64、Windows x64），`Vector` 会按当前平台自动选用，也可通过 `ext_path` 指定
- OpenAI 兼容的 Embedding 与对话接口（与 UT-RAG Python/Go 版同一套配置）

## 安装

```bash
composer require usualtool/ut-rag
```

sqlite-vec 扩展建议固定到系统路径并写入 php.ini（CLI 与 FPM 共用，一次配置永久生效）：

```bash
mkdir -p /usr/local/lib/sqlite-vec && cp vendor/usualtool/ut-rag/ext/vec0-linux-x86_64.so /usr/local/lib/sqlite-vec/vec0.so
echo 'sqlite3.extension_dir=/usr/local/lib/sqlite-vec' >> $(php --ini | grep "Loaded Configuration" | awk '{print $NF}')
php -i | grep sqlite3.extension_dir
```

未写 php.ini 时无需任何配置：不传 `ext_path` 时包会按平台自动选用 `ext/` 下的二进制并以绝对路径加载（php.ini 方式优先级更高，效率也更好）。

> ext/ 内的 sqlite-vec 扩展来自 [asg017/sqlite-vec](https://github.com/asg017/sqlite-vec) v0.1.6（MIT License）。

## 快速开始

```php
use usualtool\Rag\Rag;
use usualtool\Rag\Chat;

$rag = new Rag([
    'db_path'     => __DIR__ . '/kb.db',
    'dim'         => 2048,
    'api_base'    => 'https://api.example.com/v1',
    'api_key'     => 'sk-xxx',
    'embed_model' => 'text-embedding',
]);

$rag->ingestFile('/docs/部署要求.md');
$rag->ingestText('支持将 MySQL 数据表接入检索', '数据库接入');

$rows = $rag->search('UTRAG 部署需要什么配置', 5);
foreach ($rows as $row) {
    echo $row['content'], PHP_EOL;
}

$chat = new Chat('https://api.example.com/v1', 'sk-xxx', 'chat-model');
$answer = $chat->stream('UTRAG 部署需要什么配置', $rows, function (string $delta): void {
    echo $delta;
    flush();
});
```

Web 端 SSE 输出示例（对齐 UT-RAG 其它版本的 /ask 行为）：

```php
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');
$rows = $rag->search($question, 5);
$chat->stream($question, $rows, function (string $delta): void {
    echo "data: " . json_encode(['delta' => $delta], JSON_UNESCAPED_UNICODE) . "\n\n";
    flush();
});
echo "data: [DONE]\n\n";
```

反向代理部署时请加 `proxy_buffering off;`（Nginx）保证流式逐字输出。

## API

### Rag（编排入口）

| 方法 | 说明 |
|---|---|
| `__construct(array $config)` | `db_path` 必填；`dim` 向量维度；`ext_path` vec0 扩展路径（缺省按平台自动选用）；`api_base/api_key/embed_model` 配置后自动向量化 |
| `ingestFile(string $path, int $chunkSize = 512, int $overlap = 64): int` | 解析并入库单个文档，返回块数；支持 md/txt/docx/pdf |
| `ingestText(string $text, string $source = '', ...): int` | 文本直接入库 |
| `ingestFiles(array $paths, ...): array` | 批量入库，返回每个文件的块数 |
| `search(string $query, int $k = 5): array` | 检索 Top-K，每项含 content/source/distance |
| `deleteSource(string $source): int` | 按来源删除向量块 |
| `count(): int` | 当前库内块数 |
| `setEmbedder(callable $fn): void` | 注入自定义向量化函数（`fn(string[] $texts): array`），替代内置 Embed |

### Chat（流式对话）

| 方法 | 说明 |
|---|---|
| `__construct(string $apiBase, string $apiKey, string $model, int $timeout = 120)` | OpenAI 兼容 /chat/completions |
| `stream(string $question, array $contexts, ?callable $onDelta = null): string` | 检索片段拼上下文，流式输出；onDelta 收每个增量，返回完整答案 |

### Vector / Doc / Embed

底层类可独立使用：`Vector` 直接管理 vec0 虚拟表（insert/search/deleteBySource/count），`Doc::load()` 解析文档、`Doc::chunk()` 分块，`Embed::embed(array $texts): array` 批量向量化。

## 自定义维度与模型

`dim` 必须与 Embedding 模型实际输出维度一致（建库后不可更改）。测试服务可用性：

```bash
RAG_API_BASE=https://api.example.com/v1 RAG_API_KEY=sk-xxx RAG_EMBED_MODEL=text-embedding php demo/embed_test.php
```

## 性能参考

2核2G（华为云 Flexus）实测：1000 条 1024 维向量插入 235ms，Top-5 KNN 检索 8.9ms，万级块单库无压力。

## License

Apache-2.0
