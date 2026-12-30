<?php
/**
 * Сотрудники: регистрация по почте, отдел и филиал, подтверждение администратором, восстановление пароля.
 * Статус учётки (users.status): pending — ждёт подтверждения администратора, blocked — отключён,
 * пусто или active — работает. Почта подтверждена — users.email_ok_at.
 */
declare(strict_types=1);

const STAFF_DEPTS = [
    'os' => 'Отдел сертификации (орган по сертификации)',
    'il' => 'Испытательная лаборатория',
];

/** Филиалы — по одному в строке в «Настройки → Сотрудники». */
function staff_branches(): array
{
    $list = array_values(array_filter(array_map('trim', preg_split('/\R/u', setting('branches', 'Ош — главный офис')))));
    return $list ?: ['Ош — главный офис'];
}

function dept_name(?string $d): string { return STAFF_DEPTS[$d ?? ''] ?? ''; }

/** Подписанная ссылка: kind|id|привязка|срок. Привязка (почта или хэш пароля) делает ссылку одноразовой. */
function staff_token(string $kind, array $u, int $ttl): string
{
    $exp = time() + $ttl;
    $bind = $kind === 'reset' ? (string)$u['pass_hash'] : strtolower((string)$u['email']);
    return (int)$u['id'] . '.' . $exp . '.' . substr(sign("$kind|{$u['id']}|$bind|$exp"), 0, 40);
}

function staff_token_user(string $kind, string $t): ?array
{
    if (!preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{40})$/', $t, $m) || (int)$m[2] < time()) return null;
    $u = q('SELECT * FROM users WHERE id = ?', [(int)$m[1]])->fetch();
    if (!$u) return null;
    $bind = $kind === 'reset' ? (string)$u['pass_hash'] : strtolower((string)$u['email']);
    return hash_equals(substr(sign("$kind|{$u['id']}|$bind|{$m[2]}"), 0, 40), $m[3]) ? $u : null;
}

function site_base(): string
{
    return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg');
}

function staff_mail(string $to, string $subject, string $text): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $host = preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg');
    $from = '=?UTF-8?B?' . base64_encode('НТЦ Стройстандарт') . "?= <no-reply@$host>";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text . "\n\nНТЦ «Стройстандарт»", "From: $from\r\nContent-Type: text/plain; charset=UTF-8\r\n");
}

function send_confirm_mail(array $u): bool
{
    $link = site_base() . '/admin/register.php?confirm=' . staff_token('confirm', $u, 3 * 86400);
    return staff_mail((string)$u['email'], 'Подтвердите почту — кабинет сотрудника',
        "Здравствуйте, {$u['name']}!\n\nВы зарегистрировались в кабинете сотрудника НТЦ «Стройстандарт».\n"
        . "Чтобы подтвердить почту, откройте ссылку (действует 3 дня):\n$link\n\n"
        . 'После подтверждения администратор проверит данные и откроет доступ. Если вы не регистрировались — просто удалите это письмо.');
}

function send_reset_mail(array $u): bool
{
    $link = site_base() . '/admin/forgot.php?t=' . staff_token('reset', $u, 3600);
    return staff_mail((string)$u['email'], 'Новый пароль — кабинет сотрудника',
        "Здравствуйте, {$u['name']}!\n\nЧтобы задать новый пароль, откройте ссылку (действует 1 час):\n$link\n\n"
        . 'Если вы не просили сменить пароль — ничего не делайте, старый пароль продолжит работать.');
}

/** Не больше $max попыток в час с одного адреса (файлы в storage/rl). */
function rate_ok(string $what, int $max): bool
{
    $dir = ROOT . '/storage/rl';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $f = $dir . '/' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $what), 0, 24);
    $list = array_filter(array_map('intval', explode(',', (string)@file_get_contents($f))), fn($t) => $t > time() - 3600);
    if (count($list) >= $max) return false;
    $list[] = time();
    @file_put_contents($f, implode(',', $list), LOCK_EX);
    return true;
}

function notify_admins(string $text): void
{
    foreach (q("SELECT id FROM users WHERE (role <> 'staff' OR role IS NULL) AND (status IS NULL OR status = '' OR status = 'active')")->fetchAll(PDO::FETCH_COLUMN) as $id)
        q('INSERT INTO notices (user_id, work_id, text, created_at) VALUES (?,?,?,?)', [(int)$id, 0, $text, now()]);
}

/** Общая шапка страниц входа / регистрации / пароля. */
function auth_page_start(string $title): void
{
    ?><!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> — НТЦ Стройстандарт</title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="/admin/assets/admin.css?v=<?= @filemtime(ROOT . '/admin/assets/admin.css') ?: 1 ?>">
<script>(function(){var t;try{t=localStorage.getItem("nts-theme")}catch(e){}if(t==="dark"||(t!=="light"&&matchMedia("(prefers-color-scheme: dark)").matches))document.documentElement.classList.add("dark")})()</script>
</head><body class="login">
<?php
}

function auth_logo(string $small): string
{
    return '<div class="logo"><svg viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4 89 24 50 44 11 24z" fill="#FFDDBE"/><path d="m38 22 8 7 15-13" fill="none" stroke="#1F2932" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/><g fill="#F47B20"><path d="M11 28 49 48v10L11 38zM11 41 49 61v10L11 51zM11 54 49 74v10L11 64zM11 67 49 87v10L11 77z"/></g><g fill="#DDE3E8"><path d="M51 48 89 28v10L51 58zM51 61 89 41v10L51 71zM51 74 89 54v10L51 84zM51 87 89 67v10L51 97z"/></g></svg><div><small>' . e($small) . '</small><b>СТРОЙСТАНДАРТ</b></div></div>';
}
