<?php
/** Вход в личный кабинет клиента (и выход: ?out=1). */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/front.php';
require __DIR__ . '/../includes/client.php';
header('Cache-Control: no-store');

if (isset($_GET['out'])) { client_logout(); redirect('/kabinet/vhod.php'); }
$next = (string)($_GET['next'] ?? $_POST['next'] ?? '/kabinet/');
if (!str_starts_with($next, '/kabinet') && !str_starts_with($next, '/certification.php')) $next = '/kabinet/';
if (current_client()) redirect($next);

$err = null; $email = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    if (!csrf_ok()) $err = 'Страница была открыта слишком давно. Попробуйте ещё раз.';
    elseif (!rate_ok('client-login', 20)) $err = 'Слишком много попыток. Попробуйте через час.';
    else {
        $c = q('SELECT * FROM clients WHERE LOWER(email) = ?', [$email])->fetch();
        if ($c && password_verify((string)($_POST['password'] ?? ''), $c['pass_hash']) && ($c['status'] ?? '') !== 'blocked') {
            client_login($c);
            redirect($next);
        }
        sleep(1);
        $err = 'Неверная почта или пароль.';
    }
}

site_header(['title' => 'Вход в личный кабинет', 'description' => 'Личный кабинет клиента НТЦ «Стройстандарт»: заявки, этапы, уведомления.', 'noindex' => true]);
?>
<main class="kab-auth">
  <div class="wrap">
    <form method="post" class="kab-box">
      <div class="eyebrow">Личный кабинет</div>
      <h1>Вход</h1>
      <p class="kab-lead">Все ваши заявки на сертификацию в одном месте: этапы, сроки, уведомления о готовности сертификата.</p>
      <?php if ($err): ?><div class="kab-err"><?= e($err) ?></div><?php endif; ?>
      <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
      <label class="kab-f"><span>Электронная почта</span><input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus></label>
      <label class="kab-f"><span>Пароль</span><input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn-o" type="submit">Войти</button>
      <div class="kab-links"><a href="/kabinet/parol.php">Забыли пароль?</a><a href="/kabinet/registraciya.php<?= $next !== '/kabinet/' ? '?next=' . urlencode($next) : '' ?>">Создать кабинет</a></div>
    </form>
  </div>
</main>
<?php site_footer();
