<?php
/**
 * Общая шапка и подвал сайта.
 */
declare(strict_types=1);

function brand_lockup(bool $animated = false): string
{
    if (!$animated) {
        return '<svg aria-hidden="true"><use href="#cube"/></svg><span class="t"><small>НАУЧНО-ТЕХНИЧЕСКИЙ ЦЕНТР</small><b>СТРОЙСТАНДАРТ</b></span>';
    }
    $layers = [[67, 87, '.1s', '7px', '0s'], [54, 74, '.25s', '2.5px', '.12s'], [41, 61, '.4s', '-2.5px', '.24s'], [28, 48, '.55s', '-7px', '.36s']];
    $g = '';
    foreach ($layers as [$a, $b, $d, $ex, $pd]) {
        $g .= '<g class="ly" style="--d:' . $d . '"><g class="ex" style="--e:' . $ex . '"><g class="p" style="--pd:' . $pd . '">'
            . '<path d="M11 ' . $a . ' 49 ' . $b . 'v10L11 ' . ($a + 10) . 'z" fill="#F47B20"/>'
            . '<path d="M51 ' . $b . ' 89 ' . $a . 'v10L51 ' . ($b + 10) . 'z" fill="#FFFFFF"/></g></g></g>';
    }
    $g .= '<g class="ly cap" style="--d:.75s"><g class="ex" style="--e:-13px"><path d="M50 4 89 24 50 44 11 24z" fill="#FFDDBE"/>'
        . '<path class="hchk" d="m38 22 8 7 15-13" fill="none" stroke="#1F2932" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/></g></g>';
    return '<svg class="hl" viewBox="0 0 100 100" aria-hidden="true" overflow="visible">' . $g . '</svg>'
        . '<span class="t"><small>НАУЧНО-ТЕХНИЧЕСКИЙ ЦЕНТР</small><b>СТРОЙСТАНДАРТ</b></span>';
}

/** Разметка для Google: название сайта, логотип, адрес, телефон. */
function structured_data(string $base): string
{
    $addr = setting('address');
    $street = trim(preg_replace('/^\s*г\.?\s*Ош,?\s*/u', '', $addr));
    $org = [
        '@type' => 'LocalBusiness',
        '@id' => $base . '/#org',
        'name' => 'НТЦ Стройстандарт',
        'legalName' => setting('company'),
        'description' => setting('meta_description'),
        'url' => $base . '/',
        'logo' => $base . '/assets/icon-512.png',
        'image' => $base . '/assets/og-image.png',
        'telephone' => setting('phone'),
        'email' => setting('email'),
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => $street ?: $addr, 'addressLocality' => 'Ош', 'addressCountry' => 'KG'],
    ];
    $site = ['@type' => 'WebSite', '@id' => $base . '/#website', 'name' => 'НТЦ Стройстандарт', 'alternateName' => ['Стройстандарт', 'NTS Stroystandart'], 'url' => $base . '/', 'publisher' => ['@id' => $base . '/#org']];
    $json = json_encode(['@context' => 'https://schema.org', '@graph' => [$site, $org]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return '<script type="application/ld+json">' . str_replace('</', '<\/', $json) . "</script>\n";
}

/** Кнопка «Подать заявку» с выбором вида заявки. */
function apply_menu(string $label = 'Подать заявку', string $cls = 'apply'): string
{
    $items = [
        ['/#contacts', 'Испытания материалов', 'Бетон, цемент, кирпич, растворы и др.', '<path d="M12 2 21 7v10l-9 5-9-5V7z"/><path d="M3 7l9 5 9-5M12 12v10"/>'],
        ['/certification.php', 'Сертификация продукции', 'Заполнить онлайн: заявка и договор готовы сразу', '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5"/><path d="m9 14 2 2 4-4"/>'],
        ['/certification.php?mode=file', 'Сертификация: отправить бланк', 'Загрузить заполненную заявку Word, PDF или скан', '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/>'],
        ['/instrukciya.php', 'Инструкция и документы', 'Как заполнить заявку и договор, что принести', '<path d="M4 4h12l4 4v12H4z"/><path d="M8 12h8M8 16h5"/>'],
        ['/status.php', 'Статус моей заявки', 'Узнать, на каком этапе работа', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>'],
        ['/kabinet/', 'Личный кабинет', 'Все мои заявки, сертификаты и уведомления', '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>'],
    ];
    $h = '<details class="' . $cls . '"><summary class="btn btn-o">' . e($label) . '<svg class="chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary><div class="apply-menu" role="menu">';
    foreach ($items as [$href, $t, $d, $ic]) {
        $h .= '<a role="menuitem" href="' . $href . '"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ic . '</svg></span><span><b>' . e($t) . '</b><small>' . e($d) . '</small></span></a>';
    }
    return $h . '</div></details>';
}

function site_header(array $m = []): void
{
    $title = isset($m['title']) ? $m['title'] . ' — НТЦ Стройстандарт' : 'НТЦ Стройстандарт — испытательная лаборатория в Оше';
    $desc = $m['description'] ?? setting('meta_description');
    $base = rtrim(setting('site_url', (empty($_SERVER['HTTPS']) ? 'http' : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg')), '/');
    $url = $base . strtok($_SERVER['REQUEST_URI'] ?? '/', '#');
    $img = $base . ($m['image'] ?? '/assets/og-image.png');
    $v = @filemtime(ROOT . '/assets/site.css') ?: 1;
    ?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if (!empty($m['noindex'])): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
<link rel="canonical" href="<?= e($url) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($m['title'] ?? 'НТЦ Стройстандарт') ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:image" content="<?= e($img) ?>">
<meta property="og:url" content="<?= e($url) ?>">
<meta name="theme-color" content="#1F2932">
<meta property="og:site_name" content="НТЦ Стройстандарт">
<meta property="og:locale" content="ru_RU">
<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/assets/icon-192.png" type="image/png" sizes="192x192">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<?= structured_data($base) ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Unbounded:wght@500;700;800&family=Golos+Text:wght@400;500;600&family=JetBrains+Mono:wght@500;600&display=swap">
<link rel="stylesheet" href="/assets/site.css?v=<?= $v ?>">
</head>
<body>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <symbol id="cube" viewBox="0 0 100 100">
    <path d="M50 4 89 24 50 44 11 24z" fill="#FFDDBE"/>
    <path d="m38 22 8 7 15-13" fill="none" stroke="#1F2932" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/>
    <g fill="#F47B20"><path d="M11 28 49 48v10L11 38z"/><path d="M11 41 49 61v10L11 51z"/><path d="M11 54 49 74v10L11 64z"/><path d="M11 67 49 87v10L11 77z"/></g>
    <g fill="#FFFFFF"><path d="M51 48 89 28v10L51 58z"/><path d="M51 61 89 41v10L51 71z"/><path d="M51 74 89 54v10L51 84z"/><path d="M51 87 89 67v10L51 97z"/></g>
  </symbol>
</svg>
<header class="top">
  <div class="wrap">
    <a class="brand" href="/" aria-label="НТЦ Стройстандарт — на главную"><?= brand_lockup(true) ?></a>
    <nav class="main" id="nav">
      <a href="/#about">О центре</a>
      <a href="/#services">Услуги</a>
      <a href="/accreditation.php">Аккредитация</a>
      <a href="/#process">Как мы работаем</a>
      <a href="/#documents">Документы</a>
      <a href="/news.php">Новости</a>
      <a href="/#contacts">Контакты</a>
      <div class="nav-apply">
        <span>Подать заявку</span>
        <a href="/#contacts">Испытания материалов</a>
        <a href="/certification.php">Сертификация онлайн</a>
        <a href="/certification.php?mode=file">Сертификация: отправить бланк</a>
        <a href="/instrukciya.php">Инструкция и документы</a>
        <a href="/status.php">Статус моей заявки</a>
        <a href="/kabinet/">Личный кабинет</a>
      </div>
    </nav>
    <?= apply_menu() ?>
    <button class="burger" id="burger" aria-label="Меню" aria-expanded="false" aria-controls="nav"><span></span><span></span><span></span></button>
  </div>
</header>
<?php
}

function site_footer(): void
{
    $v = @filemtime(ROOT . '/assets/site.js') ?: 1;
    $services = [];
    try { $services = q('SELECT title, slug FROM services WHERE published = 1 ORDER BY sort, id')->fetchAll(); } catch (Throwable $e) {}
    ?>
<footer>
  <div class="wrap">
    <div class="grid">
      <div>
        <a class="brand" href="/" aria-label="НТЦ Стройстандарт"><?= brand_lockup(false) ?></a>
        <p>Испытания строительных материалов, контроль качества, экспертиза и сертификация в Кыргызстане.</p>
      </div>
      <div><h4>Центр</h4><ul><li><a href="/#about">О центре</a></li><li><a href="/accreditation.php">Аккредитация</a></li><li><a href="/#calc">Калькулятор класса бетона</a></li><li><a href="/#process">Как мы работаем</a></li><li><a href="/#documents">Документы</a></li><li><a href="/news.php">Новости</a></li></ul></div>
      <div><h4>Услуги</h4><ul><?php foreach ($services as $s): ?><li><a href="/service.php?slug=<?= e($s['slug']) ?>"><?= e($s['title']) ?></a></li><?php endforeach; ?><li><a href="/certification.php">Заявка на сертификацию</a></li><li><a href="/instrukciya.php">Инструкция и документы</a></li><li><a href="/status.php">Статус заявки</a></li><li><a href="/kabinet/">Личный кабинет</a></li></ul></div>
      <div><h4>Контакты</h4><ul>
        <li><a href="tel:<?= e(tel_href(setting('phone'))) ?>"><?= e(setting('phone')) ?></a></li>
        <?php if (setting('phone2')): ?><li><a href="tel:<?= e(tel_href(setting('phone2'))) ?>"><?= e(setting('phone2')) ?></a></li><?php endif; ?>
        <li><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></li>
        <li><?= e(setting('address')) ?></li>
        <?php if (setting('hours')): ?><li><?= e(setting('hours')) ?></li><?php endif; ?>
      </ul></div>
    </div>
    <div class="bottom"><span>© <?= date('Y') ?> <?= e(setting('company')) ?></span><span>Точность · Качество · Безопасность</span></div>
  </div>
</footer>
<script src="/assets/site.js?v=<?= $v ?>"></script>
</body>
</html>
<?php
}
