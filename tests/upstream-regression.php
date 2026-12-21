<?php
// 仅用于 e2e 的一次性数据库，禁止连接生产；所有测试写入均回滚。
putenv('IS_INTEGRATION_TESTING=1');
chdir('/var/www');
set_include_path('/var/www:/var/www/include');
require 'autoload.php';
session_start();
$_SESSION['uid'] = 1;
startup_gettext();
init_plugins();

function upstream_check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

function safe_otp_code(\OTPHP\TOTP $totp): int {
    // 为同一组断言预留至少 10 秒；上游把数值零视为请求验证码表单。
    while (true) {
        $remaining = 30 - time() % 30;
        if ($remaining > 10) {
            $code = (int)$totp->now();
            if ($code !== 0) return $code;
        }
        sleep($remaining);
    }
}

$pdo = Db::pdo();
ORM::set_db($pdo);
$pdo->beginTransaction();
try {
    $pdo->exec('SET LOCAL statement_timeout = 10000');
    $pdo->exec('SET LOCAL lock_timeout = 3000');
    $title = 'News & "Views" <daily>';
    $outline = OPML::format_feed_outline(htmlspecialchars($title), 'https://example.com/feed.xml', '', '');
    $category = OPML::format_category_outline('Category', '');
    $doc = new DOMDocument();
    upstream_check($doc->loadXML("<opml><body>$category$outline</outline><outline title=\"Empty\"/></body></opml>"), 'OPML XML invalid');
    OPML::cleanup_empty_categories($doc);
    $xpath = new DOMXPath($doc);
    $feeds = $xpath->query('//outline[@xmlUrl]');
    upstream_check($feeds->length === 1, 'OPML cleanup removed a titled feed');
    upstream_check($feeds->item(0)->getAttribute('title') === $title, 'OPML title mismatch');
    upstream_check($feeds->item(0)->getAttribute('text') === $title, 'OPML text mismatch');
    upstream_check($xpath->query('//outline[@title="Empty"]')->length === 0, 'OPML empty category not removed');

    foreach (['auto, 500px' => 'sizes="500px"', ' AUTO ' => null, '100vw' => 'sizes="100vw"'] as $sizes => $expected) {
        $html = Sanitizer::sanitize('<img src="https://example.com/image.jpg" sizes="' . $sizes . '">');
        upstream_check(is_string($html), 'Image sanitization failed');
        upstream_check($expected === null ? !str_contains($html, 'sizes=') : str_contains($html, $expected), 'Image sizes regression');
    }

    // 使用合成账户验证正常登录及失败后的限流，不修改现有账户或密钥。
    upstream_check(Config::set(Config::AUTH_MIN_INTERVAL, 5), 'Failed to set auth interval');
    upstream_check(Config::get(Config::AUTH_MIN_INTERVAL) === 5, 'Unexpected auth interval');
    $login = 'upstream-regression-' . bin2hex(random_bytes(6));
    $password = bin2hex(random_bytes(18));
    upstream_check(UserHelper::user_add($login, $password, UserHelper::ACCESS_LEVEL_USER), 'Test account creation failed');
    $uid = UserHelper::find_user_by_login($login);
    $stmt = $pdo->prepare('UPDATE ttrss_users SET otp_enabled = true, otp_secret = ? WHERE id = ?');
    $stmt->execute(['synthetic-regression-secret', $uid]);
    $totp = \OTPHP\TOTP::create(UserHelper::get_otp_secret($uid, true));
    $auth = new Auth_Internal();
    foreach ([true, false] as $wrongPassword) {
        $stmt = $pdo->prepare('UPDATE ttrss_users SET last_auth_attempt = NULL WHERE id = ?');
        $stmt->execute([$uid]);
        $code = safe_otp_code($totp);
        $_REQUEST['otp'] = $wrongPassword ? $code : ($code === 1 ? 2 : 1);
        upstream_check($auth->authenticate($login, $wrongPassword ? 'wrong' : $password) === false, 'Invalid credentials accepted');
        $_REQUEST['otp'] = $code;
        upstream_check($auth->authenticate($login, $password) === false, 'OTP retry was not throttled');
        $stmt = $pdo->prepare('UPDATE ttrss_users SET last_auth_attempt = ? WHERE id = ?');
        $stmt->execute([Db::NOW(-6), $uid]);
        $_REQUEST['otp'] = $code;
        upstream_check($auth->authenticate($login, $password) === $uid, 'Valid OTP login failed after interval');
        $stmt = $pdo->prepare('SELECT last_auth_attempt FROM ttrss_users WHERE id = ?');
        $stmt->execute([$uid]);
        upstream_check($stmt->fetchColumn() === null, 'Successful OTP login did not clear its attempt');
    }
} finally {
    unset($_REQUEST['otp']);
    $pdo->rollBack();
}
upstream_check(UserHelper::find_user_by_login($login) === null, 'Test account survived rollback');
echo "upstream-regression: PASS (OPML, image sizes, OTP throttle)\n";
