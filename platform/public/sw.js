/*
 * Minimalni service worker — postoji da javni frontend bude INSTALABILAN kao PWA
 * ("Add to Home Screen"; Chrome trazi registrovan SW uz manifest). NAMJERNO ne kesira nista:
 * direktorijum, dostupnost termina i hitne dezure su podaci koji ne smiju biti servirani
 * ustajali iz kesa (pogresan telefon dezurne ordinacije je sigurnosni problem, ne UX detalj).
 * Offline strategija je svjesna odluka za kasnije (docs/product/MOBILE-STRATEGY.md).
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
