<?php
// 在一次性数据库的临时表中验证真实搜索 SQL；不使用线上数据。
$root = $argv[1] ?? '/var/www';
set_include_path($root . '/include' . PATH_SEPARATOR . get_include_path());
require_once $root . '/include/autoload.php';
require_once $root . '/include/functions.php';
ini_set('display_errors', '1');
$dsn = getenv('SEARCH_TEST_DSN');
if (!$dsn) {
    fwrite(STDERR, "请显式设置 SEARCH_TEST_DSN，指向隔离测试数据库。\n");
    exit(2);
}
$pdo = new PDO($dsn, getenv('SEARCH_TEST_USER') ?: null, getenv('SEARCH_TEST_PASSWORD') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// 用真实 PDO 注入应用单例，避免初始化应用配置和连接生产数据库。
$db = (new ReflectionClass(Db::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Db::class, 'instance'))->setValue(null, $db);
(new ReflectionProperty(Db::class, 'pdo'))->setValue($db, $pdo);
$pdo->beginTransaction();
try {
    $pdo->exec("CREATE TEMP TABLE ttrss_entries (id int, title text, content text, author text, tsvector_combined tsvector);
        CREATE TEMP TABLE ttrss_user_entries (int_id int, ref_id int, owner_uid int, unread bool, marked bool, last_read timestamp);
        CREATE TEMP TABLE ttrss_labels2 (id int, owner_uid int, caption text);
        CREATE TEMP TABLE ttrss_user_labels2 (label_id int, article_id int);
        CREATE TEMP TABLE ttrss_tags (post_int_id int, owner_uid int, tag_name text)");
    $insert = $pdo->prepare('INSERT INTO ttrss_entries VALUES (?, ?, ?, ?, to_tsvector(\'simple\', ?))');
    foreach ([
        [1, '软件更新记录', '<p>正文中的中文子串与 <b>版本</b>更新</p>', '维护日志', 'release update'],
        [2, '普通文章', '<p>正文有更新 &amp; 测试</p>', '另一作者', 'ordinary'],
        [3, '100%_完成："引号" \\ 路径', '字面符号', '维护日志', 'literal'],
        [4, '0', '零值', '数字作者', 'zero'],
        [5, '他人的更新文章', '不能泄露', '维护日志', 'private'],
    ] as $row) $insert->execute($row);
    $pdo->exec("INSERT INTO ttrss_user_entries (int_id,ref_id,owner_uid,unread,marked) VALUES (11,1,1,true,true),(12,2,1,false,false),(13,3,1,true,false),(14,4,1,true,false),(25,5,2,true,true),(26,1,2,true,true);
        INSERT INTO ttrss_labels2 VALUES (7,1,'软件'),(8,2,'软件');
        INSERT INTO ttrss_user_labels2 VALUES (7,1),(8,2),(8,5);
        INSERT INTO ttrss_tags VALUES (11,1,'rss'),(12,1,'web'),(25,2,'rss')");
    $parse = new ReflectionMethod(Feeds::class, '_search_to_sql');
    $checks = 0;
    $run = function (string $query, array $expected, int $owner = 1) use ($pdo, $parse, &$checks) {
        [$sql] = $parse->invoke(null, $query, 'simple', $owner, null);
        $actual = $pdo->query("SELECT id FROM ttrss_entries, ttrss_user_entries WHERE id=ref_id AND owner_uid=$owner AND ($sql) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        $actual = array_map('intval', $actual);
        if ($actual !== $expected) throw new RuntimeException('搜索结果不符：' . json_encode([$query, $actual, $expected], JSON_UNESCAPED_UNICODE));
        $checks++;
    };
    $simple = fn(array $criteria) => 'ttrss-search:' . json_encode($criteria, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $run($simple(['type' => 'title', 'text' => '更新']), [1]);
    $run($simple(['type' => 'content', 'text' => '中文子串']), [1]);
    $run($simple(['type' => 'content', 'text' => '版本更新']), [1]);
    $run($simple(['type' => 'content', 'text' => '& 测试']), [2]);
    $run($simple(['type' => 'all', 'text' => '更新']), [1, 2]);
    $run($simple(['type' => 'title', 'text' => '100%_']), [3]);
    $run($simple(['type' => 'title', 'text' => '"引号" \\']), [3]);
    $run($simple(['type' => 'title', 'text' => '0']), [3, 4]);
    $run($simple(['type' => 'title', 'text' => "' OR true --"]), []);
    $run($simple(['type' => 'title', 'label' => 7]), [1]);
    $run($simple(['type' => 'title', 'label' => 8]), []);
    $run($simple(['type' => 'all', 'text' => '更新', 'unread' => true, 'starred' => true]), [1]);
    $run($simple(['type' => 'title', 'author' => '另一']), [2]);
    $run($simple(['type' => 'title', 'tag' => 'RSS']), [1]);
    $run($simple(['type' => 'title', 'tag' => 'rss']), [5], 2);
    $run($simple(['type' => 'title']), []);
    $run('ttrss-search:{"type":"sql","text":"更新"}', []);
    $run('ttrss-search:{broken', []);
    $run('ttrss-search:{"type":"title","label":"7 OR true"}', []);
    $run('ttrss-search:{"type":"title","unread":"false"}', []);
    $pdo->exec('SET LOCAL statement_timeout = 10000');
    $run('ttrss-search:{"type":"title","text":[]}', []);
    $run('ttrss-search:{"type":"title","text":"' . str_repeat('x', 4097) . '"}', []);
    $run($simple(['type' => 'title', 'text' => 'title:更新']), []);
    $run($simple(['type' => 'title', 'text' => '_']), [3]);
    $run($simple(['type' => 'title', 'text' => '%']), [3]);
    $run($simple(['type' => 'title', 'text' => '!']), []);
    $run('title:更新', [1]);
    $run('update', [1]);
    // 结构化搜索必须绕过第三方全文搜索钩子，原生语法仍使用原有钩子。
    $plugin = new class extends Plugin {
        public int $calls = 0;
        function init($host) {}
        function about() { return []; }
        function hook_search($query) { $this->calls++; return ['true', []]; }
    };
    PluginHost::getInstance()->add_hook(PluginHost::HOOK_SEARCH, $plugin);
    $_SESSION = ['uid' => 1];
    Feeds::_catchup('-4', false, 1, 'all', [$simple(['type' => 'title', 'text' => '更新']), 'simple']);
    $unread = $pdo->query('SELECT ref_id FROM ttrss_user_entries WHERE owner_uid=1 AND unread ORDER BY ref_id')->fetchAll(PDO::FETCH_COLUMN);
    if (array_map('intval', $unread) !== [3, 4]) throw new RuntimeException('批量标已读未按搜索结果限定');
    if ((int) $pdo->query('SELECT count(*) FROM ttrss_user_entries WHERE owner_uid=2 AND unread')->fetchColumn() !== 2) throw new RuntimeException('批量标已读影响其他用户');
    if ($plugin->calls !== 0) throw new RuntimeException('普通搜索意外调用高级搜索插件');
    Feeds::_catchup('-4', false, 1, 'all', ['title:更新', 'simple']);
    if ($plugin->calls !== 1) throw new RuntimeException('高级搜索插件未保持兼容');
    $checks += 4;
    echo "search-query: PASS ($checks)\n";
} finally {
    $pdo->rollBack();
}
