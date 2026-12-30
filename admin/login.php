<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/staff.php';
header('Cache-Control: no-store, no-cache, must-revalidate');

$next = (string)($_GET['next'] ?? $_POST['next'] ?? '/admin/');
if (!str_starts_with($next, '/admin')) $next = '/admin/';
if (current_user()) redirect($next);

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!isset($_COOKIE['nts_ck'])) {
        $error = 'Браузер не сохраняет cookie для этого сайта. Разрешите cookie в настройках браузера и откройте сайт по адресу ' . (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . '/admin/';
    } elseif (!csrf_ok()) {
        $error = 'Страница входа была открыта слишком давно. Введите логин и пароль ещё раз.';
    } else {
        $lg = trim((string)($_POST['login'] ?? ''));
        $u = q('SELECT * FROM users WHERE login = ?', [$lg])->fetch()
            ?: (str_contains($lg, '@') ? q('SELECT * FROM users WHERE LOWER(email) = ?', [mb_strtolower($lg)])->fetch() : false);
        if ($u && password_verify((string)($_POST['password'] ?? ''), $u['pass_hash'])) {
            $st = (string)($u['status'] ?? '');
            if ($st === 'blocked') $error = 'Доступ отключён. Обратитесь к администратору.';
            elseif ($st === 'pending' && !$u['email_ok_at']) { send_confirm_mail($u); $error = 'Почта ещё не подтверждена. Мы отправили письмо со ссылкой ещё раз на ' . $u['email'] . ' (проверьте «Спам»).'; }
            elseif ($st === 'pending') $error = 'Регистрация ждёт подтверждения администратора. Как только он откроет доступ, вы сможете войти.';
            else { login_user($u); redirect($next); }
        } else {
            sleep(1); // замедляем подбор пароля
            $error = 'Неверный логин или пароль.';
        }
    }
}
set_cookie('nts_ck', '1', time() + 86400 * 30); // проверка, что браузер принимает cookie
?><!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Вход — Админ-панель НТЦ Стройстандарт</title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="/admin/assets/admin.css?v=<?= @filemtime(__DIR__ . '/assets/admin.css') ?: 1 ?>">
<script>(function(){var t;try{t=localStorage.getItem("nts-theme")}catch(e){}if(t==="dark"||(t!=="light"&&matchMedia("(prefers-color-scheme: dark)").matches))document.documentElement.classList.add("dark")})()</script>
</head><body class="login">
<form class="login-card form" method="post">
  <div class="logo">
    <svg viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4 89 24 50 44 11 24z" fill="#FFDDBE"/><path d="m38 22 8 7 15-13" fill="none" stroke="#1F2932" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/><g fill="#F47B20"><path d="M11 28 49 48v10L11 38zM11 41 49 61v10L11 51zM11 54 49 74v10L11 64zM11 67 49 87v10L11 77z"/></g><g fill="#DDE3E8"><path d="M51 48 89 28v10L51 58zM51 61 89 41v10L51 71zM51 74 89 54v10L51 84zM51 87 89 67v10L51 97z"/></g></svg>
    <div><small>АДМИН-ПАНЕЛЬ</small><b>СТРОЙСТАНДАРТ</b></div>
  </div>
  <?php if ($error): ?><div class="err" style="margin:0"><?= e($error) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($next) ?>">
  <div class="fld"><label for="login">Логин или почта</label><input id="login" name="login" autocomplete="username" required autofocus></div>
  <div class="fld"><label for="password">Пароль</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
  <button class="btn pr" type="submit" style="padding:14px">Войти</button>
  <div class="login-links"><a href="/admin/forgot.php">Забыли пароль?</a><a href="/admin/register.php">Регистрация сотрудника</a></div>
  <a href="/" style="color:var(--muted);font-size:14px;text-align:center">← Вернуться на сайт</a>
</form>
</body></html>
