<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/front.php';

attach_seed_pdfs();

/* Аттестаты: по одному на орган (ОС, ИЛ, ОК), в порядке BODIES */
$certs = [];
foreach (valid_certificates() as $c) {
    $b = isset(BODIES[$c['body']]) ? $c['body'] : 'il';
    if (!isset($certs[$b])) $certs[$b] = $c;
}
$rows = q('SELECT * FROM scope WHERE published = 1 ORDER BY sort, id')->fetchAll();
$scope = [];
foreach ($rows as $r) $scope[isset(BODIES[$r['body']]) ? $r['body'] : 'il'][] = $r;

$tabs = [];
foreach (array_keys(BODIES) as $b) if (isset($certs[$b]) || !empty($scope[$b])) $tabs[] = $b;
$active = $tabs[0] ?? 'il';

/** «ГОСТ 1; ГОСТ 2» → ['ГОСТ 1', 'ГОСТ 2'] */
function split_list(?string $s): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\s*;\s*|\R/u', (string)$s))));
}
function unit_count(string $b, int $n): string
{
    return $n . ' ' . match ($b) {
        'os' => plural($n, 'вид продукции', 'вида продукции', 'видов продукции'),
        'il' => plural($n, 'испытание', 'испытания', 'испытаний'),
        default => plural($n, 'вид контроля', 'вида контроля', 'видов контроля'),
    };
}

$tel = '<a href="tel:' . e(tel_href(setting('phone'))) . '">' . e(setting('phone')) . '</a>';
site_header([
    'title' => 'Аккредитация',
    'description' => 'Аттестаты аккредитации НТЦ «Стройстандарт»: орган по сертификации продукции, испытательная лаборатория и орган контроля. Области аккредитации с поиском и PDF.',
]);
?>
<main class="accr">
  <div class="page-hero">
    <div class="wrap accr-hero">
      <nav class="crumbs" aria-label="Навигация"><a href="/">Главная</a><span>Аккредитация</span></nav>
      <div class="eyebrow">Аккредитация · Кыргызский центр аккредитации</div>
      <h1><?= count($certs) > 1 ? (count($certs) === 3 ? 'Три аттестата' : count($certs) . ' аттестата') . ' аккредитации' : 'Аккредитация' ?></h1>
      <p class="lead">Мы аккредитованы как <?= e(implode(', ', array_map(fn($b) => BODIES[$b]['lname'], array_keys($certs))) ?: 'испытательная лаборатория') ?>. Выберите аттестат, чтобы увидеть его область аккредитации.</p>
    </div>
  </div>

  <section class="light accr-main">
    <div class="wrap">
      <?php if ($certs): ?>
      <div class="creds" role="tablist" aria-label="Аттестаты">
        <?php foreach ($certs as $b => $c): $B = BODIES[$b]; ?>
        <article class="cred<?= $b === $active ? ' on' : '' ?>" data-b="<?= $b ?>">
          <?php if ($c['image']): ?>
          <button type="button" class="scan" data-img="<?= e(upload_url($c['image'])) ?>" data-cap="<?= e(($c['number'] ? '№ ' . $c['number'] . ' · ' : '') . $B['name']) ?>" aria-label="Открыть скан аттестата крупно">
            <img src="<?= e(upload_url($c['image'])) ?>" alt="<?= e($c['title']) ?>" loading="lazy" width="1169" height="814"><span class="zoom">Открыть крупно</span>
          </button>
          <?php endif; ?>
          <button type="button" class="cred-pick" role="tab" aria-selected="<?= $b === $active ? 'true' : 'false' ?>" aria-controls="p-<?= $b ?>" data-b="<?= $b ?>">
            <span class="cred-h"><span class="chip"><?= e($B['short']) ?></span><b><?= e($B['name']) ?></b></span>
            <small><?= e($B['what']) ?><?= $c['standard'] ? ' · ' . e(preg_replace('/\s*\(.*\)$/u', '', $c['standard'])) : '' ?></small>
            <span class="act">
              <span class="ok-dot"><?= $c['valid_until'] ? 'Действует до ' . e(date('d.m.Y', strtotime($c['valid_until']))) : 'Действует' ?></span>
              <?php if (!empty($c['ilac'])): ?><span class="ilac" title="Признаётся по соглашению ILAC-MRA">ILAC-MRA</span><?php endif; ?>
              <?php if ($c['number']): ?><span class="no">№ <?= e($c['number']) ?></span><?php endif; ?>
            </span>
            <span class="go">Область аккредитации<?= !empty($scope[$b]) ? ' · ' . e(unit_count($b, count($scope[$b]))) : '' ?> →</span>
          </button>
        </article>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
        <div class="cert-empty">Сканы аттестатов скоро появятся на этой странице. Копию можно запросить по телефону <?= $tel ?> или по почте <a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a>.</div>
      <?php endif; ?>

      <?php if ($tabs): ?>
      <div class="accr-find" id="scope">
        <div class="scope-tools">
          <input type="search" id="accr-q" placeholder="Поиск по всем областям: <?= e(BODIES[$active]['search']) ?>" aria-label="Поиск по областям аккредитации" autocomplete="off">
        </div>
        <?php if (count($tabs) > 1): ?>
        <div class="accr-tabs" role="tablist" aria-label="Области аккредитации">
          <?php foreach ($tabs as $b): $n = count($scope[$b] ?? []); ?>
          <button type="button" role="tab" class="accr-tab" data-b="<?= $b ?>" aria-selected="<?= $b === $active ? 'true' : 'false' ?>" aria-controls="p-<?= $b ?>">
            <b><?= e(BODIES[$b]['short']) ?></b><span><?= e(BODIES[$b]['name']) ?></span><em data-total="<?= $n ?>"><?= $n ?></em>
          </button>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <p class="accr-elsewhere" id="accr-else" hidden></p>
      </div>

      <?php foreach ($tabs as $b): $B = BODIES[$b]; $c = $certs[$b] ?? null; $items = $scope[$b] ?? []; ?>
      <div class="accr-panel" id="p-<?= $b ?>" role="tabpanel" data-b="<?= $b ?>"<?= $b === $active ? '' : ' hidden' ?>>
        <div class="panel-h">
          <div><div class="eyebrow"><?= e($B['short']) ?> · Область аккредитации</div><h2><?= e($B['title']) ?></h2><p><?= e($B['lead']) ?></p></div>
          <div class="panel-docs">
            <?php if ($c && $c['scope_file']): ?>
            <a class="pdfbtn" href="<?= e(upload_url($c['scope_file'])) ?>" target="_blank" rel="noopener"><span class="ic">PDF</span><span><b>Область аккредитации <?= e($B['short']) ?></b><small>Скан официального документа</small></span></a>
            <?php endif; ?>
            <?php if ($c && $c['file']): ?>
            <a class="pdfbtn" href="<?= e(upload_url($c['file'])) ?>" target="_blank" rel="noopener"><span class="ic">PDF</span><span><b>Аттестат <?= e($B['short']) ?></b><small>Скан документа</small></span></a>
            <?php endif; ?>
          </div>
        </div>
        <?php if (!$items): ?>
          <div class="cert-empty">Перечень скоро появится<?= $c && $c['scope_file'] ? ', а пока смотрите PDF выше' : '' ?>. Чтобы уточнить, входит ли нужная вам продукция в область аккредитации, позвоните: <?= $tel ?>.</div>
        <?php else: ?>
        <p class="accr-note">Официальный документ — PDF<?= $c && $c['scope_file'] ? ' выше' : '' ?>. Список ниже повторяет его для удобного поиска.</p>
        <div class="accr-list">
        <?php if ($b === 'os'):
          $sec = null; $grp = null; $open = false;
          foreach ($items as $r):
            if ($r['section'] !== $sec) {
              echo $open ? "</div></details>\n" : ''; $open = false;
              $sec = $r['section']; $grp = null;
              if ($sec) echo '<div class="sect">' . e(str_replace('. ', ' · ', $sec)) . "</div>\n";
            }
            if ($r['grp'] !== $grp) {
              echo $open ? "</div></details>\n" : '';
              $grp = $r['grp']; $open = true;
              $cnt = count(array_filter($items, fn($x) => $x['section'] === $sec && $x['grp'] === $grp));
              echo '<details class="scope-g grp" open><summary><b>' . e($grp ?: 'Продукция') . '</b><em>' . $cnt . '</em></summary><div class="os-rows">';
            }
            $std = split_list($r['docs']); $codes = split_list($r['code']); $sch = split_list($r['indicator']); ?>
            <div class="os-row it">
              <div class="n"><?= e($r['num']) ?></div>
              <div>
                <h4><?= e($r['object']) ?><?php if ($r['ext']): ?> <span class="ext"><?= e($r['ext']) ?></span><?php endif; ?></h4>
                <div class="sch"><?php if ($r['form']): ?><span class="frm"><?= e($r['form']) ?></span><?php endif; foreach ($sch as $s): ?><span><?= e($s) ?></span><?php endforeach; ?></div>
                <?php if ($r['site']): ?><div class="site"><?= e($r['site']) ?></div><?php endif; ?>
              </div>
              <div>
                <?php if ($codes): ?><div class="lbl">Код ТН ВЭД</div><div class="codes"><?= implode('<br>', array_map('e', $codes)) ?></div><?php endif; ?>
                <?php if ($r['reqs']): ?><div class="lbl">Требования (НПА)</div><div class="npa"><?= e($r['reqs']) ?></div><?php endif; ?>
              </div>
              <div>
                <?php if ($std): ?><div class="lbl">Стандарты</div><div class="gost<?= count($std) > 10 ? ' cut' : '' ?>"><?php foreach ($std as $s): ?><span><?= e($s) ?></span><?php endforeach; ?></div>
                <?php if (count($std) > 10): ?><button type="button" class="more" data-n="<?= count($std) - 9 ?>">+ ещё <?= count($std) - 9 ?></button><?php endif; endif; ?>
              </div>
            </div>
          <?php endforeach; echo $open ? "</div></details>\n" : '';
        else:
          /* ИЛ и ОК: площадка → объект → таблица показателей */
          $bySite = [];
          foreach ($items as $r) $bySite[$r['site'] ?: ''][$r['num'] . '|' . $r['object']][] = $r;
          foreach ($bySite as $site => $objs):
            if ($site) echo '<div class="sect">' . e($site) . "</div>\n";
            foreach ($objs as $list): $f = $list[0]; ?>
            <details class="scope-g grp"<?= count($objs) <= 3 ? ' open' : '' ?>>
              <summary><span class="n"><?= e($f['num']) ?></span><b><?= e($f['object']) ?><?php if ($f['ext']): ?> <span class="ext"><?= e($f['ext']) ?></span><?php endif; ?></b><em><?= count($list) ?></em></summary>
              <?php if ($f['docs']): ?><div class="objdocs"><span><?= $b === 'ok' ? 'НПА и стандарты на объект' : 'Документы на объект' ?>:</span> <?= e(implode(', ', split_list($f['docs']))) ?></div><?php endif; ?>
              <div class="scope-tbl"><table class="has-rng">
                <thead><tr><th><?= $b === 'ok' ? 'Определяемая характеристика' : 'Показатель' ?></th><th>Диапазон</th><th><?= $b === 'ok' ? 'Метод контроля' : 'Метод испытаний' ?></th></tr></thead>
                <tbody>
                <?php foreach ($list as $r): ?>
                  <tr class="it"><td><?= e($r['indicator'] ?: '—') ?></td><td class="rng"><?= e($r['drange'] ?: '—') ?></td><td class="mth"><?= e($r['method'] ?: '—') ?></td></tr>
                <?php endforeach; ?>
                </tbody>
              </table></div>
            </details>
          <?php endforeach; endforeach;
        endif; ?>
        </div>
        <?php endif; ?>
        <div class="scope-cta">
          <div><b>Нужна <?= $b === 'os' ? 'сертификация' : ($b === 'ok' ? 'проверка на объекте' : 'лаборатория') ?>?</b><span><?= $b === 'os' ? 'Заполните заявку онлайн: сайт подготовит заявку и договор по нашим бланкам.' : 'Оставьте заявку или позвоните ' . e(setting('phone')) . ': подскажем сроки и стоимость.' ?></span></div>
          <a class="btn btn-o" href="<?= e($B['cta'][1]) ?>"><?= e($B['cta'][0]) ?> →</a>
        </div>
      </div>
      <?php endforeach; ?>
      <p class="scope-none" id="accr-none" hidden>Ничего не нашлось. Попробуйте другое слово или позвоните нам: <?= $tel ?>.</p>
      <?php endif; ?>
    </div>
  </section>
</main>
<div class="lb" id="lb" hidden role="dialog" aria-modal="true" aria-label="Скан аттестата"><button type="button" class="x" aria-label="Закрыть">×</button><img alt=""><div class="cap"></div></div>
<script>
(function(){
  var names=<?= json_encode(array_map(fn($b) => BODIES[$b]['short'], array_combine($tabs, $tabs)), JSON_UNESCAPED_UNICODE) ?>;
  var panels=[].slice.call(document.querySelectorAll('.accr-panel'));
  if(!panels.length)return;
  var tabs=[].slice.call(document.querySelectorAll('.accr-tab')),creds=[].slice.call(document.querySelectorAll('.cred'));
  var q=document.getElementById('accr-q'),els=document.getElementById('accr-else'),none=document.getElementById('accr-none');
  var cur=panels[0].dataset.b;
  function show(b,scroll){
    if(!document.getElementById('p-'+b))return;cur=b;
    panels.forEach(function(p){p.hidden=p.dataset.b!==b});
    tabs.forEach(function(t){t.setAttribute('aria-selected',t.dataset.b===b?'true':'false')});
    creds.forEach(function(c){c.classList.toggle('on',c.dataset.b===b);var k=c.querySelector('.cred-pick');if(k)k.setAttribute('aria-selected',c.dataset.b===b?'true':'false')});
    try{history.replaceState(null,'','#'+b)}catch(e){}
    filter();
    if(scroll){var t=document.getElementById('scope');if(t)t.scrollIntoView({behavior:'smooth',block:'start'})}
  }
  tabs.forEach(function(t){t.addEventListener('click',function(){show(t.dataset.b)})});
  document.querySelectorAll('.cred-pick').forEach(function(k){k.addEventListener('click',function(){show(k.dataset.b,true)})});
  var norm=function(s){return s.toLowerCase().replace(/ё/g,'е').replace(/\s+/g,'')};
  panels.forEach(function(p){[].forEach.call(p.querySelectorAll('.it'),function(it){it._t=norm(it.textContent)});[].forEach.call(p.querySelectorAll('.grp'),function(g){var s=g.querySelector('summary');g._t=norm(s.textContent+' '+((g.querySelector('.objdocs')||{}).textContent||''))})});
  function filter(){
    var t=q?norm(q.value):'',hits={};
    panels.forEach(function(p){
      var n=0;
      [].forEach.call(p.querySelectorAll('.grp'),function(g){
        var all=!t||g._t.indexOf(t)>-1,c=0;
        [].forEach.call(g.querySelectorAll('.it'),function(it){var ok=all||it._t.indexOf(t)>-1;it.hidden=!ok;if(ok)c++});
        g.hidden=!c;if(t&&c)g.open=true;n+=c;
      });
      [].forEach.call(p.querySelectorAll('.sect'),function(s){var x=s.nextElementSibling,vis=false;while(x&&!x.classList.contains('sect')){if(!x.hidden)vis=true;x=x.nextElementSibling}s.hidden=!vis});
      var list=p.querySelector('.accr-list');if(list)list.hidden=!n;
      hits[p.dataset.b]=n;
    });
    tabs.forEach(function(tb){var em=tb.querySelector('em');em.textContent=t?hits[tb.dataset.b]:em.dataset.total;tb.classList.toggle('zero',!!t&&!hits[tb.dataset.b])});
    var other=Object.keys(hits).filter(function(b){return b!==cur&&hits[b]});
    if(t&&!hits[cur]&&other.length){els.innerHTML='В этой области ничего нет, но есть совпадения: '+other.map(function(b){return '<button type="button" data-b="'+b+'">'+names[b]+' · '+hits[b]+'</button>'}).join(' ');els.hidden=false}
    else if(t&&hits[cur]&&other.length){els.innerHTML='Совпадения есть и в других областях: '+other.map(function(b){return '<button type="button" data-b="'+b+'">'+names[b]+' · '+hits[b]+'</button>'}).join(' ');els.hidden=false}
    else els.hidden=true;
    none.hidden=!(t&&!Object.keys(hits).some(function(b){return hits[b]}));
  }
  if(q){var tm;q.addEventListener('input',function(){clearTimeout(tm);tm=setTimeout(filter,120)})}
  els.addEventListener('click',function(e){var b=e.target.closest('button');if(b)show(b.dataset.b)});
  document.querySelectorAll('.gost.cut+.more').forEach(function(m){m.addEventListener('click',function(){var g=m.previousElementSibling;g.classList.toggle('cut');m.textContent=g.classList.contains('cut')?'+ ещё '+m.dataset.n:'Свернуть'})});
  var lb=document.getElementById('lb'),img=lb.querySelector('img'),cap=lb.querySelector('.cap');
  document.querySelectorAll('.scan').forEach(function(s){s.addEventListener('click',function(){img.src=s.dataset.img;cap.textContent=s.dataset.cap;lb.hidden=false;lb.querySelector('.x').focus()})});
  lb.addEventListener('click',function(){lb.hidden=true});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')lb.hidden=true});
  var h=location.hash.replace('#','');if(h&&document.getElementById('p-'+h))show(h);
})();
</script>
<?php site_footer();
