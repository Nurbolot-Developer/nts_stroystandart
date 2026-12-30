<?php
/**
 * «Мои дела» — стартовая страница: что ждёт именно этого человека, с кнопкой следующего шага.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$isAdmin = !is_staff($user);

$all = my_tasks($user);
$f = (int)($_GET['s'] ?? 0);
$byStage = [];
foreach ($all as $w) $byStage[(int)$w['stage']] = ($byStage[(int)$w['stage']] ?? 0) + 1;
ksort($byStage);
$list = $f ? array_values(array_filter($all, fn($w) => (int)$w['stage'] === $f)) : $all;
$late = count(array_filter($all, fn($w) => $w['_late']));
$soon = count(array_filter($all, fn($w) => $w['_soon']));

$inbox = [];
if ($isAdmin) {
    $n = (int)q("SELECT COUNT(*) FROM cert_requests WHERE status = 'new'")->fetchColumn();
    if ($n) $inbox[] = ['/admin/certification.php', $n, 'онлайн-заявк' . ($n % 10 === 1 && $n % 100 !== 11 ? 'а' : ($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 10 || $n % 100 >= 20) ? 'и' : '')) . ' на сертификацию', 'проверить и принять'];
    $n = (int)q("SELECT COUNT(*) FROM requests WHERE status = 'new'")->fetchColumn();
    if ($n) $inbox[] = ['/admin/requests.php?status=new', $n, 'обращени' . ($n % 10 === 1 && $n % 100 !== 11 ? 'е' : 'я') . ' с сайта', 'перезвонить клиенту'];
}
if (is_expert($user)) {
    $n = (int)q('SELECT COUNT(*) FROM works WHERE stage BETWEEN 1 AND 4 AND eta_date IS NULL')->fetchColumn();
    if ($n) $inbox[] = ['/admin/works.php?v=noeta', $n, 'заяв' . ($n % 10 === 1 && $n % 100 !== 11 ? 'ка' : ($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 10 || $n % 100 >= 20) ? 'ки' : 'ок')) . ' без срока готовности', 'эксперту: поставить сроки'];
}
$h = (int)date('G');
$hello = $h < 5 ? 'Доброй ночи' : ($h < 12 ? 'Доброе утро' : ($h < 18 ? 'Добрый день' : 'Добрый вечер'));
$name = trim((string)($user['name'] ?: $user['login']));
$name = preg_replace('~\s*\(.*\)$~u', '', $name);

admin_header('Мои дела', 'today', $user);
?>
<div class="td-hero">
  <div>
    <h1><?= e($hello) ?>, <?= e($name) ?></h1>
    <div class="sub"><?= e(ru_date(date('Y-m-d'))) ?> · <?= $all ? 'ждут вас: <b>' . count($all) . '</b>' : 'всё сделано' ?></div>
  </div>
  <?php if ($all): ?>
  <div class="td-sum">
    <?php if ($late): ?><span class="late"><b><?= $late ?></b>просрочено</span><?php endif; ?>
    <?php if ($soon): ?><span class="soon"><b><?= $soon ?></b>срок ≤ 3 дн.</span><?php endif; ?>
    <span><b><?= count($all) ?></b>всего дел</span>
  </div>
  <?php endif; ?>
</div>

<?php if ($inbox): ?>
<div class="td-inbox">
  <?php foreach ($inbox as [$href, $n, $what, $hint]): ?>
    <a href="<?= e($href) ?>"><b><?= $n ?></b><span><?= e($what) ?><small><?= e($hint) ?> →</small></span></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (count($byStage) > 1): ?>
<nav class="seg td-seg" aria-label="Этап">
  <a href="/admin/today.php" class="<?= $f ? '' : 'on' ?>">Все · <?= count($all) ?></a>
  <?php foreach ($byStage as $s => $c): ?><a href="/admin/today.php?s=<?= $s ?>" class="<?= $f === $s ? 'on' : '' ?>"><?= e(WORK_STAGES[$s]['name']) ?> · <?= $c ?></a><?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (!$list): ?>
  <div class="card td-empty">
    <div class="td-ok">✓</div>
    <h2>Все дела сделаны</h2>
    <p class="mut">Как только по заявке дойдёт очередь до вашего этапа, она появится здесь, а в колокольчике придёт уведомление.</p>
    <a class="btn" href="/admin/works.php">Открыть журнал заявок</a>
  </div>
<?php else: ?>
  <div class="td-list">
    <?php foreach ($list as $w) echo task_row($w, $user, '/admin/today.php' . ($f ? '?s=' . $f : '')); ?>
  </div>
  <p class="mut td-foot">Сначала — просроченные, потом те, что ждут дольше всех. Нажмите на название, чтобы открыть карточку заявки.</p>
<?php endif; ?>
<?php admin_footer();
