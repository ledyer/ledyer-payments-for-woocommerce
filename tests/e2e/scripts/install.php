<?php
/**
 * Installs the throwaway WordPress in _wordpress/ with an empty database. Downloads
 * WordPress and MySQL the first time. MySQL rather than SQLite, since the plugin confirms
 * orders under a MySQL GET_LOCK().
 */

use lucatume\WPBrowser\ManagedProcess\MysqlServer;
use lucatume\WPBrowser\Utils\Db;
use lucatume\WPBrowser\WordPress\Database\MysqlDatabase;
use lucatume\WPBrowser\WordPress\Installation;
use Tests\Support\LedyerApi;

$root = dirname(__DIR__);
chdir($root);
require $root . '/vendor/autoload.php';

if (! is_file($root . '/.env')) {
    fwrite(STDERR, "tests/e2e/.env is missing. Copy .env.example to .env and fill in the Ledyer sandbox credentials.\n");
    exit(1);
}
Dotenv\Dotenv::createImmutable($root)->load();

foreach ([ 'LEDYER_TEST_CLIENT_ID', 'LEDYER_TEST_CLIENT_SECRET' ] as $key) {
    if (($_ENV[$key] ?? '') === '') {
        fwrite(STDERR, "{$key} is empty in tests/e2e/.env. Every test needs Ledyer's sandbox.\n");
        exit(1);
    }
}

// Checked here, since with refused credentials the checkout just hangs until Chrome times out.
try {
    LedyerApi::authorization();
} catch (RuntimeException $e) {
    fwrite(STDERR, "The Ledyer credentials in tests/e2e/.env do not work. {$e->getMessage()}\n");
    exit(1);
}

\Codeception\Configuration::config($root . '/codeception.yml');

$wpRoot = $root . '/_wordpress';
$url    = rtrim($_ENV['WORDPRESS_URL'], '/');
$db     = Db::parseDbUrl($_ENV['WORDPRESS_DB_URL']);
$dsn    = "mysql:host={$db['host']};port={$db['port']}";

try {
    new PDO($dsn, $db['user'], $db['password'], [ PDO::ATTR_TIMEOUT => 1 ]);
} catch (PDOException $e) {
    echo "Starting MySQL on port {$db['port']} (downloads it the first time) ...\n";
    // Outside the checkout, since MySQL refuses a socket path over 107 characters.
    $dir = getenv('HOME') . '/.cache/ledyer-payments-for-woocommerce-tests/mysql';
    (new MysqlServer($dir, (int) $db['port'], $db['name'], $db['user'], $db['password']))->start();
}

$pdo = new PDO($dsn, $db['user'], $db['password'], [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ]);
$pdo->exec("DROP DATABASE IF EXISTS `{$db['name']}`");
$pdo->exec("CREATE DATABASE `{$db['name']}`");

if (! is_file($wpRoot . '/wp-load.php')) {
    echo "Downloading WordPress into _wordpress/ ...\n";
    is_dir($wpRoot) || mkdir($wpRoot, 0777, true);
    Installation::scaffold($wpRoot);
}

$installation = new Installation($wpRoot, false);
if (! $installation->isConfigured()) {
    $installation->configure(
        new MysqlDatabase($db['name'], $db['user'], $db['password'], "{$db['host']}:{$db['port']}", $_ENV['WORDPRESS_TABLE_PREFIX'])
    );

    // Ahead of the generated defines, which check for or would otherwise override these.
    $config = (string) file_get_contents($wpRoot . '/wp-config.php');
    $config = (string) preg_replace("/define\(\s*'WP_DEBUG'\s*,\s*false\s*\);/", '', $config);
    $block  = <<<PHP
    <?php
    define('WP_HOME', '{$url}');
    define('WP_SITEURL', '{$url}');
    define('WP_DEBUG', true);
    define('WP_DEBUG_LOG', true);
    define('WP_DEBUG_DISPLAY', false);
    // Only Ledyer is reachable, so WordPress' own update checks fail fast instead of hanging.
    define('WP_HTTP_BLOCK_EXTERNAL', true);
    define('WP_ACCESSIBLE_HOSTS', '*.ledyer.com');

    PHP;
    file_put_contents($wpRoot . '/wp-config.php', (string) preg_replace('/^<\?php/', $block, $config, 1));
}

(new Installation($wpRoot))->install($url, 'admin', 'password', 'admin@example.com', 'Ledyer Payments Test');

// The plugin under test is the checkout this file is in.
$links = [
    'plugins/ledyer-payments-for-woocommerce' => dirname($root, 2),
    'plugins/woocommerce'                     => $root . '/_plugins/woocommerce',
    'themes/storefront'                       => $root . '/_themes/storefront',
];
foreach ($links as $link => $target) {
    $link = "{$wpRoot}/wp-content/{$link}";
    if (is_link($link)) {
        unlink($link);
    }
    symlink($target, $link);
}

$muDir = $wpRoot . '/wp-content/mu-plugins';
is_dir($muDir) || mkdir($muDir, 0777, true);
foreach (glob($root . '/mu-plugins/*.php') as $file) {
    copy($file, $muDir . '/' . basename($file));
}

echo "WordPress is installed.\n";
