<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/staff.php';
require __DIR__ . '/_layout.php';
$user = require_admin();
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $pass = (string)($_POST['password'] ?? '');

    if ($action === 'add') {
        $login = trim((string)($_POST['login'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $login)) $errors[] = 'Логин: от 3 до 40 латинских букв, цифр, точки, дефиса или подчёркивания.';
        elseif (q('SELECT COUNT(*) FROM users WHERE login = ?', [$login])->fetchColumn()) $errors[] = 'Такой логин уже есть.';
        if (mb_strlen($pass) < 8) $errors[] = 'Пароль должен быть не короче 8 символов.';
        if (!$errors) {
            $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff';
            q('INSERT INTO users (login, name, pass_hash, role, created_at) VALUES (?,?,?,?,?)', [$login, $name, password_hash($pass, PASSWORD_DEFAULT), $role, now()]);
            flash("Пользователь $login добавлен");
            redirect('/admin/users.php');
        }
    } elseif ($action === 'password' && $id) {
        if (mb_strlen($pass) < 8) $errors[] = 'Пароль должен быть не короче 8 символов.';
        else {
            q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
            flash('Пароль изменён');
            redirect('/admin/users.php');
        }
    } elseif ($action === 'role' && $id) {
        if ($id === (int)$user['id']) $errors[] = 'Нельзя менять роль самому себе.';
        else {
            $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff';
            q('UPDATE users SET role = ? WHERE id = ?', [$role, $id]);
            flash('Роль изменена');
            redirect('/admin/users.php');
        }
    } elseif ($action === 'stages' && $id) {
        $st = array_values(array_intersect(array_map('intval', (array)($_POST['st'] ?? [])), [1, 2, 3, 4, 5, 6, 7, 9]));
        q('UPDATE users SET stages = ? WHERE id = ?', [$st ? implode(',', $st) : null, $id]);
        flash('Этапы сохранены');
        redirect('/admin/users.php');
    } elseif ($action === 'approve' && $id) {
        $st = array_values(array_intersect(array_map('intval', (array)($_POST['st'] ?? [])), [1, 2, 3, 4, 5, 6, 9]));
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff';
        $u = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
        if ($u) {
            q('UPDATE users SET status = ?, role = ?, stages = ?, email_ok_at = COALESCE(email_ok_at, ?) WHERE id = ?', ['active', $role, $st ? implode(',', $st) : null, now(), $id]);
            staff_mail((string)$u['email'], 'Доступ открыт — кабинет сотрудника', "Здравствуйте, {$u['name']}!\n\nАдминистратор подтвердил вашу регистрацию. Войти: " . site_base() . "/admin/login.php\nЛогин — ваша почта {$u['email']}.");
            flash('Доступ открыт: ' . $u['name']);
        }
        redirect('/admin/users.php');
    } elseif ($action === 'block' && $id) {
        if ($id === (int)$user['id']) $errors[] = 'Нельзя отключить самого себя.';
        else {
            $on = !empty($_POST['on']);
            q('UPDATE users SET status = ? WHERE id = ?', [$on ? 'blocked' : 'active', $id]);
            flash($on ? 'Доступ отключён' : 'Доступ включён');
            redirect('/admin/users.php');
        }
    } elseif ($action === 'info' && $id) {
        $dept = isset(STAFF_DEPTS[$_POST['dept'] ?? '']) ? (string)$_POST['dept'] : null;
        $br = in_array($_POST['branch'] ?? '', staff_branches(), true) ? (string)$_POST['branch'] : null;
        q('UPDATE users SET position = ?, dept = ?, branch = ? WHERE id = ?', [mb_substr(trim((string)($_POST['position'] ?? '')), 0, 160) ?: null, $dept, $br, $id]);
        flash('Данные сотрудника сохранены');
        redirect('/admin/users.php');
    } elseif ($action === 'delete' && $id) {
        if ($id === (int)$user['id']) $errors[] = 'Нельзя удалить самого себя.';
        else {
            q('DELETE FROM users WHERE id = ?', [$id]);
            flash('Пользователь удалён');
            redirect('/admin/users.php');
        }
    }
}

$all = q('SELECT * FROM users ORDER BY dept, branch, name, id')->fetchAll();
$pending = array_values(array_filter($all, fn($u) => ($u['status'] ?? '') === 'pending'));
$users = array_values(array_filter($all, fn($u) => ($u['status'] ?? '') !== 'pending'));
$who = fn(array $u) => implode(' · ', array_filter([$u['position'], dept_name($u['dept']) ? (($u['dept'] === 'il') ? 'Лаборатория' : 'Отдел сертификации') : '', $u['branch']]));
$stageNames = [1 => 'Регистрация', 2 => 'Направление и образцы', 3 => 'Испытания', 4 => 'Протокол', 5 => 'Сертификат', 6 => 'Печать', 9 => 'Эксперт: ставит сроки'];   // 7 «Выдача» — только администратор
admin_header('Пользователи', 'users', $user);
?>
<div class="ph"><div><h1>Пользователи</h1><div class="sub">Администраторы видят всю админ-панель. Сотрудники — только свой кабинет: ход работ, журнал образцов и уведомления.</div></div></div>
<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

<?php if ($pending): ?>
<div class="card pad us-pend" style="margin-bottom:22px">
  <h3 style="margin:0 0 4px">Ждут подтверждения · <?= count($pending) ?></h3>
  <div class="sub" style="color:var(--muted);font-size:14px;margin-bottom:12px">Сотрудники зарегистрировались сами. Проверьте данные, отметьте этапы и откройте доступ — сотруднику придёт письмо.</div>
  <?php foreach ($pending as $u): ?>
  <div class="us-row">
    <div class="us-who"><b><?= e($u['name']) ?></b>
      <small><?= e($u['email']) ?> <?= $u['email_ok_at'] ? '<span class="cf-ok">✓ почта подтверждена</span>' : '<span class="cf-warn">почта не подтверждена</span>' ?><?= $u['phone'] ? ' · ' . e($u['phone']) : '' ?></small>
      <small><?= e($u['position'] ?: '—') ?> · <?= e(dept_name($u['dept']) ?: '—') ?> · <?= e($u['branch'] ?: '—') ?> · <?= e(date('d.m.Y H:i', strtotime($u['created_at']))) ?></small></div>
    <form method="post" class="us-ok"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
      <div class="us-st"><?php foreach ($stageNames as $n => $l): ?><label><input type="checkbox" name="st[]" value="<?= $n ?>" <?= ($u['dept'] === 'il' && in_array($n, [3, 4], true)) || ($u['dept'] === 'os' && $n === 9) ? 'checked' : '' ?>><?= e($n === 9 ? 'Эксперт' : $l) ?></label><?php endforeach; ?></div>
      <select name="role"><option value="staff">Сотрудник</option><option value="admin">Администратор</option></select>
      <button class="btn pr" type="submit">Открыть доступ</button>
    </form>
    <form method="post" onsubmit="return confirm('Отклонить и удалить регистрацию <?= e($u['name']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn" type="submit" style="color:var(--red)">Отклонить</button></form>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card pad" style="margin-bottom:22px">
  <h3 style="margin:0 0 4px">Кто какие этапы ведёт</h3>
  <div class="sub" style="color:var(--muted);font-size:14px;margin-bottom:14px">Когда заявка переходит на этап, уведомление приходит тем, у кого он отмечен. Сотрудник может нажимать кнопки только на своих этапах. Если этап не отмечен никому, уведомление получат администраторы. Выдачу сертификата клиенту делает только администратор. «Эксперт» ставит в карточке заявки срок продукции по направлениям и примерную дату готовности.</div>
  <div class="tbl"><table class="stg"><thead><tr><th>Сотрудник</th><?php foreach ($stageNames as $n => $l): ?><th><?= $n === 9 ? e($l) : $n . ". " . e($l) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
  <?php foreach ($users as $u): $mine = array_map('intval', explode(',', (string)$u['stages'])); ?>
    <tr><td><b><?= e($u['name'] ?: $u['login']) ?></b><?= $who($u) ? '<small class="us-sub">' . e($who($u)) . '</small>' : '' ?></td>
    <?php foreach ($stageNames as $n => $l): ?><td><input type="checkbox" form="st<?= (int)$u['id'] ?>" name="st[]" value="<?= $n ?>" <?= in_array($n, $mine, true) ? 'checked' : '' ?> style="width:18px;height:18px;accent-color:var(--orange)"></td><?php endforeach; ?>
    <td><form id="st<?= (int)$u['id'] ?>" method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="stages"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn sm" type="submit">Сохранить</button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>

<div class="tbl" style="margin-bottom:22px">
  <table>
    <thead><tr><th>Логин</th><th>Сотрудник · отдел · филиал</th><th>Роль</th><th>Добавлен</th><th>Новый пароль</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><b><?= e($u['login']) ?></b><?= (int)$u['id'] === (int)$user['id'] ? ' <span class="tag on">это вы</span>' : '' ?></td>
        <td><b><?= e($u['name']) ?></b><?= ($u['status'] ?? '') === 'blocked' ? ' <span class="tag" style="background:#FFEBEA;color:#D70015">доступ отключён</span>' : '' ?>
          <small class="us-sub"><?= e($u['email'] ?: 'почта не указана') ?><?= $u['phone'] ? ' · ' . e($u['phone']) : '' ?></small>
          <details class="us-ed"><summary><?= e($who($u) ?: 'указать должность, отдел, филиал') ?> ✎</summary>
            <form method="post" class="fld"><?= csrf_field() ?><input type="hidden" name="action" value="info"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <input name="position" value="<?= e($u['position']) ?>" placeholder="Должность">
              <select name="dept"><option value="">Отдел —</option><?php foreach (STAFF_DEPTS as $k => $l): ?><option value="<?= e($k) ?>" <?= $u['dept'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
              <select name="branch"><option value="">Филиал —</option><?php foreach (staff_branches() as $b): ?><option <?= $u['branch'] === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
              <button class="btn sm" type="submit">Сохранить</button></form></details></td>
        <td><?php if ((int)$u['id'] === (int)$user['id']): ?><span class="tag"><?= is_staff($u) ? 'Сотрудник' : 'Администратор' ?></span><?php else: ?>
          <form method="post" style="margin:0" class="fld"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <select name="role" onchange="this.form.submit()" style="padding:7px 10px;min-width:150px"><option value="staff" <?= is_staff($u) ? 'selected' : '' ?>>Сотрудник</option><option value="admin" <?= is_staff($u) ? '' : 'selected' ?>>Администратор</option></select>
          </form><?php endif; ?></td>
        <td class="mut"><?= $u['created_at'] ? e(date('d.m.Y', strtotime($u['created_at']))) : '' ?></td>
        <td>
          <form method="post" style="display:flex;gap:6px;margin:0" class="fld">
            <?= csrf_field() ?><input type="hidden" name="action" value="password"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <input type="password" name="password" placeholder="не короче 8 символов" autocomplete="new-password" style="padding:8px 10px;min-width:170px">
            <button class="btn sm" type="submit">Сменить</button>
          </form>
        </td>
        <td><?php if ((int)$u['id'] !== (int)$user['id']): ?>
          <form method="post" style="margin:0 0 6px"><?= csrf_field() ?><input type="hidden" name="action" value="block"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="on" value="<?= ($u['status'] ?? '') === 'blocked' ? '' : '1' ?>"><button class="btn sm" type="submit"><?= ($u['status'] ?? '') === 'blocked' ? 'Включить доступ' : 'Отключить доступ' ?></button></form>
          <form method="post" style="margin:0" onsubmit="return confirm('Удалить пользователя <?= e($u['login']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn danger sm" type="submit">Удалить</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<form method="post" class="form" style="max-width:640px">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <fieldset>
    <legend>Добавить пользователя</legend>
    <div class="grid2">
      <div class="fld"><label for="u_login">Логин</label><input id="u_login" name="login" autocomplete="off" value="<?= e($_POST['login'] ?? '') ?>"></div>
      <div class="fld"><label for="u_name">Фамилия и инициалы</label><input id="u_name" name="name" value="<?= e($_POST['name'] ?? '') ?>" placeholder="Например: Умаралиева Д.У."></div>
    </div>
    <div class="fld"><label for="u_role">Роль</label><select id="u_role" name="role"><option value="staff" <?= ($_POST['role'] ?? 'staff') === 'staff' ? 'selected' : '' ?>>Сотрудник — ход работ, журнал образцов</option><option value="admin" <?= ($_POST['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Администратор — вся админ-панель</option></select><div class="hint">Имя сотрудника подставляется в журнал как «принял образцы» и пишется в историю изменений.</div></div>
    <div class="fld"><label for="u_pass">Пароль</label><input id="u_pass" name="password" type="password" autocomplete="new-password"><div class="hint">Не короче 8 символов.</div></div>
    <div><button class="btn pr" type="submit">Добавить</button></div>
  </fieldset>
</form>
<?php admin_footer();
