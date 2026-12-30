<?php
/**
 * НТЦ «Стройстандарт» — ядро сайта: настройки, база, вход, вспомогательные функции.
 */
declare(strict_types=1);

ob_start();
mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Bishkek');

define('ROOT', dirname(__DIR__));
define('CONFIG_FILE', ROOT . '/includes/config.php');

$CONFIG = is_file(CONFIG_FILE) ? require CONFIG_FILE : null;
if (!$CONFIG && !defined('INSTALLING')) {
    header('Location: /install.php');
    exit;
}

require_once __DIR__ . '/schema.php';

const STATUSES = [
    'new'       => ['Новая',          '#F47B20'],
    'contacted' => ['Связались',      '#2F80ED'],
    'sampling'  => ['Отбор проб',     '#9B51E0'],
    'testing'   => ['Испытания',      '#E2B93B'],
    'done'      => ['Протокол выдан', '#27AE60'],
    'rejected'  => ['Отказ',          '#8A96A3'],
];

const WORK_TYPES = [
    'Испытания материалов',
    'Контроль качества на объекте',
    'Экспертиза и сертификация',
    'Консультация',
];

/* ---------------- База данных ---------------- */

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo) return $pdo;
    $pdo = make_pdo($CONFIG['db_dsn'], $CONFIG['db_user'] ?? null, $CONFIG['db_pass'] ?? null);
    // если сайт обновили новыми файлами, досоздаём недостающие таблицы
    try {
        $v = (int)$pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn();
    } catch (PDOException $e) { $v = 0; }
    if ($v < SCHEMA_VERSION) create_tables($pdo);
    return $pdo;
}

function make_pdo(string $dsn, ?string $user, ?string $pass): PDO
{
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

function now(): string { return date('Y-m-d H:i:s'); }

/* ---------------- Настройки сайта (таблица settings) ---------------- */

function settings(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = SETTINGS_DEFAULTS;
        try {
            foreach (q('SELECT skey, svalue FROM settings') as $r) $cache[$r['skey']] = $r['svalue'];
        } catch (Throwable $e) { /* до установки */ }
    }
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    $s = settings();
    return isset($s[$key]) && $s[$key] !== '' ? (string)$s[$key] : $default;
}

function save_setting(string $key, string $value): void
{
    $exists = q('SELECT COUNT(*) FROM settings WHERE skey = ?', [$key])->fetchColumn();
    if ($exists) q('UPDATE settings SET svalue = ? WHERE skey = ?', [$value, $key]);
    else q('INSERT INTO settings (skey, svalue) VALUES (?, ?)', [$key, $value]);
}

/* ---------------- Вывод ---------------- */

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function tel_href(string $phone): string { return preg_replace('/[^\d+]/', '', $phone); }

function ru_date(string $date, bool $withYear = true): string
{
    static $m = ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
    $t = strtotime($date);
    return (int)date('j', $t) . ' ' . $m[(int)date('n', $t) - 1] . ($withYear ? ' ' . date('Y', $t) : '');
}

/**
 * Превращает простой текст из админки в HTML:
 * пустая строка — новый абзац, строки с «- » — список, «## » — подзаголовок.
 */
function render_text(?string $text): string
{
    $text = trim(str_replace("\r", '', (string)$text));
    if ($text === '') return '';
    $out = [];
    foreach (preg_split("/\n{2,}/u", $text) as $block) {
        $lines = explode("\n", trim($block));
        if (preg_match('/^## /', $lines[0]) && count($lines) === 1) {
            $out[] = '<h2>' . e(substr($lines[0], 3)) . '</h2>';
        } elseif (preg_match('/^### /', $lines[0]) && count($lines) === 1) {
            $out[] = '<h3>' . e(substr($lines[0], 4)) . '</h3>';
        } elseif (count(array_filter($lines, fn($l) => preg_match('/^[-•*] /u', $l))) === count($lines)) {
            $out[] = '<ul>' . implode('', array_map(fn($l) => '<li>' . inline(preg_replace('/^[-•*] /u', '', $l)) . '</li>', $lines)) . '</ul>';
        } else {
            $out[] = '<p>' . implode('<br>', array_map('inline', $lines)) . '</p>';
        }
    }
    return implode("\n", $out);
}

/** **жирный** и ссылки https://… */
function inline(string $s): string
{
    $s = e($s);
    $s = preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', $s);
    $s = preg_replace('~(https?://[^\s<]+)~u', '<a href="$1" target="_blank" rel="noopener">$1</a>', $s);
    return $s;
}

function slugify(string $s): string
{
    static $map = ['а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'c','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya','ө'=>'o','ү'=>'u','ң'=>'n'];
    $s = mb_strtolower(trim($s));
    $s = strtr($s, $map);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim(substr($s, 0, 80), '-') ?: 'item-' . substr(bin2hex(random_bytes(3)), 0, 6);
}

function upload_url(?string $path): string { return $path ? '/uploads/' . ltrim($path, '/') : ''; }

function not_found(): void
{
    http_response_code(404);
    require_once ROOT . '/includes/layout.php';
    site_header(['title' => 'Страница не найдена']);
    echo '<main><div class="wrap nf"><b>404</b><h1>Страница не найдена</h1><p>Возможно, она была перемещена или удалена.</p><a class="btn btn-o" href="/">На главную</a></div></main>';
    site_footer();
    exit;
}

/* ---------------- Вход и защита форм (без сессий PHP) ----------------
 * Вход хранится в подписанном cookie, поэтому не зависит от настроек сессий на хостинге.
 */

function app_secret(): string
{
    static $s = null;
    global $CONFIG;
    if ($s === null) {
        // хранится как PHP-файл: даже если папку откроют из интернета, содержимое не покажется
        $file = ROOT . '/storage/secret.php';
        $s = is_file($file) ? (string)(include $file) : '';
        if (strlen($s) < 32) {
            $gen = bin2hex(random_bytes(32));
            $s = @file_put_contents($file, "<?php return '$gen';\n") ? $gen : hash('sha256', 'nts|' . json_encode($CONFIG) . '|' . __FILE__);
        }
    }
    return $s;
}

function sign(string $data): string { return hash_hmac('sha256', $data, app_secret()); }

function set_cookie(string $name, string $value, int $expires): void
{
    setcookie($name, $value, ['expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
    if ($expires && $expires < time()) unset($_COOKIE[$name]); else $_COOKIE[$name] = $value;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || strtolower($_SERVER['REQUEST_SCHEME'] ?? '') === 'https';
}

const AUTH_COOKIE = 'nts_auth';
const AUTH_TTL = 12 * 3600;

function login_user(array $u): void
{
    $exp = time() + AUTH_TTL;
    $sig = sign($u['id'] . '|' . $exp . '|' . $u['pass_hash']);
    set_cookie(AUTH_COOKIE, $u['id'] . '.' . $exp . '.' . $sig, 0);
}

function logout_user(): void { set_cookie(AUTH_COOKIE, '', time() - 3600); }

function current_user(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    $parts = explode('.', (string)($_COOKIE[AUTH_COOKIE] ?? ''));
    if (count($parts) !== 3 || (int)$parts[1] < time()) return null;
    [$id, $exp, $sig] = $parts;
    $row = q('SELECT id, login, name, pass_hash, role, stages, email, phone, position, dept, branch, status FROM users WHERE id = ?', [(int)$id])->fetch();
    if ($row && in_array($row['status'] ?? null, [null, '', 'active'], true) && hash_equals(sign($row['id'] . '|' . $exp . '|' . $row['pass_hash']), $sig)) {
        unset($row['pass_hash']);
        $u = $row;
    }
    return $u;
}

/** Сотрудник видит только свой кабинет (ход работ, журнал образцов, уведомления), администратор — всё. */
function is_staff(?array $u = null): bool
{
    $u = $u ?? current_user();
    return ($u['role'] ?? '') === 'staff';
}

function require_admin(bool $staffOk = false): array
{
    $u = current_user();
    if (!$u) {
        header('Location: /admin/login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/admin/'));
        exit;
    }
    if (!$staffOk && is_staff($u)) {
        header('Location: /admin/today.php');
        exit;
    }
    header('Cache-Control: no-store');
    return $u;
}

/** Токен защиты форм: время + подпись, действует 12 часов. */
function csrf_token(): string
{
    static $t = null;
    if ($t === null) {
        $ts = (string)time();
        $uid = (string)(current_user()['id'] ?? 0);
        $t = $ts . '.' . substr(sign("csrf|$ts|$uid"), 0, 40);
    }
    return $t;
}

function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }

function csrf_ok(): bool
{
    $parts = explode('.', (string)($_POST['csrf'] ?? ''));
    if (count($parts) !== 2) return false;
    [$ts, $sig] = $parts;
    if (!ctype_digit($ts) || (int)$ts > time() + 60 || (int)$ts < time() - AUTH_TTL) return false;
    $uid = (string)(current_user()['id'] ?? 0);
    return hash_equals(substr(sign("csrf|$ts|$uid"), 0, 40), $sig);
}

function check_csrf(): void
{
    if (!csrf_ok()) {
        http_response_code(400);
        exit('Страница была открыта слишком давно. Вернитесь назад, обновите страницу (F5) и повторите.');
    }
}

function flash(?string $msg = null): ?string
{
    if ($msg !== null) { set_cookie('nts_flash', $msg, time() + 120); return null; }
    $m = $_COOKIE['nts_flash'] ?? null;
    if ($m !== null) set_cookie('nts_flash', '', time() - 3600);
    return $m;
}

function redirect(string $url): void { header('Location: ' . $url); exit; }

/* ---------------- Загрузка файлов ---------------- */

const UPLOAD_RULES = [
    'image' => ['dir' => 'images', 'max' => 8 * 1024 * 1024,
        'ext' => ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp']],
    'file'  => ['dir' => 'docs', 'max' => 25 * 1024 * 1024,
        'ext' => ['pdf' => 'application/pdf', 'doc' => 'application/msword',
                  'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                  'xls' => 'application/vnd.ms-excel',
                  'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                  'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png']],
];

/**
 * Сохраняет загруженный файл. Возвращает путь относительно /uploads или null.
 * При ошибке бросает RuntimeException с понятным текстом.
 */
function save_upload(array $f, string $kind): ?string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $rule = UPLOAD_RULES[$kind];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE
            ? 'Файл слишком большой для сервера. Уменьшите его или попросите хостинг увеличить upload_max_filesize.'
            : 'Файл не загрузился, попробуйте ещё раз.');
    }
    if ($f['size'] > $rule['max']) throw new RuntimeException('Файл больше ' . ($rule['max'] / 1048576) . ' МБ.');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!isset($rule['ext'][$ext])) {
        throw new RuntimeException('Такой формат нельзя загрузить. Можно: ' . implode(', ', array_keys($rule['ext'])) . '.');
    }
    if ($kind === 'image' && !@getimagesize($f['tmp_name'])) throw new RuntimeException('Файл не похож на изображение.');
    $base = slugify(pathinfo($f['name'], PATHINFO_FILENAME));
    $name = date('Ymd') . '-' . substr($base, 0, 40) . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    $dir = ROOT . '/uploads/' . $rule['dir'];
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Не удалось сохранить файл на сервере. Проверьте права на папку uploads.');
    return $rule['dir'] . '/' . $name;
}

function delete_upload(?string $path): void
{
    if (!$path) return;
    $full = realpath(ROOT . '/uploads/' . $path);
    $base = realpath(ROOT . '/uploads');
    if ($full && $base && str_starts_with($full, $base) && is_file($full)) @unlink($full);
}

/* ---------------- Уведомления о заявках ---------------- */

function notify_new_request(array $r): void
{
    $admin = rtrim(setting('site_url', 'https://' . ($_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg')), '/') . '/admin/requests.php?id=' . $r['id'];
    $lines = ["Новая заявка №{$r['id']}", "Имя: {$r['name']}", "Телефон: {$r['phone']}"];
    if (!empty($r['email']))     $lines[] = "Email: {$r['email']}";
    if (!empty($r['work_type'])) $lines[] = "Вид работ: {$r['work_type']}";
    if (!empty($r['task']))      $lines[] = "Задача: {$r['task']}";
    $lines[] = 'Открыть: ' . $admin;
    $text = implode("\n", $lines);

    $to = setting('notify_email');
    if ($to) {
        $host = preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg');
        $subject = '=?UTF-8?B?' . base64_encode("Заявка №{$r['id']} с сайта: {$r['name']}") . '?=';
        $headers = "From: no-reply@$host\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        if (!empty($r['email']) && filter_var($r['email'], FILTER_VALIDATE_EMAIL)) $headers .= "Reply-To: {$r['email']}\r\n";
        @mail($to, $subject, $text, $headers);
    }

    $token = setting('telegram_token');
    $chat = setting('telegram_chat');
    if ($token && $chat) telegram_send($token, $chat, "🟧 " . $text);
}

function telegram_send(string $token, string $chat, string $text): bool
{
    $url = "https://api.telegram.org/bot$token/sendMessage";
    $payload = http_build_query(['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => 1]);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6]);
        $res = curl_exec($ch);
        curl_close($ch);
    } else {
        $res = @file_get_contents($url, false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => $payload, 'timeout' => 6]]));
    }
    return is_string($res) && str_contains($res, '"ok":true');
}
