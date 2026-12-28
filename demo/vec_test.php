<?php
/**
 * sqlite-vec 检索链路
 */
$dbFile = __DIR__ . '/vec_test.db';
@unlink($dbFile);
$db = new SQLite3($dbFile);
$db->enableExceptions(true);
/**
 * Windows：将 vec0.dll 放入 ini
 * Linux：传 vec0.so
 */
if (DIRECTORY_SEPARATOR === '\\') {
    $dir = ini_get('sqlite3.extension_dir');
    $name = $dir !== '' ? 'vec0.dll' : dirname(__DIR__, 2) . '/tmp/vec0.dll';
} else {
    $dir = ini_get('sqlite3.extension_dir');
    $name = $dir !== '' ? 'vec0-linux-x86_64.so' : __DIR__ . '/../ext/vec0-linux-x86_64.so';
}
if (!$db->loadExtension($name)) {
    fwrite(STDERR, "loadExtension failed: {$name}\n");
    exit(1);
}
echo "[1] vec0 扩展加载成功，SQLite 版本: " . $db->querySingle('select sqlite_version()') . "\n";
echo "    sqlite-vec 版本: " . $db->querySingle("select vec_version()") . "\n";
const DIM = 1024;
const N = 1000;
/**
 * 生成 n 维 float32 向量的二进制
 */
function vecBlob(array $v): string
{
    return pack('f*', ...$v);
}
// 建表
$db->exec("create virtual table vec_items using vec0(embedding float[" . DIM . "])");
echo "[2] vec0 虚拟表创建成功（float[" . DIM . "]）\n";
// 插入 N 条随机向量
$t0 = microtime(true);
$db->exec('begin');
$stmt = $db->prepare('insert into vec_items(rowid, embedding) values (?, ?)');
for ($i = 0; $i < N; $i++) {
    $v = [];
    for ($d = 0; $d < DIM; $d++) {
        $v[] = mt_rand(-1000, 1000) / 1000;
    }
    $stmt->bindValue(1, $i + 1, SQLITE3_INTEGER);
    $stmt->bindValue(2, vecBlob($v), SQLITE3_BLOB);
    $stmt->execute();
    $stmt->reset();
}
$db->exec('commit');
$t1 = microtime(true);
echo "[3] 插入 " . N . " 条 " . DIM . " 维向量耗时 " . round(($t1 - $t0) * 1000, 1) . " ms\n";
// KNN 查询
$q = [];
for ($d = 0; $d < DIM; $d++) {
    $q[] = mt_rand(-1000, 1000) / 1000;
}
$st = $db->prepare("select rowid, distance from vec_items where embedding match ? and k = 5");
$st->bindValue(1, vecBlob($q), SQLITE3_BLOB);
$r = $st->execute();
$rows = [];
while ($row = $r->fetchArray(SQLITE3_ASSOC)) {
    $rows[] = $row;
}
$t2 = microtime(true);
echo "[4] Top-5 KNN 查询耗时 " . round(($t2 - $t1) * 1000, 2) . " ms\n";
foreach ($rows as $row) {
    echo "    rowid=" . $row['rowid'] . "  distance=" . round($row['distance'], 6) . "\n";
}
// 验证数量
echo "[5] 表内向量数: " . $db->querySingle("select count(*) from vec_items") . "\n";
$db->close();
echo "ALL PASS\n";