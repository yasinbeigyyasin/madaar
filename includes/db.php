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
            $hint = "\n\nMySQL در حال اجرا نیست."
                  . "\n→ در XAMPP Control Panel روی MySQL بزن Start";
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
