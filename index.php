<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/front.php';

$services = q('SELECT * FROM services WHERE published = 1 ORDER BY sort, id')->fetchAll();
$team     = q('SELECT * FROM team WHERE published = 1 ORDER BY sort, id')->fetchAll();
$news     = q('SELECT * FROM news WHERE published = 1 ORDER BY pub_date DESC, id DESC LIMIT 3')->fetchAll();
$docs     = ['permit' => [], 'norm' => []];
foreach (q('SELECT * FROM documents WHERE published = 1 ORDER BY sort, id') as $d) $docs[$d['category'] === 'permit' ? 'permit' : 'norm'][] = $d;

site_header();
?>
<main id="home">
  <div class="hero">
    <div class="wrap">
      <div>
        <div class="eyebrow">Аккредитованная испытательная лаборатория · г. Ош</div>
        <h1><?= e(setting('hero_title')) ?> <span><?= e(setting('hero_accent')) ?></span></h1>
        <p class="lead"><?= e(setting('hero_lead')) ?></p>
        <div class="actions">
          <?= apply_menu('Подать заявку', 'apply apply-hero') ?>
          <a class="btn btn-g" href="#services">Наши услуги</a>
        </div>
      </div>

      <figure class="press" aria-label="Пример испытания бетонного образца на сжатие">
        <div class="press-head"><span>Испытание на сжатие · бетон</span><span class="live">Протокол</span></div>
        <div class="readout">
          <span class="val" id="mpa">45.6</span><span class="unit">МПа</span>
          <span class="cls"><small>КЛАСС</small><b>B35</b></span>
        </div>
        <div class="bench">
          <svg class="rig" id="rig" viewBox="0 0 160 200" aria-hidden="true">
            <defs><linearGradient id="conc" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#B7C0C8"/><stop offset="1" stop-color="#87929C"/></linearGradient></defs>
            <rect x="20" y="20" width="10" height="152" fill="#3A4855"/><rect x="130" y="20" width="10" height="152" fill="#3A4855"/>
            <rect x="12" y="170" width="136" height="18" rx="3" fill="#33414D"/>
            <rect x="44" y="164" width="72" height="6" rx="1" fill="#4A5966"/>
            <g id="spec">
              <rect x="50" y="104" width="60" height="60" rx="2" fill="url(#conc)"/>
              <g fill="rgba(31,41,50,.22)"><circle cx="60" cy="116" r="1.4"/><circle cx="92" cy="122" r="1.1"/><circle cx="72" cy="140" r="1.6"/><circle cx="100" cy="150" r="1.2"/><circle cx="64" cy="156" r="1"/><circle cx="86" cy="110" r="1"/><circle cx="96" cy="136" r="1.5"/></g>
              <g class="crk"><path d="M80 104 76 119l7 13-6 15 4 17"/><path d="M58 104l6 17-7 18 3 8"/><path d="M106 110l-9 17 6 17-4 20"/><path d="M76 119l-9 6"/><path d="M83 132l10 4"/></g>
              <g fill="#9EA8B1">
                <path class="frag" style="--fx:-34px;--fy:-6px;--fr:-140deg" d="m50 118 6 3-4 6z"/>
                <path class="frag" style="--fx:-28px;--fy:22px;--fr:90deg" d="m51 142 5 2-2 6-4-2z"/>
                <path class="frag" style="--fx:32px;--fy:-12px;--fr:120deg" d="m109 120-6 3 4 5z"/>
                <path class="frag" style="--fx:30px;--fy:20px;--fr:-100deg" d="m108 146-5 2 2 6 4-3z"/>
                <path class="frag" style="--fx:-14px;--fy:-26px;--fr:200deg" d="m66 105 5 0-2 4z"/>
              </g>
            </g>
            <g id="platen"><rect x="74" y="-90" width="12" height="190" fill="#5A6875"/><rect x="40" y="92" width="80" height="12" rx="2" fill="#F47B20"/></g>
            <rect x="12" y="6" width="136" height="24" rx="3" fill="#33414D"/><rect x="62" y="30" width="36" height="8" rx="1" fill="#3A4855"/>
          </svg>
          <svg class="chart" viewBox="0 0 400 190" role="img" aria-label="График нагрузки: рост до 45,6 МПа и разрушение образца">
            <defs><linearGradient id="ga" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#F47B20" stop-opacity=".32"/><stop offset="1" stop-color="#F47B20" stop-opacity="0"/></linearGradient></defs>
            <g class="gl"><line x1="34" y1="20" x2="392" y2="20"/><line x1="34" y1="60" x2="392" y2="60"/><line x1="34" y1="100" x2="392" y2="100"/><line x1="34" y1="140" x2="392" y2="140"/><line x1="34" y1="170" x2="392" y2="170"/></g>
            <g class="ax"><text x="0" y="24">50</text><text x="0" y="64">37</text><text x="0" y="104">24</text><text x="0" y="144">11</text><text x="8" y="174">0</text><text x="34" y="187">0 с</text><text x="356" y="187">90 с</text></g>
            <path id="area" d="M34 170 C90 165,140 140,190 95 S270 34,300 31 L318 50 L330 118 L340 170 Z" fill="url(#ga)"/>
            <path class="cv" id="rise" d="M34 170 C90 165,140 140,190 95 S270 34,300 31"/>
            <path class="cv" id="drop" d="M300 31 L318 50 L330 118 L340 170"/>
            <line id="pkl" x1="300" y1="31" x2="300" y2="170" stroke="#FFDDBE" stroke-dasharray="3 4" opacity=".4"/>
            <circle class="peak" id="pk" cx="300" cy="31" r="5"/>
          </svg>
        </div>
        <div class="press-meta">
          <div>Образец<b>100×100×100</b></div>
          <div>Возраст<b>28 суток</b></div>
          <div>Методика<b>ГОСТ 10180</b></div>
        </div>
      </figure>

      <div class="hero-stats">
        <div><b><span class="cnt" data-to="<?= (int)setting('stat_years') ?>"><?= (int)setting('stat_years') ?></span><em>+</em></b><span>лет в контроле качества</span></div>
        <div><b><span class="cnt" data-to="<?= (int)setting('stat_tests') ?>"><?= (int)setting('stat_tests') ?></span><em>+</em></b><span>испытаний в год</span></div>
        <div><b><span class="cnt" data-to="<?= (int)setting('stat_quality') ?>"><?= (int)setting('stat_quality') ?></span><em>%</em></b><span>результатов с протоколом</span></div>
        <div><b><span class="cnt" data-to="<?= count($services) ?>"><?= count($services) ?></span></b><span><?= e(plural(count($services), 'направление', 'направления', 'направлений')) ?> работы</span></div>
      </div>
    </div>
  </div>

  <div class="ticker" aria-hidden="true"><div class="track">
    <span>Бетон</span><span>Цемент</span><span>Кирпич и камни</span><span>Растворы</span><span>Щебень и песок</span><span>Ж/б изделия</span><span>Неразрушающий контроль</span><span>Сертификация</span>
    <span>Бетон</span><span>Цемент</span><span>Кирпич и камни</span><span>Растворы</span><span>Щебень и песок</span><span>Ж/б изделия</span><span>Неразрушающий контроль</span><span>Сертификация</span>
  </div></div>

  <section id="about">
    <div class="wrap about">
      <div>
        <div class="eyebrow">О центре</div>
        <h2>Инженерная точность, которой доверяют</h2>
        <p><?= e(setting('about_lead')) ?></p>
        <p class="m"><?= nl2br(e(setting('about_text'))) ?></p>
        <ul class="checks">
          <li>Аккредитованная лаборатория с поверенным оборудованием</li>
          <li>Выезд на объект и отбор проб с составлением акта</li>
          <li>Официальные протоколы с заключением о соответствии</li>
        </ul>
        <?= accreditation_badge() ?>
      </div>
      <div class="cube-art" aria-hidden="true">
        <div class="scene" id="scene">
          <div class="shadow"></div>
          <div class="cube3d" id="cube3d">
            <div class="box cap"><i class="f fr"></i><i class="f bk"></i><i class="f lf"></i><i class="f rt"></i><i class="f tp"><svg viewBox="0 0 100 100"><path class="chk" d="m28 52 16 15 30-32"/></svg></i><i class="f bt"></i></div>
            <div class="box slab" style="--i:0"><i class="f fr"></i><i class="f bk"></i><i class="f lf"></i><i class="f rt"></i><i class="f tp"></i><i class="f bt"></i></div>
            <div class="box slab" style="--i:1"><i class="f fr"></i><i class="f bk"></i><i class="f lf"></i><i class="f rt"></i><i class="f tp"></i><i class="f bt"></i></div>
            <div class="box slab" style="--i:2"><i class="f fr"></i><i class="f bk"></i><i class="f lf"></i><i class="f rt"></i><i class="f tp"></i><i class="f bt"></i></div>
            <div class="box slab" style="--i:3"><i class="f fr"></i><i class="f bk"></i><i class="f lf"></i><i class="f rt"></i><i class="f tp"></i><i class="f bt"></i></div>
          </div>
        </div>
        <div class="tag t1"><small>Прочность</small>45,6 МПа</div>
        <div class="tag t2"><small>Соответствие</small>ГОСТ 18105 ✓</div>
        <div class="cube-hint">Наведите или коснитесь, чтобы разобрать по слоям</div>
      </div>
    </div>
  </section>

  <section class="light" id="services">
    <div class="wrap">
      <div class="head">
        <div><div class="eyebrow">Услуги</div><h2>Полный цикл контроля качества</h2></div>
        <p>От входного контроля материалов до приёмки работ: лаборатория, выезд на объект и сопровождение сертификации.</p>
      </div>
      <div class="svc-grid">
<?php foreach ($services as $i => $s): $items = service_items($s['items']); $url = '/service.php?slug=' . urlencode($s['slug']); ?>
        <article class="svc<?= $i === 0 ? ' big' : '' ?>"><span class="glare"></span>
          <div class="ic"><?= service_icon($s['icon']) ?></div>
          <h3><?= e($s['title']) ?></h3>
          <p><?= e($s['short']) ?></p>
<?php if ($i === 0 && $items): ?>
          <ul class="big-list"><?php foreach ($items as [$name, $code]): ?><li><?= e($name) ?><?php if ($code): ?><span><?= e($code) ?></span><?php endif; ?></li><?php endforeach; ?></ul>
<?php elseif ($items): ?>
          <div class="chips"><?php foreach ($items as [$name]): ?><span><?= e($name) ?></span><?php endforeach; ?></div>
<?php endif; ?>
          <a class="more" href="<?= e($url) ?>">Подробнее</a>
        </article>
<?php endforeach; ?>
      </div>
      <div class="cert-cta">
        <div><b>Нужна сертификация продукции?</b><span>Заполните заявку онлайн: заявка и договор сформируются по нашим бланкам автоматически.</span></div>
        <a class="btn btn-o" href="/certification.php">Заявка на сертификацию →</a>
      </div>
    </div>
  </section>

  <section class="peach" id="calc">
    <div class="wrap calc">
      <div>
        <div class="eyebrow">Калькулятор</div>
        <h2>Какой класс у вашего бетона?</h2>
        <p>Передвиньте ползунок на среднюю прочность образцов из протокола и сразу увидите класс бетона по прочности на сжатие.</p>
        <p class="note">Расчёт ориентировочный: B = 0,778 × R при нормативном коэффициенте вариации 13,5% по ГОСТ 18105. Точный класс определяется по результатам испытаний серии образцов.</p>
      </div>
      <div class="calc-card">
        <label for="r">Средняя прочность R <output id="rv">45,6 МПа</output></label>
        <input type="range" id="r" min="8" max="80" step="0.1" value="45.6">
        <div class="calc-res">
          <div><small>Класс бетона</small><div class="cls" id="cls">B35</div></div>
          <div class="b"><small>Гарантированная прочность</small><b id="bv">35,5 МПа</b></div>
        </div>
        <div class="layers" id="layers"></div>
        <div class="layers-l"><span>B7,5</span><span>B30</span><span>B60</span></div>
      </div>
    </div>
  </section>

  <section class="dark" id="process">
    <div class="wrap">
      <div class="head">
        <div><div class="eyebrow">Как мы работаем</div><h2>Четыре слоя надёжного результата</h2></div>
        <p>Как четыре слоя в нашем логотипе: каждый этап ложится на предыдущий, и в итоге вы получаете подтверждённый результат.</p>
      </div>
      <div class="prog" id="prog"><i></i></div>
      <div class="steps" id="steps">
        <div class="step"><div class="stack"><i></i><i></i><i></i><i class="on"></i></div><div class="k">Шаг 1</div><h3>Заявка</h3><p>Уточняем материал, объём и нужные показатели, считаем стоимость и сроки.</p><div class="out">Расчёт стоимости</div></div>
        <div class="step"><div class="stack"><i></i><i></i><i class="on"></i><i class="on"></i></div><div class="k">Шаг 2</div><h3>Отбор проб</h3><p>Принимаем образцы в лаборатории или отбираем их на объекте.</p><div class="out">Акт отбора</div></div>
        <div class="step"><div class="stack"><i></i><i class="on"></i><i class="on"></i><i class="on"></i></div><div class="k">Шаг 3</div><h3>Испытания</h3><p>Работаем на поверенном оборудовании строго по методике стандарта.</p><div class="out">Журнал испытаний</div></div>
        <div class="step"><div class="stack"><i class="on"></i><i class="on"></i><i class="on"></i><i class="on"></i></div><div class="k">Шаг 4</div><h3>Протокол</h3><p>Выдаём результаты с заключением о соответствии требованиям.</p><div class="out">Протокол испытаний</div></div>
      </div>
    </div>
  </section>

  <?php if ($team): ?>
  <section id="team">
    <div class="wrap">
      <div class="head">
        <div><div class="eyebrow">Специалисты</div><h2>Наша команда</h2></div>
        <p>Инженеры и лаборанты, которые проводят испытания и отвечают за каждый протокол.</p>
      </div>
      <div class="team-grid">
<?php foreach ($team as $p): ?>
        <div class="person">
          <div class="ph"<?= $p['photo'] ? ' style="background-image:url(\'' . e(upload_url($p['photo'])) . '\')"' : '' ?>><?= $p['photo'] ? '' : e(mb_substr($p['name'], 0, 1)) ?></div>
          <div class="b"><h3><?= e($p['name']) ?></h3><?php if ($p['position']): ?><div class="pos"><?= e($p['position']) ?></div><?php endif; ?><?php if ($p['about']): ?><p><?= e($p['about']) ?></p><?php endif; ?></div>
        </div>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

  <section class="light" id="documents">
    <div class="wrap">
      <div class="head">
        <div><div class="eyebrow">Документация</div><h2>Документы и нормативная база</h2></div>
        <p>Разрешительные документы лаборатории и стандарты, по которым проводятся испытания.</p>
      </div>
      <div class="docs">
        <div class="doc has-seal">
          <svg class="seal" id="seal" viewBox="0 0 120 120" aria-hidden="true">
            <defs><path id="sealc" d="M60 60m-44 0a44 44 0 1 1 88 0a44 44 0 1 1-88 0"/></defs>
            <circle cx="60" cy="60" r="56" fill="none" stroke="currentColor" stroke-width="3"/>
            <circle cx="60" cy="60" r="34" fill="none" stroke="currentColor" stroke-width="1.5"/>
            <text font-size="9.6" font-weight="700" letter-spacing="1.1" fill="currentColor" font-family="Golos Text, sans-serif"><textPath href="#sealc">АККРЕДИТОВАННАЯ ЛАБОРАТОРИЯ • НТЦ •</textPath></text>
            <g transform="translate(41 41) scale(.38)" fill="currentColor"><path d="M50 4 89 24 50 44 11 24z" opacity=".55"/><path d="M11 28 49 48v10L11 38zM11 41 49 61v10L11 51zM11 54 49 74v10L11 64zM11 67 49 87v10L11 77z"/><path d="M51 48 89 28v10L51 58zM51 61 89 41v10L51 71zM51 74 89 54v10L51 84zM51 87 89 67v10L51 97z" opacity=".55"/></g>
          </svg>
          <h3>Разрешительные документы</h3>
<?php foreach ($docs['permit'] as $d) echo doc_row($d); ?>
<?php if (array_filter($docs['permit'], fn($d) => !$d['file'])): ?>
          <div class="note">Копии предоставляем по запросу</div>
<?php endif; ?>
        </div>
        <div class="doc">
          <h3>Нормативная база</h3>
<?php foreach ($docs['norm'] as $d) echo doc_row($d); ?>
        </div>
      </div>
    </div>
  </section>

<?php if ($news): ?>
  <section id="news">
    <div class="wrap">
      <div class="head">
        <div><div class="eyebrow">Новости</div><h2>Новости центра</h2></div>
        <p>События лаборатории, новое оборудование и изменения в нормативах.</p>
      </div>
      <div class="news-grid">
<?php foreach ($news as $nw) echo news_card($nw); ?>
      </div>
      <div class="sec-more"><a class="btn btn-l" href="/news.php">Все новости →</a></div>
    </div>
  </section>
<?php endif; ?>

  <section id="contacts">
    <div class="wrap contact">
      <div>
        <div class="eyebrow">Контакты</div>
        <h2>Нужны испытания или консультация?</h2>
        <p>Оставьте заявку. Специалист перезвонит, уточнит задачу и назовёт сроки.</p>
        <div class="ci"><div><small>Телефон</small><span class="v"><a href="tel:<?= e(tel_href(setting('phone'))) ?>"><?= e(setting('phone')) ?></a><?php if (setting('phone2')): ?><br><a href="tel:<?= e(tel_href(setting('phone2'))) ?>"><?= e(setting('phone2')) ?></a><?php endif; ?></span></div><button class="copy" type="button" data-copy="<?= e(setting('phone')) ?>">Копировать</button></div>
<?php if (setting('whatsapp')): ?>
        <div class="ci"><div><small>WhatsApp</small><span class="v"><a href="https://wa.me/<?= e(preg_replace('/\D/', '', setting('whatsapp'))) ?>" target="_blank" rel="noopener">Написать в WhatsApp</a></span></div></div>
<?php endif; ?>
        <div class="ci"><div><small>Email</small><span class="v"><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></span></div><button class="copy" type="button" data-copy="<?= e(setting('email')) ?>">Копировать</button></div>
        <div class="ci"><div><small>Адрес<?= setting('hours') ? ' · ' . e(setting('hours')) : '' ?></small><span class="v"><?= e(setting('address')) ?></span></div><button class="copy" type="button" data-copy="<?= e(setting('address')) ?>">Копировать</button></div>
      </div>
      <form class="card" id="reqform" novalidate data-phone="<?= e(setting('phone')) ?>">
        <h3>Заявка на испытания</h3>
        <div class="row2">
          <div class="field"><label for="f-name">Имя</label><input id="f-name" name="name" autocomplete="name" maxlength="120"></div>
          <div class="field"><label for="f-phone">Телефон</label><input id="f-phone" name="phone" type="tel" autocomplete="tel" placeholder="+996" maxlength="40"></div>
        </div>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><label for="f-website">Сайт</label><input id="f-website" name="website" tabindex="-1" autocomplete="off"></div>
        <div class="field"><label for="f-email">Email</label><input id="f-email" name="email" type="email" autocomplete="email" maxlength="160"></div>
        <div class="field"><label for="f-type">Вид работ</label>
          <select id="f-type" name="type"><?php foreach (WORK_TYPES as $wt): ?><option><?= e($wt) ?></option><?php endforeach; ?></select>
        </div>
        <div class="field"><label for="f-task">Задача</label><textarea id="f-task" name="task" maxlength="3000" placeholder="Например: испытание 6 кубов бетона B25, возраст 28 суток"></textarea></div>
        <button class="btn btn-o" type="submit">Отправить заявку →</button>
        <p class="fnote">Нажимая кнопку, вы соглашаетесь на обработку персональных данных.</p>
        <div class="ok" id="ok" hidden></div>
      </form>
    </div>
    <div class="wrap"><?= map_block() ?></div>
  </section>
</main>
<?php site_footer();
