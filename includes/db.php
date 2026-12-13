<?php
/** اتصال PDO تک‌نمونه (singleton) */
declare(strict_types=1);
require_once __DIR__ . '/../config/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $port = defined('DB_PORT') ? (int)DB_PORT : 3306;
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', DB_HOST, $port, DB_NAME, DB_CHARSET);

    // اگر MySQL روی پورت پیش‌فرض بالا نیامده باشد (تعارض پورت — رایج‌ترین
    // علت «MySQL shutdown unexpectedly» در XAMPP)، پرت‌های رایج را امتحان می‌کنیم.
    $altPort = db_detect_mysql_port($port);
    if ($altPort !== null && $altPort !== $port) {
        $port = $altPort;
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', DB_HOST, $port, DB_NAME, DB_CHARSET);
        error_log("Madar: MySQL روی پورت {$port} پیدا شد (نه " . (defined('DB_PORT') ? DB_PORT : 3306) . ").");
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+03:30'",
        ]);
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        // راهنمای عملی برای رایج‌ترین دو خطا
        $hint = '';
        if (str_contains($msg, '1049') || str_contains($msg, 'Unknown database')) {
            $hint = "\n\nدیتابیس «" . DB_NAME . "» ساخته نشده است."
                  . "\n→ یک‌بار این آدرس را در مرورگر باز کن و دکمهٔ نصب را بزن:"
                  . "\n   " . rtrim((string)BASE_URL, '/') . "/install.php"
                  . "\n(بعد از نصب موفق، install.php را پاک کن)";
        } elseif (str_contains($msg, '2002') || str_contains($msg, 'Connection refused')) {
            $listening = db_listening_mysql_ports();
            $hint = "\n\nMySQL در حال اجرا نیست یا روی پورت دیگری است."
                  . "\n→ در XAMPP Control Panel روی MySQL بزن Start"
                  . ($listening
                        ? "\n→ MySQL روی این پورت(ها) فعال است: " . implode(', ', $listening)
                          . "\n   فایل config/local.php را باز کن و DB_PORT را روی همین بگذار."
                        : "\n→ اگر Start می‌زنی و بلافاصله خاموش می‌شود، فایل mysql_error.log را ببین:"
                          . "\n   C:\\xampp\\mysql\\data\\mysql_error.log");
        } elseif (str_contains($msg, '1045') || str_contains($msg, 'Access denied')) {
            $hint = "\n\nنام کاربری یا رمز دیتابیس نادرست است."
                  . "\n→ فایل config/local.php را باز کن و DB_USER / DB_PASS را درست کن"
                  . "\n   (مقادیر فعلی: " . DB_USER . "@" . DB_HOST . ":" . (defined('DB_PORT') ? DB_PORT : 3306) . ")";
        }
        if (APP_ENV === 'development') {
            die('DB Error: ' . $msg . $hint);
        }
        http_response_code(500);
        die('خطا در اتصال به پایگاه داده. لطفاً کمی بعد دوباره تلاش کنید.');
    }
    return $pdo;
}

/**
 * پورت‌هایی که MySQL ممکن است روی آن‌ها بالا آمده باشد.
 * ۳۳۰۶ پیش‌فرض، ۳۳۰۷ رایج‌ترین جایگزین در XAMPP (وقتی ۳۳۰۶ اشغال است).
 */
function db_mysql_port_candidates(): array
{
    $list = [3306, 3307, 3308];
    if (defined('DB_PORT')) {
        $p = (int)DB_PORT;
        if (!in_array($p, $list, true)) array_unshift($list, $p);
    }
    return $list;
}

/** آیا روی این پورت کسی گوش می‌دهد؟ (بدون اتصال واقعی به دیتابیس) */
function db_port_open(int $port, float $timeout = 0.35): bool
{
    $sock = @fsockopen('127.0.0.1', $port, $errno, $errstr, $timeout);
    if ($sock) { fclose($sock); return true; }
    return false;
}

/** فهرست پورت‌های باز از میان نامزدها */
function db_listening_mysql_ports(): array
{
    $open = [];
    foreach (db_mysql_port_candidates() as $p) {
        if (db_port_open($p)) $open[] = $p;
    }
    return $open;
}

/**
 * اگر پورت تنظیم‌شده بسته بود ولی MySQL روی پورت دیگری باز بود، آن را برمی‌گرداند.
 * اگر پورت تنظیم‌شده باز باشد، null برمی‌گرداند (یعنی «همان را استفاده کن»).
 */
function db_detect_mysql_port(int $configured): ?int
{
    static $resolved = false, $cache = null;
    if ($resolved) return $cache;
    $resolved = true;

    if (db_port_open($configured)) return $cache = null;
    foreach (db_mysql_port_candidates() as $p) {
        if ($p !== $configured && db_port_open($p)) return $cache = $p;
    }
    return $cache = null;
}
