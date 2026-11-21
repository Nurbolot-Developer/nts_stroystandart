<?php
/**
 * Онлайн-заявка на сертификацию: поля, заполнение бланков заявки и договора.
 */
declare(strict_types=1);

const CERT_FILE_MAX = 10 * 1024 * 1024;
const CERT_FILE_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx'];
const CERT_FILES_MAX = 8;

/** Поля формы по разделам: ключ => [подпись, тип, обязательное, подсказка, плейсхолдер] */
function cert_sections(): array
{
    return [
        'Заявитель' => [
            'org_name'       => ['Наименование заявителя', 'text', true, 'Организация или индивидуальный предприниматель', 'ОсОО «СтройБетон» или ИП Асанов Бакыт Токтосунович'],
            'inn'            => ['ИНН', 'text', true, '', '14 цифр'],
            'okpo'           => ['Код ОКПО', 'text', false, '', ''],
            'reg_doc'        => ['Свидетельство о государственной регистрации или патент', 'text', false, 'Номер и дата. Для ИП: номер патента или свидетельства.', '№ 123456-3301-ООО от 12.03.2018'],
            'legal_address'  => ['Юридический адрес', 'text', true, '', 'г. Ош, ул. …'],
            'actual_address' => ['Фактический адрес', 'text', false, 'Если совпадает с юридическим, оставьте пустым.', ''],
            'phone'          => ['Телефон', 'tel', true, '', '+996'],
            'email'          => ['Email', 'email', true, 'На него придёт ответ по заявке.', ''],
            'fax'            => ['Факс', 'text', false, '', ''],
            'head_position'  => ['Должность руководителя', 'text', true, '', 'Директор'],
            'head_name'      => ['ФИО руководителя полностью', 'text', true, '', 'Асанов Бакыт Токтосунович'],
            'head_in_person' => ['«В лице» для договора', 'text', false, 'Как будет написано в договоре: «в лице директора Асанова Бакыта Токтосуновича». Если оставить пустым, подставим должность и ФИО.', 'директора Асанова Бакыта Токтосуновича'],
            'basis'          => ['Руководитель действует на основании', 'text', true, '', 'Устава'],
        ],
        'Продукция' => [
            'product'      => ['Наименование и вид продукции', 'textarea', true, 'Как продукция будет названа в сертификате.', 'Кирпич керамический лицевой полнотелый М150'],
            'trademark'    => ['Торговая марка', 'text', false, '', ''],
            'tnved'        => ['Код ТН ВЭД ЕАЭС', 'text', false, '', '6904 10 000 0'],
            'production'   => ['Выпуск продукции', 'select', true, '', ''],
            'batch'        => ['Размер партии', 'text', false, 'Для партии: количество и единицы, номер накладной или контракта.', '20 000 шт., накладная № 15 от 01.11.2026'],
            'manufacturer' => ['Изготовитель', 'text', true, 'Наименование и адрес изготовителя.', ''],
            'country'      => ['Страна происхождения', 'text', true, '', 'Кыргызская Республика'],
            'made_date'    => ['Дата изготовления', 'text', false, '', ''],
            'shelf'        => ['Срок годности или хранения', 'text', false, '', ''],
            'standards'    => ['Стандарты на продукцию', 'textarea', false, 'Технический регламент «Безопасность строительных материалов, изделий и конструкций» уже указан в заявке. Добавьте ГОСТы или ТУ, если знаете.', 'ГОСТ 530-2012'],
            'scheme'       => ['Схема сертификации', 'text', false, 'Если не знаете, оставьте пустым: специалист подберёт схему.', ''],
            'extra'        => ['Дополнительные сведения', 'textarea', false, '', ''],
        ],
        'Банковские реквизиты для договора' => [
            'bank'    => ['Банк', 'text', false, '', ''],
            'bik'     => ['БИК', 'text', false, '', ''],
            'account' => ['Расчётный счёт', 'text', false, '', ''],
            'gns'     => ['ГНС (налоговая по месту регистрации)', 'text', false, '', ''],
        ],
    ];
}

const CERT_PRODUCTION = ['serial' => 'Серийный выпуск', 'batch' => 'Партия определённого размера', 'single' => 'Единичное изделие'];

const CERT_OBLIGATIONS = [
    'представить все необходимые документы для проведения работ по сертификации по заявленной схеме;',
    'выполнять все условия сертификации;',
    'обеспечивать представление для сертификации образцов (проб) должным образом идентифицированной продукции;',
    'обеспечивать соответствие реализуемой продукции требованиям технических регламентов или стандартов, на соответствие которым она была сертифицирована;',
    'маркировать знаком соответствия только ту продукцию, которая соответствует требованиям технических регламентов и (или) стандартов, на которые распространяется действие сертификата;',
    'при установлении несоответствия продукции требованиям технических регламентов или стандартов принимать меры по недопущению реализации этой продукции;',
    'оплатить все расходы по проведению сертификации и инспекционному контролю.',
];

function cert_fields(): array
{
    $all = [];
    foreach (cert_sections() as $fields) $all += $fields;
    return $all;
}

/** «Асанов Бакыт Токтосунович» → «Б.Т. Асанов» */
function short_name(string $full): string
{
    $p = preg_split('/\s+/u', trim($full));
    if (count($p) < 2) return trim($full);
    $ini = '';
    foreach (array_slice($p, 1, 2) as $x) $ini .= mb_strtoupper(mb_substr($x, 0, 1)) . '.';
    return $ini . ' ' . $p[0];
}

function genitive_month(int $m): string
{
    return ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'][$m - 1];
}

/** Значения для меток в бланках. */
function cert_values(array $r): array
{
    $d = json_decode((string)$r['data'], true) ?: [];
    $g = fn($k) => trim((string)($d[$k] ?? ''));
    $t = strtotime($r['created_at']);
    $inPerson = $g('head_in_person') ?: trim(mb_strtolower(mb_substr($g('head_position'), 0, 1)) . mb_substr($g('head_position'), 1) . ' ' . $g('head_name'));
    $prod = CERT_PRODUCTION[$g('production')] ?? '';
    $kind = array_filter([
        $g('product'),
        $g('tnved') ? 'код ТН ВЭД ЕАЭС ' . $g('tnved') : '',
        $g('production') === 'serial' ? 'выпускается серийно' : ($g('production') === 'batch' ? 'партия' . ($g('batch') ? ': ' . $g('batch') : '') : ($g('production') === 'single' ? 'единичное изделие' : '')),
    ]);
    $origin = array_filter([$g('country'), $g('made_date') ? 'дата изготовления ' . $g('made_date') : '', $g('shelf') ? 'срок годности (хранения) ' . $g('shelf') : '']);
    $full = $g('org_name') . ($g('okpo') ? ', код ОКПО ' . $g('okpo') : '') . ($g('inn') ? ', ИНН ' . $g('inn') : '');
    return [
        'd_day' => date('d', $t), 'd_month' => ' ' . genitive_month((int)date('n', $t)) . ' ', 'd_year' => date('y', $t), 'req_no' => (string)$r['id'],
        'applicant' => $g('org_name'), 'applicant_full' => $full, 'applicant_reg' => $g('reg_doc'),
        'legal_address' => $g('legal_address'), 'actual_address' => $g('actual_address') ?: $g('legal_address'),
        'phone' => $g('phone'), 'fax' => $g('fax'), 'email' => $g('email'),
        'head_in_person' => $inPerson, 'head_short' => short_name($g('head_name')), 'basis' => $g('basis'),
        'signer' => trim($g('head_position') . ' ' . short_name($g('head_name'))),
        'product' => $g('product'), 'trademark' => $g('trademark') ? 'торговая марка «' . trim($g('trademark'), '«»"') . '»' : '',
        'product_kind' => implode(', ', $kind), 'product2' => implode(', ', array_filter([$g('trademark') ? 'торговая марка «' . trim($g('trademark'), '«»"') . '»' : '', $g('tnved') ? 'код ТН ВЭД ЕАЭС ' . $g('tnved') : '', $g('manufacturer') ? 'изготовитель: ' . $g('manufacturer') : ''])),
        'manufacturer' => $g('manufacturer'), 'origin' => implode(', ', $origin),
        'standards' => $g('standards'), 'standards2' => '', 'scheme' => $g('scheme'), 'extra' => $g('extra'), 'extra2' => '',
        'okpo' => $g('okpo'), 'inn' => $g('inn'), 'bik' => $g('bik'), 'bank' => $g('bank'), 'account' => $g('account'), 'gns' => $g('gns'),
    ];
}

/**
 * Заполняет бланк Word. Возвращает путь к временному файлу или null, если на сервере нет ZipArchive.
 */
function cert_docx(string $tpl, array $vals): ?string
{
    if (!class_exists('ZipArchive')) return null;
    $tmp = tempnam(sys_get_temp_dir(), 'nts');
    copy(ROOT . '/includes/templates/' . $tpl . '.docx', $tmp);
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) return null;
    $xml = (string)$z->getFromName('word/document.xml');
    $xml = str_replace('<w:t>', '<w:t xml:space="preserve">', $xml);
    $xml = preg_replace_callback('/\$\{(\w+)\}/', function ($m) use ($vals) {
        $v = trim(str_replace("\r", '', (string)($vals[$m[1]] ?? '')));
        if ($v === '') return $m[1] === 'standards2' || $m[1] === 'extra2' || $m[1] === 'trademark' ? '' : '____________________';
        $v = htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return str_replace("\n", '</w:t><w:br/><w:t xml:space="preserve">', $v);
    }, $xml);
    $z->addFromString('word/document.xml', $xml);
    $z->close();
    return $tmp;
}

function cert_send_docx(array $r, string $doc): void
{
    $names = ['zayavka' => 'Заявка на сертификацию', 'dogovor' => 'Договор на сертификацию'];
    if (!isset($names[$doc])) not_found();
    $path = cert_docx($doc, cert_values($r));
    if (!$path) {
        http_response_code(500);
        exit('На сервере не включено расширение PHP zip. Попросите хостинг включить его.');
    }
    $fname = $names[$doc] . ' №' . $r['id'] . '.docx';
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="document-' . $r['id'] . '.docx"; filename*=UTF-8\'\'' . rawurlencode($fname));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    @unlink($path);
    exit;
}

function cert_dir(int $id): string { return ROOT . '/storage/cert/' . $id; }

function cert_send_file(array $r, int $idx): void
{
    $files = json_decode((string)$r['files'], true) ?: [];
    if (!isset($files[$idx])) not_found();
    $f = $files[$idx];
    $path = cert_dir((int)$r['id']) . '/' . basename($f['stored']);
    if (!is_file($path)) not_found();
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="file' . $idx . '"; filename*=UTF-8\'\'' . rawurlencode($f['name']));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}
