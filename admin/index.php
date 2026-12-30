<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
$user = require_admin();

$today = (int)q('SELECT COUNT(*) FROM requests WHERE created_at >= ?', [date('Y-m-d 00:00:00')])->fetchColumn();
$month = (int)q('SELECT COUNT(*) FROM requests WHERE created_at >= ?', [date('Y-m-01 00:00:00')])->fetchColumn();
$new = (int)q("SELECT COUNT(*) FROM requests WHERE status = 'new'")->fetchColumn();
$overdue = (int)q("SELECT COUNT(*) FROM requests WHERE status = 'new' AND created_at < ?", [date('Y-m-d H:i:s', time() - 1800)])->fetchColumn();
$monthSum = (float)q("SELECT COALESCE(SUM(amount),0) FROM requests WHERE status = 'done' AND updated_at >= ?", [date('Y-m-01 00:00:00')])->fetchColumn();
$latest = q("SELECT * FROM requests ORDER BY CASE WHEN status = 'new' THEN 0 ELSE 1 END, id DESC LIMIT 8")->fetchAll();

// заявки по дням за 14 дней
$days = [];
for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i day"))] = 0;
foreach (q('SELECT created_at FROM requests WHERE created_at >= ?', [array_key_first($days) . ' 00:00:00']) as $r) {
    $d = substr($r['created_at'], 0, 10);
    if (isset($days[$d])) $days[$d]++;
}
$maxDay = max(1, max($days));

$certWarn = q("SELECT title, number, valid_until FROM certificates WHERE published = 1 AND valid_until IS NOT NULL AND valid_until <= ? ORDER BY valid_until", [date('Y-m-d', strtotime('+90 days'))])->fetchAll();
$counts = [];
foreach (['services', 'news', 'team', 'documents'] as $t) $counts[$t] = (int)q("SELECT COUNT(*) FROM $t")->fetchColumn();

$tasks = my_tasks($user);
admin_header('Обзор', 'dash', $user);
?>
<div class="ph">
  <div><h1>Здравствуйте, <?= e($user['name'] ?: $user['login']) ?></h1><div class="sub"><?= e(ru_date(date('Y-m-d'))) ?></div></div>
  <div class="act"><a class="btn pr" href="/admin/requests.php?status=new">Новые заявки<?= $new ? " · $new" : '' ?></a></div>
</div>

<?php foreach ($certWarn as $cw): $past = $cw['valid_until'] < date('Y-m-d'); ?>
  <div class="<?= $past ? 'err' : 'flash' ?>" style="<?= $past ? '' : 'background:#FFF3E8;color:#9A3412;border-color:#F9C9A3' ?>">
    <?= e($cw['title']) ?><?= $cw['number'] ? ' № ' . e($cw['number']) : '' ?>: <?= $past ? 'срок действия истёк ' . e(date('d.m.Y', strtotime($cw['valid_until']))) . '. На сайте он больше не показывается.' : 'действует до ' . e(date('d.m.Y', strtotime($cw['valid_until']))) . '. Не забудьте продлить и загрузить новый.' ?>
    <a href="/admin/content.php?e=certificates" style="font-weight:600">Открыть</a>
  </div>
<?php endforeach; ?>
<div class="card pad td-mini">
  <div class="td-mini-h"><h2>Мои дела<?= $tasks ? ' · ' . count($tasks) : '' ?></h2><a href="/admin/today.php">Все дела →</a></div>
  <?php if (!$tasks): ?><p class="mut" style="margin:6px 0 0">Всё сделано — новых дел нет.</p>
  <?php else: ?><div class="td-list"><?php foreach (array_slice($tasks, 0, 5) as $w) echo task_row($w, $user, '/admin/'); ?></div><?php endif; ?>
</div>

<div class="kpi">
  <div><b><?= $today ?></b><span>заявок сегодня</span></div>
  <div><b><?= $month ?></b><span>заявок в этом месяце</span></div>
  <div class="<?= $overdue ? 'warn' : '' ?>"><b><?= $overdue ?></b><span>новых ждут звонка больше 30 минут</span></div>
  <div><b><?= e(money($monthSum)) ?></b><span>сумма выданных протоколов за месяц</span></div>
</div>

<div class="dash">
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 20px 6px"><h2>Последние заявки</h2><a href="/admin/requests.php" style="font-size:14px;color:var(--orange-d);font-weight:600;text-decoration:none">Все заявки →</a></div>
    <?php if (!$latest): ?>
      <div class="empty">Заявок пока нет. Они появятся здесь, как только клиент отправит форму на сайте.</div>
    <?php else: ?>
    <div style="overflow-x:auto"><table>
      <?php foreach ($latest as $r): ?>
        <tr class="click <?= $r['status'] === 'new' ? 'is-new' : '' ?>" onclick="location.href='/admin/requests.php?id=<?= (int)$r['id'] ?>'">
          <td><div class="nm"><?= e($r['name']) ?></div><div class="sm"><?= e($r['phone']) ?></div></td>
          <td class="sm"><?= e($r['work_type']) ?></td>
          <td><?= status_pill($r['status']) ?></td>
          <td class="mut"><?= e(ago($r['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </div>

  <div style="display:grid;gap:18px">
    <div class="card pad">
      <h2>Заявки за 14 дней</h2>
      <div class="bars" aria-label="Количество заявок по дням">
        <?php foreach ($days as $d => $c): ?><div class="<?= $d === date('Y-m-d') ? 'today' : '' ?>" style="height:<?= max(3, round($c / $maxDay * 100)) ?>%" title="<?= e(date('d.m', strtotime($d))) ?>: <?= $c ?>"></div><?php endforeach; ?>
      </div>
      <div class="bars-l"><span><?= e(date('d.m', strtotime(array_key_first($days)))) ?></span><span>сегодня</span></div>
    </div>
    <div class="card pad">
      <h2 style="margin-bottom:12px">Содержимое сайта</h2>
      <div class="quick">
        <a href="/admin/content.php?e=news&new=1">Добавить новость <span><?= $counts['news'] ?> всего</span></a>
        <a href="/admin/certification.php">Заявки на сертификацию <span><?= (int)q("SELECT COUNT(*) FROM cert_requests WHERE status = 'new'")->fetchColumn() ?> новых</span></a>
        <a href="/admin/content.php?e=certificates">Аттестаты ОС, ИЛ, ОК <span>сканы и PDF областей</span></a>
        <a href="/admin/scope-import.php">Область аккредитации <span>вставить из Word</span></a>
        <a href="/admin/content.php?e=documents&new=1">Загрузить документ <span><?= $counts['documents'] ?> всего</span></a>
        <a href="/admin/content.php?e=team&new=1">Добавить сотрудника <span><?= $counts['team'] ?> всего</span></a>
        <a href="/admin/content.php?e=services">Изменить услуги <span><?= $counts['services'] ?> всего</span></a>
        <a href="/admin/settings.php">Контакты и тексты главной <span>настройки</span></a>
      </div>
    </div>
  </div>
</div>
<?php admin_footer();
