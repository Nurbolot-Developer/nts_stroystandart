<?php
/**
 * Структура базы данных и начальное наполнение. Работает с MySQL/MariaDB и SQLite.
 */
declare(strict_types=1);

const SCHEMA_VERSION = 14;

const SETTINGS_DEFAULTS = [
    'phone'          => '+996 556 606 072',
    'phone2'         => '',
    'whatsapp'       => '996556606072',
    'email'          => 'nts_sts@mail.ru',
    'address'        => 'г. Ош, ул. Раззакова, 15В',
    'hours'          => 'Пн–Пт 9:00–18:00',
    'map'            => '40.558613, 72.806547',
    'work_days'      => '30',
    'company'        => 'ОсОО «НТЦ Стройстандарт»',
    'hero_title'     => 'Качество строительства начинается',
    'hero_accent'    => 'с точных испытаний',
    'hero_lead'      => 'Испытываем строительные материалы, конструкции и изделия. Каждый результат подтверждаем официальным протоколом, который принимают технадзор и приёмочные комиссии.',
    'stat_years'     => '15',
    'stat_tests'     => '1200',
    'stat_quality'   => '100',
    'about_lead'     => 'НТЦ «Стройстандарт» — независимый центр контроля качества строительных материалов и конструкций на юге Кыргызстана.',
    'about_text'     => 'Мы помогаем застройщикам, подрядчикам, производителям и заказчикам убедиться, что объект построен из надёжных материалов и соответствует проекту. Испытания проводим по государственным и межгосударственным стандартам.',
    'meta_description' => 'Аккредитованная испытательная лаборатория в Оше: испытания бетона, цемента, кирпича и растворов, контроль качества строительных работ, экспертиза и сертификация.',
    'notify_email'   => 'nts_sts@mail.ru',
    'telegram_token' => '',
    'telegram_chat'  => '',
    'site_url'       => '',
    'staff'          => '',
];

function table_defs(): array
{
    return [
        'users' => [
            'id' => 'pk', 'login' => 'str:60', 'name' => 'str:120', 'pass_hash' => 'str:255', 'role' => 'str:10', 'stages' => 'str?:60', 'created_at' => 'dt',
            'email' => 'str?:160', 'phone' => 'str?:40', 'position' => 'str?:160', 'dept' => 'str?:10', 'branch' => 'str?:120', 'status' => 'str?:10', 'email_ok_at' => 'dt',
        ],
        'settings' => [
            'skey' => 'key:60', 'svalue' => 'text',
        ],
        'requests' => [
            'id' => 'pk', 'created_at' => 'dt', 'updated_at' => 'dt', 'name' => 'str:120', 'phone' => 'str:40',
            'email' => 'str?:160', 'work_type' => 'str?:80', 'task' => 'text?', 'status' => 'str:20',
            'assignee' => 'str?:80', 'amount' => 'money?', 'comment' => 'text?', 'ip' => 'str?:45', 'source' => 'str?:255',
        ],
        'services' => [
            'id' => 'pk', 'title' => 'str:200', 'slug' => 'str:120', 'kicker' => 'str?:80', 'short' => 'text?',
            'body' => 'text?', 'items' => 'text?', 'icon' => 'str?:20', 'sort' => 'int', 'published' => 'int', 'updated_at' => 'dt',
        ],
        'news' => [
            'id' => 'pk', 'title' => 'str:250', 'slug' => 'str:120', 'pub_date' => 'date', 'image' => 'str?:255',
            'excerpt' => 'text?', 'body' => 'text?', 'published' => 'int', 'updated_at' => 'dt',
        ],
        'team' => [
            'id' => 'pk', 'name' => 'str:160', 'position' => 'str?:160', 'photo' => 'str?:255', 'about' => 'text?',
            'sort' => 'int', 'published' => 'int', 'updated_at' => 'dt',
        ],
        'certificates' => [
            'id' => 'pk', 'body' => 'str:4', 'title' => 'str:250', 'number' => 'str?:120', 'issuer' => 'str?:250', 'issued' => 'date',
            'valid_until' => 'date', 'image' => 'str?:255', 'file' => 'str?:255', 'scope_file' => 'str?:255', 'standard' => 'str?:160',
            'ilac' => 'int', 'note' => 'text?',
            'sort' => 'int', 'published' => 'int', 'updated_at' => 'dt',
        ],
        'scope' => [
            'id' => 'pk', 'body' => 'str:4', 'object' => 'str:250', 'indicator' => 'text?', 'drange' => 'str?:250', 'method' => 'str?:250',
            'code' => 'text?', 'reqs' => 'text?', 'section' => 'str?:160', 'grp' => 'str?:250', 'num' => 'str?:20', 'site' => 'str?:250',
            'docs' => 'text?', 'form' => 'str?:120', 'ext' => 'str?:80',
            'sort' => 'int', 'published' => 'int', 'updated_at' => 'dt',
        ],
        'clients' => [
            'id' => 'pk', 'email' => 'str:160', 'pass_hash' => 'str:255', 'name' => 'str?:160', 'company' => 'str?:250',
            'phone' => 'str?:40', 'email_ok_at' => 'dt', 'created_at' => 'dt', 'last_login' => 'dt', 'status' => 'str?:10',
        ],
        'client_notices' => [
            'id' => 'pk', 'client_id' => 'int', 'work_id' => 'int', 'text' => 'text?', 'created_at' => 'dt', 'read_at' => 'dt',
        ],
        'cert_requests' => [
            'id' => 'pk', 'created_at' => 'dt', 'updated_at' => 'dt', 'token' => 'str:64', 'status' => 'str:20',
            'org_name' => 'str:250', 'inn' => 'str:40', 'phone' => 'str:40', 'email' => 'str?:160', 'product' => 'text?',
            'data' => 'text', 'files' => 'text?', 'assignee' => 'str?:80', 'amount' => 'money?', 'comment' => 'text?', 'ip' => 'str?:45', 'client_id' => 'int',
        ],
        'samples' => [
            'id' => 'pk', 'year' => 'int', 'rec_no' => 'str?:20', 'rec_key' => 'str?:40', 'rec_date' => 'date', 'product' => 'text?',
            'company' => 'str?:250', 'company_inn' => 'str?:20', 'kind' => 'str?:40',
            'dir_no' => 'str?:40', 'dir_key' => 'str?:60', 'dir_date' => 'date', 'app_no' => 'str?:40', 'app_date' => 'date',
            'delivered_by' => 'str?:160', 'qty' => 'str?:160', 'distribution' => 'str?:250', 'arbitrage' => 'str?:160',
            'received_by' => 'str?:160', 'status' => 'str?:20', 'test_date' => 'str?:60', 'work_id' => 'int', 'due_date' => 'date',
            'prot_no' => 'str?:80', 'prot_key' => 'str?:100', 'prot_date' => 'date', 'note' => 'text?',
            'created_by' => 'str?:120', 'created_at' => 'dt', 'updated_by' => 'str?:120', 'updated_at' => 'dt',
        ],
        'works' => [
            'id' => 'pk', 'year' => 'int', 'stage' => 'int', 'stage_since' => 'dt', 'source' => 'str?:10', 'cert_request_id' => 'int', 'email' => 'str?:160', 'track_token' => 'str?:40', 'orig_at' => 'dt', 'orig_by' => 'str?:120', 'printed_at' => 'dt', 'printed_by' => 'str?:120', 'issued_by' => 'str?:120', 'eta_date' => 'date', 'eta_by' => 'str?:120', 'issue_plan' => 'date',
            'app_no' => 'str?:40', 'app_key' => 'str?:60', 'app_date' => 'date', 'due_date' => 'date',
            'company' => 'str?:250', 'company_inn' => 'str?:20', 'phone' => 'str?:40', 'product' => 'text?', 'kind' => 'str?:40', 'scheme' => 'str?:60',
            'dir_no' => 'str?:40', 'dir_key' => 'str?:60', 'dir_date' => 'date', 'qty' => 'str?:160', 'delivered_by' => 'str?:160', 'sample_id' => 'int',
            'test_from' => 'date', 'test_to' => 'date',
            'prot_no' => 'str?:80', 'prot_key' => 'str?:100', 'prot_date' => 'date',
            'cert_no' => 'str?:80', 'cert_key' => 'str?:100', 'cert_date' => 'date', 'cert_valid' => 'date',
            'issued_to' => 'str?:160', 'issued_date' => 'date', 'note' => 'text?', 'volume' => 'str?:250', 'executor' => 'str?:160',
            'created_by' => 'str?:120', 'created_at' => 'dt', 'updated_at' => 'dt',
        ],
        'protocols' => [
            'id' => 'pk', 'year' => 'int', 'prot_no' => 'str?:80', 'prot_key' => 'str?:100', 'prot_date' => 'date',
            'sample_id' => 'int', 'work_id' => 'int', 'dir_no' => 'str?:40', 'app_no' => 'str?:40',
            'author' => 'str?:120', 'product' => 'text?', 'received_date' => 'date', 'passed_by' => 'str?:120',
            'status' => 'str?:20', 'cert_no' => 'str?:120', 'company' => 'str?:250', 'cert_status' => 'str?:20', 'note' => 'text?',
            'created_by' => 'str?:120', 'created_at' => 'dt', 'updated_by' => 'str?:120', 'updated_at' => 'dt',
        ],
        'eo' => [
            'id' => 'pk', 'year' => 'int', 'row_no' => 'str?:20', 'row_key' => 'str?:40', 'eo_date' => 'date',
            'cert_no' => 'str?:120', 'cert_key' => 'str?:140', 'company' => 'str?:250', 'prot_status' => 'str?:10', 'cert_status' => 'str?:10',
            'info' => 'text?', 'scans' => 'text?', 'work_id' => 'int', 'prot_id' => 'int',
            'created_by' => 'str?:120', 'created_at' => 'dt', 'updated_by' => 'str?:120', 'updated_at' => 'dt',
        ],
        'work_log' => [
            'id' => 'pk', 'work_id' => 'int', 'user_name' => 'str?:120', 'at' => 'dt', 'what' => 'text?',
        ],
        'notices' => [
            'id' => 'pk', 'user_id' => 'int', 'work_id' => 'int', 'text' => 'text?', 'created_at' => 'dt', 'read_at' => 'dt',
        ],
        'sample_log' => [
            'id' => 'pk', 'sample_id' => 'int', 'user_name' => 'str?:120', 'at' => 'dt', 'what' => 'text?',
        ],
        'documents' => [
            'id' => 'pk', 'title' => 'str:250', 'category' => 'str:20', 'code' => 'str?:80', 'file' => 'str?:255',
            'sort' => 'int', 'published' => 'int', 'updated_at' => 'dt',
        ],
    ];
}

function create_tables(PDO $pdo): void
{
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    foreach (table_defs() as $table => $cols) {
        $parts = [];
        foreach ($cols as $name => $type) {
            [$t, $len] = array_pad(explode(':', $type), 2, null);
            $null = str_ends_with($t, '?');
            $t = rtrim($t, '?');
            $nn = $null ? ' NULL' : ' NOT NULL';
            $def = match ($t) {
                'pk'    => $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
                'key'   => ($sqlite ? 'TEXT' : "VARCHAR($len)") . ' NOT NULL PRIMARY KEY',
                'str'   => ($sqlite ? 'TEXT' : "VARCHAR($len)") . $nn . ($null ? '' : " DEFAULT ''"),
                'text'  => ($sqlite ? 'TEXT' : 'MEDIUMTEXT') . ' NULL',
                'int'   => 'INTEGER NOT NULL DEFAULT 0',
                'money' => ($sqlite ? 'REAL' : 'DECIMAL(12,2)') . ' NULL',
                'dt'    => ($sqlite ? 'TEXT' : 'DATETIME') . ' NULL',
                'date'  => ($sqlite ? 'TEXT' : 'DATE') . ' NULL',
            };
            $parts[] = ($sqlite ? $name : "`$name`") . ' ' . $def;
        }
        $sql = "CREATE TABLE IF NOT EXISTS " . ($sqlite ? $table : "`$table`") . " (\n  " . implode(",\n  ", $parts) . "\n)";
        if (!$sqlite) $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec($sql);
    }
    $idx = [
        ['requests', 'idx_req_status', 'status'], ['requests', 'idx_req_ip', 'ip, created_at'],
        ['services', 'idx_srv_slug', 'slug'], ['scope', 'idx_scope_sort', 'sort, id'], ['cert_requests', 'idx_cert_token', 'token'], ['cert_requests', 'idx_cert_status', 'status'], ['scope', 'idx_scope_body', 'body'], ['news', 'idx_news_slug', 'slug'], ['users', 'idx_users_login', 'login'], ['users', 'idx_users_email', 'email'], ['clients', 'idx_clients_email', 'email'], ['client_notices', 'idx_cnot_client', 'client_id, read_at'], ['cert_requests', 'idx_creq_client', 'client_id'], ['samples', 'idx_samples_year', 'year, rec_date'], ['works', 'idx_works_stage', 'stage'], ['works', 'idx_works_year', 'year, app_date'], ['work_log', 'idx_wlog_work', 'work_id'], ['protocols', 'idx_prot_sample', 'sample_id'], ['protocols', 'idx_prot_work', 'work_id'], ['samples', 'idx_samples_work', 'work_id'], ['notices', 'idx_notices_user', 'user_id, read_at'], ['eo', 'idx_eo_cert', 'cert_key'], ['works', 'idx_works_track', 'track_token'], ['eo', 'idx_eo_year', 'year, eo_date'], ['sample_log', 'idx_slog_sample', 'sample_id'],
    ];
    foreach ($idx as [$t, $n, $c]) {
        try {
            $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS $n ON $t ($c)" : "CREATE INDEX `$n` ON `$t` ($c)");
        } catch (PDOException $e) { /* индекс уже есть */ }
    }
    // журнал образцов: одинаковый номер записи, направления или протокола в одном году невозможен
    foreach ([['samples', 'uq_samples_rec', 'year, rec_key'], ['samples', 'uq_samples_dir', 'year, dir_key'], ['samples', 'uq_samples_prot', 'year, prot_key'],
              ['works', 'uq_works_app', 'year, app_key'], ['works', 'uq_works_dir', 'year, dir_key'], ['works', 'uq_works_prot', 'year, prot_key'], ['works', 'uq_works_cert', 'year, cert_key'], ['protocols', 'uq_prot_no', 'year, prot_key'], ['eo', 'uq_eo_row', 'year, row_key']] as [$t, $n, $c]) {
        try {
            $pdo->exec($sqlite ? "CREATE UNIQUE INDEX IF NOT EXISTS $n ON $t ($c)" : "CREATE UNIQUE INDEX `$n` ON `$t` ($c)");
        } catch (PDOException $e) { /* индекс уже есть */ }
    }
    // v4: ОС, ИЛ и ОК — новые колонки в таблицах, созданных раньше
    $add = [
        ['users', 'role', "VARCHAR(10) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''"],
        ['users', 'stages', 'VARCHAR(60) NULL', 'TEXT NULL'],
        ['samples', 'work_id', 'INTEGER NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
        ['works', 'volume', 'VARCHAR(250) NULL', 'TEXT NULL'],
        ['works', 'email', 'VARCHAR(160) NULL', 'TEXT NULL'],
        ['works', 'track_token', 'VARCHAR(40) NULL', 'TEXT NULL'],
        ['works', 'orig_at', 'DATETIME NULL', 'TEXT NULL'],
        ['works', 'orig_by', 'VARCHAR(120) NULL', 'TEXT NULL'],
        ['works', 'printed_at', 'DATETIME NULL', 'TEXT NULL'],
        ['works', 'printed_by', 'VARCHAR(120) NULL', 'TEXT NULL'],
        ['works', 'issued_by', 'VARCHAR(120) NULL', 'TEXT NULL'],
        ['works', 'eta_date', 'DATE NULL', 'TEXT NULL'],
        ['works', 'eta_by', 'VARCHAR(120) NULL', 'TEXT NULL'],
        ['works', 'issue_plan', 'DATE NULL', 'TEXT NULL'],
        ['cert_requests', 'client_id', 'INT NULL', 'INTEGER NULL'],
        ['users', 'email', 'VARCHAR(160) NULL', 'TEXT NULL'],
        ['users', 'phone', 'VARCHAR(40) NULL', 'TEXT NULL'],
        ['users', 'position', 'VARCHAR(160) NULL', 'TEXT NULL'],
        ['users', 'dept', 'VARCHAR(10) NULL', 'TEXT NULL'],
        ['users', 'branch', 'VARCHAR(120) NULL', 'TEXT NULL'],
        ['users', 'status', 'VARCHAR(10) NULL', 'TEXT NULL'],
        ['users', 'email_ok_at', 'DATETIME NULL', 'TEXT NULL'],
        ['samples', 'due_date', 'DATE NULL', 'TEXT NULL'],
        ['works', 'executor', 'VARCHAR(160) NULL', 'TEXT NULL'],
        ['certificates', 'body', "VARCHAR(4) NOT NULL DEFAULT 'il'", "TEXT NOT NULL DEFAULT 'il'"],
        ['certificates', 'scope_file', 'VARCHAR(255) NULL', 'TEXT NULL'],
        ['certificates', 'standard', 'VARCHAR(160) NULL', 'TEXT NULL'],
        ['certificates', 'ilac', 'INTEGER NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
        ['scope', 'body', "VARCHAR(4) NOT NULL DEFAULT 'il'", "TEXT NOT NULL DEFAULT 'il'"],
        ['scope', 'code', 'MEDIUMTEXT NULL', 'TEXT NULL'],
        ['scope', 'reqs', 'MEDIUMTEXT NULL', 'TEXT NULL'],
        ['scope', 'section', 'VARCHAR(160) NULL', 'TEXT NULL'],
        ['scope', 'grp', 'VARCHAR(250) NULL', 'TEXT NULL'],
        ['scope', 'num', 'VARCHAR(20) NULL', 'TEXT NULL'],
        ['scope', 'site', 'VARCHAR(250) NULL', 'TEXT NULL'],
        ['scope', 'docs', 'MEDIUMTEXT NULL', 'TEXT NULL'],
        ['scope', 'form', 'VARCHAR(120) NULL', 'TEXT NULL'],
        ['scope', 'ext', 'VARCHAR(80) NULL', 'TEXT NULL'],
    ];
    foreach ($add as [$t, $c, $my, $lite]) {
        try {
            $pdo->query($sqlite ? "SELECT $c FROM $t LIMIT 1" : "SELECT `$c` FROM `$t` LIMIT 1");
        } catch (PDOException $e) {
            $pdo->exec($sqlite ? "ALTER TABLE $t ADD COLUMN $c $lite" : "ALTER TABLE `$t` ADD COLUMN `$c` $my");
        }
    }
    try { $pdo->exec("UPDATE certificates SET body = 'il' WHERE body = '' OR body IS NULL"); $pdo->exec("UPDATE scope SET body = 'il' WHERE body = '' OR body IS NULL"); } catch (PDOException $e) {}
    try { seed_accreditation($pdo); } catch (Throwable $e) { error_log('seed_accreditation: ' . $e->getMessage()); }

    $st = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE skey = ?');
    $st->execute(['schema_version']);
    $pdo->prepare($st->fetchColumn() ? 'UPDATE settings SET svalue = ? WHERE skey = ?' : 'INSERT INTO settings (svalue, skey) VALUES (?, ?)')
        ->execute([(string)SCHEMA_VERSION, 'schema_version']);
}

/** Начальное наполнение: услуги со старыми адресами, документы, настройки. */
function seed_content(PDO $pdo): void
{
    $t = date('Y-m-d H:i:s');
    if (!(int)$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn()) {
        $st = $pdo->prepare('INSERT INTO services (title, slug, kicker, short, body, items, icon, sort, published, updated_at) VALUES (?,?,?,?,?,?,?,?,1,?)');
        $st->execute(['Испытания строительных материалов', 'ispytaniya-materialov', 'Лаборатория',
            'Определяем прочность, плотность, водопоглощение и морозостойкость на поверенном оборудовании строго по методикам стандартов.',
            "Лаборатория проводит испытания строительных материалов и изделий по государственным и межгосударственным стандартам. Каждый результат оформляется протоколом испытаний.\n\n## Что мы испытываем\n\n- Бетон: прочность на сжатие, класс по прочности, водонепроницаемость, морозостойкость\n- Цемент: активность, сроки схватывания, нормальная густота\n- Кирпич и камни: прочность при сжатии и изгибе, водопоглощение\n- Растворы: прочность, подвижность, плотность\n- Щебень и песок: зерновой состав, содержание пылевидных частиц, дробимость\n\n## Как сдать образцы\n\nОбразцы можно привезти в лабораторию или заказать выезд специалиста для отбора проб на объекте. При отборе составляется акт.",
            "Бетон | ГОСТ 10180\nЦемент | ГОСТ 30744\nКирпич и камни | ГОСТ 8462\nРастворы | ГОСТ 5802\nЩебень и песок | заполнители\nЖ/б изделия | конструкции",
            'lab', 1, $t]);
        $st->execute(['Контроль качества строительных работ', 'kontrol-kachestva', 'На объекте',
            'Выезд на объект, отбор образцов и проверка соответствия выполненных работ проекту и нормам.',
            "Специалисты центра выезжают на строительный объект, отбирают образцы и проверяют соответствие выполненных работ проекту и нормативным требованиям.\n\n## Что входит\n\n- Отбор проб бетона и раствора с составлением акта\n- Неразрушающий контроль прочности конструкций\n- Входной контроль поступающих материалов\n- Заключения для технадзора и приёмочной комиссии",
            "Отбор проб\nНеразрушающий контроль\nВходной контроль\nЗаключения", 'site', 2, $t]);
        $st->execute(['Экспертиза и сертификация', 'ekspertiza-sertifikaciya', 'Соответствие',
            'Оценка соответствия продукции требованиям стандартов и сопровождение процедуры сертификации.',
            "Проводим испытания продукции для оценки соответствия и сопровождаем производителей строительных материалов на всех этапах сертификации.\n\n## Для кого\n\n- Производители бетона, кирпича, блоков и ЖБИ\n- Поставщики строительных материалов\n- Заказчики, которым нужна независимая экспертиза",
            "Оценка соответствия\nИспытания для сертификата\nКонсультации", 'cert', 3, $t]);
    }
    if (!(int)$pdo->query('SELECT COUNT(*) FROM documents')->fetchColumn()) {
        $st = $pdo->prepare('INSERT INTO documents (title, category, code, file, sort, published, updated_at) VALUES (?,?,?,NULL,?,1,?)');
        $docs = [
            ['Аттестат аккредитации испытательной лаборатории', 'permit', 'Аттестат', 1],
            ['Область аккредитации с перечнем методик', 'permit', 'Область', 2],
            ['Свидетельства о поверке оборудования', 'permit', 'Поверка', 3],
            ['Бетоны. Определение прочности по контрольным образцам', 'norm', 'ГОСТ 10180', 1],
            ['Бетоны. Правила контроля и оценки прочности', 'norm', 'ГОСТ 18105', 2],
            ['Цементы. Методы испытаний', 'norm', 'ГОСТ 30744', 3],
            ['Кирпич и камни. Определение прочности', 'norm', 'ГОСТ 8462', 4],
            ['Растворы строительные. Методы испытаний', 'norm', 'ГОСТ 5802', 5],
        ];
        foreach ($docs as [$title, $cat, $code, $sort]) $st->execute([$title, $cat, $code, $sort, $t]);
    }
}

/**
 * Три аттестата (ОС, ИЛ, ОК) и их области аккредитации — один раз, при обновлении до v4.
 * Старые записи не удаляются, а скрываются, чтобы их можно было вернуть в админке.
 */
function seed_accreditation(PDO $pdo): void
{
    $st = $pdo->prepare('SELECT svalue FROM settings WHERE skey = ?');
    $st->execute(['accr_seed']);
    if ($st->fetchColumn() === '1') return;
    $dir = __DIR__ . '/seed';
    if (!is_file("$dir/scope.json")) return;
    $rows = json_decode((string)file_get_contents("$dir/scope.json"), true);
    if (!is_array($rows)) return;
    $t = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        $pdo->exec('UPDATE certificates SET published = 0');
        $pdo->exec('UPDATE scope SET published = 0');
        $certs = [
            ['os', 'Аттестат аккредитации органа по сертификации продукции', 'KG 417/КЦА.ОСП.057', '2024-07-18',
             'ISO/IEC 17065:2012 (ГОСТ ISO/IEC 17065-2013)', 0, 'Переоформлен с 4 ноября 2025 года. Сертификация продукции.'],
            ['il', 'Аттестат аккредитации испытательной лаборатории', 'KG 417/КЦА.ИЛ.172', '2024-04-12',
             'ISO/IEC 17025:2017 (ГОСТ ISO/IEC 17025-2019)', 1, 'Переоформлен с 16 июня 2026 года. Удалённые точки: г. Манас, г. Баткен.'],
            ['ok', 'Аттестат аккредитации органа контроля типа «А»', 'KG 417/КЦА.ОК.103', '2024-04-12',
             'ISO/IEC 17020:2012 (ГОСТ ISO/IEC 17020-2013)', 1, 'Переоформлен с 16 июня 2026 года. Удалённые точки: г. Манас, г. Баткен.'],
        ];
        $ins = $pdo->prepare('INSERT INTO certificates (body, title, number, issuer, issued, valid_until, image, file, scope_file, standard, ilac, note, sort, published, updated_at)
            VALUES (?,?,?,?,?,NULL,?,NULL,?,?,?,?,?,1,?)');
        foreach ($certs as $i => [$body, $title, $num, $issued, $std, $ilac, $note]) {
            $img = seed_copy("$dir/attestat-$body.jpg", 'images', "attestat-$body.jpg");
            $pdf = seed_copy("$dir/oblast-$body.pdf", 'docs', "oblast-akkreditacii-$body.pdf");
            $ins->execute([$body, $title, $num, 'Кыргызский центр аккредитации', $issued, $img, $pdf, $std, $ilac, $note, $i + 1, $t]);
        }
        $ins = $pdo->prepare('INSERT INTO scope (body, section, grp, num, object, form, indicator, code, reqs, docs, method, drange, site, ext, sort, published, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?)');
        foreach ($rows as $r) {
            $ins->execute([$r['body'], $r['section'], $r['grp'], $r['num'], $r['object'], $r['form'], $r['indicator'], $r['code'], $r['reqs'],
                $r['docs'], $r['method'], $r['drange'], $r['site'], $r['ext'], $r['sort'], $t]);
        }
        $pdo->prepare('DELETE FROM settings WHERE skey = ?')->execute(['accr_seed']);
        $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)')->execute(['accr_seed', '1']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Копирует файл из includes/seed в uploads и возвращает путь для базы (или null, если файла нет). */
function seed_copy(string $src, string $sub, string $name): ?string
{
    if (!is_file($src)) return null;
    $dir = ROOT . '/uploads/' . $sub;
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (!is_file("$dir/$name") && !@copy($src, "$dir/$name")) return null;
    return "$sub/$name";
}

/**
 * PDF области, который пришёл отдельным архивом: подключаем к аттестату ОДИН раз.
 * После этого файл из includes/seed удаляется, чтобы PDF, удалённый в админке, не возвращался.
 */
function attach_seed_pdfs(): void
{
    foreach (['os', 'il', 'ok'] as $body) {
        $src = __DIR__ . "/seed/oblast-$body.pdf";
        if (!is_file($src)) continue;
        $c = q("SELECT id, scope_file FROM certificates WHERE body = ? AND published = 1 ORDER BY sort, id LIMIT 1", [$body])->fetch();
        if ($c && (string)$c['scope_file'] === '') {
            $path = seed_copy($src, 'docs', "oblast-akkreditacii-$body.pdf");
            if ($path) q('UPDATE certificates SET scope_file = ? WHERE id = ?', [$path, $c['id']]);
        }
        @unlink($src);
    }
}
