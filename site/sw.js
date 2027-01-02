// Offline web app. __SHELL__ and __BUILD__ are filled in at build time (vite.config.ts).
// shell: this build's pages and code, replaced with each build. files: mushaf fonts, texts and sound, which never change under one name.
const SHELL = 'basair-shell-135db6eacd', FILES = 'basair-files-1'
self.addEventListener('install', e => e.waitUntil(caches.open(SHELL).then(c => c.addAll(["./","manifest.webmanifest","icon.svg","icon-192.png","icon-180.png","assets/index-BXLF1q-f.js","assets/lamejs--sgCvGru.js","assets/web-CNSzyt4S.js","assets/web-CYpKxjBt.js","assets/web-DYaAUjVu.js","assets/web-llVpqhSq.js","assets/web-v-9MlXw4.js","assets/asr.worker-B1swgDsZ.js","assets/ibm-plex-sans-arabic-arabic-400-normal-DUqkFsRK.woff2","assets/ibm-plex-sans-arabic-arabic-500-normal-DV3rcU5r.woff2","assets/ibm-plex-sans-arabic-arabic-600-normal-COZ7JPaS.woff2","assets/ibm-plex-sans-arabic-arabic-700-normal-BfVqDLNx.woff2","assets/ibm-plex-sans-arabic-latin-400-normal-BBG_2nX4.woff2","assets/ibm-plex-sans-arabic-latin-600-normal-D_NW1riL.woff2","assets/index-Co3y4ya-.css"].map(u => new Request(u, { cache: 'reload' })))).then(() => self.skipWaiting())))
self.addEventListener('activate', e => e.waitUntil((async () => {
  for (const k of await caches.keys()) if (k.startsWith('basair-shell-') && k !== SHELL) await caches.delete(k)
  await self.clients.claim()
})()))
self.addEventListener('fetch', e => {
  const r = e.request, u = new URL(r.url)
  if (r.method !== 'GET' || u.origin !== location.origin) return
  const path = u.pathname.slice(new URL(self.registration.scope).pathname.length)
  // the recogniser keeps its own copy
  if (path.startsWith('asr/')) return
  if (r.mode === 'navigate') { e.respondWith(caches.match('./', { cacheName: SHELL, ignoreVary: true }).then(x => x ?? fetch(r))); return }
  if (/^(fonts|data|audio)\//.test(path)) e.respondWith(file(r, e))
  else e.respondWith(caches.match(r, { ignoreSearch: true, ignoreVary: true }).then(x => x ?? fetch(r)))
})
async function file(r, e) {
  const c = await caches.open(FILES)
  let x = await c.match(r.url, { ignoreVary: true })
  if (!x) {
    x = await fetch(r.url)
    if (x.status !== 200) return x
    e.waitUntil(c.put(r.url, x.clone()).catch(() => {}))
  }
  // Safari plays sound only from servers that answer ranges
  const m = /^bytes=(\d+)-(\d*)$/.exec(r.headers.get('range') ?? '')
  if (!m) return x
  const b = await x.blob(), from = +m[1], to = m[2] ? Math.min(+m[2], b.size - 1) : b.size - 1
  return new Response(b.slice(from, to + 1), { status: 206, headers: { 'Content-Type': x.headers.get('Content-Type') ?? 'audio/mpeg', 'Content-Range': `bytes ${from}-${to}/${b.size}`, 'Content-Length': String(to - from + 1), 'Accept-Ranges': 'bytes' } })
}
