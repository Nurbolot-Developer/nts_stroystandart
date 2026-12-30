<?php
/** Регистрация клиента: почта, компания, контактное лицо, телефон, пароль. Подтверждение почты — ссылкой из письма. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/front.php';
require __DIR__ . '/../includes/client.php';
header('Cache-Control: no-store');

$next = (string)($_GET['next'] ?? $_POST['next'] ?? '/kabinet/');
if (!str_starts_with($next, '/kabinet') && !str_starts_with($next, '/certification.php')) $next = '/kabinet/';
$errors = []; $v = []; $done = null;

if (isset($_GET['confirm'])) {
    $c = client_token_find('cconfirm', (string)$_GET['confirm']);
    if ($c) {
        if (!$c['email_ok_at']) q('UPDATE clients SET email_ok_at = ? WHERE id = ?', [now(), (int)$c['id']]);
        $done = ['ok', 'Почта подтверждена ✓', 'Теперь в кабинете видны все заявки, поданные с этой почты.'];
    } else $done = ['err', 'Ссылка устарела', 'Войдите в кабинет — там можно отправить письмо ещё раз.'];
} elseif (current_client()) redirect('/kabinet/');

if (!$done && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $v = array_map(fn($x) => is_string($x) ? trim($x) : '', $_POST);
    $email = mb_strtolower($v['email'] ?? '');
    if (!csrf_ok()) $errors[] = 'Страница была открыта слишком давно. Заполните форму ещё раз.';
    elseif (($v['website'] ?? '') !== '') $errors[] = 'Ошибка формы.';
    elseif (!rate_ok('client-register', 5)) $errors[] = 'Слишком много попыток. Попробуйте через час.';
    else {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Укажите правильную электронную почту.';
        elseif (q('SELECT COUNT(*) FROM clients WHERE LOWER(email) = ?', [$email])->fetchColumn()) $errors[] = 'Кабинет с этой почтой уже есть. Войдите или восстановите пароль.';
        if (mb_strlen($v['company'] ?? '') < 2) $errors[] = 'Укажите организацию или ИП.';
        if (strlen(preg_replace('/\D/', '', $v['phone'] ?? '')) < 9) $errors[] = 'Проверьте номер телефона.';
        if (mb_strlen($_POST['password'] ?? '') < 8) $errors[] = 'Пароль — не короче 8 символов.';
        elseif (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) $errors[] = 'Пароли не совпадают.';
        if (empty($_POST['consent'])) $errors[] = 'Нужно согласие на обработку персональных данных.';
        if (!$errors) {
            q('INSERT INTO clients (email, pass_hash, name, company, phone, created_at) VALUES (?,?,?,?,?,?)',
                [$email, password_hash((string)$_POST['password'], PASSWORD_DEFAULT), mb_substr($v['name'] ?? '', 0, 160), mb_substr($v['company'], 0, 250), mb_substr($v['phone'], 0, 40), now()]);
            $c = q('SELECT * FROM clients WHERE LOWER(email) = ?', [$email])->fetch();
            client_send_confirm($c);
            client_login($c);
            flash('Кабинет создан. Мы отправили письмо на ' . $email . ' — подтвердите почту, чтобы увидеть все прежние заявки.');
            redirect($next);
        }
    }
}

site_header(['title' => 'Создать личный кабинет', 'description' => 'Личный кабинет клиента НТЦ «Стройстандарт».', 'noindex' => true]);
?>
<main class="kab-auth">
  <div class="wrap">
<?php if ($done): ?>
    <div class="kab-box"><div class="eyebrow">Личный кабинет</div><h1><?= e($done[1]) ?></h1><p class="kab-lead"><?= e($done[2]) ?></p><a class="btn btn-o" href="/kabinet/">Открыть кабинет</a></div>
<?php else: ?>
    <form method="post" class="kab-box wide">
      <div class="eyebrow">Личный кабинет</div>
      <h1>Создать кабинет</h1>
      <p class="kab-lead">Подавайте заявки без повторного ввода данных, следите за этапами и получайте уведомление, когда сертификат готов.</p>
      <?php if ($errors): ?><div class="kab-err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
      <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
      <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
      <label class="kab-f"><span>Организация или ИП</span><input name="company" value="<?= e($v['company'] ?? '') ?>" required autocomplete="organization" placeholder="ОсОО «СтройБетон» или ИП Асанов Б."></label>
      <div class="kab-2">
        <label class="kab-f"><span>Контактное лицо</span><input name="name" value="<?= e($v['name'] ?? '') ?>" autocomplete="name" placeholder="Имя и должность"></label>
        <label class="kab-f"><span>Телефон</span><input type="tel" name="phone" value="<?= e($v['phone'] ?? '') ?>" required autocomplete="tel" placeholder="+996"></label>
      </div>
      <label class="kab-f"><span>Электронная почта</span><input type="email" name="email" value="<?= e($v['email'] ?? '') ?>" required autocomplete="email"><small>Если вы уже подавали заявки с этой почтой — после подтверждения они появятся в кабинете.</small></label>
      <div class="kab-2">
        <label class="kab-f"><span>Пароль</span><input type="password" name="password" required minlength="8" autocomplete="new-password"><small>Не короче 8 символов</small></label>
        <label class="kab-f"><span>Пароль ещё раз</span><input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
      </div>
      <label class="ccheck"><input type="checkbox" name="consent" value="1" <?= !empty($_POST['consent']) ? 'checked' : '' ?>> Согласен на обработку персональных данных</label>
      <button class="btn btn-o" type="submit">Создать кабинет</button>
      <div class="kab-links"><a href="/kabinet/vhod.php">Уже есть кабинет? Войти</a></div>
    </form>
<?php endif; ?>
  </div>
</main>
<?php site_footer();
