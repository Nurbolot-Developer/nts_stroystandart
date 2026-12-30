<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/works.php';

function admin_header(string $title, string $active, array $user): void
{
    if (function_exists('import_web_requests')) import_web_requests();   // заявки с сайта сразу попадают в журнал
    $badges = [
        'requests' => (int)q("SELECT COUNT(*) FROM requests WHERE status = 'new'")->fetchColumn(),
        'cert'     => (int)q("SELECT COUNT(*) FROM cert_requests WHERE status = 'new'")->fetchColumn(),
        'samples'  => (int)q("SELECT COUNT(*) FROM samples WHERE status IN ('accepted', 'testing') AND rec_date >= ?", [date('Y-m-d', strtotime('-30 days'))])->fetchColumn(),
        'notices'  => (int)q('SELECT COUNT(*) FROM notices WHERE user_id = ? AND read_at IS NULL', [(int)$user['id']])->fetchColumn(),
    ];
    $myStages = array_filter(array_map('intval', explode(',', (string)($user['stages'] ?? ''))));
    $badges['works'] = (int)q('SELECT COUNT(*) FROM works WHERE stage IN (' . ($myStages ? implode(',', $myStages) : (is_staff($user) ? '0' : '1')) . ')')->fetchColumn();
    $mineCert = array_values(array_intersect($myStages, [5, 6]));
    if (!is_staff($user)) $mineCert[] = 7;   // выдача — администратор
    $badges['certs'] = $mineCert ? (int)q('SELECT COUNT(*) FROM works WHERE stage IN (' . implode(',', $mineCert) . ')')->fetchColumn() : 0;
    $badges['today'] = count(my_tasks($user));
    $nav = [
        'today'     => ['/admin/today.php', 'Мои дела', '<path d="M9 11l3 3 8-8"/><path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/>'],
        'dash'      => ['/admin/', 'Обзор', '<path d="M3 13h8V3H3zM13 21h8V11h-8zM3 21h8v-6H3zM13 3v6h8V3z"/>'],
        'requests'  => ['/admin/requests.php', 'Онлайн-заявки', '<path d="M4 4h16v16H4z"/><path d="M4 9h16M9 14h6"/>'],
        'control'   => ['/admin/control.php', 'Сводка и аналитика', '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>'],
        'works'     => ['/admin/works.php', 'Журнал заявок', '<path d="M3 5h4v14H3zM10 5h4v9h-4zM17 5h4v5h-4z"/>'],
        'samples'   => ['/admin/samples.php', 'Журнал направлений', '<path d="M9 3h6M10 3v6L4.5 18.5A2 2 0 0 0 6.2 21h11.6a2 2 0 0 0 1.7-2.5L14 9V3"/><path d="M7 15h10"/>'],
        'protocols' => ['/admin/protocols.php', 'Журнал протоколов', '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h5"/>'],
        'certs'     => ['/admin/certs.php', 'Сертификаты', '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M7 9h10M7 13h6"/><path d="m14 17 1 4 2-1.5 2 1.5 1-4"/>'],
        'eo'        => ['/admin/eo.php', 'Единое окно', '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>'],
        'notices'   => ['/admin/notices.php', 'Уведомления', '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>'],
        'cert'      => ['/admin/certification.php', 'Сертификация', '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5"/><path d="m9 14 2 2 4-4"/>'],
        'services'  => ['/admin/content.php?e=services', 'Услуги', '<path d="M12 2 21 7v10l-9 5-9-5V7z"/><path d="M3 7l9 5 9-5M12 12v10"/>'],
        'news'      => ['/admin/content.php?e=news', 'Новости', '<path d="M4 4h13v16H6a2 2 0 0 1-2-2zM17 8h3v10a2 2 0 0 1-2 2"/><path d="M8 8h5M8 12h5M8 16h3"/>'],
        'team'      => ['/admin/content.php?e=team', 'Команда', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><circle cx="17" cy="9" r="2.5"/><path d="M17 14c2.3 0 4 1.5 4.5 4.5"/>'],
        'certificates' => ['/admin/content.php?e=certificates', 'Аттестаты', '<circle cx="12" cy="9" r="6"/><path d="M8.5 14 7 22l5-3 5 3-1.5-8"/>'],
        'scope'     => ['/admin/content.php?e=scope', 'Область аккредитации', '<path d="M9 6h11M9 12h11M9 18h11"/><path d="m3.5 6 1 1 2-2M3.5 12l1 1 2-2M3.5 18l1 1 2-2"/>'],
        'documents' => ['/admin/content.php?e=documents', 'Документы', '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5M9 13h8M9 17h6"/>'],
        'settings'  => ['/admin/settings.php', 'Настройки', '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'],
        'update'    => ['/admin/update.php', 'Обновление сайта', '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>'],
        'profile'   => ['/admin/profile.php', 'Мой профиль', '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/><path d="m16 4 1.5 1.5L20 3"/>'],
        'users'     => ['/admin/users.php', 'Пользователи', '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>'],
    ];
    $staff = is_staff($user);
    if ($staff) $nav = array_intersect_key($nav, ['today' => 1, 'profile' => 1, 'control' => 1, 'works' => 1, 'samples' => 1, 'protocols' => 1, 'certs' => 1, 'eo' => 1, 'notices' => 1]);
    $v = @filemtime(__DIR__ . '/assets/admin.css') ?: 1;
    ?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> — <?= $staff ? 'Кабинет' : 'Админ-панель' ?> НТЦ Стройстандарт</title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<meta name="theme-color" content="#F2F2F7">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="/admin/assets/admin.css?v=<?= $v ?>">
<script>/* тема: авто (как в системе) / светлая / тёмная */(function(){var t;try{t=localStorage.getItem("nts-theme")}catch(e){}var m=matchMedia("(prefers-color-scheme: dark)"),d=document.documentElement;function a(){var k=t==="dark"||(t!=="light"&&m.matches);d.classList.toggle("dark",k);var c=document.querySelector('meta[name=theme-color]');if(c)c.content=k?"#000000":"#F2F2F7"}a();m.addEventListener&&m.addEventListener("change",a);window.ntsTheme=function(v){t=v;try{v==="auto"?localStorage.removeItem("nts-theme"):localStorage.setItem("nts-theme",v)}catch(e){}a();document.querySelectorAll(".themesw button").forEach(function(b){b.classList.toggle("on",b.value===(t||"auto"))})};window.ntsThemeNow=function(){return t||"auto"}})()</script>
</head>
<body>
<aside class="side">
  <a class="logo" href="<?= $staff ? '/admin/today.php' : '/admin/' ?>">
    <svg viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4 89 24 50 44 11 24z" fill="#FFDDBE"/><path d="m38 22 8 7 15-13" fill="none" stroke="#1F2932" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/><g fill="#F47B20"><path d="M11 28 49 48v10L11 38zM11 41 49 61v10L11 51zM11 54 49 74v10L11 64zM11 67 49 87v10L11 77z"/></g><g fill="#fff"><path d="M51 48 89 28v10L51 58zM51 61 89 41v10L51 71zM51 74 89 54v10L51 84zM51 87 89 67v10L51 97z"/></g></svg>
    <span><small><?= $staff ? 'ЛИЧНЫЙ КАБИНЕТ' : 'АДМИН-ПАНЕЛЬ' ?></small><b>СТРОЙСТАНДАРТ</b></span>
  </a>
  <form class="gsearch" action="/admin/search.php" method="get" role="search" autocomplete="off">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input id="gq" name="q" placeholder="Поиск по номеру, компании…" aria-label="Поиск по всем журналам" value="<?= e($active === '' && isset($_GET['q']) ? (string)$_GET['q'] : '') ?>"><kbd>Ctrl K</kbd>
  </form>
  <div id="gdrop" class="gdrop" hidden></div>
  <nav>
    <?php foreach ($nav as $k => [$href, $label, $icon]): ?>
      <a href="<?= $href ?>" class="<?= $k === $active ? 'on' : '' ?>"<?= $k === 'notices' ? ' id="nav-notices"' : '' ?>><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icon ?></svg><?= e($label) ?><?php if (!empty($badges[$k])): ?><em><?= $badges[$k] ?></em><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="me">
    <div class="themesw" role="group" aria-label="Тема оформления"><button type="button" value="auto" onclick="ntsTheme('auto')" title="Как в системе: днём светлая, вечером тёмная">Авто</button><button type="button" value="light" onclick="ntsTheme('light')">☀︎</button><button type="button" value="dark" onclick="ntsTheme('dark')">☾</button></div>
    <script>document.querySelectorAll('.themesw button').forEach(function(b){b.classList.toggle('on',b.value===ntsThemeNow())})</script>
    <a href="/" target="_blank" class="site">Открыть сайт ↗</a>
    <div><a class="me-pf" href="/admin/profile.php" title="Мой профиль"><b><?= e($user['name'] ?: $user['login']) ?></b><small><?= e($user['position'] ?? '' ?: 'Мой профиль') ?></small></a><a href="/admin/logout.php">Выйти</a></div>
  </div>
</aside>
<script>
(function(){var t=document.title.replace(/^\(\d+\)\s*/,'');
function upd(n){var a=document.getElementById('nav-notices');if(!a)return;var em=a.querySelector('em');
  if(n>0){if(!em){em=document.createElement('em');a.appendChild(em)}em.textContent=n;document.title='('+n+') '+t}else{if(em)em.remove();document.title=t}}
upd(<?= (int)$badges['notices'] ?>);
setInterval(function(){fetch('/admin/notices.php?count=1',{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){upd(j.n|0)}).catch(function(){})},60000);
})();
</script>
<script>
(function(){var i=document.getElementById('gq'),d=document.getElementById('gdrop'),tm,cur=-1,last='';
function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function links(){return d.querySelectorAll('a.gi')}
function sel(n){var l=links();if(!l.length)return;cur=(n+l.length)%l.length;[].forEach.call(l,function(a,k){a.classList.toggle('on',k===cur)});l[cur].scrollIntoView({block:'nearest'})}
function show(j){cur=-1;var h='';if(j.alt)h+='<div class="galt">Раскладка исправлена: «'+esc(j.alt)+'»</div>';
  j.groups.forEach(function(g){h+='<div class="gg">'+esc(g.label)+'</div>';g.items.forEach(function(x){
    h+='<a class="gi" href="'+esc(x.url)+'"><span class="st t'+esc(x.type)+'">'+esc(x.type)+'</span><span class="gn"><b>№ '+esc(x.no)+'</b><small>'+esc(x.date_ru)+'</small></span><span class="gt"><b>'+esc(x.title||'—')+'</b><small>'+esc(x.sub)+(x.extra?' · '+esc(x.extra):'')+'</small></span><span class="pill" style="--c:'+esc(x.tagc)+'">'+esc(x.tag)+'</span></a>'})});
  if(!j.groups.length)h+='<div class="gnone">Ничего не найдено по «'+esc(j.q)+'»</div>';
  h+='<a class="gall" href="/admin/search.php?q='+encodeURIComponent(j.q)+'">Все результаты и подсказки по поиску →</a>';
  d.innerHTML=h;d.hidden=false}
function run(){var v=i.value.trim();if(v===last)return;last=v;if(!v){d.hidden=true;return}
  fetch('/admin/search.php?json=1&q='+encodeURIComponent(v),{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(j.q===i.value.trim())show(j)}).catch(function(){})}
i.addEventListener('input',function(){clearTimeout(tm);tm=setTimeout(run,180)});
i.addEventListener('focus',function(){if(i.value.trim()&&d.innerHTML)d.hidden=false});
i.addEventListener('keydown',function(e){if(e.key==='ArrowDown'){e.preventDefault();sel(cur+1)}else if(e.key==='ArrowUp'){e.preventDefault();sel(cur-1)}
  else if(e.key==='Enter'&&cur>=0){e.preventDefault();location.href=links()[cur].href}else if(e.key==='Escape'){d.hidden=true;i.blur()}});
document.addEventListener('click',function(e){if(!d.contains(e.target)&&e.target!==i)d.hidden=true});
document.addEventListener('keydown',function(e){var t=e.target.tagName;if((e.ctrlKey||e.metaKey)&&(e.key==='k'||e.key==='K'||e.key==='л'||e.key==='Л')||(e.key==='/'&&!/INPUT|TEXTAREA|SELECT/.test(t)&&!e.target.isContentEditable)){e.preventDefault();i.focus();i.select()}});
})();
</script>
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
