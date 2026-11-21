<?php
declare(strict_types=1);

function admin_header(string $title, string $active, array $user): void
{
    $badges = [
        'requests' => (int)q("SELECT COUNT(*) FROM requests WHERE status = 'new'")->fetchColumn(),
        'cert'     => (int)q("SELECT COUNT(*) FROM cert_requests WHERE status = 'new'")->fetchColumn(),
    ];
    $nav = [
        'dash'      => ['/admin/', 'Обзор', '<path d="M3 13h8V3H3zM13 21h8V11h-8zM3 21h8v-6H3zM13 3v6h8V3z"/>'],
        'requests'  => ['/admin/requests.php', 'Заявки', '<path d="M4 4h16v16H4z"/><path d="M4 9h16M9 14h6"/>'],
        'cert'      => ['/admin/certification.php', 'Сертификация', '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5"/><path d="m9 14 2 2 4-4"/>'],
        'services'  => ['/admin/content.php?e=services', 'Услуги', '<path d="M12 2 21 7v10l-9 5-9-5V7z"/><path d="M3 7l9 5 9-5M12 12v10"/>'],
        'news'      => ['/admin/content.php?e=news', 'Новости', '<path d="M4 4h13v16H6a2 2 0 0 1-2-2zM17 8h3v10a2 2 0 0 1-2 2"/><path d="M8 8h5M8 12h5M8 16h3"/>'],
        'team'      => ['/admin/content.php?e=team', 'Команда', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><circle cx="17" cy="9" r="2.5"/><path d="M17 14c2.3 0 4 1.5 4.5 4.5"/>'],
        'certificates' => ['/admin/content.php?e=certificates', 'Аттестаты', '<circle cx="12" cy="9" r="6"/><path d="M8.5 14 7 22l5-3 5 3-1.5-8"/>'],
        'scope'     => ['/admin/content.php?e=scope', 'Область аккредитации', '<path d="M9 6h11M9 12h11M9 18h11"/><path d="m3.5 6 1 1 2-2M3.5 12l1 1 2-2M3.5 18l1 1 2-2"/>'],
        'documents' => ['/admin/content.php?e=documents', 'Документы', '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5M9 13h8M9 17h6"/>'],
        'settings'  => ['/admin/settings.php', 'Настройки', '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'],
        'update'    => ['/admin/update.php', 'Обновление сайта', '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>'],
        'users'     => ['/admin/users.php', 'Пользователи', '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>'],
    ];
    $v = @filemtime(__DIR__ . '/assets/admin.css') ?: 1;
    ?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> — Админ-панель НТЦ Стройстандарт</title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/admin/assets/admin.css?v=<?= $v ?>">
</head>
<body>
<aside class="side">
  <a class="logo" href="/admin/">
    <svg viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4 89 24 50 44 11 24z" fill="#FFDDBE"/><path d="m38 22 8 7 15-13" fill="none" stroke="#1F2932" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/><g fill="#F47B20"><path d="M11 28 49 48v10L11 38zM11 41 49 61v10L11 51zM11 54 49 74v10L11 64zM11 67 49 87v10L11 77z"/></g><g fill="#fff"><path d="M51 48 89 28v10L51 58zM51 61 89 41v10L51 71zM51 74 89 54v10L51 84zM51 87 89 67v10L51 97z"/></g></svg>
    <span><small>АДМИН-ПАНЕЛЬ</small><b>СТРОЙСТАНДАРТ</b></span>
  </a>
  <nav>
    <?php foreach ($nav as $k => [$href, $label, $icon]): ?>
      <a href="<?= $href ?>" class="<?= $k === $active ? 'on' : '' ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icon ?></svg><?= e($label) ?><?php if (!empty($badges[$k])): ?><em><?= $badges[$k] ?></em><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="me">
    <a href="/" target="_blank" class="site">Открыть сайт ↗</a>
    <div><b><?= e($user['name'] ?: $user['login']) ?></b><a href="/admin/logout.php">Выйти</a></div>
  </div>
</aside>
<main class="main">
<?php if ($m = flash()): ?><div class="flash"><?= e($m) ?></div><?php endif; ?>
<?php
}

function admin_footer(): void
{
    echo "</main>\n</body>\n</html>\n";
}

function money(?float $v): string { return $v === null ? '—' : number_format($v, 0, ',', ' ') . ' сом'; }

function ago(string $dt): string
{
    $s = time() - strtotime($dt);
    if ($s < 60) return 'только что';
    if ($s < 3600) return intdiv($s, 60) . ' мин назад';
    if ($s < 86400) return intdiv($s, 3600) . ' ч назад';
    return date('d.m.Y H:i', strtotime($dt));
}

function status_pill(string $st): string
{
    [$l, $c] = STATUSES[$st] ?? [$st, '#999'];
    return '<span class="pill" style="--c:' . $c . '">' . e($l) . '</span>';
}
