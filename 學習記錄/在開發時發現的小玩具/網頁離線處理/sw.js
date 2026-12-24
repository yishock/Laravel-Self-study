/**
 * 網頁離線處理 Service Worker
 * 快取已造訪頁與靜態資源。離線導覽回快取，避免瀏覽器原生離線頁。
 */
try {
    importScripts('./js/offline-pages-config.js');
} catch (e) {}

var cfg = self.OFFLINE_PAGES_CONFIG || {};
var CACHE_VERSION = cfg.cacheName || 'offline-pages-v1';
var SCOPE_PREFIX = cfg.scopePrefix || '/';
var NETWORK_FIRST_PATHS = Array.isArray(cfg.networkFirstPaths) ? cfg.networkFirstPaths : [];
var STATIC_PATH_PREFIXES = Array.isArray(cfg.staticPathPrefixes) ? cfg.staticPathPrefixes : ['/css/', '/js/', '/assets/'];

self.addEventListener('install', function (event) {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.map(function (key) {
                if (key !== CACHE_VERSION) {
                    return caches.delete(key);
                }
            }));
        }).then(function () {
            return self.clients.claim();
        })
    );
});

self.addEventListener('message', function (event) {
    var data = event.data || {};
    if (data.type === 'WARM_CACHE' && Array.isArray(data.urls)) {
        event.waitUntil(
            caches.open(CACHE_VERSION).then(function (cache) {
                return Promise.all(data.urls.map(function (url) {
                    return fetch(new Request(url, { credentials: 'same-origin' })).then(function (response) {
                        if (response && response.ok) {
                            return cache.put(url, response.clone());
                        }
                    }).catch(function () {});
                }));
            })
        );
    }
});

function isNavigationRequest(request) {
    if (request.mode === 'navigate') {
        return true;
    }
    // iOS Safari 有時不以 navigate mode 送出
    return request.destination === 'document'
        || (request.headers && request.headers.get('accept') || '').indexOf('text/html') !== -1;
}

function normalizePrefix(prefix) {
    if (!prefix || prefix === '/') {
        return '/';
    }
    return prefix.charAt(0) === '/' ? prefix : ('/' + prefix);
}

function isInScope(pathname) {
    var prefix = normalizePrefix(SCOPE_PREFIX);
    if (prefix === '/') {
        return true;
    }
    var trimmed = prefix.replace(/\/$/, '') || '/';
    return pathname === trimmed || pathname.indexOf(trimmed + '/') === 0;
}

function isStaticAsset(url) {
    var i;
    for (i = 0; i < STATIC_PATH_PREFIXES.length; i++) {
        if (url.pathname.indexOf(STATIC_PATH_PREFIXES[i]) === 0) {
            return true;
        }
    }
    return /\.(?:css|js|png|jpg|jpeg|gif|svg|webp|woff2?|ttf|ico|json|map)(?:\?|$)/i.test(url.pathname + url.search);
}

function isNetworkFirst(pathname) {
    var i;
    for (i = 0; i < NETWORK_FIRST_PATHS.length; i++) {
        if (pathname === NETWORK_FIRST_PATHS[i]) {
            return true;
        }
    }
    return false;
}

function pathAliases(pathname) {
    var list = [pathname];
    if (!pathname || pathname === '/') {
        list.push('/index.html');
    }
    if (pathname === '/index.html') {
        list.push('/');
    }
    if (pathname.charAt(pathname.length - 1) === '/') {
        list.push(pathname + 'index.html');
    }
    if (/\/index\.html$/i.test(pathname)) {
        list.push(pathname.replace(/index\.html$/i, '') || '/');
    }
    return list;
}

function matchCached(request, pathname) {
    return caches.match(request, { ignoreSearch: true }).then(function (cached) {
        if (cached) {
            return cached;
        }
        var candidates = pathAliases(pathname).concat([
            pathname.replace(/\/$/, '') || '/',
            pathname.endsWith('/') ? pathname : (pathname + '/'),
        ]);
        return candidates.reduce(function (promise, path) {
            return promise.then(function (found) {
                if (found) {
                    return found;
                }
                return caches.match(path, { ignoreSearch: true });
            });
        }, Promise.resolve(null));
    });
}

function networkThenCache(request) {
    return fetch(request).then(function (response) {
        if (response && (response.ok || response.type === 'opaque')) {
            var copy = response.clone();
            caches.open(CACHE_VERSION).then(function (cache) {
                cache.put(request, copy);
            });
        }
        return response;
    });
}

function inlineOfflineResponse() {
    return new Response(
        '<!DOCTYPE html><html lang="zh-Hant"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>目前離線</title></head><body><h1>目前離線</h1><p>此頁尚未下載到這台裝置，或網路中斷。請連網後重新開啟一次。</p></body></html>',
        { status: 503, headers: { 'Content-Type': 'text/html; charset=UTF-8' } }
    );
}

self.addEventListener('fetch', function (event) {
    var request = event.request;
    if (request.method !== 'GET') {
        return;
    }
    var url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (isNetworkFirst(url.pathname)) {
        event.respondWith(
            fetch(request).then(function (response) {
                var copy = response.clone();
                caches.open(CACHE_VERSION).then(function (cache) {
                    cache.put(request, copy);
                });
                return response;
            }).catch(function () {
                return caches.match(request).then(function (cached) {
                    return cached || new Response(JSON.stringify({ message: 'offline' }), {
                        status: 503,
                        headers: { 'Content-Type': 'application/json' },
                    });
                });
            })
        );
        return;
    }

    // 範圍內導覽：離線時回已快取的原頁，避免瀏覽器原生離線頁
    if (isNavigationRequest(request) && isInScope(url.pathname)) {
        event.respondWith(
            networkThenCache(request).catch(function () {
                return matchCached(request, url.pathname).then(function (cached) {
                    return cached || inlineOfflineResponse();
                });
            })
        );
        return;
    }

    if (isStaticAsset(url) || isInScope(url.pathname)) {
        event.respondWith(
            caches.match(request).then(function (cached) {
                var network = fetch(request).then(function (response) {
                    if (response && response.ok) {
                        var copy = response.clone();
                        caches.open(CACHE_VERSION).then(function (cache) {
                            cache.put(request, copy);
                        });
                    }
                    return response;
                }).catch(function () {
                    return cached;
                });
                return cached || network;
            })
        );
    }
});
