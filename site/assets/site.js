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
