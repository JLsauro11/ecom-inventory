// No authenticated pages, APIs, photos or order data are cached by this worker.
const VERSION='rs8-packing-shell-5.9.90';
self.addEventListener('install',e=>e.waitUntil(caches.open(VERSION).then(c=>c.addAll(['assets/packer.css?v=5.9.90','assets/packer.js?v=5.9.90','assets/packer_camera.js?v=5.9.90','assets/packer_scanner.js?v=2.3.8','assets/logos/rs8.png'])).then(()=>self.skipWaiting())));
self.addEventListener('activate',e=>e.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k.startsWith('rs8-packing-shell-')&&k!==VERSION).map(k=>caches.delete(k)))).then(()=>self.clients.claim())));
self.addEventListener('fetch',e=>{const u=new URL(e.request.url);if(e.request.method==='GET'&&u.origin===self.location.origin&&(/\/assets\/packer(_scanner|_camera)?\.(js|css)$/.test(u.pathname)||u.pathname.endsWith('/assets/logos/rs8.png')))e.respondWith(caches.open(VERSION).then(async c=>(await c.match(e.request))||fetch(e.request)));});
