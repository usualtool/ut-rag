# ut-rag

UTFramework RAG 知识库依赖包：本地文档向量化入库、私有向量库检索、流式问答。

## 环境要求

- PHP >= 8.1，扩展：sqlite3、zip、curl、json
- sqlite-vec 可加载扩展（vec0.so，随包 ext/ 目录分发）
- OpenAI 兼容的 Embedding 与对话接口（与 UT-RAG Python/Go 版同一套配置）

## 安装

```bash
composer require usualtool/ut-rag
```