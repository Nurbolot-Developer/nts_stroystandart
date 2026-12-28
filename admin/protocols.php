<?php
/**
 * Журнал протоколов испытаний: свой порядковый номер, связь с направлением и заявкой.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/search.php';
require __DIR__ . '/../includes/tracking.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$me = $user['name'] ?: $user['login'];
$isAdmin = !is_staff($user);
$base = '/admin/protocols.php';

const PROT_STATUSES = ['ready' => ['Готов', '#F47B20'], 'issued' => ['Выдан', '#27AE60']];
const CERT_STATUSES = ['' => '—', 'process' => 'Оформляется', 'issued' => 'Выдан'];

if (isset($_GET['check'])) {
    header('Content-Type: application/json; charset=utf-8');
    $f = (string)($_GET['f'] ?? '');
    $y = (int)($_GET['year'] ?? 0) ?: (int)date('Y');
    if ($f === 'dir') {
        $s = q('SELECT id, rec_no, rec_date, product, company, app_no FROM samples WHERE year = ? AND rec_key = ? LIMIT 1', [$y, sample_key((string)($_GET['v'] ?? ''))])->fetch()
          ?: q('SELECT id, rec_no, rec_date, product, company, app_no FROM samples WHERE rec_key = ? ORDER BY year DESC LIMIT 1', [sample_key((string)($_GET['v'] ?? ''))])->fetch();
        $has = $s ? q('SELECT prot_no FROM protocols WHERE sample_id = ? AND id <> ? LIMIT 1', [$s['id'], (int)($_GET['id'] ?? 0)])->fetchColumn() : false;
        if ($has && $s) $s['company'] = '⚠ уже есть протокол № ' . $has . ' · ' . $s['company'];
        echo json_encode($s ? ['ok' => true, 'found' => $s + ['rec_date_ru' => ru_d($s['rec_date'])]] : ['ok' => false, 'msg' => 'Направления с таким номером нет в журнале направлений'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $msg = protocol_taken((string)($_GET['v'] ?? ''), $y, (int)($_GET['id'] ?? 0));
    echo json_encode($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

$F = ['prot_no' => '№ протокола', 'prot_date' => 'Дата выдачи протокола', 'dir_no' => '№ направления', 'app_no' => '№ заявки', 'author' => 'Составитель протокола',
      'product' => 'Наименование продукции', 'received_date' => 'Дата приёма', 'passed_by' => 'Передал(а)', 'status' => 'Статус',
      'cert_no' => '№ сертификата соответствия', 'company' => 'Наименование компании', 'cert_status' => 'Статус сертификата', 'note' => 'Примечание'];
$dates = ['prot_date', 'received_date'];
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $row = $id ? q('SELECT * FROM protocols WHERE id = ?', [$id])->fetch() : null;
    if ($id && !$row) redirect($base);
    if (($_POST['action'] ?? '') === 'delete' && $row) {
        if (!$isAdmin) { http_response_code(403); exit('Удалять может только администратор.'); }
        q('DELETE FROM protocols WHERE id = ?', [$id]);
        if ($row['sample_id']) q("UPDATE samples SET prot_no = NULL, prot_key = NULL, prot_date = NULL WHERE id = ? AND prot_key = ?", [$row['sample_id'], $row['prot_key']]);
        flash('Протокол № ' . $row['prot_no'] . ' удалён');
        redirect($base);
    }
    $d = [];
    foreach ($F as $k => $l) {
        $v = trim(str_replace("\r", '', (string)($_POST[$k] ?? '')));
        if (in_array($k, $dates, true)) $v = parse_ru_date($v) ?? '';
        if ($k === 'status' && !isset(PROT_STATUSES[$v])) $v = 'ready';
        if ($k === 'cert_status' && !isset(CERT_STATUSES[$v])) $v = '';
        if ($k === 'prot_no') $v = trim(preg_replace('/^№\s*/u', '', $v));
        $d[$k] = $v === '' ? null : $v;
    }
    if (!$d['prot_no']) $errors[] = 'Укажите № протокола.';
    if (!$d['prot_date']) $errors[] = 'Укажите дату протокола.';
    $d['year'] = $d['prot_date'] ? (int)substr($d['prot_date'], 0, 4) : (int)date('Y');
    $d['prot_key'] = sample_key($d['prot_no']);
    if ($d['prot_no'] && ($m = protocol_taken($d['prot_no'], $d['year'], $id))) $errors[] = $m;
    // направление и заявка по номерам
    $smp = null;
    if ($d['dir_no']) {
        $smp = q('SELECT * FROM samples WHERE rec_key = ? ORDER BY (year = ?) DESC, year DESC LIMIT 1', [sample_key($d['dir_no']), $d['year']])->fetch() ?: null;
        if (!$smp) $errors[] = 'Направления № ' . $d['dir_no'] . ' нет в журнале направлений.';
    }
    $d['sample_id'] = $smp ? (int)$smp['id'] : 0;
    $other = $smp ? q('SELECT prot_no FROM protocols WHERE sample_id = ? AND id <> ? LIMIT 1', [$smp['id'], $id])->fetchColumn() : false;
    if ($smp) {
        $d['app_no'] = $d['app_no'] ?: $smp['app_no'];
        $d['product'] = $d['product'] ?: $smp['product'];
        $d['received_date'] = $d['received_date'] ?: $smp['rec_date'];
        $d['company'] = $d['company'] ?: $smp['company'];
    }
    $wk = $smp && $smp['work_id'] ? q('SELECT * FROM works WHERE id = ?', [$smp['work_id']])->fetch() : ($d['app_no'] ? find_work_by_no($d['app_no']) : null);
    $d['work_id'] = $wk ? (int)$wk['id'] : 0;
    if ($wk) $d['company'] = $d['company'] ?: $wk['company'];

    if (!$errors) {
        $d['updated_by'] = $me; $d['updated_at'] = now();
        try {
            if ($row) {
                q('UPDATE protocols SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($d))) . ' WHERE id = ?', [...array_values($d), $id]);
                if ($row['sample_id'] && (int)$row['sample_id'] !== $d['sample_id']) q("UPDATE samples SET prot_no = NULL, prot_key = NULL, prot_date = NULL WHERE id = ? AND prot_key = ?", [$row['sample_id'], $row['prot_key']]);
            } else {
                $d['created_by'] = $me; $d['created_at'] = now();
                q('INSERT INTO protocols (' . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')', array_values($d));
                $id = (int)db()->lastInsertId();
            }
            sync_protocol_to_sample($d, $me);
            if ($wk) {
                work_log((int)$wk['id'], $me, ($row ? 'Изменён протокол № ' : 'Протокол № ') . $d['prot_no'] . ($smp ? ' по направлению № ' . $smp['rec_no'] : ''));
                // все направления заявки с протоколами — заявка сама переходит к сертификату
                $left = (int)q('SELECT COUNT(*) FROM samples s WHERE s.work_id = ? AND NOT EXISTS (SELECT 1 FROM protocols p WHERE p.sample_id = s.id)', [$wk['id']])->fetchColumn();
                if ((int)$wk['stage'] === 4 && !$left) {
                    q('UPDATE works SET stage = 5, stage_since = ? WHERE id = ?', [now(), $wk['id']]);
                    work_log((int)$wk['id'], $me, 'Протоколы готовы → этап «' . WORK_STAGES[5]['name'] . '»');
                    notify_stage(5, (int)$wk['id'], 'Протоколы готовы: ' . work_title($wk), (int)$user['id']);
                    client_notify($wk, 5);
                }
            }
            flash('Сохранено: протокол № ' . $d['prot_no'] . ($other ? '. Обратите внимание: у направления № ' . $smp['rec_no'] . ' есть ещё протокол № ' . $other . '.' : ''));
            redirect(!empty($_POST['stay']) ? "$base?id=$id" : "$base?year={$d['year']}");
        } catch (PDOException $e) {
            if (!in_array($e->getCode(), ['23000', '23505'], true) && !str_contains($e->getMessage(), 'UNIQUE')) throw $e;
            $errors[] = 'Этот № протокола только что занял другой сотрудник. Возьмите следующий.';
        }
    }
    $edit = array_merge($row ?? [], $d, ['id' => $id]);
}

$eid = (int)($_GET['id'] ?? 0);
if (!isset($edit) && ($eid || isset($_GET['new']))) {
    $edit = $eid ? q('SELECT * FROM protocols WHERE id = ?', [$eid])->fetch() : null;
    if ($eid && !$edit) redirect($base);
    if (!$edit) {
        $edit = ['id' => 0, 'prot_date' => date('Y-m-d'), 'author' => $me, 'status' => 'ready'];
        if (!empty($_GET['dir'])) $edit['dir_no'] = (string)$_GET['dir'];
    }
}
$people = array_values(array_unique(array_filter(array_merge(
    q("SELECT name FROM users WHERE name IS NOT NULL AND name <> ''")->fetchAll(PDO::FETCH_COLUMN),
    q("SELECT DISTINCT author FROM protocols WHERE author IS NOT NULL AND author <> ''")->fetchAll(PDO::FETCH_COLUMN),
    q("SELECT DISTINCT passed_by FROM protocols WHERE passed_by IS NOT NULL AND passed_by <> ''")->fetchAll(PDO::FETCH_COLUMN)))));

if (isset($edit)) {
    $isEdit = !empty($edit['id']);
    $y = !empty($edit['prot_date']) ? (int)substr((string)$edit['prot_date'], 0, 4) : (int)date('Y');
    $v = fn($k) => e((string)($edit[$k] ?? ''));
    $dv = fn($k) => e(!empty($edit[$k]) ? substr((string)$edit[$k], 0, 10) : '');
    admin_header($isEdit ? 'Протокол № ' . $edit['prot_no'] : 'Новый протокол', 'protocols', $user);
    ?>
<?= journal_tabs('protocols', $y) ?>
<div class="ph"><div><a href="<?= e($base) ?>?year=<?= $y ?>" style="color:var(--muted);text-decoration:none;font-size:14px">← Журнал протоколов</a>
  <h1 style="margin-top:6px"><?= $isEdit ? 'Протокол № ' . e($edit['prot_no']) . ' от ' . e(ru_d($edit['prot_date'])) : 'Новый протокол' ?></h1></div>
  <div class="act"><?php if (!empty($edit['sample_id'])): ?><a class="btn" href="/admin/samples.php?id=<?= (int)$edit['sample_id'] ?>">Направление ↗</a><?php endif; ?><?php if (!empty($edit['work_id'])): ?><a class="btn" href="/admin/works.php?id=<?= (int)$edit['work_id'] ?>">Заявка ↗</a><?php endif; ?></div></div>
<?php if ($isEdit): ?><?= record_chain((int)($edit['work_id'] ?? 0), (int)($edit['sample_id'] ?? 0), (int)$edit['id'], 'prot:' . (int)$edit['id']) ?><?php endif; ?>
<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<form method="post" class="edit-wrap" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
  <div style="display:grid;gap:18px;min-width:0">
    <fieldset><legend>Протокол</legend>
      <div class="grid3">
        <div class="fld"><label for="p_no">№ протокола <span class="req">*</span></label><input id="p_no" name="prot_no" value="<?= $v('prot_no') ?>" data-check="prot_no"><?= $isEdit ? '' : take_button('prot_no', 'p_no', $y) ?><div class="chk"></div></div>
        <div class="fld"><label for="p_date">Дата выдачи протокола <span class="req">*</span></label><input type="date" id="p_date" name="prot_date" value="<?= $dv('prot_date') ?>"></div>
        <div class="fld"><label for="p_author">Составитель протокола</label><input id="p_author" name="author" list="people" value="<?= $v('author') ?>"></div>
      </div>
    </fieldset>
    <fieldset><legend>Направление и образцы</legend>
      <div class="grid3">
        <div class="fld"><label for="p_dir">№ направления</label><input id="p_dir" name="dir_no" value="<?= $v('dir_no') ?>" placeholder="например 1205"><div class="chk" id="p_dir_info"></div></div>
        <div class="fld"><label for="p_app">№ заявки</label><input id="p_app" name="app_no" value="<?= $v('app_no') ?>"><div class="hint">Подставится из направления.</div></div>
        <div class="fld"><label for="p_rec">Дата приёма образцов</label><input type="date" id="p_rec" name="received_date" value="<?= $dv('received_date') ?>"></div>
      </div>
      <div class="fld"><label for="p_prod">Наименование продукции</label><textarea id="p_prod" name="product" rows="2" style="min-height:60px"><?= $v('product') ?></textarea></div>
    </fieldset>
    <fieldset><legend>Выдача</legend>
      <div class="grid3">
        <div class="fld"><label for="p_passed">Передал(а)</label><input id="p_passed" name="passed_by" list="people" value="<?= $v('passed_by') ?>"></div>
        <div class="fld"><label for="p_status">Статус протокола</label><select id="p_status" name="status"><?php foreach (PROT_STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= ($edit['status'] ?? 'ready') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div></div>
        <div class="fld"><label for="p_cert">№ сертификата соответствия</label><input id="p_cert" name="cert_no" value="<?= $v('cert_no') ?>"></div>
        <div class="fld"><label for="p_co">Наименование компании</label><input id="p_co" name="company" value="<?= $v('company') ?>"></div>
        <div class="fld"><label for="p_cst">Статус сертификата</label><select id="p_cst" name="cert_status"><?php foreach (CERT_STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= ($edit['cert_status'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="fld"><label for="p_note">Примечание</label><textarea id="p_note" name="note" rows="2" style="min-height:60px"><?= $v('note') ?></textarea></div>
    </fieldset>
  </div>
  <div class="edit-side"><div class="card">
    <button class="btn pr" type="submit" style="padding:13px">Сохранить</button>
    <button class="btn" type="submit" name="stay" value="1">Сохранить и остаться</button>
    <a class="btn" href="<?= e($base) ?>?year=<?= $y ?>">Отмена</a>
    <div class="help">№ протокола не может повторяться в одном году. Укажите № направления — заявка, продукция и дата приёма подставятся сами.</div>
  </div></div>
</form>
<datalist id="people"><?php foreach ($people as $p): ?><option value="<?= e($p) ?>"></option><?php endforeach; ?></datalist>
<?php if ($isEdit && $isAdmin): ?>
<form method="post" onsubmit="return confirm('Удалить протокол № <?= e(addslashes((string)$edit['prot_no'])) ?>?')" style="margin-top:18px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn danger" type="submit">Удалить протокол</button></form>
<?php endif; ?>
<?= journal_js($base, (int)$edit['id'], $y) ?>
<script>
(function(){var d=document.getElementById('p_dir'),info=document.getElementById('p_dir_info'),tm;
function run(){var v=d.value.trim();if(!v){info.textContent='';return}
  fetch('<?= $base ?>?check=1&f=dir&id=<?= (int)$edit['id'] ?>&v='+encodeURIComponent(v)+'&year='+(document.getElementById('p_date').value||'').slice(0,4),{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){
    if(!j.ok){info.className='chk no';info.textContent='✖ '+j.msg;return}
    var s=j.found;info.className='chk ok';info.textContent='✓ '+(s.company?s.company+' · ':'')+(s.product||'').slice(0,60);
    var a=document.getElementById('p_app'),p=document.getElementById('p_prod'),r=document.getElementById('p_rec'),c=document.getElementById('p_co');
    if(!a.value&&s.app_no)a.value=s.app_no;if(!p.value&&s.product)p.value=s.product;if(!r.value&&s.rec_date)r.value=s.rec_date;if(!c.value&&s.company)c.value=s.company})}
d.addEventListener('input',function(){clearTimeout(tm);tm=setTimeout(run,400)});if(d.value)run();})();
</script>
<?php
    admin_footer();
    exit;
}

/* ---------- Список ---------- */
$years = array_map('intval', q('SELECT DISTINCT year FROM protocols ORDER BY year DESC')->fetchAll(PDO::FETCH_COLUMN));
if (!in_array((int)date('Y'), $years, true)) array_unshift($years, (int)date('Y'));
$year = (int)($_GET['year'] ?? 0) ?: (int)date('Y');
$qs = trim((string)($_GET['q'] ?? ''));
$st = (string)($_GET['st'] ?? '');
$where = ['year = ?']; $args = [$year];
if ($qs !== '') {
    $cols = ['prot_no', 'dir_no', 'app_no', 'author', 'product', 'passed_by', 'cert_no', 'company', 'note'];
    $where[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $cols)) . ')';
    foreach ($cols as $c) $args[] = "%$qs%";
}
$counts = ['' => 0];
foreach (q('SELECT status, COUNT(*) AS n FROM protocols WHERE ' . implode(' AND ', $where) . ' GROUP BY status', $args)->fetchAll() as $c) { $counts[(string)$c['status']] = (int)$c['n']; $counts[''] += (int)$c['n']; }
if (isset(PROT_STATUSES[$st])) { $where[] = 'status = ?'; $args[] = $st; }
$dir = ($_GET['d'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
$rows = q('SELECT * FROM protocols WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . num_order('prot_no', $dir) . ", prot_date $dir, id $dir LIMIT 3000", $args)->fetchAll();
$link = fn(array $set) => $base . '?' . http_build_query(array_filter(array_merge(['year' => $year, 'q' => $qs, 'st' => $st, 'd' => $_GET['d'] ?? ''], $set), fn($x) => $x !== '' && $x !== null));

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zhurnal-protokolov-' . $year . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['№', 'Направление', 'Заявка', '№ протокола', 'Дата протокола', 'Составитель', 'Наименование продукции', 'Дата приёма', 'Передал(а)', 'Статус', '№ сертификата', 'Компания', 'Статус сертификата'], ';');
    foreach ($rows as $r) fputcsv($out, [preg_replace('/\D.*$/u', '', (string)$r['prot_no']), $r['dir_no'], $r['app_no'], $r['prot_no'], ru_d($r['prot_date']), $r['author'], $r['product'], ru_d($r['received_date']), $r['passed_by'], PROT_STATUSES[$r['status']][0] ?? '', $r['cert_no'], $r['company'], CERT_STATUSES[$r['cert_status'] ?? ''] ?? ''], ';');
    exit;
}

admin_header('Журнал протоколов', 'protocols', $user);
?>
<?= journal_tabs('protocols', $year) ?>
<div class="ph">
  <div><h1>Журнал протоколов</h1><div class="sub">Протоколы испытаний · <?= $year ?> год</div></div>
  <div class="act"><?php if ($isAdmin): ?><a class="btn" href="/admin/journal-import.php?t=protocols">Перенести из Google Таблицы</a><?php endif; ?><a class="btn" href="<?= e($link(['export' => 'csv'])) ?>">Excel ↓</a><a class="btn pr" href="<?= e($base) ?>?new=1">+ Новый протокол</a></div>
</div>
<div class="tabs">
  <a href="<?= e($link(['st' => ''])) ?>" class="<?= $st === '' ? 'on' : '' ?>">Все <em><?= $counts[''] ?></em></a>
  <?php foreach (PROT_STATUSES as $k => [$l, $c]): ?><a href="<?= e($link(['st' => $k])) ?>" class="<?= $st === $k ? 'on' : '' ?>"><i style="background:<?= $c ?>"></i><?= e($l) ?> <em><?= $counts[$k] ?? 0 ?></em></a><?php endforeach; ?>
</div>
<?= next_numbers_panel($year) ?>
<form class="tools" method="get">
  <input type="hidden" name="st" value="<?= e($st) ?>">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Поиск: № протокола, направления, заявки, продукция, составитель, компания…">
  <select name="year" onchange="this.form.submit()"><?php foreach ($years as $yy): ?><option <?= $yy === $year ? 'selected' : '' ?>><?= $yy ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit">Найти</button>
</form>
<div class="tbl journal prots">
<?php if (!$rows): ?><div class="empty">Протоколов за <?= $year ?> год пока нет.</div><?php else: ?>
  <table>
    <thead><tr><th><a class="sort on" href="<?= e($link(['d' => $dir === 'ASC' ? 'desc' : 'asc'])) ?>">№ <?= $dir === 'ASC' ? '↑' : '↓' ?></a></th><th>Направление · Заявка</th><th>№ и дата протокола</th><th>Составитель</th><th>Наименование продукции</th><th>Дата приёма</th><th>Передал(а)</th><th>Статус</th><th>Сертификат · компания</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $u = $base . '?id=' . (int)$r['id']; [$sl, $sc] = PROT_STATUSES[$r['status']] ?? ['—', '#B8C1CA']; ?>
      <tr class="click" onclick="location.href='<?= e($u) ?>'">
        <td><a class="t no" href="<?= e($u) ?>"><?= e(preg_replace('/\D.*$/u', '', (string)$r['prot_no']) ?: $r['prot_no']) ?></a></td>
        <td class="num"><?php $xl = fn($id, $page, $txt) => $id ? '<a class="xl" href="/admin/' . $page . '.php?id=' . (int)$id . '" onclick="event.stopPropagation()">' . e($txt) . '</a>' : e($txt); ?><?= $r['dir_no'] ? '<span class="lbl2">Н</span> ' . $xl($r['sample_id'], 'samples', $r['dir_no']) : '<span class="mut">—</span>' ?><?= $r['app_no'] ? '<small><span class="lbl2">З</span> ' . $xl($r['work_id'], 'works', $r['app_no']) . '</small>' : '' ?></td>
        <td class="num">№ <?= e($r['prot_no']) ?><small>от <?= e(ru_d($r['prot_date'])) ?></small></td>
        <td class="sm"><?= e($r['author'] ?: '—') ?></td>
        <td class="pr"><?= e(mb_strimwidth((string)$r['product'], 0, 110, '…')) ?></td>
        <td class="mut"><?= e(ru_d($r['received_date']) ?: '—') ?></td>
        <td class="sm"><?= e($r['passed_by'] ?: '—') ?></td>
        <td><span class="pill" style="--c:<?= $sc ?>"><?= e($sl) ?></span></td>
        <td class="co"><?= $r['cert_no'] ? '<b>' . e($r['cert_no']) . '</b>' : '' ?><?= $r['company'] ? '<small>' . e($r['company']) . '</small>' : '' ?><?= ($r['cert_status'] ?? '') !== '' ? '<small>' . e(CERT_STATUSES[$r['cert_status']] ?? '') . '</small>' : '' ?><?= !$r['cert_no'] && !$r['company'] ? '<span class="mut">—</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php admin_footer();
