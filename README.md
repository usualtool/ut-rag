# ut-rag

UTFramework RAG 知识库依赖包：本地文档向量化入库、私有向量库检索、流式问答。

## 环境要求

- PHP >= 8.1，扩展：sqlite3、zip、curl、json
- sqlite-vec v0.1.6 可加载扩展，随包 `ext/` 目录分发（Linux x86_64/ARM64、macOS x86_64/ARM64、Windows x64），`Vector` 会按当前平台自动选用，也可通过 `ext_path` 指定
- OpenAI 兼容的 Embedding 与对话接口

## 安装

```bash
composer require usualtool/ut-rag
```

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