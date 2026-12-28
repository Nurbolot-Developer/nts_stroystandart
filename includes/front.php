<?php
/**
 * Вспомогательные функции для страниц сайта.
 */
declare(strict_types=1);

function plural(int $n, string $one, string $few, string $many): string
{
    $n = abs($n) % 100;
    $n1 = $n % 10;
    if ($n > 10 && $n < 20) return $many;
    if ($n1 > 1 && $n1 < 5) return $few;
    if ($n1 === 1) return $one;
    return $many;
}

/** Строки «Бетон | ГОСТ 10180» → [['Бетон', 'ГОСТ 10180'], ...] */
function service_items(?string $text): array
{
    $out = [];
    foreach (preg_split('/\R/u', (string)$text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $p = array_map('trim', explode('|', $line, 2));
        $out[] = [$p[0], $p[1] ?? ''];
    }
    return $out;
}

const SERVICE_ICONS = [
    'lab'  => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M16 3 28 9.5v13L16 29 4 22.5v-13z"/><path d="M4 9.5 16 16l12-6.5M16 16v13"/><path d="m21 15-2 4 2.5 2-1.5 4" stroke-width="1.6"/></svg>',
    'site' => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 28h26M6 28V12h11v16M17 16h8v12"/><path d="M9.5 16h4M9.5 20h4M9.5 24h4" stroke-width="1.6"/><circle cx="23" cy="8" r="4.5"/><path d="m26.3 11.3 3 3"/></svg>',
    'cert' => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M7 3h13l5 5v21H7z"/><path d="M20 3v5h5M11 13h10M11 17h7" stroke-width="1.6"/><circle cx="19" cy="23" r="3.5"/></svg>',
    'flask'=> '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 3h8M13 3v9L5 26a2 2 0 0 0 1.7 3h18.6a2 2 0 0 0 1.7-3L19 12V3"/><path d="M9 20h14" stroke-width="1.6"/></svg>',
    'ruler'=> '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M4 22 22 4l6 6-18 18z"/><path d="m9 17 3 3M13 13l2 2M17 9l3 3" stroke-width="1.6"/></svg>',
];
const SERVICE_ICON_NAMES = ['lab' => 'Куб бетона', 'site' => 'Объект с лупой', 'cert' => 'Документ', 'flask' => 'Колба', 'ruler' => 'Линейка'];

function service_icon(?string $key): string { return SERVICE_ICONS[$key] ?? SERVICE_ICONS['lab']; }

function doc_row(array $d): string
{
    $title = e($d['title']);
    if ($d['file']) {
        $ext = strtoupper(pathinfo($d['file'], PATHINFO_EXTENSION));
        $title = '<a class="file" href="' . e(upload_url($d['file'])) . '" target="_blank" rel="noopener">' . $title . ' <small>' . e($ext) . '</small></a>';
    }
    return '          <div class="r' . ($d['file'] ? ' dl' : '') . '"><b>' . e($d['code'] ?: '—') . '</b><span>' . $title . "</span></div>\n";
}

function news_card(array $n): string
{
    $img = $n['image'] ? ' style="background-image:url(\'' . e(upload_url($n['image'])) . '\')"' : '';
    $ph = $n['image'] ? '' : '<svg viewBox="0 0 100 100" aria-hidden="true"><use href="#cube"/></svg>';
    return '<a class="news-card" href="/news.php?slug=' . e(urlencode($n['slug'])) . '"><div class="img"' . $img . '>' . $ph . '</div>'
        . '<div class="b"><time datetime="' . e($n['pub_date']) . '">' . e(ru_date($n['pub_date'])) . '</time><h3>' . e($n['title']) . '</h3>'
        . ($n['excerpt'] ? '<p>' . e($n['excerpt']) . '</p>' : '') . '</div></a>';
}

function contact_side_card(bool $cert = false): string
{
    if ($cert) {
        return '<aside class="side-card"><h3>Сертификация онлайн</h3><p>Заполните форму, и сайт подготовит заявку и договор по нашим бланкам.</p>'
            . '<a class="btn btn-o" href="/certification.php">Заявка на сертификацию →</a>'
            . '<p>Вопросы по сертификации:</p><a class="ph" href="tel:' . e(tel_href(setting('phone'))) . '">' . e(setting('phone')) . '</a></aside>';
    }
    return '<aside class="side-card"><h3>Нужны испытания?</h3><p>Оставьте заявку или позвоните, специалист подскажет сроки и стоимость.</p>'
        . '<a class="ph" href="tel:' . e(tel_href(setting('phone'))) . '">' . e(setting('phone')) . '</a>'
        . '<a class="btn btn-o" href="/#contacts">Подать заявку →</a></aside>';
}

const BODIES = [
    'os' => ['short' => 'ОС', 'name' => 'Орган по сертификации продукции', 'lname' => 'орган по сертификации продукции', 'title' => 'Что мы сертифицируем',
             'what' => 'Сертификация ввозимой и выпускаемой строительной продукции',
             'lead' => 'Продукция, схемы сертификации, коды ТН ВЭД и документы, на соответствие которым проводится сертификация.',
             'cta' => ['Подать заявку на сертификацию', '/certification.php'], 'search' => 'цемент, 2523, ГОСТ 31108, щебень…'],
    'il' => ['short' => 'ИЛ', 'name' => 'Испытательная лаборатория', 'lname' => 'испытательная лаборатория', 'title' => 'Что мы испытываем',
             'what' => 'Контрольные испытания строительных материалов и конструкций',
             'lead' => 'Материалы и изделия, показатели, методы испытаний и диапазоны измерений.',
             'cta' => ['Заказать испытания', '/#contacts'], 'search' => 'бетон, морозостойкость, ГОСТ 10180…'],
    'ok' => ['short' => 'ОК', 'name' => 'Орган контроля типа «А»', 'lname' => 'орган контроля типа «А»', 'title' => 'Что мы контролируем',
             'what' => 'Контроль железобетонных конструкций, кирпичной кладки и плотности грунта',
             'lead' => 'Объекты контроля, определяемые характеристики и методы контроля на объекте.',
             'cta' => ['Заказать контроль на объекте', '/#contacts'], 'search' => 'железобетон, кладка, ГОСТ 22690…'],
];

/** Аттестаты, которые показываются на сайте: опубликованные и с действующим сроком. */
function valid_certificates(?string $body = null): array
{
    return q("SELECT * FROM certificates WHERE published = 1 AND (valid_until IS NULL OR valid_until >= ?)" . ($body ? ' AND body = ?' : '') . " ORDER BY sort, id",
        $body ? [date('Y-m-d'), $body] : [date('Y-m-d')])->fetchAll();
}

/** Короткая плашка об аккредитации для главной. */
function accreditation_badge(): string
{
    $certs = valid_certificates();
    $n = (int)q('SELECT COUNT(*) FROM scope WHERE published = 1')->fetchColumn();
    if (!$certs && !$n) return '';
    $bodies = [];
    foreach ($certs as $c) if (isset(BODIES[$c['body']])) $bodies[$c['body']] = BODIES[$c['body']]['short'];
    if (count($certs) > 1) {
        $title = count($certs) . ' ' . plural(count($certs), 'аттестат', 'аттестата', 'аттестатов') . ' аккредитации';
        $meta = [implode(' · ', $bodies) ?: 'Кыргызский центр аккредитации'];
    } else {
        $c = $certs[0] ?? null;
        $title = $c ? ($c['title'] ?: 'Аттестат аккредитации') : 'Область аккредитации';
        $meta = [];
        if ($c && $c['number']) $meta[] = '№ ' . $c['number'];
        if ($c && $c['valid_until']) $meta[] = 'действует до ' . date('d.m.Y', strtotime($c['valid_until']));
    }
    if (count($certs) <= 1 && $n) $meta[] = $n . ' ' . plural($n, 'позиция', 'позиции', 'позиций') . ' в области аккредитации';
    return '<a class="accr-badge" href="/accreditation.php">'
        . '<span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="9" r="6"/><path d="M8.5 14 7 22l5-3 5 3-1.5-8"/><path d="m9.5 9 1.8 1.8 3.2-3.3"/></svg></span>'
        . '<span class="t"><b>' . e($title) . '</b><small>' . e(implode(' · ', $meta)) . '</small></span><span class="go">→</span></a>';
}

/** Точка на карте из настройки «Место на карте»: ссылка 2GIS / Google / Яндекс или «широта, долгота». */
function map_point(): ?array
{
    $v = urldecode(trim(setting('map', SETTINGS_DEFAULTS['map'])));
    if ($v === '') return null;
    $num = '(-?\d{1,3}\.\d+)';
    $pairs = [];
    if (preg_match("~!3d$num!4d$num~", $v, $m)) $pairs[] = [$m[1], $m[2], 'latlon'];
    if (preg_match("~@$num,$num~", $v, $m)) $pairs[] = [$m[1], $m[2], 'latlon'];
    if (preg_match("~(?:geo/|m=|pt=|ll=|/)$num\s*,\s*$num~", $v, $m)) $pairs[] = [$m[1], $m[2], 'auto'];
    if (preg_match("~^$num\s*[,; ]\s*$num$~", $v, $m)) $pairs[] = [$m[1], $m[2], 'auto'];
    foreach ($pairs as [$a, $b, $kind]) {
        $a = (float)$a; $b = (float)$b;
        // Кыргызстан: широта 39–44, долгота 69–81. 2GIS и Яндекс пишут долготу первой.
        if ($kind === 'auto' && $a > 60 && $b < 60) [$a, $b] = [$b, $a];
        if (abs($a) <= 90 && abs($b) <= 180) return [round($a, 6), round($b, 6)];
    }
    return null;
}

/** Карта с меткой и кнопки «Маршрут» для 2GIS, Google и Яндекса. */
function map_block(): string
{
    $addr = (string)setting('address');
    $pt = map_point();
    if (!$pt && $addr === '') return '';
    $q = $pt ? $pt[0] . ',' . $pt[1] : 'Кыргызстан, ' . $addr;
    $embed = 'https://maps.google.com/maps?q=' . rawurlencode($q) . '&z=17&hl=ru&output=embed';
    $links = $pt ? [
        '2GIS'    => 'https://2gis.kg/osh/geo/' . $pt[1] . ',' . $pt[0],
        'Google'  => 'https://www.google.com/maps/dir/?api=1&destination=' . $pt[0] . ',' . $pt[1],
        'Яндекс'  => 'https://yandex.ru/maps/?rtext=~' . $pt[0] . ',' . $pt[1] . '&rtt=auto',
    ] : [
        '2GIS'    => 'https://2gis.kg/osh/search/' . rawurlencode($addr),
        'Google'  => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($q),
        'Яндекс'  => 'https://yandex.ru/maps/?text=' . rawurlencode($q),
    ];
    $btn = '';
    foreach ($links as $name => $url) $btn .= '<a class="btn btn-l" href="' . e($url) . '" target="_blank" rel="noopener">' . e($name) . '</a>';
    return '<div class="map-card"><div class="map-frame"><iframe src="' . e($embed) . '" title="Карта: ' . e($addr) . '" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe></div>'
        . '<div class="map-info"><div><small>Как нас найти</small><b>' . e($addr) . '</b>' . (setting('hours') ? '<span>' . e(setting('hours')) . '</span>' : '') . '</div>'
        . '<div class="map-go"><span>Построить маршрут:</span>' . $btn . '</div></div></div>';
}
