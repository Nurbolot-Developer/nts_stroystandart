<?php
/**
 * Статус заявки для клиента: по личной ссылке или по № заявки и телефону.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/front.php';
require __DIR__ . '/includes/tracking.php';

/** Не больше 10 попыток поиска в час с одного адреса. */
function track_attempt_ok(): bool
{
    $dir = ROOT . '/storage/track';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $f = $dir . '/' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|track'), 0, 24);
    $list = array_filter(array_map('intval', explode(',', (string)@file_get_contents($f))), fn($t) => $t > time() - 3600);
    if (count($list) >= 10) return false;
    $list[] = time();
    @file_put_contents($f, implode(',', $list), LOCK_EX);
    return true;
}

$t = (string)($_GET['t'] ?? '');
$err = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $no = trim(preg_replace('/^№\s*/u', '', (string)($_POST['no'] ?? '')));
    $ph = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
    if ($no === '' || strlen($ph) < 6) $err = 'Укажите № заявки и телефон, который вы оставляли в заявке.';
    elseif (!track_attempt_ok()) $err = 'Слишком много попыток. Попробуйте через час или позвоните нам.';
    else {
        $found = null;
        foreach (q('SELECT * FROM works WHERE app_key = ? ORDER BY year DESC, id DESC LIMIT 5', [sample_key($no)])->fetchAll() as $w) {
            $p = preg_replace('/\D/', '', (string)$w['phone']);
            if ($p === '' && $w['cert_request_id']) $p = preg_replace('/\D/', '', (string)q('SELECT phone FROM cert_requests WHERE id = ?', [$w['cert_request_id']])->fetchColumn());
            if ($p !== '' && substr($p, -6) === substr($ph, -6)) { $found = $w; break; }
        }
        if ($found) redirect('/status.php?t=' . track_token($found));
        $err = 'Заявку с таким номером и телефоном не нашли. Проверьте номер или позвоните нам — подскажем.';
    }
}

[$w, $c] = $t !== '' ? track_find($t) : [null, null];
if ($t !== '' && !$w && !$c) $err = $err ?? 'Ссылка устарела или неверна. Найдите заявку по номеру и телефону.';
$steps = ($w || $c) ? client_steps($w, $c) : [];
$cur = 0;
foreach ($steps as $i => $s) if ($s[3] !== 'wait') $cur = $i;
$done = $w && (int)$w['stage'] >= 8;
$company = $w['company'] ?? ($c['org_name'] ?? '');
$product = $w['product'] ?? ($c['product'] ?? '');
$phone = setting('phone');
$wa = preg_replace('/\D/', '', (string)setting('whatsapp', $phone));

site_header(['title' => 'Статус заявки', 'description' => 'Узнайте, на каком этапе ваша заявка на сертификацию или испытания.', 'noindex' => true]);
?>
<main>
  <div class="page-hero">
    <div class="wrap">
      <nav class="crumbs" aria-label="Навигация"><a href="/">Главная</a><span><a href="/certification.php">Заявка на сертификацию</a></span></nav>
      <div class="eyebrow">Ход работы</div>
      <h1><?= $steps ? ($done ? 'Работа завершена' : e($steps[$cur][0])) : 'Статус заявки' ?></h1>
    </div>
  </div>
  <section>
    <div class="wrap trk">
<?php if ($steps): ?>
      <div class="trk-main">
        <div class="trk-head">
          <div><small>Заявка</small><b><?= $w && $w['app_no'] ? '№ ' . e($w['app_no']) . ($w['app_date'] ? ' от ' . e(date('d.m.Y', strtotime($w['app_date']))) : '') : 'с сайта № ' . (int)($c['id'] ?? 0) ?></b></div>
          <div><small>Заявитель</small><b><?= e($company ?: '—') ?></b></div>
          <?php if ($w && !$done && (int)$w['stage'] >= 5 && !empty($w['issue_plan'])): ?><div><small>Сертификат можно забрать</small><b><?= e(date('d.m.Y', strtotime($w['issue_plan']))) ?></b></div>
          <?php elseif ($w && !$done && ($w['eta_date'] ?? null ?: $w['due_date'])): ?><div><small>Будет готово примерно</small><b><?= e(date('d.m.Y', strtotime($w['eta_date'] ?: $w['due_date']))) ?></b></div><?php endif; ?>
        </div>
        <?php if ($product): ?><p class="trk-prod"><?= e(mb_strimwidth((string)$product, 0, 220, '…')) ?></p><?php endif; ?>
        <div class="trk-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?= count($steps) - 1 ?>" aria-valuenow="<?= $cur ?>"><i style="width:<?= round($cur * 100 / (count($steps) - 1)) ?>%"></i></div>
        <ol class="trk-steps">
          <?php foreach ($steps as $i => [$name, $text, $date, $state]): ?>
            <li class="<?= $state ?>">
              <span class="dot"><?= $state === 'done' ? '✓' : $i + 1 ?></span>
              <div><b><?= e($name) ?></b><?php if ($state !== 'wait' || $i === count($steps) - 1 && $done): ?><p><?= e($text) ?></p><?php endif; ?></div>
              <time><?= $date && $state !== 'wait' ? e(date('d.m.Y', strtotime($date))) : ($state === 'now' ? 'сейчас' : '') ?></time>
            </li>
          <?php endforeach; ?>
        </ol>
        <p class="cnote">Страница обновляется сама по мере работы. Сохраните ссылку в закладках — по ней можно проверить статус в любое время.</p>
      </div>
      <aside class="csteps">
        <h3>Вопросы по заявке?</h3>
        <p style="margin:0 0 14px;opacity:.85">Назовите номер заявки — специалист подскажет детали.</p>
        <a class="ph" href="tel:<?= e(tel_href($phone)) ?>"><?= e($phone) ?></a>
        <?php if ($wa): ?><a class="btn btn-l" style="margin-top:12px;width:100%;justify-content:center" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Здравствуйте! Вопрос по заявке' . ($w && $w['app_no'] ? ' № ' . $w['app_no'] : '')) ?>" target="_blank" rel="noopener">Написать в WhatsApp</a><?php endif; ?>
        <p style="margin:16px 0 0;font-size:14px;opacity:.75"><?= e(setting('address')) ?></p>
      </aside>
<?php else: ?>
      <div class="trk-main">
        <?php if ($err): ?><div class="cerr" style="margin-bottom:16px"><?= e($err) ?></div><?php endif; ?>
        <h2 style="margin-top:0">Найти заявку</h2>
        <p class="cnote" style="margin-top:0">Введите № заявки (его сообщил специалист или он есть в договоре) и телефон, который вы указывали.</p>
        <form method="post" class="trk-find" autocomplete="on">
          <?= csrf_field() ?>
          <div class="cf"><label for="t_no">№ заявки</label><input id="t_no" name="no" required placeholder="например 758" value="<?= e((string)($_POST['no'] ?? '')) ?>"></div>
          <div class="cf"><label for="t_ph">Телефон</label><input id="t_ph" name="phone" type="tel" required placeholder="+996" value="<?= e((string)($_POST['phone'] ?? '')) ?>"></div>
          <button class="btn btn-l" type="submit">Показать статус</button>
        </form>
        <p class="cnote">Подавали заявку на сайте? Ссылка на статус есть на странице «Заявка отправлена» и в письме от нас.</p>
      </div>
      <aside class="csteps">
        <h3>Как проходит работа</h3>
        <ol>
          <li><b>Регистрация</b> заявки</li>
          <li><b>Образцы и испытания</b> в лаборатории</li>
          <li><b>Протокол испытаний</b></li>
          <li><b>Сертификат</b> — оформление и выдача</li>
        </ol>
        <a class="ph" href="tel:<?= e(tel_href($phone)) ?>"><?= e($phone) ?></a>
      </aside>
<?php endif; ?>
    </div>
  </section>
</main>
<?php site_footer();
