<?php
namespace usualtool\Rag;
use RuntimeException;
use SQLite3;
use SQLite3Exception;
class Vector{
    private SQLite3 $db;
    private int $dim;
    public function __construct(string $dbFile, int $dim = 1024, ?string $extFile = null){
        if (!class_exists('SQLite3')) {
            throw new RuntimeException('ext-sqlite3 is required');
        }
        $extFile = $extFile ?? self::detectExtFile();
        $this->db = new SQLite3($dbFile, SQLITE3_OPEN_CREATE | SQLITE3_OPEN_READWRITE);
        $this->db->enableExceptions(true);
        $this->db->busyTimeout(3000);
        $this->dim = $dim;
        $this->loadExtension($extFile);
        if ($this->db->querySingle("select count(*) from sqlite_master where type='table' and name='vec_items'") == 0) {
            $this->db->exec("create virtual table vec_items using vec0(embedding float[{$dim}])");
        }
        if ($this->db->querySingle("select count(*) from sqlite_master where type='table' and name='chunks'") == 0) {
            $this->db->exec("create table chunks(id integer primary key autoincrement, content text not null, source text not null default '')");
        }
    }
    public static function detectExtFile(): string{
        $arch = strtolower(php_uname('m'));
        $arm = str_contains($arch, 'aarch64') || str_contains($arch, 'arm64');
        if (DIRECTORY_SEPARATOR === '\\') {
            return __DIR__ . '/../ext/vec0-windows-x86_64.dll';
        }
        if (PHP_OS === 'Darwin') {
            return __DIR__ . '/../ext/' . ($arm ? 'vec0-macos-arm64.dylib' : 'vec0-macos-x86_64.dylib');
        }
        return __DIR__ . '/../ext/' . ($arm ? 'vec0-linux-arm64.so' : 'vec0-linux-x86_64.so');
    }
    private function loadExtension(string $extFile): void{
        $dir = (string)ini_get('sqlite3.extension_dir');
        $base = basename($extFile);
        if ($dir !== '' && is_file(rtrim($dir, '/\\') . '/' . $base)) {
            $this->db->loadExtension($base);
            return;
        }
        if (is_file($extFile)) {
            try {
                $this->db->loadExtension($extFile);
                return;
            } catch (SQLite3Exception $e) {
            }
            ini_set('sqlite3.extension_dir', dirname($extFile));
            try {
                $this->db->loadExtension($base);
                return;
            } catch (SQLite3Exception $e) {
            }
        }
        throw new RuntimeException(
            "sqlite-vec extension not loadable ({$extFile}). " .
            'Set sqlite3.extension_dir=<dir containing vec0.so> in php.ini, ' .
            'or run php with -d sqlite3.extension_dir=<dir>'
        );
    }
    public function insert(string $content, array $embedding, string $source = ''): int{
        if (count($embedding) !== $this->dim) {
            throw new RuntimeException('embedding dim mismatch: expected ' . $this->dim . ', got ' . count($embedding));
        }
        $stmt = $this->db->prepare('insert into chunks(content, source) values (?, ?)');
        $stmt->bindValue(1, $content, SQLITE3_TEXT);
        $stmt->bindValue(2, $source, SQLITE3_TEXT);
        $stmt->execute();
        $id = (int)$this->db->lastInsertRowid();
        $stmt->close();
        $stmt = $this->db->prepare('insert into vec_items(rowid, embedding) values (?, ?)');
        $stmt->bindValue(1, $id, SQLITE3_INTEGER);
        $stmt->bindValue(2, pack('f*', ...$embedding), SQLITE3_BLOB);
        $stmt->execute();
        $stmt->close();
        return $id;
    }
    public function search(array $query, int $k = 5): array{
        if (count($query) !== $this->dim) {
            throw new RuntimeException('query dim mismatch: expected ' . $this->dim . ', got ' . count($query));
        }
        $stmt = $this->db->prepare(
            'select v.rowid as id, v.distance, c.content, c.source from vec_items v '
            . 'join chunks c on c.id = v.rowid where v.embedding match ? and k = ?'
        );
        $stmt->bindValue(1, pack('f*', ...$query), SQLITE3_BLOB);
        $stmt->bindValue(2, $k, SQLITE3_INTEGER);
        $result = $stmt->execute();
        $rows = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }
    public function deleteBySource(string $source): int{
        $ids = [];
        $stmt = $this->db->prepare('select id from chunks where source = ?');
        $stmt->bindValue(1, $source, SQLITE3_TEXT);
        $result = $stmt->execute();
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $ids[] = (int)$row['id'];
        }
        $stmt->close();
        foreach ($ids as $id) {
            $this->db->exec('delete from vec_items where rowid = ' . $id);
        }
        $stmt = $this->db->prepare('delete from chunks where source = ?');
        $stmt->bindValue(1, $source, SQLITE3_TEXT);
        $stmt->execute();
        $stmt->close();
        return count($ids);
    }
    public function count(): int{
        return (int)$this->db->querySingle('select count(*) from chunks');
    }
    public function sources(): array{
        $result = $this->db->query('select source, count(*) as chunks from chunks group by source order by chunks desc');
        $rows = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $row;
        }
        return $rows;
    }
    public function getDim(): int{
        return $this->dim;
    }

    public function close(): void
    {
        $this->db->close();
    }
}