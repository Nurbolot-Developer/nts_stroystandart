<?php
/**
 * Журнал регистрации движения образцов сертифицируемой продукции.
 * Доступен сотрудникам (личный кабинет) и администраторам.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/search.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$me = $user['name'] ?: $user['login'];
$isAdmin = !is_staff($user);
$base = '/admin/samples.php';

/* ---------- Проверка номера на лету ---------- */
if (isset($_GET['check'])) {
    header('Content-Type: application/json; charset=utf-8');
    $f = (string)($_GET['f'] ?? '');
    $year = (int)($_GET['year'] ?? date('Y')) ?: (int)date('Y');
    $sid = (int)($_GET['id'] ?? 0);
    if ($f === 'prot_no') {
        $own = $sid ? (int)q('SELECT id FROM protocols WHERE sample_id = ? LIMIT 1', [$sid])->fetchColumn() : 0;
        $msg = protocol_taken((string)($_GET['v'] ?? ''), $year, $own);
        if (!$msg && ($r = sample_taken('prot_no', (string)($_GET['v'] ?? ''), $year, $sid))) $msg = sample_taken_text('prot_no', $r);
    } else {
        $r = sample_taken($f, (string)($_GET['v'] ?? ''), $year, $sid);
        $msg = $r ? sample_taken_text($f, $r) : null;
    }
    echo json_encode($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

$years = array_map('intval', q('SELECT DISTINCT year FROM samples ORDER BY year DESC')->fetchAll(PDO::FETCH_COLUMN));
$year = (int)($_GET['year'] ?? 0) ?: (int)($years[0] ?? date('Y'));
if (!in_array((int)date('Y'), $years, true)) array_unshift($years, (int)date('Y'));

/* ---------- Выгрузка в Excel ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zhurnal-obrazcov-' . $year . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['№', 'Дата', 'Наименование образцов, проб продукции', 'Компания-заявитель', 'Вид', '№ направления', 'Дата направления', '№ заявки', 'Дата заявки',
        'Ф.И.О представившего образцы', 'Кол-во образцов (выборки)', 'Распределение образцов', 'Отправлено на арбитраж', 'Ф.И.О принявшего образцы', 'Статус',
        'Срок продукции', 'Дата проведения испытаний', '№ протокола', 'Дата протокола', 'Примечание'], ';');
    foreach (q('SELECT * FROM samples WHERE year = ? ORDER BY rec_date, id', [$year]) as $r) {
        fputcsv($out, [$r['rec_no'], ru_d($r['rec_date']), $r['product'], $r['company'], $r['kind'], $r['dir_no'], ru_d($r['dir_date']), $r['app_no'], ru_d($r['app_date']),
            $r['delivered_by'], $r['qty'], $r['distribution'], $r['arbitrage'], $r['received_by'], SAMPLE_STATUSES[$r['status']][0] ?? '',
            ru_d($r['due_date']), $r['test_date'], $r['prot_no'], ru_d($r['prot_date']), $r['note']], ';');
    }
    exit;
}

/* ---------- Поля формы ---------- */
$F = [
    'rec_no' => '№ направления', 'rec_date' => 'Дата', 'product' => 'Наименование образцов, проб продукции',
    'company' => 'Компания-заявитель', 'kind' => 'Вид',
    'app_no' => '№ заявки', 'app_date' => 'Дата заявки',
    'delivered_by' => 'Представил образцы', 'qty' => 'Кол-во образцов (выборки)', 'distribution' => 'Распределение образцов',
    'arbitrage' => 'Отправлено на арбитраж', 'received_by' => 'Принял образцы', 'status' => 'Статус',
    'due_date' => 'Срок продукции', 'test_date' => 'Дата проведения испытаний', 'prot_no' => '№ протокола', 'prot_date' => 'Дата протокола', 'note' => 'Примечание',
];
$dates = ['rec_date', 'dir_date', 'app_date', 'prot_date', 'due_date'];
$errors = [];

/* ---------- Сохранение и удаление ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $row = $id ? q('SELECT * FROM samples WHERE id = ?', [$id])->fetch() : null;
    if ($id && !$row) redirect($base);

    if (($_POST['action'] ?? '') === 'delete' && $row) {
        if (!$isAdmin) { http_response_code(403); exit('Удалять записи может только администратор.'); }
        q('DELETE FROM samples WHERE id = ?', [$id]);
        q('INSERT INTO sample_log (sample_id, user_name, at, what) VALUES (?,?,?,?)', [$id, $me, now(), 'Запись № ' . $row['rec_no'] . ' удалена']);
        flash('Запись № ' . $row['rec_no'] . ' удалена');
        redirect($base . '?year=' . $row['year']);
    }

    $d = [];
    foreach ($F as $k => $label) {
        $v = trim(str_replace("\r", '', (string)($_POST[$k] ?? '')));
        if (in_array($k, $dates, true)) $v = parse_ru_date($v);
        elseif ($k === 'status') $v = isset(SAMPLE_STATUSES[$v]) ? $v : null;
        elseif ($k === 'kind') $v = isset(SAMPLE_KINDS[$v]) ? $v : '';
        $d[$k] = ($v === '' ? null : $v);
    }
    if (!$d['rec_date']) $errors[] = 'Укажите дату.';
    if (!$d['rec_no']) $errors[] = 'Укажите № направления.';
    if (!$d['product'] && !$d['app_no']) $errors[] = 'Укажите наименование образцов.';
    $d['year'] = $d['rec_date'] ? (int)substr($d['rec_date'], 0, 4) : (int)date('Y');
    // № направления = № строки журнала (как в Google Таблице)
    $d['dir_no'] = $d['rec_no']; $d['dir_date'] = $d['rec_date'];
    // заявка по номеру: связываем и подставляем заявителя и продукцию, если не заполнены
    $wk = $d['app_no'] ? find_work_by_no($d['app_no'], $d['app_date'] ? (int)substr($d['app_date'], 0, 4) : null) : null;
    $d['work_id'] = $wk ? (int)$wk['id'] : 0;
    if ($wk) { $d['due_date'] = $d['due_date'] ?: ($wk['due_date'] ?: null); $d['company'] = $d['company'] ?: $wk['company']; $d['product'] = $d['product'] ?: $wk['product']; $d['app_date'] = $d['app_date'] ?: $wk['app_date']; }
    $recErr = false;
    foreach (SAMPLE_UNIQUE as $f => [$keyCol]) {
        $d[$keyCol] = sample_key($d[$f]);
        if ($d[$f] === null || ($f === 'dir_no' && $recErr)) continue;
        if ($t = sample_taken($f, $d[$f], $d['year'], $id)) { $errors[] = sample_taken_text($f, $t); if ($f === 'rec_no') $recErr = true; }
    }
    if ($d['prot_no'] !== null && !($row && sample_key($row['prot_no']) === $d['prot_key'])) {
        $own = $id ? (int)q('SELECT id FROM protocols WHERE sample_id = ? LIMIT 1', [$id])->fetchColumn() : 0;
        if ($m = protocol_taken($d['prot_no'], $d['year'], $own)) $errors[] = $m;
    }

    if (!$errors) {
        $d['updated_by'] = $me; $d['updated_at'] = now();
        try {
            if ($row) {
                $changes = [];
                foreach ($F as $k => $label) {
                    $old = (string)($row[$k] ?? ''); $new = (string)($d[$k] ?? '');
                    if ($old === $new) continue;
                    $fmt = fn($v) => $v === '' ? '—' : ($k === 'status' ? (SAMPLE_STATUSES[$v][0] ?? $v) : (in_array($k, $dates, true) ? ru_d($v) : mb_strimwidth($v, 0, 60, '…')));
                    $changes[] = $label . ': ' . $fmt($old) . ' → ' . $fmt($new);
                }
                $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($d)));
                q("UPDATE samples SET $set WHERE id = ?", [...array_values($d), $id]);
                if ($changes) q('INSERT INTO sample_log (sample_id, user_name, at, what) VALUES (?,?,?,?)', [$id, $me, now(), implode("\n", $changes)]);
            } else {
                $d['created_by'] = $me; $d['created_at'] = now();
                q('INSERT INTO samples (' . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')', array_values($d));
                $id = (int)db()->lastInsertId();
                q('INSERT INTO sample_log (sample_id, user_name, at, what) VALUES (?,?,?,?)', [$id, $me, now(), 'Образцы приняты, запись № ' . $d['rec_no']]);
            }
            flash('Сохранено: запись № ' . $d['rec_no']);
            redirect(!empty($_POST['stay']) ? "$base?id=$id" : "$base?year={$d['year']}");
        } catch (PDOException $e) {
            // два сотрудника сохранили один номер одновременно: база пропустила только первого
            if (in_array($e->getCode(), ['23000', '23505'], true) || str_contains($e->getMessage(), 'UNIQUE')) $errors[] = 'Этот номер только что занял другой сотрудник. Проверьте номера и сохраните ещё раз.';
            else throw $e;
        }
    }
    $edit = array_merge($row ?? [], $d, ['id' => $id]);
}

/* ---------- Форма ---------- */
$editId = (int)($_GET['id'] ?? 0);
if (!isset($edit) && ($editId || isset($_GET['new']))) {
    $edit = $editId ? q('SELECT * FROM samples WHERE id = ?', [$editId])->fetch() : null;
    if ($editId && !$edit) redirect($base);
    if (!$edit) $edit = ['id' => 0, 'rec_date' => date('Y-m-d'), 'received_by' => $me, 'status' => 'accepted'];
}

$companies = q("SELECT company FROM samples WHERE company IS NOT NULL AND company <> '' GROUP BY company ORDER BY company")->fetchAll();
$people = q("SELECT DISTINCT received_by FROM samples WHERE received_by IS NOT NULL AND received_by <> '' ORDER BY received_by")->fetchAll(PDO::FETCH_COLUMN);

if (isset($edit)) {
    $isEdit = !empty($edit['id']);
    $y = $edit['rec_date'] ? (int)substr((string)$edit['rec_date'], 0, 4) : (int)date('Y');
    [$next] = next_number('rec_no', $y);
    $linkedProts = $isEdit ? q('SELECT id, prot_no, prot_date FROM protocols WHERE sample_id = ?', [$edit['id']])->fetchAll() : [];
    $log = $isEdit ? q('SELECT * FROM sample_log WHERE sample_id = ? ORDER BY id DESC', [$edit['id']])->fetchAll() : [];
    $v = fn($k) => e((string)($edit[$k] ?? ''));
    $dv = fn($k) => e(!empty($edit[$k]) ? substr((string)$edit[$k], 0, 10) : '');
    admin_header($isEdit ? 'Направление № ' . $edit['rec_no'] : 'Новое направление', 'samples', $user);
    ?>
<div class="ph"><div><a href="<?= e($base) ?>?year=<?= $y ?>" style="color:var(--muted);text-decoration:none;font-size:14px">← Журнал направлений</a>
  <h1 style="margin-top:6px"><?= $isEdit ? 'Направление № ' . e($edit['rec_no']) . ' от ' . e(ru_d($edit['rec_date'])) : 'Новое направление' ?></h1></div>
  <?php if (!empty($edit['work_id'])): ?><div class="act"><a class="btn" href="/admin/works.php?id=<?= (int)$edit['work_id'] ?>">Заявка и ход работ ↗</a></div><?php endif; ?></div>
<?php if ($isEdit): ?><?= record_chain((int)($edit['work_id'] ?? 0), (int)$edit['id'], 0, 'sample:' . (int)$edit['id']) ?><?php endif; ?>
<?php if (!empty($edit['work_id'])): ?><div class="flash" style="background:var(--peach);color:#9A3412;border-color:#F9C9A3">Запись создана по заявке: номера и статус обновляются сами, когда заявка проходит этапы. Исправлять их лучше в карточке заявки.</div><?php endif; ?>
<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

<form method="post" class="edit-wrap" id="sform" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
  <div style="display:grid;gap:18px;min-width:0">
    <fieldset><legend>Образцы</legend>
      <div class="grid3">
        <div class="fld"><label for="f_rec_no">№ направления <span class="req">*</span></label><input id="f_rec_no" name="rec_no" value="<?= $v('rec_no') ?>" data-check="rec_no"><?= $isEdit ? '' : take_button('rec_no', 'f_rec_no', $y) ?><div class="chk"></div></div>
        <div class="fld"><label for="f_rec_date">Дата <span class="req">*</span></label><input type="date" id="f_rec_date" name="rec_date" value="<?= $dv('rec_date') ?>"></div>
        <div class="fld"><label for="f_due">Срок продукции</label><input type="date" id="f_due" name="due_date" value="<?= $dv('due_date') ?>"><div class="hint">До какого числа должны быть готовы испытания и протокол. Пусто — возьмётся срок из заявки.</div></div>
        <div class="fld"><label for="f_status">Статус</label><select id="f_status" name="status"><option value="">— не указан</option><?php foreach (SAMPLE_STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= ($edit['status'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="fld"><label for="f_product">Наименование образцов, проб продукции <span class="req">*</span></label><textarea id="f_product" name="product" rows="2" style="min-height:60px"><?= $v('product') ?></textarea></div>
      <div class="grid3">
        <div class="fld"><label for="f_qty">Кол-во образцов (выборки)</label><input id="f_qty" name="qty" value="<?= $v('qty') ?>" placeholder="6 шт, 30 кг"></div>
        <div class="fld"><label for="f_distribution">Распределение образцов</label><input id="f_distribution" name="distribution" value="<?= $v('distribution') ?>" placeholder="3 шт испытания, 3 шт хранение"></div>
        <div class="fld"><label for="f_arbitrage">Отправлено на арбитраж</label><input id="f_arbitrage" name="arbitrage" value="<?= $v('arbitrage') ?>" placeholder="кол-во"></div>
      </div>
    </fieldset>

    <fieldset><legend>Заявитель</legend>
      <div class="fld"><label for="f_company">Компания-заявитель</label><input id="f_company" name="company" list="companies" value="<?= $v('company') ?>" placeholder="начните печатать — появятся подсказки"></div>
      <datalist id="companies"><?php foreach ($companies as $c): ?><option value="<?= e($c['company']) ?>"></option><?php endforeach; ?></datalist>
      <div class="grid3">
        <div class="fld"><label for="f_kind">Вид</label><select id="f_kind" name="kind"><?php foreach (SAMPLE_KINDS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($edit['kind'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label for="f_app_no">№ заявки</label><input id="f_app_no" name="app_no" value="<?= $v('app_no') ?>"><div class="hint">Если заявка есть в журнале заявок, направление привяжется к ней.</div></div>
        <div class="fld"><label for="f_app_date">Дата заявки</label><input type="date" id="f_app_date" name="app_date" value="<?= $dv('app_date') ?>"></div>
        <div class="fld"><label for="f_delivered_by">Представил образцы (Ф.И.О.)</label><input id="f_delivered_by" name="delivered_by" value="<?= $v('delivered_by') ?>"></div>
      </div>
    </fieldset>

    <fieldset><legend>Испытания</legend>
      <div class="grid3">
        <div class="fld"><label for="f_received_by">Принял образцы</label><input id="f_received_by" name="received_by" list="people" value="<?= $v('received_by') ?>"><datalist id="people"><?php foreach ($people as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?></datalist></div>
        <div class="fld"><label for="f_test_date">Дата проведения испытаний</label><input id="f_test_date" name="test_date" value="<?= $v('test_date') ?>" placeholder="26.01.2026 или 20–26.01.2026"></div>
        <div></div>
        <?php if ($linkedProts): ?><div class="fld" style="grid-column:span 2"><label>Протокол</label><div class="cur"><?php foreach ($linkedProts as $lp): ?><a href="/admin/protocols.php?id=<?= (int)$lp['id'] ?>">№ <?= e($lp['prot_no']) ?> от <?= e(ru_d($lp['prot_date'])) ?> ↗</a><?php endforeach; ?></div><input type="hidden" name="prot_no" value="<?= $v('prot_no') ?>"><input type="hidden" name="prot_date" value="<?= $dv('prot_date') ?>"></div>
        <?php else: ?>
        <div class="fld"><label for="f_prot_no">№ протокола</label><input id="f_prot_no" name="prot_no" value="<?= $v('prot_no') ?>" data-check="prot_no" placeholder="672-СО/НТЦ СТС"><div class="hint">Новые протоколы оформляйте в журнале протоколов.</div><div class="chk"></div></div>
        <div class="fld"><label for="f_prot_date">Дата протокола</label><input type="date" id="f_prot_date" name="prot_date" value="<?= $dv('prot_date') ?>"></div>
        <?php endif; ?>
      </div>
      <div class="fld"><label for="f_note">Примечание</label><textarea id="f_note" name="note" rows="2" style="min-height:60px"><?= $v('note') ?></textarea></div>
    </fieldset>
  </div>

  <div class="edit-side">
    <div class="card">
      <button class="btn pr" type="submit" style="padding:13px">Сохранить</button>
      <button class="btn" type="submit" name="stay" value="1">Сохранить и остаться</button>
      <a class="btn" href="<?= e($base) ?>?year=<?= $y ?>">Отмена</a>
      <div class="help">№ направления и № протокола не могут повторяться в одном году. Занятый номер система не даст сохранить.</div>
    </div>
    <?php if ($isEdit): ?>
    <div class="card hist"><b>История</b>
      <?php foreach ($log as $l): ?><div><small><?= e(date('d.m.Y H:i', strtotime($l['at']))) ?> · <?= e($l['user_name']) ?></small><?= nl2br(e($l['what'])) ?></div><?php endforeach; ?>
      <?php if (!$log): ?><div class="help">Изменений пока нет.</div><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</form>
<?php if ($isEdit && $isAdmin): ?>
<form method="post" onsubmit="return confirm('Удалить запись № <?= e(addslashes((string)$edit['rec_no'])) ?>? Это нельзя отменить.')" style="margin-top:18px">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="action" value="delete">
  <button class="btn danger" type="submit">Удалить запись</button>
</form>
<?php endif; ?>
<script>
[].forEach.call(document.querySelectorAll('.take'),function(b){b.addEventListener('click',function(){var i=document.getElementById(b.dataset.for);i.value=b.dataset.v;i.dispatchEvent(new Event('input'));i.focus()})});
(function(){
  var id=<?= (int)$edit['id'] ?>,dt=document.getElementById('f_rec_date');
  function yr(){return (dt.value||'').slice(0,4)||'<?= date('Y') ?>'}
  [].forEach.call(document.querySelectorAll('[data-check]'),function(inp){
    var box=inp.parentNode.querySelector('.chk'),tm;
    function run(){var v=inp.value.trim();if(!v){box.textContent='';inp.classList.remove('bad','good');return}
      fetch('?check=1&f='+inp.dataset.check+'&v='+encodeURIComponent(v)+'&year='+yr()+'&id='+id,{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){
        inp.classList.toggle('bad',!j.ok);inp.classList.toggle('good',j.ok);box.className='chk '+(j.ok?'ok':'no');box.textContent=j.ok?'✓ Номер свободен':'✖ '+j.msg})}
    inp.addEventListener('input',function(){clearTimeout(tm);tm=setTimeout(run,350)});if(inp.value)run();
  });
  dt.addEventListener('change',function(){[].forEach.call(document.querySelectorAll('[data-check]'),function(i){i.dispatchEvent(new Event('input'))})});
})();
</script>
<?php
    admin_footer();
    exit;
}

/* ---------- Список ---------- */
$st = (string)($_GET['st'] ?? '');
$qs = trim((string)($_GET['q'] ?? ''));
$month = (int)($_GET['m'] ?? 0);
$where = ['year = ?']; $args = [$year];
if ($qs !== '') {
    $cols = ['rec_no', 'product', 'company', 'dir_no', 'app_no', 'prot_no', 'delivered_by', 'received_by', 'note'];
    $where[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $cols)) . ')';
    foreach ($cols as $c) $args[] = "%$qs%";
}
if ($month >= 1 && $month <= 12) { $where[] = 'rec_date >= ? AND rec_date < ?'; $args[] = sprintf('%04d-%02d-01', $year, $month); $args[] = $month === 12 ? ($year + 1) . '-01-01' : sprintf('%04d-%02d-01', $year, $month + 1); }
$counts = ['' => 0, 'none' => 0];
foreach (q('SELECT status, COUNT(*) AS n FROM samples WHERE ' . implode(' AND ', $where) . ' GROUP BY status', $args)->fetchAll() as $c) {
    $counts[$c['status'] ?: 'none'] = (int)$c['n']; $counts[''] += (int)$c['n'];
}
$late = (int)q('SELECT COUNT(*) FROM samples WHERE ' . implode(' AND ', $where) . " AND due_date IS NOT NULL AND due_date < ? AND (status IS NULL OR status IN ('', 'accepted', 'testing'))", [...$args, date('Y-m-d')])->fetchColumn();
if ($st === 'late') { $where[] = "due_date IS NOT NULL AND due_date < ? AND (status IS NULL OR status IN ('', 'accepted', 'testing'))"; $args[] = date('Y-m-d'); }
elseif ($st === 'none') $where[] = "(status IS NULL OR status = '')";
elseif (isset(SAMPLE_STATUSES[$st])) { $where[] = 'status = ?'; $args[] = $st; }
$total = (int)q('SELECT COUNT(*) FROM samples WHERE ' . implode(' AND ', $where), $args)->fetchColumn();
$per = 50; $pages = max(1, (int)ceil($total / $per)); $page = min($pages, max(1, (int)($_GET['p'] ?? 1)));
$numE = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'CAST(rec_no AS INTEGER)' : 'CAST(rec_no AS UNSIGNED)';
$sdir = ($_GET['d'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
$rows = q('SELECT * FROM samples WHERE ' . implode(' AND ', $where) . " ORDER BY $numE $sdir, rec_no $sdir, rec_date $sdir, id $sdir LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per), $args)->fetchAll();
$link = function (array $set) use ($year, $st, $qs, $month, $base) {
    $p = array_merge(['year' => $year, 'st' => $st, 'q' => $qs, 'm' => $month ?: '', 'd' => $_GET['d'] ?? ''], $set);
    return $base . '?' . http_build_query(array_filter($p, fn($x) => $x !== '' && $x !== null));
};
$months = ['', 'Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'];

admin_header('Журнал направлений', 'samples', $user);
?>
<?= journal_tabs('samples', $year) ?>
<div class="ph">
  <div><h1>Журнал направлений</h1><div class="sub">сертифицируемой продукции · <?= $year ?> год · <?= $counts[''] ?> <?= plural($counts[''], 'запись', 'записи', 'записей') ?></div></div>
  <div class="act">
    <?php if ($isAdmin): ?><a class="btn" href="/admin/journal-import.php?t=samples">Перенести из Google Таблицы</a><?php endif; ?>
    <a class="btn" href="<?= e($link(['export' => 'csv'])) ?>">Excel ↓</a>
    <a class="btn pr" href="<?= e($base) ?>?new=1">+ Новое направление</a>
  </div>
</div>

<div class="tabs">
  <a href="<?= e($link(['st' => '', 'p' => ''])) ?>" class="<?= $st === '' ? 'on' : '' ?>">Все <em><?= $counts[''] ?></em></a>
  <?php foreach (SAMPLE_STATUSES as $k => [$l, $c]): ?><a href="<?= e($link(['st' => $k, 'p' => ''])) ?>" class="<?= $st === $k ? 'on' : '' ?>"><i style="background:<?= $c ?>"></i><?= e($l) ?> <em><?= $counts[$k] ?? 0 ?></em></a><?php endforeach; ?>
  <?php if ($late || $st === 'late'): ?><a href="<?= e($link(['st' => 'late', 'p' => ''])) ?>" class="<?= $st === 'late' ? 'on' : '' ?>"><i style="background:var(--red)"></i>Срок просрочен <em><?= $late ?></em></a><?php endif; ?>
  <?php if (!empty($counts['none'])): ?><a href="<?= e($link(['st' => 'none', 'p' => ''])) ?>" class="<?= $st === 'none' ? 'on' : '' ?>">Без статуса <em><?= $counts['none'] ?></em></a><?php endif; ?>
</div>
<form class="tools" method="get">
  <input type="hidden" name="st" value="<?= e($st) ?>">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Поиск: компания, продукция, № направления, заявки, протокола…">
  <select name="m" onchange="this.form.submit()"><option value="">Все месяцы</option><?php for ($i = 1; $i <= 12; $i++): ?><option value="<?= $i ?>" <?= $month === $i ? 'selected' : '' ?>><?= $months[$i] ?></option><?php endfor; ?></select>
  <select name="year" onchange="this.form.submit()"><?php foreach ($years as $yy): ?><option <?= $yy === $year ? 'selected' : '' ?>><?= $yy ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit">Найти</button>
</form>

<div class="tbl journal">
<?php if (!$rows): ?>
  <div class="empty"><?= $qs || $st || $month ? 'Ничего не найдено.' : 'Журнал за ' . $year . ' год пока пуст. Нажмите «+ Принять образцы».' ?></div>
<?php else: ?>
  <table>
    <thead>
      <tr class="grp"><th colspan="3">Направление и образцы</th><th colspan="2">Заявитель</th><th colspan="3">Приём образцов</th><th colspan="4">Испытания</th></tr>
      <tr><th><a class="sort on" href="<?= e($link(['d' => ($_GET['d'] ?? 'asc') === 'desc' ? 'asc' : 'desc', 'p' => ''])) ?>">№ направления <?= ($_GET['d'] ?? 'asc') === 'desc' ? '↓' : '↑' ?></a></th><th>Дата</th><th>Наименование образцов</th><th>Заявитель</th><th>Заявка</th><th>Представил</th><th>Кол-во / выборка</th><th>Принял</th><th>Статус</th><th>Срок продукции</th><th>Испытания</th><th>Протокол</th></tr>
    </thead>
    <tbody>
    <?php $protIds = [];
    if ($rows) foreach (q('SELECT id, sample_id FROM protocols WHERE sample_id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ')')->fetchAll() as $x) $protIds[(int)$x['sample_id']] = (int)$x['id'];
    foreach ($rows as $r): $u = $base . '?id=' . (int)$r['id']; ?>
      <tr class="click" onclick="location.href='<?= e($u) ?>'">
        <td><a class="t no" href="<?= e($u) ?>"><?= e($r['rec_no'] ?: '—') ?></a></td>
        <td class="mut"><?= e(ru_d($r['rec_date'])) ?></td>
        <td class="pr"><?= e(mb_strimwidth((string)$r['product'], 0, 120, '…')) ?></td>
        <td class="co"><?php if ($r['company']): ?><b><?= e($r['company']) ?></b><?php endif; ?><?php if ($r['kind'] === 'Добровольная'): ?><span class="tag">Добровольная</span><?php endif; ?><?= !$r['company'] ? '<span class="mut">—</span>' : '' ?></td>
        <td class="num"><?= $r['app_no'] ? ($r['work_id'] ? '<a class="xl" href="/admin/works.php?id=' . (int)$r['work_id'] . '" onclick="event.stopPropagation()" title="Открыть заявку">№ ' . e($r['app_no']) . '</a>' : '№ ' . e($r['app_no'])) . ($r['app_date'] ? '<small>от ' . e(ru_d($r['app_date'])) . '</small>' : '') : '<span class="mut">—</span>' ?></td>
        <td class="sm"><?= e($r['delivered_by'] ?: '—') ?></td>
        <td class="sm"><?= e($r['qty'] ?: '—') ?><?= $r['distribution'] ? '<small>' . e($r['distribution']) . '</small>' : '' ?><?= $r['arbitrage'] ? '<small>арбитраж: ' . e($r['arbitrage']) . '</small>' : '' ?></td>
        <td class="sm"><?= e($r['received_by'] ?: '—') ?></td>
        <td><?= sample_status_pill($r['status']) ?></td>
        <td class="due"><?= due_cell($r['due_date'], in_array($r['status'], ['protocol', 'issued'], true)) ?></td>
        <td class="mut"><?= e($r['test_date'] ?: '—') ?></td>
        <td class="num"><?= $r['prot_no'] ? (isset($protIds[(int)$r['id']]) ? '<a class="xl" href="/admin/protocols.php?id=' . $protIds[(int)$r['id']] . '" onclick="event.stopPropagation()" title="Открыть протокол">№ ' . e($r['prot_no']) . '</a>' : '№ ' . e($r['prot_no'])) . ($r['prot_date'] ? '<small>от ' . e(ru_d($r['prot_date'])) . '</small>' : '') : '<span class="mut">—</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php if ($pages > 1): ?>
<div class="pager"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e($link(['p' => $i])) ?>" class="<?= $i === $page ? 'on' : '' ?>"><?= $i ?></a><?php endfor; ?></div>
<?php endif; ?>
<?php admin_footer();
