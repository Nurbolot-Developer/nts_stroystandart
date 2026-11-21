<?php
/**
 * Установщик сайта НТЦ «Стройстандарт».
 * Откройте https://ваш-сайт/install.php, заполните форму. После установки удалите этот файл.
 */
declare(strict_types=1);
define('INSTALLING', true);
require __DIR__ . '/includes/bootstrap.php';

$lock = ROOT . '/storage/installed.lock';
$done = is_file($lock) && is_file(CONFIG_FILE);
$errors = [];
$configText = null;
$ok = false;

$checks = [
    'PHP 8.0 или новее' => version_compare(PHP_VERSION, '8.0.0', '>='),
    'Расширение PDO MySQL' => extension_loaded('pdo_mysql'),
    'Расширение mbstring' => extension_loaded('mbstring'),
    'Папка uploads доступна для записи' => is_writable(ROOT . '/uploads'),
    'Папка storage доступна для записи' => is_writable(ROOT . '/storage'),
];

$in = fn($k, $d = '') => trim((string)($_POST[$k] ?? $d));

if (!$done && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $driver = $in('driver', 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
    $login = $in('admin_login');
    $pass = (string)($_POST['admin_password'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $login)) $errors[] = 'Логин администратора: от 3 до 40 латинских букв или цифр.';
    if (mb_strlen($pass) < 8) $errors[] = 'Пароль администратора должен быть не короче 8 символов.';

    if ($driver === 'sqlite') {
        $dsn = 'sqlite:' . ROOT . '/storage/site.sqlite';
        $user = $pw = null;
    } else {
        $dsn = 'mysql:host=' . ($in('db_host') ?: 'localhost') . ';dbname=' . $in('db_name') . ';charset=utf8mb4';
        $user = $in('db_user');
        $pw = (string)($_POST['db_pass'] ?? '');
        if ($in('db_name') === '' || $user === '') $errors[] = 'Укажите имя базы данных и пользователя.';
    }

    if (!$errors) {
        try {
            $pdo = make_pdo($dsn, $user, $pw);
            create_tables($pdo);
            seed_content($pdo);
            $exists = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE login = ?');
            $st->execute([$login]);
            if ($st->fetchColumn()) {
                $pdo->prepare('UPDATE users SET pass_hash = ? WHERE login = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $login]);
            } else {
                $pdo->prepare('INSERT INTO users (login, name, pass_hash, created_at) VALUES (?,?,?,?)')
                    ->execute([$login, $in('admin_name'), password_hash($pass, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
            }
            $siteUrl = rtrim($in('site_url'), '/');
            $chk = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE skey = ?');
            $chk->execute(['site_url']);
            if (!$chk->fetchColumn()) $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)')->execute(['site_url', $siteUrl]);

            $configText = "<?php\n// Создано установщиком " . date('d.m.Y H:i') . ". Не публикуйте этот файл.\nreturn " . var_export([
                'db_dsn' => $dsn, 'db_user' => $user, 'db_pass' => $pw,
            ], true) . ";\n";
            if (@file_put_contents(CONFIG_FILE, $configText) !== false) {
                @file_put_contents($lock, date('c'));
                $ok = true;
                $configText = null;
            }
        } catch (PDOException $ex) {
            $msg = $ex->getMessage();
            if (str_contains($msg, 'Access denied')) $errors[] = 'База данных не пустила: неверный пользователь или пароль.';
            elseif (str_contains($msg, 'Unknown database')) $errors[] = 'Базы данных с таким именем нет. Создайте её в панели хостинга.';
            elseif (str_contains($msg, 'getaddrinfo') || str_contains($msg, 'Connection refused')) $errors[] = 'Не удалось подключиться к серверу базы. Обычно это localhost.';
            else $errors[] = 'Ошибка базы данных: ' . $msg;
        }
    }
}
?><!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Установка — НТЦ Стройстандарт</title>
<link rel="stylesheet" href="/admin/assets/admin.css">
<style>body{display:block;padding:30px 16px}.box{max-width:720px;margin:0 auto;display:grid;gap:18px}.chk{display:grid;gap:6px;font-size:14px}.chk div::before{content:"✓ ";color:#1E7B45;font-weight:700}.chk div.no::before{content:"✗ ";color:#B42318}pre{background:#1F2932;color:#E9EDF1;padding:14px;border-radius:10px;overflow-x:auto;font-size:13px}</style>
</head><body>
<div class="box">
  <div class="ph" style="margin:0"><div><h1>Установка сайта НТЦ «Стройстандарт»</h1><div class="sub">Займёт пару минут. Данные базы возьмите в панели хостинга, раздел «Базы данных».</div></div></div>

<?php if ($done): ?>
  <div class="flash">Сайт уже установлен. Для безопасности удалите файл install.php с сервера.</div>
  <div><a class="btn pr" href="/admin/">Войти в админ-панель</a> <a class="btn" href="/">Открыть сайт</a></div>

<?php elseif ($ok): ?>
  <div class="flash">Готово! Сайт установлен, администратор создан.</div>
  <div class="card pad" style="display:grid;gap:12px">
    <b>Осталось:</b>
    <div>1. Удалите файл <code>install.php</code> через файловый менеджер панели хостинга.</div>
    <div>2. Войдите в админ-панель и заполните «Настройки»: контакты, email для заявок, Telegram.</div>
    <div>3. Загрузите документы, добавьте сотрудников и новости.</div>
    <div><a class="btn pr" href="/admin/">Войти в админ-панель</a> <a class="btn" href="/">Открыть сайт</a></div>
  </div>

<?php elseif ($configText): ?>
  <div class="err">Таблицы созданы, но установщик не смог сохранить файл настроек: нет прав на запись в папку includes.</div>
  <div class="card pad" style="display:grid;gap:10px">
    <div>Создайте в файловом менеджере файл <code>includes/config.php</code>, вставьте в него текст ниже и сохраните. Затем удалите install.php.</div>
    <pre><?= e($configText) ?></pre>
    <div><a class="btn pr" href="/admin/">Войти в админ-панель</a></div>
  </div>

<?php else: ?>
  <div class="card pad chk">
    <?php foreach ($checks as $label => $pass): ?><div class="<?= $pass ? '' : 'no' ?>"><?= e($label) ?></div><?php endforeach; ?>
  </div>
  <?php if ($errors): ?><div class="err" style="margin:0"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
  <form method="post" class="form">
    <fieldset>
      <legend>База данных</legend>
      <div class="fld"><label for="driver">Тип</label>
        <select id="driver" name="driver"><option value="mysql">MySQL / MariaDB (обычный хостинг)</option><option value="sqlite" <?= $in('driver') === 'sqlite' ? 'selected' : '' ?>>SQLite (без отдельной базы)</option></select></div>
      <div class="grid2">
        <div class="fld"><label for="db_name">Имя базы</label><input id="db_name" name="db_name" value="<?= e($in('db_name')) ?>" placeholder="например, nts_site"></div>
        <div class="fld"><label for="db_host">Сервер</label><input id="db_host" name="db_host" value="<?= e($in('db_host', 'localhost')) ?>"></div>
        <div class="fld"><label for="db_user">Пользователь базы</label><input id="db_user" name="db_user" value="<?= e($in('db_user')) ?>" autocomplete="off"></div>
        <div class="fld"><label for="db_pass">Пароль базы</label><input id="db_pass" name="db_pass" type="password" autocomplete="new-password"></div>
      </div>
    </fieldset>
    <fieldset>
      <legend>Администратор сайта</legend>
      <div class="grid2">
        <div class="fld"><label for="admin_login">Логин</label><input id="admin_login" name="admin_login" value="<?= e($in('admin_login', 'admin')) ?>"></div>
        <div class="fld"><label for="admin_name">Имя</label><input id="admin_name" name="admin_name" value="<?= e($in('admin_name')) ?>" placeholder="Как к вам обращаться"></div>
      </div>
      <div class="fld"><label for="admin_password">Пароль</label><input id="admin_password" name="admin_password" type="password" autocomplete="new-password"><div class="hint">Не короче 8 символов. Не используйте пароль от хостинга.</div></div>
      <input type="hidden" name="site_url" value="<?= e((empty($_SERVER['HTTPS']) ? 'http' : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? '')) ?>">
    </fieldset>
    <div><button class="btn pr" type="submit" style="padding:14px 28px">Установить</button></div>
  </form>
<?php endif; ?>
</div>
</body></html>
