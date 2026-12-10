<?php
// 仅供 GitHub runner 的一次性实例；使用 e2e.common.sh 创建的网页/RSS。
chdir('/var/www');
set_include_path('/var/www:/var/www/include');
require 'autoload.php';
$_SESSION = ['uid' => 1];
startup_gettext();
init_plugins();
$base = 'http://host.docker.internal:1234';
$result = Feeds::_subscribe($base . '/discover.html');
if ($result['code'] !== 1) {
    throw new RuntimeException('HTML feed discovery failed: ' . json_encode($result));
}
$stmt = Db::pdo()->prepare('SELECT count(*) FROM ttrss_feeds WHERE owner_uid = 1 AND feed_url = ?');
$stmt->execute([$base . '/html-target.xml']);
if ((int)$stmt->fetchColumn() !== 1) {
    throw new RuntimeException('Discovered RSS URL was not saved');
}
$result = Feeds::_subscribe($base . '/loop.html');
if ($result['code'] !== 3) {
    throw new RuntimeException('HTML retry guard failed: ' . json_encode($result));
}
echo "subscribe-html: PASS (XML autodiscovery and HTML retry guard)\n";
