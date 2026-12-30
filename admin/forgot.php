<?php
/**
 * «Забыли пароль?»: письмо со ссылкой на 1 час → новый пароль. Ссылка одноразовая (привязана к старому паролю).
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/staff.php';
header('Cache-Control: no-store');

$t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$errors = []; $done = null;
$tu = $t !== '' ? staff_token_user('reset', $t) : null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok()) $errors[] = 'Страница была открыта слишком давно. Попробуйте ещё раз.';
    elseif ($t !== '') {
        if (!$tu) $errors[] = 'Ссылка устарела. Запросите новую.';
        elseif (mb_strlen($_POST['password'] ?? '') < 8) $errors[] = 'Пароль — не короче 8 символов.';
        elseif (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) $errors[] = 'Пароли не совпадают.';
        else {
            q('UPDATE users SET pass_hash = ?, email_ok_at = COALESCE(email_ok_at, ?) WHERE id = ?', [password_hash((string)$_POST['password'], PASSWORD_DEFAULT), now(), (int)$tu['id']]);
            $done = ['ok', 'Пароль изменён ✓', 'Теперь войдите с новым паролем.'];
        }
    } elseif (!rate_ok('forgot', 5)) $errors[] = 'Слишком много попыток. Попробуйте через час.';
    else {
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $u = filter_var($email, FILTER_VALIDATE_EMAIL) ? q('SELECT * FROM users WHERE LOWER(email) = ? OR LOWER(login) = ?', [$email, $email])->fetch() : null;
        if ($u && $u['email']) send_reset_mail($u);
        // одинаковый ответ — чтобы по форме нельзя было узнать, чья почта зарегистрирована
        $done = ['ok', 'Проверьте почту', 'Если такая почта есть в системе, мы отправили на неё ссылку для нового пароля. Ссылка действует 1 час. Письма нет — загляните в «Спам» или обратитесь к администратору.'];
    }
}

auth_page_start('Восстановление пароля');
?>
<div class="login-card form">
  <?= auth_logo('КАБИНЕТ СОТРУДНИКА') ?>
<?php if ($done): ?>
  <div class="reg-done ok"><b><?= e($done[1]) ?></b><p><?= e($done[2]) ?></p></div>
  <a class="btn pr" href="/admin/login.php" style="padding:14px;justify-content:center">Ко входу</a>
<?php elseif ($t !== '' && !$tu): ?>
  <div class="reg-done err"><b>Ссылка устарела</b><p>Ссылка действует 1 час и только один раз. Запросите новую.</p></div>
  <a class="btn pr" href="/admin/forgot.php" style="padding:14px;justify-content:center">Запросить новую ссылку</a>
<?php else: ?>
  <form method="post" style="display:grid;gap:14px">
    <h1 style="font-size:24px;margin:0"><?= $tu ? 'Новый пароль' : 'Забыли пароль?' ?></h1>
    <?php if ($errors): ?><div class="err" style="margin:0"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <?php if ($tu): ?>
      <input type="hidden" name="t" value="<?= e($t) ?>">
      <p class="mut" style="margin:0;font-size:14px"><?= e($tu['name']) ?>, придумайте новый пароль.</p>
      <div class="fld"><label for="f_p1">Новый пароль</label><input id="f_p1" name="password" type="password" required minlength="8" autocomplete="new-password" autofocus><div class="hint">Не короче 8 символов</div></div>
      <div class="fld"><label for="f_p2">Ещё раз</label><input id="f_p2" name="password2" type="password" required minlength="8" autocomplete="new-password"></div>
      <button class="btn pr" type="submit" style="padding:14px">Сохранить пароль</button>
    <?php else: ?>
      <p class="mut" style="margin:0;font-size:14px">Укажите почту, с которой регистрировались, — пришлём ссылку для нового пароля.</p>
      <div class="fld"><label for="f_email">Электронная почта</label><input id="f_email" name="email" type="email" required autocomplete="email" autofocus></div>
      <button class="btn pr" type="submit" style="padding:14px">Отправить ссылку</button>
    <?php endif; ?>
    <a href="/admin/login.php" style="color:var(--muted);font-size:14px;text-align:center">← Ко входу</a>
  </form>
<?php endif; ?>
</div>
</body></html>
