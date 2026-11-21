<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8');
$base = rtrim(setting('site_url', (empty($_SERVER['HTTPS']) ? 'http' : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg')), '/');
$urls = [[$base . '/', date('Y-m-d')], [$base . '/accreditation.php', date('Y-m-d')], [$base . '/certification.php', date('Y-m-d')], [$base . '/news.php', date('Y-m-d')]];
foreach (q('SELECT slug, updated_at FROM services WHERE published = 1') as $r) $urls[] = [$base . '/service.php?slug=' . urlencode($r['slug']), substr((string)$r['updated_at'], 0, 10)];
foreach (q('SELECT slug, pub_date FROM news WHERE published = 1') as $r) $urls[] = [$base . '/news.php?slug=' . urlencode($r['slug']), $r['pub_date']];
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$u, $d]) echo '  <url><loc>' . htmlspecialchars($u, ENT_XML1) . '</loc>' . ($d ? "<lastmod>$d</lastmod>" : '') . "</url>\n";
echo "</urlset>\n";
