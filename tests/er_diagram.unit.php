<?php
declare(strict_types=1);

require_once __DIR__ . '/php_test_helpers.php';

$database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database->exec(file_get_contents(__DIR__ . '/../data/schema.sql'));
$diagram = file_get_contents(__DIR__ . '/../docs/ER_DIAGRAM.md');
preg_match_all('/^    ([a-z_]+) \{\R(.*?)^    \}/ms', $diagram, $matches, PREG_SET_ORDER);
$documented = [];
foreach ($matches as $match) {
    preg_match_all('/^        ([A-Z]+) ([a-z_]+)/m', $match[2], $fields, PREG_SET_ORDER);
    foreach ($fields as $field) $documented[$match[1]][$field[2]] = $field[1];
}
$tables = $database->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$diagramTables = array_keys($documented);
sort($diagramTables);
checkSame($tables, $diagramTables, 'The ER diagram must contain exactly the schema tables');
foreach ($tables as $table) {
    $columns = $database->query('PRAGMA table_info("' . $table . '")')->fetchAll(PDO::FETCH_ASSOC);
    $expected = [];
    foreach ($columns as $column) $expected[$column['name']] = $column['type'];
    checkSame($expected, $documented[$table], "The ER diagram must match the columns of $table");
    $foreignKeys = $database->query('PRAGMA foreign_key_list("' . $table . '")')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($foreignKeys as $key) {
        $relationship = '/^    ' . preg_quote($key['table'], '/') . ' [|o{}-]+ ' . preg_quote($table, '/') . ' : "' . preg_quote($key['from'], '/') . '"\r?$/m';
        check((bool) preg_match($relationship, $diagram), "The ER diagram must include $table.{$key['from']}");
    }
}
echo "ER diagram consistency unit tests passed.\n";
