<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/front.php';

$slug = (string)($_GET['slug'] ?? '');
$s = q('SELECT * FROM services WHERE slug = ? AND published = 1', [$slug])->fetch();
if (!$s) not_found();

$items = service_items($s['items']);
$others = q('SELECT title, slug, short, icon FROM services WHERE published = 1 AND id <> ? ORDER BY sort, id', [$s['id']])->fetchAll();

site_header(['title' => $s['title'], 'description' => $s['short']]);
?>
<main>
  <div class="page-hero">
    <div class="wrap">
      <nav class="crumbs" aria-label="Навигация"><a href="/">Главная</a><span><a href="/#services">Услуги</a></span></nav>
      <?php if ($s['kicker']): ?><div class="eyebrow"><?= e($s['kicker']) ?></div><?php endif; ?>
      <h1><?= e($s['title']) ?></h1>
      <?php if ($s['short']): ?><p class="lead"><?= e($s['short']) ?></p><?php endif; ?>
    </div>
  </div>

  <section>
    <div class="wrap article">
      <div class="prose">
        <?= render_text($s['body']) ?>
        <?php if ($items): ?>
          <h2>Перечень работ</h2>
          <table class="spec-table"><?php foreach ($items as [$name, $code]): ?><tr><td><?= e($name) ?></td><td><?= e($code) ?></td></tr><?php endforeach; ?></table>
        <?php endif; ?>
      </div>
      <?= contact_side_card(str_contains($s['slug'], 'sertifik')) ?>
    </div>
  </section>

  <?php if ($others): ?>
  <section class="light">
    <div class="wrap">
      <div class="head"><div><div class="eyebrow">Ещё услуги</div><h2>Другие направления</h2></div></div>
      <div class="svc-grid" style="grid-template-columns:repeat(<?= min(count($others), 2) ?>,1fr)">
        <?php foreach ($others as $o): ?>
        <article class="svc"><span class="glare"></span>
          <div class="ic"><?= service_icon($o['icon']) ?></div>
          <h3><?= e($o['title']) ?></h3>
          <p><?= e($o['short']) ?></p>
          <a class="more" href="/service.php?slug=<?= e(urlencode($o['slug'])) ?>">Подробнее</a>
        </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>
</main>
<?php site_footer();
