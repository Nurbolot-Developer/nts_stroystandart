<?php
/**
 * Сводка: заявки, направления, протоколы и сертификаты в одной таблице — контроль, отчёт и аналитика.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/works.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$base = '/admin/control.php';
$today = date('Y-m-d');

/* ---------- Период и фильтры ---------- */
$presets = [
    'month'   => ['Этот месяц', date('Y-m-01'), $today],
    'pmonth'  => ['Прошлый месяц', date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'quarter' => ['Квартал', date('Y-') . sprintf('%02d', intdiv((int)date('n') - 1, 3) * 3 + 1) . '-01', $today],
    'year'    => ['Год', date('Y-01-01'), $today],
];
$pr = (string)($_GET['pr'] ?? '');
$from = parse_ru_date((string)($_GET['from'] ?? '')) ?: null;
$to = parse_ru_date((string)($_GET['to'] ?? '')) ?: null;
if (!$from && !$to) { $pr = isset($presets[$pr]) ? $pr : 'year'; [, $from, $to] = $presets[$pr]; } else { $pr = ''; $from = $from ?: '2000-01-01'; $to = $to ?: $today; }
if ($from > $to) [$from, $to] = [$to, $from];
$exe = trim((string)($_GET['exe'] ?? ''));
$qs = trim((string)($_GET['q'] ?? ''));
$view = (string)($_GET['v'] ?? '');

/* ---------- Данные ---------- */
$wWhere = ['app_date >= ?', 'app_date <= ?']; $wArgs = [$from, $to];
if ($exe !== '') { $wWhere[] = 'executor = ?'; $wArgs[] = $exe; }
$works = q('SELECT * FROM works WHERE ' . implode(' AND ', $wWhere) . ' ORDER BY ' . num_order('app_no') . ', app_date, id', $wArgs)->fetchAll();
$ids = array_map(fn($w) => (int)$w['id'], $works);
$dirs = []; $prots = [];
if ($ids) {
    $in = implode(',', $ids);
    foreach (q("SELECT * FROM samples WHERE work_id IN ($in) ORDER BY " . num_order('rec_no'))->fetchAll() as $s) $dirs[(int)$s['work_id']][] = $s;
    foreach (q("SELECT * FROM protocols WHERE work_id IN ($in) ORDER BY " . num_order('prot_no'))->fetchAll() as $p) $prots[(int)$p['work_id']][] = $p;
}
$protBySample = [];
foreach ($prots as $list) foreach ($list as $p) if ($p['sample_id']) $protBySample[(int)$p['sample_id']] = $p;

// сводка по каждой заявке
$rows = [];
foreach ($works as $w) {
    $id = (int)$w['id']; $st = (int)$w['stage'];
    $ds = $dirs[$id] ?? []; $ps = $prots[$id] ?? [];
    $cert = $w['cert_no'] ?: (array_values(array_filter(array_column($ps, 'cert_no')))[0] ?? '');
    $lateDirs = array_filter($ds, fn($s) => $s['due_date'] && $s['due_date'] < $today && !isset($protBySample[(int)$s['id']]));
    $late = ($st < 8 && $w['due_date'] && $w['due_date'] < $today) || $lateDirs;
    $lastProt = $ps ? max(array_map(fn($p) => (string)$p['prot_date'], $ps)) : '';
    $end = $st === 8 ? ($w['issued_date'] ?: ($lastProt ?: null)) : $today;   // перенесённые без даты выдачи — по последнему протоколу
    $days = $w['app_date'] && $end ? max(0, (int)round((strtotime($end) - strtotime($w['app_date'])) / 86400)) : null;
    $r = $w + ['_dirs' => $ds, '_prots' => $ps, '_cert' => $cert, '_late' => (bool)$late, '_days' => $days];
    if ($qs !== '') {
        $hay = mb_strtolower(implode(' ', [$w['app_no'], $w['company'], $w['product'], $w['executor'], $cert, ...array_column($ds, 'rec_no'), ...array_column($ps, 'prot_no')]));
        if (!str_contains($hay, mb_strtolower($qs))) continue;
    }
    $rows[] = $r;
}
$all = $rows;
$cnt = ['all' => count($all), 'work' => 0, 'late' => 0, 'done' => 0, 'nodir' => 0];
foreach ($all as $r) {
    if ((int)$r['stage'] === 8) $cnt['done']++; else $cnt['work']++;
    if ($r['_late']) $cnt['late']++;
    if (!$r['_dirs'] && (int)$r['stage'] < 8) $cnt['nodir']++;
}
$rows = array_values(array_filter($all, fn($r) => match ($view) {
    'work' => (int)$r['stage'] < 8, 'late' => $r['_late'], 'done' => (int)$r['stage'] === 8, 'nodir' => !$r['_dirs'] && (int)$r['stage'] < 8, default => true,
}));

// показатели за период (по своим датам каждого журнала)
$nDirs = (int)q('SELECT COUNT(*) FROM samples WHERE rec_date >= ? AND rec_date <= ?', [$from, $to])->fetchColumn();
$nProts = (int)q('SELECT COUNT(*) FROM protocols WHERE prot_date >= ? AND prot_date <= ?', [$from, $to])->fetchColumn();
$certs = [];
foreach (q("SELECT cert_no FROM works WHERE cert_no IS NOT NULL AND cert_no <> '' AND COALESCE(cert_date, issued_date, app_date) >= ? AND COALESCE(cert_date, issued_date, app_date) <= ?", [$from, $to])->fetchAll(PDO::FETCH_COLUMN) as $c) $certs[sample_key($c)] = 1;
foreach (q("SELECT cert_no FROM protocols WHERE cert_no IS NOT NULL AND cert_no <> '' AND prot_date >= ? AND prot_date <= ?", [$from, $to])->fetchAll(PDO::FETCH_COLUMN) as $c) $certs[sample_key($c)] = 1;
foreach (q("SELECT cert_no FROM eo WHERE cert_no IS NOT NULL AND cert_no <> '' AND eo_date >= ? AND eo_date <= ?", [$from, $to])->fetchAll(PDO::FETCH_COLUMN) as $c) $certs[sample_key($c)] = 1;
$nCert = count($certs);
$doneDays = array_filter(array_map(fn($r) => (int)$r['stage'] === 8 ? $r['_days'] : null, $all), fn($x) => $x !== null);
$avgDone = $doneDays ? round(array_sum($doneDays) / count($doneDays)) : null;
$testDays = [];
foreach (q('SELECT received_date, prot_date FROM protocols WHERE prot_date >= ? AND prot_date <= ? AND received_date IS NOT NULL', [$from, $to]) as $p)
    $testDays[] = max(0, (int)round((strtotime($p['prot_date']) - strtotime($p['received_date'])) / 86400));
$avgTest = $testDays ? round(array_sum($testDays) / count($testDays)) : null;

// по месяцам
$months = [];
$m0 = strtotime(substr($from, 0, 7) . '-01'); $m1 = strtotime(substr($to, 0, 7) . '-01');
for ($m = $m0, $i = 0; $m <= $m1 && $i < 36; $m = strtotime('+1 month', $m), $i++) $months[date('Y-m', $m)] = [0, 0, 0];
foreach ([['works', 'app_date', 0], ['samples', 'rec_date', 1], ['protocols', 'prot_date', 2]] as [$t, $c, $k])
    foreach (q("SELECT $c AS d FROM $t WHERE $c >= ? AND $c <= ?", [$from, $to])->fetchAll(PDO::FETCH_COLUMN) as $d)
        if (isset($months[substr((string)$d, 0, 7)])) $months[substr((string)$d, 0, 7)][$k]++;
$mMax = max(1, ...array_values(array_map('max', $months ?: [[0]])));
$mNames = ['', 'янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'];

// по исполнителям и составителям
$byExe = [];
foreach ($all as $r) {
    $k = $r['executor'] ?: '— не указан';
    $byExe[$k] ??= [0, 0, 0];
    $byExe[$k][0]++; if ((int)$r['stage'] === 8) $byExe[$k][1]++; if ($r['_late']) $byExe[$k][2]++;
}
uasort($byExe, fn($a, $b) => $b[0] <=> $a[0]);
$byAuthor = [];
foreach (q('SELECT author FROM protocols WHERE prot_date >= ? AND prot_date <= ?', [$from, $to])->fetchAll(PDO::FETCH_COLUMN) as $a) { $a = $a ?: '— не указан'; $byAuthor[$a] = ($byAuthor[$a] ?? 0) + 1; }
arsort($byAuthor);
$byStage = array_fill(1, 8, 0);
foreach ($all as $r) $byStage[(int)$r['stage']] = ($byStage[(int)$r['stage']] ?? 0) + 1;
$byCo = [];
foreach ($all as $r) if ($r['company']) $byCo[$r['company']] = ($byCo[$r['company']] ?? 0) + 1;
arsort($byCo); $byCo = array_slice($byCo, 0, 8, true);

// требуют внимания: записи без связи
$orphDirs = q("SELECT * FROM samples WHERE (work_id IS NULL OR work_id = 0) AND rec_date >= ? AND rec_date <= ? ORDER BY " . num_order('rec_no') . ' LIMIT 50', [$from, $to])->fetchAll();
$orphProts = q("SELECT * FROM protocols WHERE (sample_id IS NULL OR sample_id = 0) AND prot_date >= ? AND prot_date <= ? ORDER BY " . num_order('prot_no') . ' LIMIT 50', [$from, $to])->fetchAll();
$lateDirs = q("SELECT s.* FROM samples s WHERE s.due_date IS NOT NULL AND s.due_date < ? AND NOT EXISTS (SELECT 1 FROM protocols p WHERE p.sample_id = s.id) AND (s.status IS NULL OR s.status IN ('', 'accepted', 'testing')) ORDER BY s.due_date LIMIT 50", [$today])->fetchAll();
$executors = q("SELECT DISTINCT executor FROM works WHERE executor IS NOT NULL AND executor <> '' ORDER BY executor")->fetchAll(PDO::FETCH_COLUMN);

$link = fn(array $set) => $base . '?' . http_build_query(array_filter(array_merge(['pr' => $pr, 'from' => $pr ? '' : $from, 'to' => $pr ? '' : $to, 'exe' => $exe, 'q' => $qs, 'v' => $view], $set), fn($x) => $x !== '' && $x !== null));

/* ---------- Отчёт в Excel ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="svodka-' . $from . '_' . $to . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['№ заявки', 'Дата регистрации', 'Заявитель', 'Наименование продукции', 'Объём', 'Исполнитель', 'Направления', 'Сроки направлений', 'Протоколы', 'Составители', '№ сертификата', 'Этап', 'Срок выдачи', 'Дней в работе', 'Просрочено'], ';');
    foreach ($rows as $r) fputcsv($out, [$r['app_no'], ru_d($r['app_date']), $r['company'], $r['product'], $r['volume'], $r['executor'],
        implode(', ', array_map(fn($s) => $s['rec_no'] . ' от ' . ru_d($s['rec_date']), $r['_dirs'])), implode(', ', array_map(fn($s) => ru_d($s['due_date']), $r['_dirs'])),
        implode(', ', array_map(fn($p) => $p['prot_no'] . ' от ' . ru_d($p['prot_date']), $r['_prots'])), implode(', ', array_unique(array_filter(array_column($r['_prots'], 'author')))),
        $r['_cert'], WORK_STAGES[(int)$r['stage']]['name'] ?? '', ru_d($r['due_date']), $r['_days'], $r['_late'] ? 'да' : ''], ';');
    exit;
}

// конвейер: сколько заявок сейчас на каждом этапе и сколько из них застряли
$flow = array_fill(1, 7, ['n' => 0, 'stuck' => 0]);
foreach (q('SELECT stage, stage_since, due_date FROM works WHERE stage BETWEEN 1 AND 7')->fetchAll() as $fw) {
    $fs = (int)$fw['stage']; $flow[$fs]['n']++;
    if (stage_days($fw['stage_since']) >= 7 || ($fw['due_date'] && $fw['due_date'] < $today)) $flow[$fs]['stuck']++;
}
$flowTotal = array_sum(array_column($flow, 'n'));
admin_header('Сводка и аналитика', 'control', $user);
$pct = fn($a, $b) => $b ? round($a * 100 / $b) : 0;
?>
<?= journal_tabs('control', (int)substr($to, 0, 4)) ?>
<div class="ph">
  <div><h1>Сводка и аналитика</h1><div class="sub">Заявки, направления, протоколы и сертификаты вместе · <?= e(ru_d($from)) ?> — <?= e(ru_d($to)) ?></div></div>
  <div class="act"><a class="btn" href="javascript:print()">Печать отчёта</a><a class="btn pr" href="<?= e($link(['export' => 'csv'])) ?>">Отчёт в Excel ↓</a></div>
</div>

<?php if ($flowTotal): ?>
<div class="cv" aria-label="Где сейчас заявки">
  <div class="cv-h"><b>Конвейер</b><span>сейчас в работе: <?= $flowTotal ?> · <i class="cv-dot"></i> застряли — ждут 7+ дней или просрочены</span></div>
  <div class="cv-bar"><?php foreach ($flow as $n => $f): if (!$f['n']) continue; ?><span style="flex:<?= $f['n'] ?>;background:<?= e(WORK_STAGES[$n]['color']) ?>" title="<?= e(WORK_STAGES[$n]['name']) ?>: <?= $f['n'] ?>"></span><?php endforeach; ?></div>
  <div class="cv-st">
  <?php foreach ($flow as $n => $f): $href = $n === 5 ? '/admin/certs.php?t=prep' : ($n === 6 ? '/admin/certs.php?t=print' : ($n === 7 ? '/admin/certs.php?t=ready' : '/admin/works.php?v=s' . $n)); ?>
    <a href="<?= e($href) ?>" class="<?= $f['stuck'] ? 'stuck' : '' ?>" style="--c:<?= e(WORK_STAGES[$n]['color']) ?>"><small><?= $n ?>. <?= e(WORK_STAGES[$n]['name']) ?></small><b><?= $f['n'] ?></b><?php if ($f['stuck']): ?><em><?= $f['stuck'] ?> застрял<?= $f['stuck'] === 1 ? 'а' : 'и' ?></em><?php endif; ?></a>
  <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<form class="tools ctl" method="get">
  <div class="seg"><?php foreach ($presets as $k => [$l]): ?><a href="<?= e($base . '?' . http_build_query(array_filter(['pr' => $k, 'exe' => $exe, 'q' => $qs]))) ?>" class="<?= $pr === $k ? 'on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
  <input type="date" name="from" value="<?= e($from) ?>" title="с"><input type="date" name="to" value="<?= e($to) ?>" title="по">
  <select name="exe"><option value="">Все исполнители</option><?php foreach ($executors as $x): ?><option <?= $x === $exe ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select>
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="№ заявки, направления, протокола, компания, продукция…">
  <button class="btn" type="submit">Показать</button>
</form>

<div class="kpi k6">
  <div><span>Заявок</span><b><?= $cnt['all'] ?></b><small><?= $cnt['work'] ?> в работе · <?= $cnt['done'] ?> завершено</small></div>
  <div><span>Направлений</span><b><?= $nDirs ?></b><small>выдано за период</small></div>
  <div><span>Протоколов</span><b><?= $nProts ?></b><small><?= $avgTest !== null ? 'в среднем ' . $avgTest . ' дн. от приёма образцов' : 'оформлено за период' ?></small></div>
  <div><span>Сертификатов</span><b><?= $nCert ?></b><small><?= $avgDone !== null ? 'в среднем ' . $avgDone . ' дн. от заявки до завершения' : 'оформлено за период' ?></small></div>
  <div class="<?= $cnt['late'] ? 'warn bad' : '' ?>"><span>Просрочено</span><b><?= $cnt['late'] ?></b><small><?= $pct($cnt['late'], max(1, $cnt['work'])) ?>% заявок в работе</small></div>
  <div><span>Выполнено в срок</span><b><?= $pct($cnt['all'] - $cnt['late'], $cnt['all']) ?>%</b><small>заявок без просрочки</small></div>
</div>

<div class="ana">
  <div class="card pad">
    <h3>По месяцам</h3>
    <div class="legend"><span><i class="c0"></i>Заявки</span><span><i class="c1"></i>Направления</span><span><i class="c2"></i>Протоколы</span></div>
    <div class="mbars">
      <?php foreach ($months as $ym => $v): ?><div class="mb" title="<?= e($mNames[(int)substr($ym, 5)] . ' ' . substr($ym, 0, 4)) ?>: заявок <?= $v[0] ?>, направлений <?= $v[1] ?>, протоколов <?= $v[2] ?>">
        <div class="cols"><?php foreach ($v as $k => $n): ?><i class="c<?= $k ?>" style="height:<?= round($n * 100 / $mMax) ?>%"><?= $n ? '<em>' . $n . '</em>' : '' ?></i><?php endforeach; ?></div>
        <small><?= $mNames[(int)substr($ym, 5)] ?></small></div><?php endforeach; ?>
    </div>
  </div>
  <div class="card pad">
    <h3>Где сейчас заявки</h3>
    <?php $sMax = max(1, ...array_values($byStage)); foreach (WORK_STAGES as $n => $s): ?>
      <a class="hbar" href="/admin/works.php?v=s<?= $n ?>"><span><?= e($s['name']) ?></span><b style="--w:<?= round(($byStage[$n] ?? 0) * 100 / $sMax) ?>%;--c:<?= $s['color'] ?>"></b><em><?= $byStage[$n] ?? 0 ?></em></a>
    <?php endforeach; ?>
  </div>
  <div class="card pad">
    <h3>Исполнители</h3>
    <table class="mini"><thead><tr><th></th><th>Заявок</th><th>Завершено</th><th>Просрочено</th></tr></thead><tbody>
    <?php foreach ($byExe as $k => [$n, $d, $l]): ?><tr><td><a href="<?= e($link(['exe' => str_starts_with($k, '—') ? '' : $k])) ?>"><?= e($k) ?></a></td><td><?= $n ?></td><td><?= $d ?> <small><?= $pct($d, $n) ?>%</small></td><td class="<?= $l ? 'r' : '' ?>"><?= $l ?: '—' ?></td></tr><?php endforeach; ?>
    <?php if (!$byExe): ?><tr><td colspan="4" class="mut">Нет данных</td></tr><?php endif; ?>
    </tbody></table>
    <h3 style="margin-top:16px">Составители протоколов</h3>
    <?php $aMax = max(1, ...array_values($byAuthor ?: [0])); foreach ($byAuthor as $a => $n): ?><div class="hbar"><span><?= e($a) ?></span><b style="--w:<?= round($n * 100 / $aMax) ?>%;--c:var(--green)"></b><em><?= $n ?></em></div><?php endforeach; ?>
    <?php if (!$byAuthor): ?><p class="mut" style="margin:0">Нет протоколов за период</p><?php endif; ?>
  </div>
  <div class="card pad">
    <h3>Заявители</h3>
    <?php $cMax = max(1, ...array_values($byCo ?: [0])); foreach ($byCo as $co => $n): ?><a class="hbar" href="<?= e($link(['q' => $co])) ?>"><span><?= e(mb_strimwidth($co, 0, 34, '…')) ?></span><b style="--w:<?= round($n * 100 / $cMax) ?>%;--c:var(--orange)"></b><em><?= $n ?></em></a><?php endforeach; ?>
    <?php if (!$byCo): ?><p class="mut" style="margin:0">Нет данных</p><?php endif; ?>
  </div>
</div>

<?php if ($lateDirs || $orphDirs || $orphProts): ?>
<div class="card pad attn">
  <h3>Требуют внимания</h3>
  <div class="attg">
    <?php if ($lateDirs): ?><div><b class="r">Срок направления прошёл, протокола нет · <?= count($lateDirs) ?></b>
      <?php foreach ($lateDirs as $s): ?><a href="/admin/samples.php?id=<?= (int)$s['id'] ?>"><span class="chipn">Н <?= e($s['rec_no']) ?></span><?= e(mb_strimwidth((string)($s['company'] ?: $s['product']), 0, 40, '…')) ?><small class="r">срок <?= e(ru_d($s['due_date'])) ?>, просрочено на <?= (int)round((strtotime($today) - strtotime($s['due_date'])) / 86400) ?> дн.</small></a><?php endforeach; ?></div><?php endif; ?>
    <?php if ($orphDirs): ?><div><b>Направления без заявки · <?= count($orphDirs) ?></b>
      <?php foreach ($orphDirs as $s): ?><a href="/admin/samples.php?id=<?= (int)$s['id'] ?>"><span class="chipn">Н <?= e($s['rec_no']) ?></span><?= e(mb_strimwidth((string)($s['company'] ?: $s['product']), 0, 40, '…')) ?><small><?= $s['app_no'] ? 'заявки № ' . e($s['app_no']) . ' нет в журнале' : 'не указан № заявки' ?></small></a><?php endforeach; ?></div><?php endif; ?>
    <?php if ($orphProts): ?><div><b>Протоколы без направления · <?= count($orphProts) ?></b>
      <?php foreach ($orphProts as $p): ?><a href="/admin/protocols.php?id=<?= (int)$p['id'] ?>"><span class="chipn p">П <?= e(preg_replace('/\D.*$/u', '', (string)$p['prot_no']) ?: $p['prot_no']) ?></span><?= e(mb_strimwidth((string)($p['company'] ?: $p['product']), 0, 40, '…')) ?><small><?= $p['dir_no'] ? 'направления № ' . e($p['dir_no']) . ' нет в журнале' : 'не указан № направления' ?></small></a><?php endforeach; ?></div><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="tabs" style="margin-top:20px">
  <?php foreach (['' => ['Все', 'all'], 'work' => ['В работе', 'work'], 'late' => ['Просрочено', 'late'], 'nodir' => ['Ждут направления', 'nodir'], 'done' => ['Завершено', 'done']] as $k => [$l, $c]): ?>
    <a href="<?= e($link(['v' => $k])) ?>" class="<?= $view === $k ? 'on' : '' ?>"><?= $k === 'late' ? '<i style="background:var(--red)"></i>' : '' ?><?= e($l) ?> <em><?= $cnt[$c] ?></em></a>
  <?php endforeach; ?>
</div>
<div class="tbl journal one">
<?php if (!$rows): ?><div class="empty">За выбранный период ничего нет.</div><?php else: ?>
  <table>
    <thead>
      <tr class="grp"><th colspan="3">Заявка</th><th>Направления</th><th>Протоколы</th><th colspan="3">Сертификат и контроль</th></tr>
      <tr><th>№</th><th>Дата</th><th>Заявитель · продукция</th><th>№ · срок</th><th>№ · дата · составитель</th><th>Сертификат</th><th>Этап</th><th>Срок выдачи</th></tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r): $st = (int)$r['stage']; $u = '/admin/works.php?id=' . (int)$r['id']; $wl = $st < 8 && $r['due_date'] && $r['due_date'] < $today; ?>
      <tr class="<?= $r['_late'] ? 'late' : '' ?>">
        <td><a class="t no" href="<?= e($u) ?>"><?= e($r['app_no'] ?: '—') ?></a></td>
        <td class="mut"><?= e(ru_d($r['app_date'])) ?></td>
        <td class="co"><b><?= e($r['company'] ?: '—') ?></b><small><?= e(mb_strimwidth((string)$r['product'], 0, 80, '…')) ?><?= $r['volume'] ? ' · ' . e($r['volume']) : '' ?></small><?= $r['executor'] ? '<small class="exe">👤 ' . e($r['executor']) . '</small>' : '' ?></td>
        <td class="lnk"><?php foreach ($r['_dirs'] as $s): $done = isset($protBySample[(int)$s['id']]); ?><a href="/admin/samples.php?id=<?= (int)$s['id'] ?>"><span class="chipn">Н <?= e($s['rec_no']) ?></span><?= $s['due_date'] ? due_cell($s['due_date'], $done) : '<small class="mut">' . e(ru_d($s['rec_date'])) . '</small>' ?></a><?php endforeach; ?><?= !$r['_dirs'] ? '<span class="mut">—</span>' : '' ?></td>
        <td class="lnk"><?php foreach ($r['_prots'] as $p): ?><a href="/admin/protocols.php?id=<?= (int)$p['id'] ?>"><span class="chipn p" title="№ <?= e($p['prot_no']) ?>">П <?= e(preg_replace('/\D.*$/u', '', (string)$p['prot_no']) ?: $p['prot_no']) ?></span><small><?= e(ru_d($p['prot_date'])) ?><?= $p['author'] ? ' · ' . e($p['author']) : '' ?></small></a><?php endforeach; ?><?= !$r['_prots'] ? '<span class="mut">—</span>' : '' ?></td>
        <td class="num"><?= $r['_cert'] ? e($r['_cert']) . ($r['cert_date'] ? '<small>' . e(ru_d($r['cert_date'])) . '</small>' : '') : '<span class="mut">—</span>' ?></td>
        <td><?= work_stage_pill($st) ?></td>
        <td class="due<?= $wl ? ' r' : '' ?>"><?= $st === 8 ? ($r['issued_date'] ? '✓ ' . e(ru_d($r['issued_date'])) : '✓') : ($r['due_date'] ? e(ru_d($r['due_date'])) . ($wl ? '<small>просрочено</small>' : '') : '—') ?><?= $r['_days'] !== null ? '<small>' . $r['_days'] . ' дн. ' . ($st === 8 ? 'всего' : 'в работе') . '</small>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php admin_footer();
