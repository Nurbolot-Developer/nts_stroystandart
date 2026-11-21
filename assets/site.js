(function(){
  var $=function(id){return document.getElementById(id)};
  var reduce=matchMedia('(prefers-reduced-motion: reduce)').matches;
  var hasIO='IntersectionObserver' in window;

  // меню
  var b=$('burger'),n=$('nav');
  if(b&&n){
    b.addEventListener('click',function(){var o=n.classList.toggle('open');b.setAttribute('aria-expanded',o)});
    n.addEventListener('click',function(e){if(e.target.tagName==='A'){n.classList.remove('open');b.setAttribute('aria-expanded',false)}});
  }

  // меню «Подать заявку»: закрывать по клику снаружи и Esc
  var aps=[].slice.call(document.querySelectorAll('details.apply'));
  document.addEventListener('click',function(e){aps.forEach(function(d){if(d.open&&!d.contains(e.target))d.open=false})});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')aps.forEach(function(d){if(d.open){d.open=false;d.querySelector('summary').focus()}})});
  aps.forEach(function(d){d.addEventListener('toggle',function(){if(d.open)aps.forEach(function(o){if(o!==d)o.open=false})});
    d.querySelectorAll('.apply-menu a').forEach(function(a){a.addEventListener('click',function(){d.open=false})})});

  // копирование контактов
  document.querySelectorAll('.copy').forEach(function(btn){
    btn.addEventListener('click',function(){
      var t=btn.getAttribute('data-copy'),done=function(){btn.textContent='Скопировано';setTimeout(function(){btn.textContent='Копировать'},1600)};
      try{navigator.clipboard.writeText(t).then(done,function(){sel(btn)})}catch(e){sel(btn)}
    });
  });
  function sel(btn){var v=btn.parentNode.querySelector('.v');if(!v)return;var r=document.createRange();r.selectNodeContents(v);var s=getSelection();s.removeAllRanges();s.addRange(r)}

  // форма заявки
  var f=$('reqform');
  if(f){
    var formHTML=f.innerHTML,phone=f.getAttribute('data-phone')||'';
    var showDone=function(name){
      f.innerHTML='<div class="done"><svg viewBox="0 0 100 100" aria-hidden="true">'+
        [[67,87,'.05s'],[54,74,'.2s'],[41,61,'.35s'],[28,48,'.5s']].map(function(a){return '<g class="ly" style="--d:'+a[2]+'"><path d="M11 '+a[0]+' 49 '+a[1]+'v10L11 '+(a[0]+10)+'z" fill="#F47B20"/><path d="M51 '+a[1]+' 89 '+a[0]+'v10L51 '+(a[1]+10)+'z" fill="#FFFFFF"/></g>'}).join('')+
        '<g class="ly" style="--d:.7s"><path d="M50 4 89 24 50 44 11 24z" fill="#FFDDBE"/><path class="hchk" d="m38 22 8 7 15-13" fill="none" stroke="#1F2932" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/></g></svg>'+
        '<h3>Спасибо, '+name.replace(/[<>&"]/g,'')+'!</h3><p>Заявка принята. Специалист перезвонит вам в ближайшее рабочее время.</p><button type="button" class="again" id="again">Отправить ещё одну</button></div>';
      $('again').addEventListener('click',function(){f.innerHTML=formHTML});
    };
    f.addEventListener('submit',function(e){
      e.preventDefault();
      var ok=$('ok'),btn=f.querySelector('button[type=submit]');
      var name=f.elements.name.value.trim(),ph=f.elements.phone.value.trim();
      var fail=function(msg){ok.hidden=false;ok.textContent=msg;btn.disabled=false;btn.textContent='Отправить заявку →'};
      if(!name||ph.replace(/\D/g,'').length<9){fail('Укажите имя и номер телефона, чтобы специалист мог с вами связаться.');return}
      ok.hidden=true;btn.disabled=true;btn.textContent='Отправляем…';
      fetch('/api/request.php',{method:'POST',body:new FormData(f)})
        .then(function(r){return r.json()})
        .then(function(d){if(d.ok)showDone(name);else fail(d.error)})
        .catch(function(){fail('Не удалось отправить заявку. Позвоните нам: '+phone+'.')});
    });
  }

  // калькулятор класса бетона
  var ly=$('layers'),r=$('r');
  if(ly&&r){
    var CL=[7.5,10,12.5,15,20,22.5,25,30,35,40,45,50,55,60],fmt=function(x){return String(x).replace('.',',')};
    CL.forEach(function(){ly.appendChild(document.createElement('i'))});
    var calc=function(){var R=+r.value,B=R*0.778,c=null,idx=-1;CL.forEach(function(v,i){if(B>=v){c=v;idx=i}});
      $('rv').textContent=fmt(R.toFixed(1))+' МПа';$('bv').textContent=fmt(B.toFixed(1))+' МПа';
      $('cls').textContent=c?('B'+fmt(c)):'< B7,5';
      [].forEach.call(ly.children,function(e,i){e.className=i<=idx?'on':''})};
    r.addEventListener('input',calc);calc();
  }

  // плавное появление блоков
  if(hasIO&&!reduce){
    var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.remove('pre');io.unobserve(e.target)}})},{threshold:.12});
    document.querySelectorAll('main .head,.about>div,.svc,.step,.doc,.calc-card,form.card,.news-card,.person').forEach(function(x){x.classList.add('rv');if(x.getBoundingClientRect().top>innerHeight){x.classList.add('pre');io.observe(x)}});
  }

  // 3D-куб
  var sc3=$('scene'),cb=$('cube3d');
  if(sc3&&cb&&!reduce){
    if(sc3.getBoundingClientRect().top>innerHeight&&hasIO){
      sc3.classList.add('pre');
      var io3=new IntersectionObserver(function(es){if(es[0].isIntersecting){requestAnimationFrame(function(){sc3.classList.remove('pre')});io3.disconnect()}},{threshold:.35});io3.observe(sc3);
    }
    var ry=45,rx=-28,trx=-28,vel=.12,drag=null,lastX=0;
    sc3.addEventListener('pointermove',function(e){var rc=sc3.getBoundingClientRect();trx=-28+((e.clientY-rc.top)/rc.height-.5)*-24;
      if(drag!==null){vel=(e.clientX-lastX)*.35;ry+=vel;lastX=e.clientX}});
    sc3.addEventListener('pointerdown',function(e){drag=1;lastX=e.clientX;sc3.style.cursor='grabbing';sc3.classList.toggle('boom')});
    window.addEventListener('pointerup',function(){drag=null;sc3.style.cursor=''});
    sc3.addEventListener('pointerleave',function(){trx=-28});
    (function spin(){if(drag===null){vel+=(.12-vel)*.03;ry+=vel}rx+=(trx-rx)*.08;cb.style.transform='rotateX('+rx.toFixed(2)+'deg) rotateY('+ry.toFixed(2)+'deg)';requestAnimationFrame(spin)})();
  }

  // счётчики
  if(!reduce)document.querySelectorAll('.cnt').forEach(function(c){
    var to=+c.dataset.to,t0=null,d=1600;c.textContent='0';
    setTimeout(function(){requestAnimationFrame(function st(ts){if(!t0)t0=ts;var p=Math.min((ts-t0)/d,1),e=1-Math.pow(1-p,4);c.textContent=Math.round(to*e);if(p<1)requestAnimationFrame(st)})},500);
  });

  // печать на документах
  var seal=$('seal');
  if(seal&&!reduce&&hasIO&&seal.getBoundingClientRect().top>innerHeight){
    seal.classList.add('pre');
    var ios=new IntersectionObserver(function(es){if(es[0].isIntersecting){setTimeout(function(){seal.classList.remove('pre');seal.classList.add('hit');seal.closest('.doc').classList.add('shake')},350);ios.disconnect()}},{threshold:.6});ios.observe(seal);
  }

  // шаги
  var stp=$('steps'),prog=$('prog');
  if(stp&&prog&&!reduce&&hasIO&&stp.getBoundingClientRect().top>innerHeight){
    stp.classList.add('pre');prog.classList.add('pre');
    var iop=new IntersectionObserver(function(es){if(es[0].isIntersecting){stp.classList.remove('pre');prog.classList.remove('pre');iop.disconnect()}},{threshold:.4});iop.observe(stp);
  }

  // наклон карточек услуг
  if(!reduce&&matchMedia('(pointer:fine)').matches){
    document.querySelectorAll('.svc').forEach(function(c){
      c.addEventListener('pointermove',function(e){var rc=c.getBoundingClientRect(),x=(e.clientX-rc.left)/rc.width,y=(e.clientY-rc.top)/rc.height;
        c.style.transition='box-shadow .2s';c.style.transform='perspective(900px) rotateX('+((.5-y)*6).toFixed(2)+'deg) rotateY('+((x-.5)*8).toFixed(2)+'deg) translateY(-4px)';
        c.style.setProperty('--gx',(x*100)+'%');c.style.setProperty('--gy',(y*100)+'%')});
      c.addEventListener('pointerleave',function(){c.style.transition='transform .5s,box-shadow .2s';c.style.transform=''});
    });
  }

  // пресс на первом экране
  var rig=$('rig');
  if(rig){
    var pl=$('platen'),rise=$('rise'),drop=$('drop'),area=$('area'),pk=$('pk'),pkl=$('pkl'),clsB=document.querySelector('.readout .cls'),mpa=$('mpa');
    var L1=rise.getTotalLength(),L2=drop.getTotalLength();
    rise.style.strokeDasharray=L1;drop.style.strokeDasharray=L2;
    var frame=function(t){
      var up=-50,y,p=0,fail=0,broke=false;
      if(t<600){y=up}
      else if(t<1100){var k=(t-600)/500;y=up*(1-k*k*(3-2*k))}
      else if(t<3400){p=(t-1100)/2300;y=p*2}
      else if(t<8000){p=1;broke=true;fail=Math.min((t-3400)/450,1);y=2}
      else{p=1;broke=true;fail=1;var k2=(t-8000)/1000;y=2+(up-2)*(k2*k2*(3-2*k2))}
      var e=1-Math.pow(1-p,2.2);
      pl.setAttribute('transform','translate(0 '+y.toFixed(2)+')');
      rise.style.strokeDashoffset=L1*(1-e);drop.style.strokeDashoffset=L2*(1-fail);
      area.style.opacity=fail;pk.style.opacity=p>=1?1:0;pkl.style.opacity=p>=1?.4:0;
      mpa.textContent=(45.6*e).toFixed(1);
      if(broke&&!rig.classList.contains('broke')){rig.classList.add('broke');clsB.classList.add('pop');setTimeout(function(){clsB.classList.remove('pop')},350)}
      if(!broke&&rig.classList.contains('broke'))rig.classList.remove('broke');
    };
    if(reduce){frame(5000)}
    else{var T0=null;(function loop(ts){if(!T0)T0=ts;frame((ts-T0)%9000);requestAnimationFrame(loop)})(performance.now())}
  }
})();
