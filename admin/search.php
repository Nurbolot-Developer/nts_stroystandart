<?php
/**
 * Умный поиск по всем разделам: живые подсказки (JSON) и полная страница результатов.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/search.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$q = trim((string)($_GET['q'] ?? ''));
$admin = !is_staff($user);
const SEARCH_GROUPS = ['works' => 'Заявки', 'samples' => 'Направления', 'protocols' => 'Протоколы', 'eo' => 'Единое окно', 'requests' => 'С сайта'];

if (isset($_GET['json'])) {
    header('Content-Type: application/json; charset=utf-8');
    [$res, $alt] = $q === '' ? [[], null] : smart_search($q, $admin, 5);
    $groups = [];
    foreach (SEARCH_GROUPS as $k => $l) if (!empty($res[$k])) $groups[] = ['label' => $l, 'items' => array_map(fn($x) => $x + ['date_ru' => ru_d($x['date'])], $res[$k])];
    echo json_encode(['q' => $q, 'alt' => $alt, 'groups' => $groups], JSON_UNESCAPED_UNICODE);
    exit;
}

[$res, $alt] = $q === '' ? [array_fill_keys(array_keys(SEARCH_GROUPS), []), null] : smart_search($q, $admin, 30);
$total = array_sum(array_map('count', $res));
admin_header('Поиск' . ($q !== '' ? ': ' . $q : ''), '', $user);
?>
<div class="ph"><div><h1>Поиск по всем журналам</h1><div class="sub">Заявки, направления, протоколы, сертификаты<?= $admin ? ' и заявки с сайта' : '' ?></div></div></div>
<form method="get" class="bigsearch"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Например: 758, Н 1205, П 672, KG 417, Ош Бетон, 18.08.2026" autofocus><button class="btn pr">Найти</button></form>
<div class="shelp">
  <b>Как искать:</b>
  <span><code>758</code> — номер в любом журнале</span><span><code>Н 1205</code> — направление</span><span><code>П 672</code> — протокол</span><span><code>З 758</code> — заявка</span>
  <span><code>KG 417</code> — сертификат</span><span><code>ош бетон</code> — компания без кавычек и «ОсОО»</span><span><code>18.08</code> — по дате</span><span><code>кирпич диана</code> — несколько слов сразу</span>
  <span>Набрали в английской раскладке (<code>ji ,tnjy</code> вместо «ош бетон») — поиск поймёт сам.</span>
  <span>Открыть поиск с любой страницы: <kbd>Ctrl</kbd>+<kbd>K</kbd> или <kbd>/</kbd></span>
</div>
<?php if ($alt): ?><div class="flash" style="margin-top:14px">Показаны результаты для «<?= e($alt) ?>» — запрос был набран в английской раскладке.</div><?php endif; ?>
<?php if ($q !== ''): ?>
  <h2 style="margin:22px 0 12px">Найдено: <?= $total ?></h2>
  <?php if (!$total): ?><div class="empty card" style="padding:30px">Ничего не найдено. Попробуйте только номер или одно слово из названия компании.</div><?php endif; ?>
  <?php foreach (SEARCH_GROUPS as $k => $l): if (empty($res[$k])) continue; ?>
    <div class="sgroup"><h3><?= e($l) ?> <em><?= count($res[$k]) ?></em></h3>
    <?php foreach ($res[$k] as $x): ?>
      <a class="sres" href="<?= e($x['url']) ?>"><span class="st t<?= e($x['type']) ?>"><?= e($x['type']) ?></span>
        <span class="sno"><b>№ <?= e($x['no']) ?></b><small><?= e(ru_d($x['date'])) ?></small></span>
        <span class="stx"><b><?= e($x['title'] ?: '—') ?></b><small><?= e($x['sub']) ?></small></span>
        <span class="sex"><?= e($x['extra']) ?></span>
        <span class="pill" style="--c:<?= e($x['tagc']) ?>"><?= e($x['tag']) ?></span></a>
    <?php endforeach; ?></div>
  <?php endforeach; ?>
<?php endif; ?>
<?php admin_footer();
