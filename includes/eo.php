<?php
/**
 * Единое окно: общие функции (журнал и перенос из таблицы).
 */
declare(strict_types=1);
require_once __DIR__ . '/works.php';

const EO_ST = ['yes' => ['Загружен', '#27AE60'], 'no' => ['Не загружен', '#B42318']];

/** «№00285 ОсОО "Карго Лайф"» → ['00285', 'ОсОО "Карго Лайф"'] */
function eo_split_cert(string $s): array
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    if (preg_match('/^№?\s*((?:KG|КГ)?\s*[\d][\d\/.\-]*)\s*(.*)$/u', $s, $m)) return [trim($m[1]), trim($m[2], " ,.;-")];
    return ['', $s];
}
function eo_status(string $s): string
{
    $s = mb_strtolower(trim($s));
    return $s === '' ? '' : (str_contains($s, 'не ') ? 'no' : (str_contains($s, 'загруж') ? 'yes' : ''));
}
/** Связь с заявкой и протоколом по № сертификата. */
function eo_link(?string $cert): array
{
    $k = sample_key($cert);
    if ($k === null) return [0, 0];
    $w = (int)q('SELECT id FROM works WHERE cert_key = ? ORDER BY id DESC LIMIT 1', [$k])->fetchColumn();
    $p = q('SELECT id, work_id FROM protocols WHERE LOWER(REPLACE(COALESCE(cert_no, \'\'), \' \', \'\')) = ? ORDER BY id DESC LIMIT 1', [mb_strtolower(str_replace(' ', '', (string)$cert))])->fetch();
    return [$w ?: (int)($p['work_id'] ?? 0), (int)($p['id'] ?? 0)];
}

