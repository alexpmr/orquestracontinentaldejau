// Script de coleta do /stats: página vista e tempo visível na tela, sem cookies.
// Inclua em todas as páginas: <script src="/stats/beacon.js" defer></script>
// O localStorage "stats_nostats" = "1" (botão do painel) faz este navegador não ser contado.
(function(){try{if(localStorage.getItem('stats_nostats')==='1'||navigator.webdriver)return}catch(e){}
 var u='/stats/hit.php',id=Math.random().toString(36).slice(2,10)+Date.now().toString(36),vis=0,since=document.visibilityState==='visible'?Date.now():0;
 function send(d){if(navigator.sendBeacon&&navigator.sendBeacon(u,d))return;fetch(u,{method:'POST',body:d,keepalive:true}).catch(function(){})}
 var d=new FormData();d.append('p',location.pathname);d.append('r',document.referrer);d.append('w',screen.width||0);d.append('l',navigator.language||'');d.append('t',document.title);d.append('i',id);send(d);
 function fim(){if(since){vis+=Date.now()-since;since=0}if(vis<1000)return;var f=new FormData();f.append('i',id);f.append('d',Math.round(vis/1000));send(f)}
 document.addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden')fim();else since=Date.now()});
 addEventListener('pagehide',fim)})();
