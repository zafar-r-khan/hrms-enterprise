const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
function toast(type,msg){
 const icons={success:'✓',error:'!',warning:'!',info:'i'};
 const el=document.createElement('div');el.className='toast '+(type||'info');
 el.innerHTML=`<span class="toast-icon">${icons[type]||'i'}</span><div>${msg}</div><button aria-label="Close">×</button><span class="toast-bar"></span>`;
 el.querySelector('button').onclick=()=>el.remove();
 document.getElementById('toasts').appendChild(el);
 setTimeout(()=>{el.style.opacity='0';el.style.transform='translateX(30px)';el.style.transition='.3s';setTimeout(()=>el.remove(),320)},5200);
}
window.toast=toast;
(window.__flashes||[]).forEach(f=>toast(f.type,f.msg));
const bar=document.getElementById('progress');
if(bar){bar.style.width='55%';window.addEventListener('load',()=>{bar.style.width='100%';setTimeout(()=>bar.style.opacity='0',350)});}
const sb=document.getElementById('sidebar'),ov=document.getElementById('overlay');
document.getElementById('hamburger')?.addEventListener('click',()=>{sb.classList.add('open');ov.classList.add('show')});
ov?.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});
let confirmCallback=null;
const modal=document.getElementById('confirmModal');
function showConfirm(msg,cb,title){
 document.getElementById('confirmMsg').textContent=msg;
 document.getElementById('confirmTitle').textContent=title||(window.__i18n?.areYouSure||'Are you sure?');
 confirmCallback=cb;modal.classList.remove('hidden');
}
document.getElementById('confirmCancel')?.addEventListener('click',()=>modal.classList.add('hidden'));
document.getElementById('confirmOk')?.addEventListener('click',()=>{modal.classList.add('hidden');if(confirmCallback)confirmCallback()});
modal?.addEventListener('click',e=>{if(e.target===modal)modal.classList.add('hidden')});
$$('[data-confirm]').forEach(el=>{
 if(el.tagName==='FORM')return; // form confirm handled on submit only; clicks inside (e.g. WPS link) must not open modal
 el.addEventListener('click',e=>{
  if(e.target.closest('[data-confirm]')!==el)return;
  e.preventDefault();
  showConfirm(el.dataset.confirm,()=>{
   if(el.tagName==='A')location.href=el.href;
   else if(el.form){el.form.dataset.confirmed='1';el.form.requestSubmit(el);}
  },el.dataset.confirmTitle);
 });
});
$$('form').forEach(form=>{
 form.addEventListener('submit',e=>{
  if(form.dataset.confirm && !form.dataset.confirmed){e.preventDefault();showConfirm(form.dataset.confirm,()=>{form.dataset.confirmed='1';form.requestSubmit()});return;}
  if(form.hasAttribute('data-no-processing'))return; // plain submit (e.g. Clock In/Out): never block/disable
  const btn=e.submitter||form.querySelector('button[type=submit]:not([disabled]),input[type=submit]:not([disabled])');
  if(btn && !btn.disabled){
   // Preserve submitter name/value: disabling it during the submit event
   // drops it from form data, so action=... never reached the server.
   if(btn.name){const h=document.createElement('input');h.type='hidden';h.name=btn.name;h.value=btn.value||'';form.appendChild(h);}
   const label=btn.tagName==='BUTTON'?btn.innerHTML:btn.value;
   setTimeout(()=>{btn.disabled=true;
    if(btn.tagName==='BUTTON')btn.innerHTML='<span class="spinner"></span> '+(window.__i18n?.processing||'Processing...');
    else btn.value=window.__i18n?.processing||'Processing...';},0);
  }
  if(bar){bar.style.opacity='1';bar.style.width='78%';}
 });
});
$$('input,select,textarea').forEach(el=>el.addEventListener('invalid',()=>el.classList.add('invalid')));
if('serviceWorker' in navigator){navigator.serviceWorker.register('sw.js').catch(()=>{});}
let deferredPrompt=null;
window.addEventListener('beforeinstallprompt',e=>{e.preventDefault();deferredPrompt=e;const b=document.getElementById('installBtn');if(b)b.style.display='inline-flex';});
document.getElementById('installBtn')?.addEventListener('click',async()=>{if(deferredPrompt){deferredPrompt.prompt();await deferredPrompt.userChoice;deferredPrompt=null;}});

// Password visibility toggle
$$('[data-pw-toggle]').forEach(btn=>btn.addEventListener('click',()=>{
 const input=document.getElementById(btn.dataset.pwToggle); if(!input)return;
 const show=input.type==='password'; input.type=show?'text':'password';
 const I=window.__i18n||{};btn.textContent=show?(I.hide||'Hide'):(I.show||'Show'); btn.setAttribute('aria-label',(show?(I.hide||'Hide'):(I.show||'Show'))+' '+(I.password||'password')); input.focus();
}));
// Bar animation only (skipped for reduced motion).
// KPI numbers are NEVER count-up animated: the old 0->target animation made
// the Total Employees card show a transient wrong value (e.g. 128) while the
// dashboard hero already showed the real total (229), and a throttled
// background tab could leave the wrong number on screen indefinitely.
// Counts must read exactly as the server rendered them, at all times.
if(!window.matchMedia('(prefers-reduced-motion: reduce)').matches){
 $$('.bar-fill,.kpi-meter>span').forEach(el=>{const w=el.style.width;el.style.width='0';requestAnimationFrame(()=>requestAnimationFrame(()=>{el.style.width=w}))});
}
// Close mobile drawer on nav tap / Escape
$$('#sidebar .nav-item').forEach(a=>a.addEventListener('click',()=>{sb?.classList.remove('open');ov?.classList.remove('show')}));
document.addEventListener('keydown',e=>{if(e.key==='Escape'){sb?.classList.remove('open');ov?.classList.remove('show');modal?.classList.add('hidden')}});
// Live topbar clock in the company timezone (default Asia/Dubai), every second
(function(){
 const el=document.getElementById('liveClock'); if(!el)return;
 const tz=el.dataset.timezone||'Asia/Dubai';
 let fmt;
 try{ fmt=new Intl.DateTimeFormat('en-GB',{timeZone:tz,weekday:'short',day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true}); }
 catch(e){ fmt=new Intl.DateTimeFormat('en-GB',{weekday:'short',day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true}); }
 const tick=()=>{ el.textContent=fmt.format(new Date()).replace(',',' ·'); };
 tick(); setInterval(tick,1000);
})();

// Collapsible sidebar accordion: one group open, remembered; active group wins
(function(){
 const sections=$$('#sideNav .nav-section:not(.nav-static)');
 if(!sections.length)return;
 const KEY='hrms-nav-open-group';
 const setOpen=(sec,open)=>{sec.classList.toggle('open',open);sec.querySelector('.nav-toggle')?.setAttribute('aria-expanded',open?'true':'false');};
 const openOnly=sec=>{sections.forEach(s=>setOpen(s,s===sec));try{localStorage.setItem(KEY,sec.dataset.group)}catch(e){}};
 const activeSec=sections.find(s=>s.querySelector('.nav-item.active'));
 if(activeSec)openOnly(activeSec);
 else{let saved=null;try{saved=localStorage.getItem(KEY)}catch(e){}
   const sec=sections.find(s=>s.dataset.group===saved);
   if(sec)openOnly(sec);}
 sections.forEach(sec=>sec.querySelector('.nav-toggle')?.addEventListener('click',()=>{
   if(sec.classList.contains('open')){setOpen(sec,false);try{localStorage.removeItem(KEY)}catch(e){}}
   else openOnly(sec);
 }));
 // Menu search: filter across all groups, expand matches
 const input=document.getElementById('navSearch'),empty=document.getElementById('navEmpty');
 input?.addEventListener('input',()=>{
   const q=input.value.trim().toLowerCase();let any=false;
   $$('#sideNav .nav-section').forEach(sec=>{
     let hit=false;
     sec.querySelectorAll('.nav-item').forEach(a=>{const m=!q||(a.dataset.search||'').includes(q);a.style.display=m?'':'none';if(m)hit=true;});
     sec.style.display=hit?'':'none';sec.classList.toggle('searching',!!q&&hit);if(hit)any=true;
   });
   if(empty)empty.hidden=any;
 });
 input?.addEventListener('keydown',e=>{if(e.key==='Escape'){input.value='';input.dispatchEvent(new Event('input'));input.blur();}});
})();
