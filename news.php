<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/front.php';

$slug = (string)($_GET['slug'] ?? '');

if ($slug !== '') {
    $n = q('SELECT * FROM news WHERE slug = ? AND published = 1', [$slug])->fetch();
    if (!$n) not_found();
    site_header(['title' => $n['title'], 'description' => $n['excerpt'] ?: null, 'image' => $n['image'] ? upload_url($n['image']) : null]);
    ?>
<main>
  <div class="page-hero">
    <div class="wrap">
      <nav class="crumbs" aria-label="Навигация"><a href="/">Главная</a><span><a href="/news.php">Новости</a></span></nav>
      <h1><?= e($n['title']) ?></h1>
      <div class="meta"><?= e(ru_date($n['pub_date'])) ?></div>
    </div>
  </div>
  <section>
    <div class="wrap article">
      <div class="prose">
        <?php if ($n['image']): ?><img class="cover" src="<?= e(upload_url($n['image'])) ?>" alt=""><?php endif; ?>
        <?php if ($n['excerpt']): ?><p><b><?= e($n['excerpt']) ?></b></p><?php endif; ?>
        <?= render_text($n['body']) ?>
        <p style="margin-top:36px"><a href="/news.php">← Все новости</a></p>
      </div>
      <?= contact_side_card() ?>
    </div>
  </section>
</main>
<?php
    site_footer();
    exit;
}

$page = max(1, (int)($_GET['page'] ?? 1));
$per = 9;
$total = (int)q('SELECT COUNT(*) FROM news WHERE published = 1')->fetchColumn();
$pages = max(1, (int)ceil($total / $per));
$list = q('SELECT * FROM news WHERE published = 1 ORDER BY pub_date DESC, id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per))->fetchAll();

site_header(['title' => 'Новости']);
?>
<main>
  <div class="page-hero">
    <div class="wrap">
      <nav class="crumbs" aria-label="Навигация"><a href="/">Главная</a></nav>
      <div class="eyebrow">Новости</div>
      <h1>Новости центра</h1>
      <p class="lead">События лаборатории, новое оборудование и изменения в нормативах.</p>
    </div>
  </div>
  <section class="light">
    <div class="wrap">
      <?php if (!$list): ?>
        <p class="empty-note">Новостей пока нет.</p>
      <?php else: ?>
        <div class="news-grid"><?php foreach ($list as $n) echo news_card($n); ?></div>
        <?php if ($pages > 1): ?>
          <div class="sec-more" style="gap:8px">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
              <a class="btn <?= $i === $page ? 'btn-o' : 'btn-l' ?>" style="padding:12px 18px" href="/news.php?page=<?= $i ?>"><?= $i ?></a>
            <?php endfor; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
</main>
<?php site_footer();
