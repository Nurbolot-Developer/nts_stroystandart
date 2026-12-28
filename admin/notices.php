<?php
/**
 * Уведомления сотрудника: что пришло на его этапы.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$uid = (int)$user['id'];

if (isset($_GET['count'])) {
    header('Content-Type: application/json');
    echo json_encode(['n' => (int)q('SELECT COUNT(*) FROM notices WHERE user_id = ? AND read_at IS NULL', [$uid])->fetchColumn()]);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    q('UPDATE notices SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $uid]);
    flash('Все уведомления отмечены прочитанными');
    redirect('/admin/notices.php');
}
if ($go = (int)($_GET['go'] ?? 0)) {
    $n = q('SELECT * FROM notices WHERE id = ? AND user_id = ?', [$go, $uid])->fetch();
    if ($n) {
        q('UPDATE notices SET read_at = COALESCE(read_at, ?) WHERE id = ?', [now(), $go]);
        redirect('/admin/works.php?id=' . (int)$n['work_id']);
    }
}
$rows = q('SELECT * FROM notices WHERE user_id = ? ORDER BY id DESC LIMIT 200', [$uid])->fetchAll();
$unread = count(array_filter($rows, fn($r) => !$r['read_at']));
admin_header('Уведомления', 'notices', $user);
?>
<div class="ph"><div><h1>Уведомления</h1><div class="sub"><?= $unread ? 'Новых: ' . $unread : 'Новых нет' ?></div></div>
<?php if ($unread): ?><div class="act"><form method="post" style="margin:0"><?= csrf_field() ?><button class="btn" type="submit">Отметить все прочитанными</button></form></div><?php endif; ?></div>
<div class="card notices">
<?php if (!$rows): ?><div class="empty">Пока уведомлений нет. Они появятся, когда заявка придёт на ваш этап.</div><?php endif; ?>
<?php foreach ($rows as $r): ?>
  <a class="nt<?= $r['read_at'] ? '' : ' new' ?>" href="/admin/notices.php?go=<?= (int)$r['id'] ?>"><span class="dot"></span><span><b><?= e($r['text']) ?></b><small><?= e(ago($r['created_at'])) ?></small></span><span class="go">Открыть →</span></a>
<?php endforeach; ?>
</div>
<?php admin_footer();
