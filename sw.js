const CACHE='abe-hrms-root-v5'; // bumped: purge cached app.js with KPI count-up
const STATIC=['offline.html','manifest.php','icon.svg','assets/style.css','assets/app.js'];
self.addEventListener('install',e=>{e.waitUntil(caches.open(CACHE).then(c=>c.addAll(STATIC)).then(()=>self.skipWaiting()))});
self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k!==CACHE).map(k=>caches.delete(k)))).then(()=>self.clients.claim()))});
self.addEventListener('fetch',e=>{
  const url=new URL(e.request.url);
  // Never cache HR pages or data: network-first for documents, cache only static assets.
  if(e.request.mode==='navigate'){
    e.respondWith(fetch(e.request).catch(()=>caches.match('offline.html')));
    return;
  }
  if(STATIC.some(p=>url.pathname.endsWith(p))){
    e.respondWith(caches.match(e.request).then(hit=>hit||fetch(e.request)));
  }
});
