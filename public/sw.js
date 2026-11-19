/*
 * Service worker mínimo: guarda só a casca (HTML, CSS, JS, ícone) para o
 * app abrir rápido e instalar como aplicativo.
 *
 * NUNCA guarda resposta de /api/. Estoque em cache é estoque errado, e
 * repetir um POST gravado offline duplicaria movimentação.
 */
'use strict';

var CACHE = 'estoque-casca-v3';
var CASCA = ['./', './index.php', './assets/style.css?v=3', './assets/app.js?v=3', './assets/icone.svg', './manifest.webmanifest'];

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(CASCA); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (e) {
  e.waitUntil(
    caches.keys().then(function (nomes) {
      return Promise.all(nomes.map(function (n) { return n === CACHE ? null : caches.delete(n); }));
    }).then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (e) {
  var req = e.request;

  // Só GET entra em cache. POST vai direto para a rede, sempre.
  if (req.method !== 'GET') { return; }

  var url = new URL(req.url);
  if (url.origin !== self.location.origin) { return; }

  // API sempre da rede: saldo e lote não podem vir de cache.
  if (url.pathname.indexOf('/api/') !== -1) { return; }

  e.respondWith(
    caches.match(req).then(function (guardado) {
      var daRede = fetch(req).then(function (resposta) {
        if (resposta && resposta.ok) {
          var copia = resposta.clone();
          caches.open(CACHE).then(function (c) { c.put(req, copia); });
        }
        return resposta;
      }).catch(function () { return guardado; });
      return guardado || daRede;
    })
  );
});
