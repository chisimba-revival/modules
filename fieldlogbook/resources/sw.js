const prefix='wild-'+self.registration.scope, version=prefix+'-9';
const files=['../../../skins/chisimba-reborn/stylesheet.css','index.html','journal.js','wild.css','horizon.svg','animals.svg','manifest.webmanifest','icon192.png','icon512.png'];
self.addEventListener('install',event=>event.waitUntil(caches.open(version).then(cache=>cache.addAll(files))));
self.addEventListener('activate',event=>event.waitUntil(Promise.all([
  self.clients.claim(),
  caches.keys().then(keys=>Promise.all(keys.filter(k=>k.startsWith(prefix)&&k!==version).map(k=>caches.delete(k))))
])));
self.addEventListener('fetch',event=>{
  if(files.some(file=>new URL(file,self.registration.scope).href===event.request.url))
    event.respondWith(caches.open(version).then(cache=>cache.match(event.request)).then(hit=>hit||fetch(event.request)));
});
