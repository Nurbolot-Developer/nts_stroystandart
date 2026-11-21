<?php
/**
 * Заявки на сертификацию продукции.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/certification.php';
require __DIR__ . '/_layout.php';
$user = require_admin();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$r = $id ? (q('SELECT * FROM cert_requests WHERE id = ?', [$id])->fetch() ?: null) : null;

// документы и файлы
if ($r && isset($_GET['doc'])) cert_send_docx($r, (string)$_GET['doc']);
if ($r && isset($_GET['file'])) cert_send_file($r, (int)$_GET['file']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $r) {
    check_csrf();
    if (($_POST['action'] ?? '') === 'delete') {
        foreach (json_decode((string)$r['files'], true) ?: [] as $f) @unlink(cert_dir($id) . '/' . basename($f['stored']));
        @rmdir(cert_dir($id));
        q('DELETE FROM cert_requests WHERE id = ?', [$id]);
        flash("Заявка на сертификацию №$id удалена");
        redirect('/admin/certification.php');
    }
    $status = (string)($_POST['status'] ?? 'new');
    if (!isset(STATUSES[$status])) $status = 'new';
    $amountRaw = str_replace([' ', ','], ['', '.'], (string)($_POST['amount'] ?? ''));
    q('UPDATE cert_requests SET status = ?, assignee = ?, amount = ?, comment = ?, updated_at = ? WHERE id = ?', [
        $status, mb_substr(trim((string)($_POST['assignee'] ?? '')), 0, 80) ?: null,
        $amountRaw === '' ? null : (float)$amountRaw, mb_substr(trim((string)($_POST['comment'] ?? '')), 0, 5000) ?: null, now(), $id]);
    flash('Изменения сохранены');
    redirect("/admin/certification.php?id=$id");
}

$fStatus = (string)($_GET['status'] ?? '');
if ($fStatus !== '' && !isset(STATUSES[$fStatus])) $fStatus = '';
$qs = trim((string)($_GET['q'] ?? ''));
$where = []; $args = [];
if ($fStatus !== '') { $where[] = 'status = ?'; $args[] = $fStatus; }
if ($qs !== '') { $where[] = '(org_name LIKE ? OR inn LIKE ? OR phone LIKE ? OR product LIKE ?)'; array_push($args, ...array_fill(0, 4, "%$qs%")); }
$rows = q('SELECT id, created_at, status, org_name, inn, phone, product, assignee FROM cert_requests ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . " ORDER BY CASE WHEN status = 'new' THEN 0 ELSE 1 END, id DESC LIMIT 500", $args)->fetchAll();
$counts = array_fill_keys(array_keys(STATUSES), 0);
foreach (q('SELECT status, COUNT(*) c FROM cert_requests GROUP BY status') as $row) $counts[$row['status']] = (int)$row['c'];
$staff = array_values(array_filter(array_map('trim', explode("\n", setting('staff', '')))));
$link = fn(array $o) => '/admin/certification.php?' . http_build_query(array_filter(array_merge(['status' => $fStatus, 'q' => $qs], $o), fn($v) => $v !== '' && $v !== null));

admin_header('Сертификация', 'cert', $user);

if ($r):
    $d = json_decode((string)$r['data'], true) ?: [];
    $files = json_decode((string)$r['files'], true) ?: [];
    $isFile = ($d['mode'] ?? '') === 'file';
    ?>
<div class="ph">
  <div><a href="/admin/certification.php" style="color:var(--muted);text-decoration:none;font-size:14px">← Заявки на сертификацию</a>
  <h1 style="margin-top:6px">№<?= (int)$r['id'] ?> · <?= e($r['org_name']) ?></h1>
  <div class="sub"><?= e(date('d.m.Y в H:i', strtotime($r['created_at']))) ?> <?= status_pill($r['status']) ?></div></div>
  <div class="act">
    <?php if ($isFile): ?>
      <span class="tag" style="padding:8px 12px">Подана файлом: заявка во вложениях ниже</span>
    <?php else: ?>
    <a class="btn pr" href="/admin/certification.php?id=<?= (int)$r['id'] ?>&doc=zayavka">Скачать заявку (Word)</a>
    <a class="btn pr" href="/admin/certification.php?id=<?= (int)$r['id'] ?>&doc=dogovor">Скачать договор (Word)</a>
    <?php endif; ?>
  </div>
</div>
<div class="edit-wrap">
  <div style="display:grid;gap:18px;min-width:0">
    <?php if ($isFile): ?>
    <fieldset>
      <legend>Заявитель</legend>
      <dl class="kv">
        <?php foreach (['org_name' => 'Наименование заявителя', 'contact' => 'Контактное лицо', 'phone' => 'Телефон', 'email' => 'Email', 'product' => 'Продукция', 'comment' => 'Комментарий'] as $k => $l): $v = trim((string)($d[$k] ?? '')); if ($v === '') continue; ?>
          <dt><?= e($l) ?></dt><dd><?= nl2br(e($v)) ?></dd>
        <?php endforeach; ?>
      </dl>
    </fieldset>
    <?php endif; ?>
    <?php if (!$isFile) foreach (cert_sections() as $title => $fields): ?>
    <fieldset>
      <legend><?= e($title) ?></legend>
      <dl class="kv">
        <?php foreach ($fields as $k => $f): $v = trim((string)($d[$k] ?? '')); if ($k === 'production') $v = CERT_PRODUCTION[$v] ?? $v; if ($v === '') continue; ?>
          <dt><?= e($f[0]) ?></dt><dd><?= nl2br(e($v)) ?></dd>
        <?php endforeach; ?>
      </dl>
    </fieldset>
    <?php endforeach; ?>
    <fieldset>
      <legend>Приложенные файлы</legend>
      <?php if (!$files): ?><div class="help">Клиент не приложил файлы.</div><?php else: ?>
        <div class="quick"><?php foreach ($files as $i => $f): ?><a href="/admin/certification.php?id=<?= (int)$r['id'] ?>&file=<?= $i ?>"><?= e($f['name']) ?> <span><?= number_format(($f['size'] ?? 0) / 1048576, 1, ',', ' ') ?> МБ · скачать</span></a><?php endforeach; ?></div>
      <?php endif; ?>
    </fieldset>
  </div>
  <div class="edit-side">
    <div class="card">
      <div class="rq" style="padding:0;position:static">
        <div class="call" style="margin-bottom:6px">
          <a class="btn pr" href="tel:<?= e(tel_href($r['phone'])) ?>">Позвонить</a>
          <?php if ($r['email']): ?><a class="btn" href="mailto:<?= e($r['email']) ?>">Написать</a><?php endif; ?>
        </div>
      </div>
      <form method="post" class="form" style="gap:12px">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <div class="fld"><label for="st">Статус</label><select id="st" name="status"><?php foreach (STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= $k === $r['status'] ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label for="as">Ответственный</label>
          <?php if ($staff): ?><select id="as" name="assignee"><option value="">Не назначен</option><?php foreach ($staff as $s): ?><option <?= $r['assignee'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
          <?php else: ?><input id="as" name="assignee" value="<?= e($r['assignee']) ?>"><?php endif; ?></div>
        <div class="fld"><label for="am">Сумма, сом</label><input id="am" name="amount" inputmode="decimal" value="<?= $r['amount'] !== null ? e((string)(float)$r['amount']) : '' ?>"></div>
        <div class="fld"><label for="cm">Комментарий</label><textarea id="cm" name="comment" placeholder="Договор № …, счёт выставлен, образцы отобраны …"><?= e($r['comment']) ?></textarea></div>
        <button class="btn dk" type="submit" style="padding:13px">Сохранить</button>
      </form>
    </div>
    <form method="post" onsubmit="return confirm('Удалить заявку №<?= (int)$r['id'] ?> вместе с файлами клиента?')">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="delete">
      <button class="btn danger sm" type="submit">Удалить заявку</button>
    </form>
  </div>
</div>
<?php
else: ?>
<div class="ph">
  <div><h1>Заявки на сертификацию</h1><div class="sub">Приходят с формы на сайте. Заявка и договор формируются по вашим бланкам.</div></div>
  <div class="act"><a class="btn" href="/certification.php" target="_blank">Открыть форму на сайте ↗</a></div>
</div>
<nav class="tabs">
  <a href="<?= e($link(['status' => ''])) ?>" class="<?= $fStatus === '' ? 'on' : '' ?>">Все <em><?= array_sum($counts) ?></em></a>
  <?php foreach (STATUSES as $k => [$label, $color]): ?><a href="<?= e($link(['status' => $k])) ?>" class="<?= $fStatus === $k ? 'on' : '' ?>"><i style="background:<?= $color ?>"></i><?= e($label) ?> <em><?= $counts[$k] ?></em></a><?php endforeach; ?>
</nav>
<form class="tools" method="get"><?php if ($fStatus): ?><input type="hidden" name="status" value="<?= e($fStatus) ?>"><?php endif; ?><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Поиск: заявитель, ИНН, телефон, продукция…"><button class="btn pr" type="submit">Найти</button></form>
<div class="tbl">
  <?php if (!$rows): ?><div class="empty">Заявок на сертификацию пока нет. Они появятся, когда клиент заполнит форму на странице «Заявка на сертификацию».</div>
  <?php else: ?>
  <table style="min-width:760px">
    <thead><tr><th>№</th><th>Поступила</th><th>Заявитель</th><th>Продукция</th><th>Статус</th><th>Ответственный</th></tr></thead>
    <tbody><?php foreach ($rows as $x): ?>
      <tr class="click <?= $x['status'] === 'new' ? 'is-new' : '' ?>" onclick="location.href='/admin/certification.php?id=<?= (int)$x['id'] ?>'">
        <td class="mut"><?= (int)$x['id'] ?></td><td class="mut"><?= e(ago($x['created_at'])) ?></td>
        <td><div class="nm"><?= e($x['org_name']) ?></div><div class="sm"><?= $x['inn'] ? 'ИНН ' . e($x['inn']) . ' · ' : 'файлом · ' ?><?= e($x['phone']) ?></div></td>
        <td class="sm" style="max-width:280px"><?= e(mb_strimwidth((string)$x['product'], 0, 90, '…')) ?></td>
        <td><?= status_pill($x['status']) ?></td><td><?= e($x['assignee'] ?: '—') ?></td>
      </tr><?php endforeach; ?></tbody>
  </table>
  <?php endif; ?>
</div>
<?php endif;
admin_footer();
