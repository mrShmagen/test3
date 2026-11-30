'use strict';
if(document.body.dataset.auth==='1'){
  let pending=false;
  async function checkSession(){
    if(pending)return;pending=true;
    try{const r=await fetch('session.php',{credentials:'same-origin',cache:'no-store'});if(r.status===401){location.replace('index.php?expired=1');return;}}
    catch(e){/* Offline: server checks every protected request. */}
    finally{pending=false;}
  }
  setInterval(checkSession,10000);
  window.addEventListener('focus',checkSession);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)checkSession();});
  window.addEventListener('pageshow',e=>{if(e.persisted)checkSession();});
}

const staffSearch=document.querySelector('[data-staff-search]');
if(staffSearch){staffSearch.addEventListener('input',()=>{const term=staffSearch.value.trim().toLocaleLowerCase('ru');document.querySelectorAll('[data-staff-row]').forEach(row=>{row.hidden=!row.textContent.toLocaleLowerCase('ru').includes(term);});});}

const reportForm=document.querySelector('[data-report-form]');
if(reportForm&&reportForm.querySelector('[data-cash-expected]')&&reportForm.querySelector('[data-cash-difference]')){
 const num=key=>Number(reportForm.elements.namedItem(key)?.value||0);
 const calc=()=>{
  const expected=num('cash_start')-num('purchase')-num('expense')+num('income')-num('encashment')+num('revenue')-num('cashless');
  reportForm.querySelector('[data-cash-expected]').textContent=expected.toLocaleString('ru-RU')+' ₽';
  const difference=num('cash_end')-expected;
  reportForm.querySelector('[data-cash-difference]').textContent=difference?'Разница: '+difference.toLocaleString('ru-RU')+' ₽':'Касса сходится';
 };
 reportForm.addEventListener('input',calc);calc();
}

document.addEventListener('click',e=>{const b=e.target.closest('[data-confirm]');if(b&&!window.confirm(b.dataset.confirm))e.preventDefault();});

const expiryBatch=document.querySelector('[data-expiry-batch]');
if(expiryBatch){
 const container=expiryBatch.querySelector('[data-expiry-rows]');
 const template=container.querySelector('[data-expiry-row]').cloneNode(true);
 const renumber=()=>{const rows=[...container.querySelectorAll('[data-expiry-row]')];rows.forEach((row,i)=>{row.querySelector('legend').textContent='Товар '+(i+1);row.querySelectorAll('[name]').forEach(x=>x.name=x.name.replace(/products\[\d+\]/,'products['+i+']'));row.querySelector('[data-remove-expiry]').disabled=rows.length===1;});expiryBatch.querySelector('[data-add-expiry]').disabled=rows.length>=50;};
 expiryBatch.querySelector('[data-add-expiry]').addEventListener('click',()=>{if(container.children.length>=50)return;const row=template.cloneNode(true);container.append(row);renumber();row.querySelector('input').focus();});
 container.addEventListener('click',e=>{const b=e.target.closest('[data-remove-expiry]');if(b&&container.children.length>1){b.closest('[data-expiry-row]').remove();renumber();}});renumber();
}

const mobileMenu=document.querySelector('#mobile-menu');const mobileMore=document.querySelector('[data-mobile-more]');if(mobileMenu&&mobileMore){mobileMore.addEventListener('click',()=>{mobileMenu.showModal();mobileMore.setAttribute('aria-expanded','true');});mobileMenu.querySelector('[data-mobile-close]').addEventListener('click',()=>mobileMenu.close());mobileMenu.addEventListener('close',()=>mobileMore.setAttribute('aria-expanded','false'));mobileMenu.addEventListener('click',e=>{if(e.target===mobileMenu){const r=mobileMenu.getBoundingClientRect();if(e.clientY<r.top)mobileMenu.close();}});}

/* Mobile tables become labeled records, without changing their server-rendered contents. */
document.querySelectorAll('.finance-table table').forEach(table=>{
 const headers=[...table.querySelectorAll('thead tr:first-child th')];
 if(!headers.length||headers.some(h=>h.colSpan!==1))return;
 const rows=[...table.querySelectorAll('tbody tr')];
 if(rows.some(r=>r.cells.length!==headers.length||[...r.cells].some(c=>c.colSpan!==1)))return;
 table.classList.add('responsive-records');
 const labels=headers.map(h=>h.childNodes.length?([...h.childNodes].filter(n=>n.nodeType===3).map(n=>n.textContent).join('').trim()||h.textContent.trim()):h.textContent.trim());
 rows.forEach(row=>[...row.cells].forEach((cell,i)=>{cell.dataset.label=labels[i];if(!labels[i]||labels[i]==='Действия')cell.classList.add('record-actions');}));
});

document.querySelectorAll('[data-theme-toggle]').forEach(b=>{const sync=()=>{const dark=document.documentElement.dataset.theme==='dark';b.setAttribute('aria-pressed',String(dark));b.querySelector('[data-theme-symbol]').textContent=dark?'☀':'☾';b.title=dark?'Светлая тема':'Ночная тема';};sync();b.addEventListener('click',()=>{const v=document.documentElement.dataset.theme==='dark'?'light':'dark';document.documentElement.dataset.theme=v;try{localStorage.setItem('pivland-theme',v)}catch(e){}sync();});});
