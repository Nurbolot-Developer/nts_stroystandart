<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
$user = require_admin();

$groups = [
    'Контакты' => [
        'phone'    => ['Телефон', 'text'],
        'phone2'   => ['Второй телефон', 'text', 'Необязательно'],
        'whatsapp' => ['WhatsApp', 'text', 'Номер только цифрами, например 996556606072. Пусто — кнопка WhatsApp не показывается.'],
        'email'    => ['Email', 'text'],
        'address'  => ['Адрес', 'text'],
        'hours'    => ['Время работы', 'text', 'Например: Пн–Пт 9:00–18:00'],
        'map'      => ['Место на карте', 'text', 'Откройте 2GIS или Google Карты, нажмите на ваше здание и скопируйте ссылку из адресной строки сюда. Короткие ссылки вида maps.app.goo.gl не подходят — тогда в Google Картах нажмите правой кнопкой на здание и скопируйте координаты (например 40.5283, 72.7985). Пусто — карта ищет по адресу.'],
        'company'  => ['Название организации в подвале', 'text'],
    ],
    'Главный экран' => [
        'hero_title'  => ['Заголовок', 'text'],
        'hero_accent' => ['Окончание заголовка (оранжевым)', 'text'],
        'hero_lead'   => ['Текст под заголовком', 'textarea'],
        'stat_years'  => ['Лет опыта', 'number'],
        'stat_tests'  => ['Испытаний в год', 'number'],
        'stat_quality'=> ['Процент результатов с протоколом', 'number'],
    ],
    'О центре' => [
        'about_lead' => ['Первый абзац', 'textarea'],
        'about_text' => ['Второй абзац', 'textarea'],
    ],
    'Сотрудники' => [
        'branches' => ['Филиалы', 'textarea', 'По одному в строке, например: Ош — главный офис. Сотрудник выбирает филиал при регистрации. Регистрация сотрудников: ' . ((is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '')) . '/admin/register.php'],
    ],
    'Заявки и уведомления' => [
        'notify_email'   => ['Email для уведомлений о заявках', 'text', 'Можно несколько через запятую. Пусто — письма не отправляются.'],
        'telegram_token' => ['Telegram: токен бота', 'text', 'Выдаёт @BotFather при создании бота.'],
        'telegram_chat'  => ['Telegram: chat_id группы', 'text', 'Как узнать, описано в инструкции (README).'],
        'staff'          => ['Сотрудники для поля «Ответственный»', 'textarea', 'Каждое имя с новой строки.'],
    ],
    'Для поисковиков' => [
        'meta_description' => ['Описание сайта', 'textarea', 'Показывается в Google и Яндексе под названием сайта. До 160 символов.'],
        'site_url'         => ['Адрес сайта', 'text', 'Например: https://nts-stroystandart.kg — нужен для ссылок в уведомлениях.'],
    ],
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'tg_test') {
        $ok = telegram_send(setting('telegram_token'), setting('telegram_chat'), '✅ Проверка связи: уведомления о заявках с сайта будут приходить сюда.');
        flash($ok ? 'Тестовое сообщение отправлено в Telegram' : 'Telegram не ответил. Проверьте токен, chat_id и что бот добавлен в группу.');
        redirect('/admin/settings.php');
    }
    foreach ($groups as $fields) {
        foreach ($fields as $k => $f) {
            $v = trim(str_replace("\r", '', (string)($_POST[$k] ?? '')));
            if ($f[1] === 'number') $v = (string)max(0, (int)$v);
            save_setting($k, mb_substr($v, 0, 5000));
        }
    }
    flash('Настройки сохранены');
    redirect('/admin/settings.php');
}

$s = settings();
admin_header('Настройки', 'settings', $user);
?>
<div class="ph"><div><h1>Настройки сайта</h1><div class="sub">Контакты, тексты главной страницы и уведомления о заявках.</div></div></div>
<form method="post" class="form" style="max-width:860px">
  <?= csrf_field() ?>
  <?php foreach ($groups as $title => $fields): ?>
  <fieldset>
    <legend><?= e($title) ?></legend>
    <?php foreach ($fields as $k => $f): $id = 's_' . $k; ?>
      <div class="fld">
        <label for="<?= $id ?>"><?= e($f[0]) ?></label>
        <?php if ($f[1] === 'textarea'): ?>
          <textarea id="<?= $id ?>" name="<?= $k ?>" rows="3"><?= e($s[$k] ?? '') ?></textarea>
        <?php else: ?>
          <input id="<?= $id ?>" name="<?= $k ?>" type="<?= $f[1] === 'number' ? 'number' : 'text' ?>" value="<?= e($s[$k] ?? '') ?>">
        <?php endif; ?>
        <?php if (!empty($f[2])): ?><div class="hint"><?= e($f[2]) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if ($title === 'Заявки и уведомления' && setting('telegram_token') && setting('telegram_chat')): ?>
      <div><button class="btn" type="submit" name="action" value="tg_test" formnovalidate>Отправить тестовое сообщение в Telegram</button></div>
    <?php endif; ?>
  </fieldset>
  <?php endforeach; ?>
  <div><button class="btn pr" type="submit" style="padding:14px 28px">Сохранить настройки</button></div>
</form>
<?php admin_footer();
