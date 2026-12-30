<?php
/** Профиль клиента: организация, контактное лицо, телефон, пароль. Эти данные подставляются в новую заявку. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/front.php';
require __DIR__ . '/../includes/client.php';
$c = require_client();
$err = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'info') {
        $co = trim((string)($_POST['company'] ?? ''));
        if (mb_strlen($co) < 2) $err = 'Укажите организацию или ИП.';
        else {
            q('UPDATE clients SET company = ?, name = ?, phone = ? WHERE id = ?', [mb_substr($co, 0, 250), mb_substr(trim((string)($_POST['name'] ?? '')), 0, 160), mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 40), (int)$c['id']]);
            flash('Данные сохранены');
            redirect('/kabinet/profil.php');
        }
    } elseif (($_POST['action'] ?? '') === 'password') {
        if (!password_verify((string)($_POST['old'] ?? ''), $c['pass_hash'])) $err = 'Неверный текущий пароль.';
        elseif (mb_strlen($_POST['password'] ?? '') < 8) $err = 'Новый пароль — не короче 8 символов.';
        elseif (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) $err = 'Пароли не совпадают.';
        else {
            q('UPDATE clients SET pass_hash = ? WHERE id = ?', [password_hash((string)$_POST['password'], PASSWORD_DEFAULT), (int)$c['id']]);
            client_login(q('SELECT * FROM clients WHERE id = ?', [(int)$c['id']])->fetch());
            flash('Пароль изменён');
            redirect('/kabinet/profil.php');
        }
    }
}
$msg = flash();
site_header(['title' => 'Профиль', 'noindex' => true]);
?>
<main class="kab">
  <div class="wrap">
    <div class="kab-head"><div><div class="eyebrow">Личный кабинет</div><h1>Профиль</h1></div></div>
    <?= kab_nav('profil', $c) ?>
    <?php if ($msg): ?><div class="kab-ok"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="kab-err"><?= e($err) ?></div><?php endif; ?>
    <div class="kab-grid">
      <form method="post" class="kab-box flat"><?= csrf_field() ?><input type="hidden" name="action" value="info">
        <h2>Данные заявителя</h2>
        <p class="kab-lead">Подставляются в новую заявку — не нужно вводить каждый раз.</p>
        <label class="kab-f"><span>Организация или ИП</span><input name="company" value="<?= e($c['company']) ?>" required></label>
        <label class="kab-f"><span>Контактное лицо</span><input name="name" value="<?= e($c['name']) ?>"></label>
        <label class="kab-f"><span>Телефон</span><input type="tel" name="phone" value="<?= e($c['phone']) ?>"></label>
        <label class="kab-f"><span>Почта</span><input value="<?= e($c['email']) ?>" disabled><small><?= $c['email_ok_at'] ? '✓ подтверждена' : 'не подтверждена — письмо со ссылкой можно отправить на главной кабинета' ?></small></label>
        <button class="btn btn-o" type="submit">Сохранить</button>
      </form>
      <form method="post" class="kab-box flat"><?= csrf_field() ?><input type="hidden" name="action" value="password">
        <h2>Пароль</h2>
        <label class="kab-f"><span>Текущий пароль</span><input type="password" name="old" required autocomplete="current-password"></label>
        <label class="kab-f"><span>Новый пароль</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label class="kab-f"><span>Ещё раз</span><input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
        <button class="btn btn-l" type="submit">Сменить пароль</button>
      </form>
    </div>
  </div>
</main>
<?php site_footer();
