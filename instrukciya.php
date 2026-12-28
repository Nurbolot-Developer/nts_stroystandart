<?php
/**
 * Инструкция для заявителя: порядок работы, как заполнить заявку и договор, какие документы нужны.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/front.php';
require __DIR__ . '/includes/instruction.php';

// продукция из области аккредитации органа по сертификации
$prod = [];
foreach (q("SELECT grp, num, object, indicator, code, docs, reqs, form FROM scope WHERE body = 'os' AND published = 1 ORDER BY sort, id")->fetchAll() as $r) {
    $prod[] = ['g' => (string)$r['grp'], 'n' => (string)$r['num'], 'o' => (string)$r['object'], 's' => (string)$r['indicator'],
               'c' => (string)$r['code'], 'd' => (string)$r['docs'], 'r' => (string)$r['reqs'], 'f' => (string)$r['form']];
}
$groups = [];
foreach ($prod as $i => $p) $groups[$p['g'] ?: 'Продукция'][] = $i;
$phone = setting('phone');

site_header(['title' => 'Инструкция: заявка, договор и документы на сертификацию', 'description' => 'Как заполнить заявку и договор на сертификацию строительной продукции в НТЦ «Стройстандарт», какие документы нужны и какие стандарты применяются к вашей продукции.']);
?>
<main class="ins">
  <div class="page-hero">
    <div class="wrap">
      <nav class="crumbs" aria-label="Навигация"><a href="/">Главная</a><span><a href="/certification.php">Заявка на сертификацию</a></span></nav>
      <div class="eyebrow">Инструкция для заявителя</div>
      <h1>Как подать заявку на сертификацию</h1>
      <p class="lead">Порядок работы, как заполнить заявку и договор, и какие документы подготовить для вашей продукции.</p>
      <nav class="ins-toc" aria-label="Разделы">
        <a href="#steps">Порядок</a><a href="#zayavka">Заявка</a><a href="#dogovor">Договор</a><a href="#docs">Документы</a><a href="#product">Стандарты на продукцию</a>
      </nav>
    </div>
  </div>

  <section id="steps" class="ins-sec">
    <div class="wrap">
      <h2>Порядок работы</h2>
      <ol class="ins-steps">
        <?php foreach (INS_STEPS as $i => [$t, $d]): ?><li><span><?= $i + 1 ?></span><b><?= e($t) ?></b><p><?= e($d) ?></p></li><?php endforeach; ?>
      </ol>
      <div class="ins-cta">
        <a class="btn btn-o" href="/certification.php">Заполнить заявку онлайн</a>
        <a class="btn btn-l" href="/certification.php?blank=zayavka">Бланк заявки (Word)</a>
        <a class="btn btn-l" href="/certification.php?blank=dogovor">Бланк договора (Word)</a>
        <a class="btn btn-l" href="/status.php">Статус моей заявки</a>
      </div>
    </div>
  </section>

  <section id="zayavka" class="ins-sec alt">
    <div class="wrap">
      <h2>Как заполнить заявку</h2>
      <p class="ins-lead">Заполнили заявку онлайн — проверьте готовый файл по этой таблице. Заполняете бланк сами — идите по строкам сверху вниз.</p>
      <div class="ins-table"><table>
        <thead><tr><th>Поле в бланке</th><th>Что писать</th><th>Пример</th></tr></thead>
        <tbody><?php foreach (INS_ZAYAVKA as [$f, $w, $ex]): ?><tr><th scope="row"><?= e($f) ?></th><td><?= e($w) ?></td><td class="ex"><?= $ex !== '' ? e($ex) : '<span>—</span>' ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
    </div>
  </section>

  <section id="dogovor" class="ins-sec">
    <div class="wrap">
      <h2>Как заполнить договор</h2>
      <p class="ins-lead">Договор заключается на каждую заявку. Подписывает руководитель или представитель по доверенности.</p>
      <div class="ins-table"><table>
        <thead><tr><th>Поле в бланке</th><th>Что писать</th><th>Пример</th></tr></thead>
        <tbody><?php foreach (INS_DOGOVOR as [$f, $w, $ex]): ?><tr><th scope="row"><?= e($f) ?></th><td><?= e($w) ?></td><td class="ex"><?= $ex !== '' ? e($ex) : '<span>—</span>' ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
    </div>
  </section>

  <section id="docs" class="ins-sec alt">
    <div class="wrap">
      <h2>Какие документы нужны</h2>
      <p class="ins-lead">Выберите, кто вы и откуда продукция, — покажем ваш перечень. Привозите копии, оригиналы — для сверки.</p>
      <div class="ins-pick" role="group" aria-label="Подбор перечня">
        <div><span>Заявитель</span><?php foreach (INS_WHO as $k => [$l]): ?><label><input type="radio" name="who" value="<?= $k ?>" <?= $k === 'legal' ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?></div>
        <div><span>Продукция</span><?php foreach (INS_KIND as $k => [$l]): ?><label><input type="radio" name="kind" value="<?= $k ?>" <?= $k === 'produced' ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?></div>
      </div>
      <div class="ins-docs">
        <div class="ins-card">
          <h3>Заявка и договор</h3>
          <ul class="chk"><?php foreach (INS_ALWAYS as $d): ?><li><?= e($d) ?></li><?php endforeach; ?></ul>
        </div>
        <?php foreach (INS_WHO as $k => [$l, $list]): ?>
        <div class="ins-card" data-who="<?= $k ?>"><h3>О заявителе <small><?= e(mb_strtolower($l)) ?></small></h3>
          <ul class="chk"><?php foreach ($list as $d): ?><li><?= e($d) ?></li><?php endforeach; ?></ul></div>
        <?php endforeach; ?>
        <?php foreach (INS_KIND as $k => [$l, $sch, $list]): ?>
        <div class="ins-card" data-kind="<?= $k ?>"><h3>На продукцию <small><?= e(mb_strtolower($l)) ?> · <?= e($sch) ?></small></h3>
          <ul class="chk"><?php foreach ($list as $d): ?><li><?= e($d) ?></li><?php endforeach; ?></ul></div>
        <?php endforeach; ?>
        <div class="ins-card samples">
          <h3>Образцы продукции</h3>
          <p>Количество образцов зависит от продукции и стандарта на испытания. Позвоните перед поездкой — специалист скажет, сколько и как упаковать, или отберёт образцы сам на месте.</p>
          <a class="ph" href="tel:<?= e(tel_href($phone)) ?>"><?= e($phone) ?></a>
        </div>
      </div>
      <p class="ins-note">Перечень предварительный: в зависимости от схемы сертификации специалист может запросить дополнительные документы.</p>
      <button class="btn btn-l ins-print" type="button" onclick="window.print()">Распечатать перечень</button>
    </div>
  </section>

  <section id="product" class="ins-sec">
    <div class="wrap">
      <h2>Стандарты и код ТН ВЭД на вашу продукцию</h2>
      <p class="ins-lead">Найдите продукцию — покажем схемы сертификации, коды ТН ВЭД и стандарты из нашей области аккредитации. Их нужно указать в заявке.</p>
      <div class="ins-find">
        <input type="search" id="pq" placeholder="Начните вводить: бетон, кирпич, цемент, щебень, арматура…" autocomplete="off" aria-label="Поиск продукции">
        <select id="ps" aria-label="Выбор продукции"><option value="">— или выберите из списка —</option>
          <?php foreach ($groups as $g => $ids): ?><optgroup label="<?= e(mb_strimwidth($g, 0, 90, '…')) ?>"><?php foreach ($ids as $i): ?><option value="<?= $i ?>"><?= e(mb_strimwidth($prod[$i]['o'], 0, 110, '…')) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
        </select>
      </div>
      <div id="plist" class="ins-plist" hidden></div>
      <div id="pcard" class="ins-pcard" hidden></div>
      <p class="ins-note">Нет вашей продукции в списке? Позвоните — подскажем, можем ли мы её сертифицировать. Полная область аккредитации — на странице <a href="/accreditation.php">«Аккредитация»</a>.</p>
    </div>
  </section>
</main>
<script>
(function(){
var P=<?= json_encode($prod, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
function sel(n){var r=document.querySelector('input[name='+n+']:checked');return r?r.value:''}
function pick(){var w=sel('who'),k=sel('kind');
  document.querySelectorAll('[data-who]').forEach(function(c){c.hidden=c.dataset.who!==w});
  document.querySelectorAll('[data-kind]').forEach(function(c){c.hidden=c.dataset.kind!==k})}
document.querySelectorAll('.ins-pick input').forEach(function(i){i.addEventListener('change',pick)});pick();
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function chips(s,cls){return s?s.split(/\s*;\s*/).filter(Boolean).map(function(x){return '<span class="'+cls+'">'+esc(x)+'</span>'}).join(''):'<span class="mut">—</span>'}
var card=document.getElementById('pcard'),list=document.getElementById('plist'),q=document.getElementById('pq'),s=document.getElementById('ps');
function show(i){var p=P[i];if(!p){card.hidden=true;return}list.hidden=true;
  card.innerHTML='<div class="g">'+esc(p.g)+'</div><h3>'+esc(p.o)+'</h3>'+
  '<dl><dt>Вид</dt><dd>'+esc(p.f||'—')+'</dd><dt>Схемы сертификации</dt><dd>'+chips(p.s,'sch')+'</dd>'+
  '<dt>Код ТН ВЭД ЕАЭС</dt><dd>'+chips(p.c,'code')+'</dd><dt>Стандарты (ГОСТ)</dt><dd>'+chips(p.d,'gost')+'</dd>'+
  (p.r?'<dt>Требования</dt><dd>'+esc(p.r)+'</dd>':'')+'</dl>'+
  '<p class="hint">В заявке укажите подходящий код ТН ВЭД, стандарт на вашу марку продукции и схему. Сомневаетесь — оставьте пустым, специалист заполнит.</p>';
  card.hidden=false}
s.addEventListener('change',function(){q.value='';show(this.value)});
q.addEventListener('input',function(){var v=q.value.trim().toLowerCase();s.value='';card.hidden=true;if(v.length<2){list.hidden=true;return}
  var f=P.map(function(p,i){return [p,i]}).filter(function(x){return (x[0].o+' '+x[0].c+' '+x[0].d).toLowerCase().indexOf(v)>=0}).slice(0,12);
  list.innerHTML=f.length?f.map(function(x){return '<button type="button" data-i="'+x[1]+'"><b>'+esc(x[0].o)+'</b><small>'+esc(x[0].g)+'</small></button>'}).join(''):'<p class="mut">Ничего не найдено. Попробуйте другое слово или позвоните нам.</p>';
  list.hidden=false});
list.addEventListener('click',function(e){var b=e.target.closest('button[data-i]');if(b){q.value=P[b.dataset.i].o;show(b.dataset.i)}});
})();
</script>
<?php site_footer();
