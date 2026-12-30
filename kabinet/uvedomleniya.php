<?php
/** Уведомления клиента: смена этапа, сертификат готов, дата выдачи. При открытии — отмечаются прочитанными. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/front.php';
require __DIR__ . '/../includes/client.php';
$c = require_client();
$list = q('SELECT n.*, w.track_token FROM client_notices n LEFT JOIN works w ON w.id = n.work_id WHERE n.client_id = ? ORDER BY n.id DESC LIMIT 100', [(int)$c['id']])->fetchAll();
q('UPDATE client_notices SET read_at = ? WHERE client_id = ? AND read_at IS NULL', [now(), (int)$c['id']]);

site_header(['title' => 'Уведомления', 'noindex' => true]);
?>
<main class="kab">
  <div class="wrap">
    <div class="kab-head"><div><div class="eyebrow">Личный кабинет</div><h1>Уведомления</h1></div></div>
    <?= kab_nav('uved', $c) ?>
    <?php if (!$list): ?>
      <div class="kab-empty"><b>Уведомлений пока нет</b><p>Здесь появятся сообщения: заявка зарегистрирована, протокол готов, сертификат готов к выдаче. Те же сообщения приходят на почту <?= e($c['email']) ?>.</p></div>
    <?php else: ?>
      <div class="kab-notes">
      <?php foreach ($list as $n): ?>
        <a class="kab-n<?= $n['read_at'] ? '' : ' new' ?>" href="<?= $n['track_token'] ? '/status.php?t=' . e($n['track_token']) : '/kabinet/' ?>">
          <span><?= e($n['text']) ?></span><small><?= e(date('d.m.Y H:i', strtotime($n['created_at']))) ?></small></a>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</main>
<?php site_footer();
