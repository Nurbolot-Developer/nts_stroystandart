<?php
/**
 * Единое окно: что загружено на портал по каждому сертификату (протокол, сертификат, сканы).
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/search.php';
require __DIR__ . '/../includes/eo.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$me = $user['name'] ?: $user['login'];
$isAdmin = !is_staff($user);
$base = '/admin/eo.php';
if (isset($_GET['check'])) {
    header('Content-Type: application/json; charset=utf-8');
    $y = (int)($_GET['year'] ?? 0) ?: (int)date('Y');
    $r = q('SELECT id, row_no, eo_date FROM eo WHERE year = ? AND row_key = ? AND id <> ? LIMIT 1', [$y, sample_key((string)($_GET['v'] ?? '')), (int)($_GET['id'] ?? 0)])->fetch();
    echo json_encode($r ? ['ok' => false, 'msg' => '№ ' . $r['row_no'] . ' уже есть (от ' . ru_d($r['eo_date']) . ')'] : ['ok' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $row = $id ? q('SELECT * FROM eo WHERE id = ?', [$id])->fetch() : null;
    if ($id && !$row) redirect($base);
    if (($_POST['action'] ?? '') === 'delete' && $row) {
        if (!$isAdmin) { http_response_code(403); exit('Удалять может только администратор.'); }
        q('DELETE FROM eo WHERE id = ?', [$id]);
        flash('Запись № ' . $row['row_no'] . ' удалена');
        redirect($base . '?year=' . $row['year']);
    }
    // быстрая отметка из таблицы: «загружен протокол / сертификат»
    if (($_POST['action'] ?? '') === 'mark' && $row) {
        $f = (string)($_POST['f'] ?? '');
        if (in_array($f, ['prot_status', 'cert_status'], true)) q("UPDATE eo SET $f = ?, updated_by = ?, updated_at = ? WHERE id = ?", [isset(EO_ST[$_POST['v'] ?? '']) ? $_POST['v'] : '', $me, now(), $id]);
        redirect((string)($_POST['back'] ?? $base));
    }
    $d = [];
    foreach (['row_no', 'eo_date', 'cert_no', 'company', 'prot_status', 'cert_status', 'info', 'scans'] as $k) {
        $v = trim(str_replace("\r", '', (string)($_POST[$k] ?? '')));
        if ($k === 'eo_date') $v = parse_ru_date($v) ?? '';
        if (in_array($k, ['prot_status', 'cert_status'], true) && !isset(EO_ST[$v])) $v = '';
        if ($k === 'cert_no') $v = trim(preg_replace('/^№\s*/u', '', $v));
        $d[$k] = $v === '' ? null : $v;
    }
    if (!$d['row_no']) $errors[] = 'Укажите №.';
    if (!$d['eo_date']) $errors[] = 'Укажите дату.';
    if (!$d['cert_no'] && !$d['company']) $errors[] = 'Укажите № сертификата или компанию.';
    $d['year'] = $d['eo_date'] ? (int)substr($d['eo_date'], 0, 4) : (int)date('Y');
    $d['row_key'] = sample_key($d['row_no']);
    $d['cert_key'] = sample_key($d['cert_no']);
    if ($d['row_key'] && ($x = q('SELECT row_no FROM eo WHERE year = ? AND row_key = ? AND id <> ?', [$d['year'], $d['row_key'], $id])->fetchColumn())) $errors[] = '№ ' . $x . ' в этом году уже есть.';
    [$d['work_id'], $d['prot_id']] = eo_link($d['cert_no']);
    if (!$errors) {
        $d['updated_by'] = $me; $d['updated_at'] = now();
        if ($row) q('UPDATE eo SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($d))) . ' WHERE id = ?', [...array_values($d), $id]);
        else {
            $d['created_by'] = $me; $d['created_at'] = now();
            q('INSERT INTO eo (' . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')', array_values($d));
            $id = (int)db()->lastInsertId();
        }
        if ($d['work_id']) work_log($d['work_id'], $me, 'Единое окно: сертификат № ' . $d['cert_no'] . ' — протокол ' . mb_strtolower(EO_ST[$d['prot_status'] ?? '']['0'] ?? '—') . ', сертификат ' . mb_strtolower(EO_ST[$d['cert_status'] ?? '']['0'] ?? '—'));
        flash('Сохранено: № ' . $d['row_no']);
        redirect("$base?year={$d['year']}");
    }
    $edit = array_merge($row ?? [], $d, ['id' => $id]);
}

$eid = (int)($_GET['id'] ?? 0);
if (!isset($edit) && ($eid || isset($_GET['new']))) {
    $edit = $eid ? q('SELECT * FROM eo WHERE id = ?', [$eid])->fetch() : ['id' => 0, 'eo_date' => date('Y-m-d')];
    if (!$edit) redirect($base);
    if (!$eid && !empty($_GET['cert'])) { $edit['cert_no'] = (string)$_GET['cert']; $edit['company'] = (string)($_GET['co'] ?? ''); }
}
if (isset($edit)) {
    $isEdit = !empty($edit['id']);
    $y = !empty($edit['eo_date']) ? (int)substr((string)$edit['eo_date'], 0, 4) : (int)date('Y');
    $v = fn($k) => e((string)($edit[$k] ?? ''));
    admin_header($isEdit ? 'Единое окно № ' . $edit['row_no'] : 'Единое окно: новая запись', 'eo', $user);
    $sel = fn($name, $cur) => '<select name="' . $name . '" id="e_' . $name . '"><option value="">—</option>' . implode('', array_map(fn($k, $x) => '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . $x[0] . '</option>', array_keys(EO_ST), EO_ST)) . '</select>';
    ?>
<?= journal_tabs('eo', $y) ?>
<div class="ph"><div><a href="<?= e($base) ?>?year=<?= $y ?>" style="color:var(--muted);text-decoration:none;font-size:14px">← Единое окно</a>
  <h1 style="margin-top:6px"><?= $isEdit ? '№ ' . e($edit['row_no']) . ' · сертификат № ' . e($edit['cert_no'] ?: '—') : 'Новая запись' ?></h1></div></div>
<?php if ($isEdit && (!empty($edit['work_id']) || !empty($edit['prot_id']))): ?><?= record_chain((int)$edit['work_id'], 0, (int)$edit['prot_id']) ?><?php endif; ?>
<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<form method="post" class="edit-wrap" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
  <fieldset><legend>Загрузка на портал «Единое окно»</legend>
    <div class="grid3">
      <div class="fld"><label for="e_no">№ <span class="req">*</span></label><input id="e_no" name="row_no" value="<?= $v('row_no') ?>" data-check="row_no"><?= $isEdit ? '' : take_button('eo_no', 'e_no', $y) ?><div class="chk"></div></div>
      <div class="fld"><label for="e_date">Дата <span class="req">*</span></label><input type="date" id="e_date" name="eo_date" value="<?= e(substr((string)($edit['eo_date'] ?? ''), 0, 10)) ?>"></div>
      <div></div>
      <div class="fld"><label for="e_cert">№ сертификата</label><input id="e_cert" name="cert_no" value="<?= $v('cert_no') ?>" placeholder="00285"></div>
      <div class="fld" style="grid-column:span 2"><label for="e_co">Наименование компании</label><input id="e_co" name="company" value="<?= $v('company') ?>"></div>
      <div class="fld"><label for="e_prot_status">Протокол загружен</label><?= $sel('prot_status', (string)($edit['prot_status'] ?? '')) ?></div>
      <div class="fld"><label for="e_cert_status">Сертификат загружен</label><?= $sel('cert_status', (string)($edit['cert_status'] ?? '')) ?></div>
    </div>
    <div class="fld"><label for="e_info">Информация</label><textarea id="e_info" name="info" rows="2" style="min-height:60px" placeholder="например: Надо сканировать документы и скачать"><?= $v('info') ?></textarea></div>
    <div class="fld"><label for="e_scans">Сканы документов</label><textarea id="e_scans" name="scans" rows="2" style="min-height:60px"><?= $v('scans') ?></textarea></div>
  </fieldset>
  <div class="edit-side"><div class="card">
    <button class="btn pr" type="submit" style="padding:13px">Сохранить</button>
    <a class="btn" href="<?= e($base) ?>?year=<?= $y ?>">Отмена</a>
    <div class="help">Если № сертификата совпадает с сертификатом в заявке или протоколе, запись свяжется с ними сама.</div>
  </div></div>
</form>
<?php if ($isEdit && $isAdmin): ?><form method="post" onsubmit="return confirm('Удалить запись?')" style="margin-top:18px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn danger" type="submit">Удалить запись</button></form><?php endif; ?>
<?= journal_js($base, (int)$edit['id'], $y) ?>
<?php
    admin_footer();
    exit;
}

/* ---------- Список ---------- */
$years = array_map('intval', q('SELECT DISTINCT year FROM eo ORDER BY year DESC')->fetchAll(PDO::FETCH_COLUMN));
if (!in_array((int)date('Y'), $years, true)) array_unshift($years, (int)date('Y'));
$year = (int)($_GET['year'] ?? 0) ?: (int)date('Y');
$qs = trim((string)($_GET['q'] ?? ''));
$f = (string)($_GET['f'] ?? '');
$where = ['year = ?']; $args = [$year];
if ($qs !== '') { $where[] = '(row_no LIKE ? OR cert_no LIKE ? OR company LIKE ? OR info LIKE ?)'; array_push($args, "%$qs%", "%$qs%", "%$qs%", "%$qs%"); }
$wh = implode(' AND ', $where);
$cnt = [
    '' => (int)q("SELECT COUNT(*) FROM eo WHERE $wh", $args)->fetchColumn(),
    'np' => (int)q("SELECT COUNT(*) FROM eo WHERE $wh AND (prot_status IS NULL OR prot_status <> 'yes')", $args)->fetchColumn(),
    'nc' => (int)q("SELECT COUNT(*) FROM eo WHERE $wh AND (cert_status IS NULL OR cert_status <> 'yes')", $args)->fetchColumn(),
    'info' => (int)q("SELECT COUNT(*) FROM eo WHERE $wh AND info IS NOT NULL AND info <> ''", $args)->fetchColumn(),
];
if ($f === 'np') $where[] = "(prot_status IS NULL OR prot_status <> 'yes')";
elseif ($f === 'nc') $where[] = "(cert_status IS NULL OR cert_status <> 'yes')";
elseif ($f === 'info') $where[] = "info IS NOT NULL AND info <> ''";
$dir = ($_GET['d'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
$rows = q('SELECT * FROM eo WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . num_order('row_no', $dir) . ", eo_date $dir, id $dir LIMIT 3000", $args)->fetchAll();
$link = fn(array $set) => $base . '?' . http_build_query(array_filter(array_merge(['year' => $year, 'q' => $qs, 'f' => $f, 'd' => $_GET['d'] ?? ''], $set), fn($x) => $x !== '' && $x !== null));

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="edinoe-okno-' . $year . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['№', 'Дата', '№ сертификата', 'Компания', 'Загружен протокол', 'Загружен сертификат', 'Информация', 'Сканы документов'], ';');
    foreach ($rows as $r) fputcsv($out, [$r['row_no'], ru_d($r['eo_date']), $r['cert_no'], $r['company'], EO_ST[$r['prot_status'] ?? '']['0'] ?? '', EO_ST[$r['cert_status'] ?? '']['0'] ?? '', $r['info'], $r['scans']], ';');
    exit;
}

admin_header('Единое окно', 'eo', $user);
$back = $_SERVER['REQUEST_URI'] ?? $base;
$mark = function (array $r, string $fld) use ($back) {
    $cur = (string)($r[$fld] ?? '');
    $next = $cur === 'yes' ? '' : 'yes';
    [$l, $c] = EO_ST[$cur] ?? ['—', '#B8C1CA'];
    return '<form method="post" class="mk" onclick="event.stopPropagation()">' . csrf_field() . '<input type="hidden" name="action" value="mark"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><input type="hidden" name="f" value="' . $fld . '"><input type="hidden" name="v" value="' . $next . '"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<button type="submit" class="pill" style="--c:' . $c . '" title="' . ($cur === 'yes' ? 'Снять отметку' : 'Отметить «Загружен»') . '">' . ($cur === 'yes' ? '✓ ' : '') . e($l) . '</button></form>';
};
?>
<?= journal_tabs('eo', $year) ?>
<div class="ph">
  <div><h1>Единое окно</h1><div class="sub">Загрузка протоколов и сертификатов на портал · <?= $year ?> год</div></div>
  <div class="act"><?php if ($isAdmin): ?><a class="btn" href="/admin/journal-import.php?t=eo">Перенести из Google Таблицы</a><?php endif; ?><a class="btn" href="<?= e($link(['export' => 'csv'])) ?>">Excel ↓</a><a class="btn pr" href="<?= e($base) ?>?new=1">+ Новая запись</a></div>
</div>
<div class="tabs">
  <?php foreach (['' => 'Все', 'np' => 'Протокол не загружен', 'nc' => 'Сертификат не загружен', 'info' => 'С пометкой'] as $k => $l): ?><a href="<?= e($link(['f' => $k])) ?>" class="<?= $f === $k ? 'on' : '' ?>"><?= $k !== '' ? '<i style="background:' . ($k === 'info' ? '#E2B93B' : 'var(--red)') . '"></i>' : '' ?><?= e($l) ?> <em><?= $cnt[$k] ?></em></a><?php endforeach; ?>
</div>
<form class="tools" method="get">
  <input type="hidden" name="f" value="<?= e($f) ?>">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Поиск: №, № сертификата, компания, пометка…">
  <select name="year" onchange="this.form.submit()"><?php foreach ($years as $yy): ?><option <?= $yy === $year ? 'selected' : '' ?>><?= $yy ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit">Найти</button>
</form>
<div class="tbl journal eot">
<?php if (!$rows): ?><div class="empty">Записей за <?= $year ?> год нет.</div><?php else: ?>
  <table>
    <thead><tr><th><a class="sort on" href="<?= e($link(['d' => $dir === 'ASC' ? 'desc' : 'asc'])) ?>">№ <?= $dir === 'ASC' ? '↑' : '↓' ?></a></th><th>Дата</th><th>№ сертификата</th><th>Наименование компании</th><th>Протокол</th><th>Сертификат</th><th>Информация</th><th>Связь</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $u = $base . '?id=' . (int)$r['id']; ?>
      <tr class="click<?= ($r['prot_status'] ?? '') !== 'yes' || ($r['cert_status'] ?? '') !== 'yes' ? ' warnrow' : '' ?>" onclick="location.href='<?= e($u) ?>'">
        <td><a class="t no" href="<?= e($u) ?>"><?= e($r['row_no']) ?></a></td>
        <td class="mut"><?= e(ru_d($r['eo_date'])) ?></td>
        <td class="num"><?= $r['cert_no'] ? '№ ' . e($r['cert_no']) : '<span class="mut">—</span>' ?></td>
        <td class="co"><b><?= e($r['company'] ?: '—') ?></b></td>
        <td><?= $mark($r, 'prot_status') ?></td>
        <td><?= $mark($r, 'cert_status') ?></td>
        <td class="sm"><?= $r['info'] ? '<span class="note">' . e(mb_strimwidth((string)$r['info'], 0, 70, '…')) . '</span>' : '<span class="mut">—</span>' ?></td>
        <td class="sm"><?= $r['work_id'] ? '<a class="xl" href="/admin/works.php?id=' . (int)$r['work_id'] . '" onclick="event.stopPropagation()">заявка</a> ' : '' ?><?= $r['prot_id'] ? '<a class="xl" href="/admin/protocols.php?id=' . (int)$r['prot_id'] . '" onclick="event.stopPropagation()">протокол</a>' : '' ?><?= !$r['work_id'] && !$r['prot_id'] ? '<span class="mut">—</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php admin_footer();
