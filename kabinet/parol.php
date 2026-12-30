<?php
/** Клиент: «Забыли пароль?» — письмо со ссылкой на 1 час, затем новый пароль. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/front.php';
require __DIR__ . '/../includes/client.php';
header('Cache-Control: no-store');

$t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$c = $t !== '' ? client_token_find('creset', $t) : null;
$err = null; $done = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok()) $err = 'Страница была открыта слишком давно. Попробуйте ещё раз.';
    elseif ($t !== '') {
        if (!$c) $err = 'Ссылка устарела. Запросите новую.';
        elseif (mb_strlen($_POST['password'] ?? '') < 8) $err = 'Пароль — не короче 8 символов.';
        elseif (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) $err = 'Пароли не совпадают.';
        else {
            q('UPDATE clients SET pass_hash = ?, email_ok_at = COALESCE(email_ok_at, ?) WHERE id = ?', [password_hash((string)$_POST['password'], PASSWORD_DEFAULT), now(), (int)$c['id']]);
            $done = ['Пароль изменён ✓', 'Теперь войдите с новым паролем.'];
        }
    } elseif (!rate_ok('client-forgot', 5)) $err = 'Слишком много попыток. Попробуйте через час.';
    else {
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $x = filter_var($email, FILTER_VALIDATE_EMAIL) ? q('SELECT * FROM clients WHERE LOWER(email) = ?', [$email])->fetch() : null;
        if ($x) client_send_reset($x);
        $done = ['Проверьте почту', 'Если кабинет с такой почтой есть, мы отправили ссылку для нового пароля. Она действует 1 час. Нет письма — проверьте «Спам» или позвоните нам: ' . setting('phone') . '.'];
    }
}

site_header(['title' => 'Восстановление пароля', 'noindex' => true]);
?>
<main class="kab-auth">
  <div class="wrap">
    <?php if ($done): ?>
    <div class="kab-box"><div class="eyebrow">Личный кабинет</div><h1><?= e($done[0]) ?></h1><p class="kab-lead"><?= e($done[1]) ?></p><a class="btn btn-o" href="/kabinet/vhod.php">Ко входу</a></div>
    <?php elseif ($t !== '' && !$c): ?>
    <div class="kab-box"><div class="eyebrow">Личный кабинет</div><h1>Ссылка устарела</h1><p class="kab-lead">Ссылка действует 1 час и только один раз.</p><a class="btn btn-o" href="/kabinet/parol.php">Запросить новую</a></div>
    <?php else: ?>
    <form method="post" class="kab-box">
      <div class="eyebrow">Личный кабинет</div>
      <h1><?= $c ? 'Новый пароль' : 'Забыли пароль?' ?></h1>
      <?php if ($err): ?><div class="kab-err"><?= e($err) ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <?php if ($c): ?>
        <input type="hidden" name="t" value="<?= e($t) ?>">
        <label class="kab-f"><span>Новый пароль</span><input type="password" name="password" required minlength="8" autocomplete="new-password" autofocus><small>Не короче 8 символов</small></label>
        <label class="kab-f"><span>Ещё раз</span><input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
        <button class="btn btn-o" type="submit">Сохранить пароль</button>
      <?php else: ?>
        <p class="kab-lead">Укажите почту кабинета — пришлём ссылку для нового пароля.</p>
        <label class="kab-f"><span>Электронная почта</span><input type="email" name="email" required autocomplete="email" autofocus></label>
        <button class="btn btn-o" type="submit">Отправить ссылку</button>
      <?php endif; ?>
      <div class="kab-links"><a href="/kabinet/vhod.php">← Ко входу</a></div>
    </form>
    <?php endif; ?>
  </div>
</main>
<?php site_footer();
