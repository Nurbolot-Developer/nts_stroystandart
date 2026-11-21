<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
$user = require_admin();

$staff = array_values(array_filter(array_map('trim', explode("\n", setting('staff', '')))));

/* ---------- Сохранение / удаление ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $back = (string)($_POST['back'] ?? '');
    if (($_POST['action'] ?? '') === 'delete') {
        q('DELETE FROM requests WHERE id = ?', [$id]);
        flash("Заявка №$id удалена");
        redirect('/admin/requests.php' . ($back ? "?$back" : ''));
    }
    $status = (string)($_POST['status'] ?? 'new');
    if (!isset(STATUSES[$status])) $status = 'new';
    $amountRaw = str_replace([' ', ','], ['', '.'], (string)($_POST['amount'] ?? ''));
    q('UPDATE requests SET status = ?, assignee = ?, amount = ?, comment = ?, updated_at = ? WHERE id = ?', [
        $status,
        mb_substr(trim((string)($_POST['assignee'] ?? '')), 0, 80) ?: null,
        $amountRaw === '' ? null : (float)$amountRaw,
        mb_substr(trim((string)($_POST['comment'] ?? '')), 0, 5000) ?: null,
        now(), $id,
    ]);
    flash('Изменения сохранены');
    redirect('/admin/requests.php?' . ($back ? "$back&" : '') . "id=$id");
}

/* ---------- Фильтры ---------- */
$fStatus = (string)($_GET['status'] ?? '');
if ($fStatus !== '' && !isset(STATUSES[$fStatus])) $fStatus = '';
$qs = trim((string)($_GET['q'] ?? ''));
$periods = ['all' => 'За всё время', 'today' => 'Сегодня', '7d' => '7 дней', 'month' => 'Этот месяц'];
$period = isset($periods[$_GET['period'] ?? '']) ? $_GET['period'] : 'all';

$where = []; $args = [];
if ($fStatus !== '') { $where[] = 'status = ?'; $args[] = $fStatus; }
if ($qs !== '') { $where[] = '(name LIKE ? OR phone LIKE ? OR email LIKE ? OR task LIKE ? OR comment LIKE ?)'; array_push($args, ...array_fill(0, 5, "%$qs%")); }
if ($period === 'today') { $where[] = 'created_at >= ?'; $args[] = date('Y-m-d 00:00:00'); }
if ($period === '7d')    { $where[] = 'created_at >= ?'; $args[] = date('Y-m-d H:i:s', time() - 7 * 86400); }
if ($period === 'month') { $where[] = 'created_at >= ?'; $args[] = date('Y-m-01 00:00:00'); }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/* ---------- Выгрузка в Excel ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zayavki-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['№', 'Дата', 'Имя', 'Телефон', 'Email', 'Вид работ', 'Задача', 'Статус', 'Ответственный', 'Сумма', 'Комментарий'], ';');
    foreach (q("SELECT * FROM requests $whereSql ORDER BY id DESC", $args) as $r) {
        fputcsv($out, [$r['id'], $r['created_at'], $r['name'], $r['phone'], $r['email'], $r['work_type'], $r['task'],
            STATUSES[$r['status']][0] ?? $r['status'], $r['assignee'], $r['amount'], $r['comment']], ';');
    }
    exit;
}

$counts = array_fill_keys(array_keys(STATUSES), 0);
foreach (q('SELECT status, COUNT(*) c FROM requests GROUP BY status') as $row) $counts[$row['status']] = (int)$row['c'];
$total = array_sum($counts);
$rows = q("SELECT * FROM requests $whereSql ORDER BY CASE WHEN status = 'new' THEN 0 ELSE 1 END, id DESC LIMIT 500", $args)->fetchAll();

$open = null;
if ($oid = (int)($_GET['id'] ?? 0)) $open = q('SELECT * FROM requests WHERE id = ?', [$oid])->fetch() ?: null;

$keep = http_build_query(array_filter(['status' => $fStatus, 'q' => $qs, 'period' => $period !== 'all' ? $period : '']));
$link = fn(array $over) => '/admin/requests.php?' . http_build_query(array_filter(array_merge(
    ['status' => $fStatus, 'q' => $qs, 'period' => $period !== 'all' ? $period : ''], $over), fn($v) => $v !== '' && $v !== null));

admin_header('Заявки', 'requests', $user);
?>
<div class="ph">
  <div><h1>Заявки с сайта</h1><div class="sub">Новые всегда вверху. Нажмите на строку, чтобы открыть заявку.</div></div>
  <div class="act"><a class="btn" href="<?= e($link(['export' => 'csv'])) ?>">Скачать в Excel</a></div>
</div>

<nav class="tabs">
  <a href="<?= e($link(['status' => ''])) ?>" class="<?= $fStatus === '' ? 'on' : '' ?>">Все <em><?= $total ?></em></a>
  <?php foreach (STATUSES as $k => [$label, $color]): ?>
    <a href="<?= e($link(['status' => $k])) ?>" class="<?= $fStatus === $k ? 'on' : '' ?>"><i style="background:<?= $color ?>"></i><?= e($label) ?> <em><?= $counts[$k] ?></em></a>
  <?php endforeach; ?>
</nav>

<form class="tools" method="get">
  <?php if ($fStatus): ?><input type="hidden" name="status" value="<?= e($fStatus) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Поиск: имя, телефон, текст заявки…">
  <select name="period" onchange="this.form.submit()"><?php foreach ($periods as $k => $l): ?><option value="<?= $k ?>" <?= $k === $period ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <button class="btn pr" type="submit">Найти</button>
</form>

<div class="split <?= $open ? 'open' : '' ?>">
  <div class="tbl">
    <?php if (!$rows): ?>
      <div class="empty"><?= $total ? 'По этому фильтру заявок нет.' : 'Заявок пока нет. Как только клиент отправит форму на сайте, она появится здесь.' ?></div>
    <?php else: ?>
    <table style="min-width:760px">
      <thead><tr><th>№</th><th>Поступила</th><th>Клиент</th><th>Вид работ</th><th>Статус</th><th>Ответственный</th><th>Сумма</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr class="click <?= $r['status'] === 'new' ? 'is-new' : '' ?> <?= $open && (int)$open['id'] === (int)$r['id'] ? 'sel' : '' ?>" onclick="location.href='<?= e($link(['id' => $r['id']])) ?>'">
          <td class="mut"><?= (int)$r['id'] ?></td>
          <td class="mut"><?= e(ago($r['created_at'])) ?></td>
          <td><div class="nm"><?= e($r['name']) ?></div><div class="sm"><?= e($r['phone']) ?></div></td>
          <td><?= e($r['work_type']) ?></td>
          <td><?= status_pill($r['status']) ?></td>
          <td><?= e($r['assignee'] ?: '—') ?></td>
          <td style="white-space:nowrap"><?= e(money($r['amount'] !== null ? (float)$r['amount'] : null)) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <?php if ($open): $ph = tel_href($open['phone']); ?>
  <aside class="card rq">
    <a class="x" href="<?= e($link([])) ?>" aria-label="Закрыть">×</a>
    <h2 style="font-size:20px">Заявка №<?= (int)$open['id'] ?></h2>
    <div class="meta"><?= e(date('d.m.Y в H:i', strtotime($open['created_at']))) ?> <?= status_pill($open['status']) ?></div>
    <dl>
      <dt>Клиент</dt><dd><?= e($open['name']) ?></dd>
      <dt>Телефон</dt><dd><?= e($open['phone']) ?></dd>
      <?php if ($open['email']): ?><dt>Email</dt><dd><?= e($open['email']) ?></dd><?php endif; ?>
      <dt>Вид работ</dt><dd><?= e($open['work_type']) ?></dd>
    </dl>
    <?php if ($open['task']): ?><div class="task"><?= e($open['task']) ?></div><?php endif; ?>
    <div class="call">
      <a class="btn pr" href="tel:<?= e($ph) ?>">Позвонить</a>
      <a class="btn" href="https://wa.me/<?= e(ltrim(preg_replace('/^0/', '996', ltrim($ph, '+')), '+')) ?>" target="_blank" rel="noopener">WhatsApp</a>
      <?php if ($open['email']): ?><a class="btn" href="mailto:<?= e($open['email']) ?>">Написать</a><?php endif; ?>
    </div>
    <form method="post" class="form" style="gap:12px">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$open['id'] ?>">
      <input type="hidden" name="back" value="<?= e($keep) ?>">
      <div class="grid2" style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div class="fld"><label for="st">Статус</label><select id="st" name="status"><?php foreach (STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= $k === $open['status'] ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label for="as">Ответственный</label>
          <?php if ($staff): ?>
            <select id="as" name="assignee"><option value="">Не назначен</option><?php foreach ($staff as $s): ?><option <?= $open['assignee'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
            <?php if ($open['assignee'] && !in_array($open['assignee'], $staff, true)): ?><option selected><?= e($open['assignee']) ?></option><?php endif; ?></select>
          <?php else: ?>
            <input id="as" name="assignee" value="<?= e($open['assignee']) ?>" placeholder="Имя">
          <?php endif; ?>
        </div>
      </div>
      <div class="fld"><label for="am">Сумма договора, сом</label><input id="am" name="amount" inputmode="decimal" value="<?= $open['amount'] !== null ? e((string)(float)$open['amount']) : '' ?>" placeholder="Например: 12000"></div>
      <div class="fld"><label for="cm">Комментарий</label><textarea id="cm" name="comment" placeholder="Договорились об отборе проб 20.11, объект на ул. …"><?= e($open['comment']) ?></textarea></div>
      <button class="btn dk" type="submit" style="padding:13px">Сохранить</button>
    </form>
    <form method="post" onsubmit="return confirm('Удалить заявку №<?= (int)$open['id'] ?>? Это нельзя отменить.')" style="border:0;padding-top:10px">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$open['id'] ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="back" value="<?= e($keep) ?>">
      <button class="btn danger sm" type="submit">Удалить заявку</button>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php admin_footer();
