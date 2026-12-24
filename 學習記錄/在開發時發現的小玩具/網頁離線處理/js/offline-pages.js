/**
 * 網頁離線處理：註冊 Service Worker、快取目前頁與可到達頁、離線跳轉。
 * 不依賴額外包裝頁。離線時從本機 Cache 取出原頁 HTML 寫入，避免系統離線頁。
 */
(function (window, document) {
    'use strict';

    var defaults = {
        cacheName: 'offline-pages-v1',
        swUrl: '/sw.js',
        swScope: '/',
        scopePrefix: '/',
        interceptLinks: true,
        warmOnLoad: true,
        warmLinkedPages: true,
        warmUrls: [],
        networkFirstPaths: [],
        bannerSelector: '#offline-pages-banner',
        warmButtonSelector: '#offline-pages-warm-btn',
        onMissingPage: null,
    };

    var config = merge(defaults, window.OFFLINE_PAGES_CONFIG || {});
    var warming = null;
    var INLINE_OFFLINE_HTML = '<!DOCTYPE html><html lang="zh-Hant"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>目前離線</title></head><body><h1>目前離線</h1><p>此頁尚未下載到這台裝置，或網路中斷。請連網後重新開啟一次。</p></body></html>';

    function merge(base, extra) {
        var out = {};
        var key;
        for (key in base) {
            if (Object.prototype.hasOwnProperty.call(base, key)) {
                out[key] = base[key];
            }
        }
        extra = extra || {};
        for (key in extra) {
            if (Object.prototype.hasOwnProperty.call(extra, key)) {
                out[key] = extra[key];
            }
        }
        return out;
    }

    function bannerEl() {
        return document.querySelector(config.bannerSelector);
    }

    function bannerTextEl() {
        var banner = bannerEl();
        return banner ? banner.querySelector('.offline-pages-banner-text') : null;
    }

    function isOffline() {
        return !window.navigator.onLine;
    }

    function swControlling() {
        return !!(navigator.serviceWorker && navigator.serviceWorker.controller);
    }

    function isInScope(pathname) {
        var prefix = config.scopePrefix || '/';
        if (!prefix || prefix === '/') {
            return true;
        }
        var trimmed = prefix.replace(/\/$/, '') || '/';
        return pathname === trimmed || pathname.indexOf(trimmed + '/') === 0;
    }

    function setBanner(text, offlineClass) {
        var banner = bannerEl();
        var textEl = bannerTextEl();
        if (!banner) {
            return;
        }
        banner.classList.remove('d-none', 'offline-pages-banner--offline');
        if (offlineClass) {
            banner.classList.add('offline-pages-banner--offline');
        }
        if (textEl) {
            textEl.textContent = text;
        }
    }

    function renderBanner(warmed) {
        if (!bannerEl()) {
            return;
        }
        if (isOffline()) {
            setBanner(
                warmed
                    ? '目前離線，可使用已下載頁面。請用頁內連結跳轉，不要重整。'
                    : '目前離線，且此頁尚未下載。請回有網路處再開一次。',
                true
            );
            return;
        }
        if (warmed) {
            setBanner('離線頁面已就緒' + (swControlling() ? '' : '（離線跳轉已啟用）'), false);
            return;
        }
        setBanner('正在準備離線頁面。', false);
    }

    function putInCache(url, response) {
        if (!window.caches || !response || !response.ok) {
            return Promise.resolve();
        }
        return caches.open(config.cacheName).then(function (cache) {
            return cache.put(url, response);
        }).catch(function () {});
    }

    function addSameOriginUrl(list, value) {
        if (!value || value.charAt(0) === '#' || value.indexOf('javascript:') === 0 || value.indexOf('mailto:') === 0) {
            return;
        }
        try {
            var absolute = new URL(value, window.location.origin);
            if (absolute.origin !== window.location.origin) {
                return;
            }
            if (!isInScope(absolute.pathname) && absolute.pathname.indexOf('/css/') !== 0 && absolute.pathname.indexOf('/js/') !== 0 && absolute.pathname.indexOf('/assets/') !== 0) {
                var path = absolute.pathname;
                if (!/\.(?:css|js|png|jpg|jpeg|gif|svg|webp|woff2?|ttf|ico|json|map)$/i.test(path)) {
                    return;
                }
            }
            list.push(absolute.pathname + absolute.search);
        } catch (e) {}
    }

    function uniqueUrls(list) {
        var seen = {};
        var out = [];
        var i;
        for (i = 0; i < list.length; i++) {
            if (!list[i] || seen[list[i]]) {
                continue;
            }
            seen[list[i]] = true;
            out.push(list[i]);
        }
        return out;
    }

    function collectWarmUrls() {
        var urls = [];
        var nodes;
        var i;
        addSameOriginUrl(urls, window.location.href);
        addSameOriginUrl(urls, window.location.pathname);

        nodes = document.querySelectorAll('script[src], img[src], source[src]');
        for (i = 0; i < nodes.length; i++) {
            addSameOriginUrl(urls, nodes[i].getAttribute('src'));
        }
        nodes = document.querySelectorAll('link[href]');
        for (i = 0; i < nodes.length; i++) {
            addSameOriginUrl(urls, nodes[i].getAttribute('href'));
        }
        if (config.warmLinkedPages) {
            nodes = document.querySelectorAll('a[href]');
            for (i = 0; i < nodes.length; i++) {
                addSameOriginUrl(urls, nodes[i].getAttribute('href'));
            }
        }
        nodes = config.warmUrls || [];
        for (i = 0; i < nodes.length; i++) {
            addSameOriginUrl(urls, nodes[i]);
        }
        addSameOriginUrl(urls, config.swUrl);
        addSameOriginUrl(urls, '/js/offline-pages.js');
        addSameOriginUrl(urls, '/js/offline-pages-config.js');
        return uniqueUrls(urls);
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
        return uniqueUrls(list);
    }

    function extractHtmlUrls(html) {
        var urls = [];
        var re = /<(?:script|img|source)[^>]+src=["']([^"']+)["']|<link[^>]+href=["']([^"']+)["']|<a[^>]+href=["']([^"']+)["']/gi;
        var match;
        while ((match = re.exec(html))) {
            addSameOriginUrl(urls, match[1] || match[2] || match[3]);
        }
        return uniqueUrls(urls);
    }

    function fetchAndCache(url) {
        return fetch(url, { credentials: 'same-origin', cache: 'reload' })
            .then(function (res) {
                var copy = res.clone();
                return putInCache(url, res.clone()).then(function () {
                    var type = (copy.headers.get('content-type') || '').toLowerCase();
                    if (type.indexOf('text/html') === -1) {
                        return { url: url, assets: [] };
                    }
                    return copy.text().then(function (html) {
                        return { url: url, assets: extractHtmlUrls(html) };
                    });
                });
            })
            .catch(function () {
                return { url: url, assets: [] };
            });
    }

    function warmShellCache() {
        if (!window.navigator.onLine || !window.caches) {
            return Promise.resolve(false);
        }
        if (warming) {
            return warming;
        }
        var urls = collectWarmUrls();
        if (navigator.serviceWorker && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage({ type: 'WARM_CACHE', urls: urls });
        }
        warming = Promise.all(urls.map(function (url) {
            return fetchAndCache(url);
        })).then(function (responses) {
            var extra = [];
            responses.forEach(function (item) {
                if (item && item.assets) {
                    extra = extra.concat(item.assets);
                }
            });
            extra = uniqueUrls(extra).filter(function (url) {
                return urls.indexOf(url) === -1;
            });
            if (!extra.length) {
                return;
            }
            if (navigator.serviceWorker && navigator.serviceWorker.controller) {
                navigator.serviceWorker.controller.postMessage({ type: 'WARM_CACHE', urls: extra });
            }
            return Promise.all(extra.map(function (url) {
                return fetchAndCache(url);
            }));
        }).then(function () {
            return hasWarmedCache();
        }).then(function (warmed) {
            renderBanner(warmed);
            document.dispatchEvent(new CustomEvent('offline-pages:warmed', { detail: { warmed: warmed } }));
            warming = null;
            return warmed;
        }, function () {
            warming = null;
            return false;
        });
        return warming;
    }

    function hasWarmedCache() {
        if (!window.caches) {
            return Promise.resolve(false);
        }
        return caches.open(config.cacheName).then(function (cache) {
            return cache.match(window.location.href, { ignoreSearch: true }).then(function (found) {
                return found || cache.match(window.location.pathname, { ignoreSearch: true });
            });
        }).then(function (found) {
            return !!found;
        }).catch(function () {
            return false;
        });
    }

    function matchCachedResponse(url) {
        if (!window.caches) {
            return Promise.resolve(null);
        }
        var target = new URL(url, window.location.origin);
        var pathname = target.pathname;
        var candidates = [target.href, pathname + target.search].concat(pathAliases(pathname)).concat([
            pathname.replace(/\/$/, '') || '/',
            pathname.endsWith('/') ? pathname : (pathname + '/'),
        ]);

        return caches.open(config.cacheName).then(function (cache) {
            return candidates.reduce(function (promise, key) {
                return promise.then(function (found) {
                    if (found) {
                        return found;
                    }
                    return cache.match(key, { ignoreSearch: true });
                });
            }, Promise.resolve(null));
        }).catch(function () {
            return null;
        });
    }

    function writeHtml(html, absolute) {
        try {
            window.history.pushState({ offlinePagesNav: true }, '', absolute);
        } catch (e) {}
        document.open();
        document.write(html);
        document.close();
    }

    function notifyMissingPage(absolute) {
        if (typeof config.onMissingPage === 'function') {
            config.onMissingPage();
            return;
        }
        writeHtml(INLINE_OFFLINE_HTML, absolute || window.location.href);
    }

    /**
     * 離線跳轉：不走瀏覽器導覽，改從本機 Cache 取出原頁 HTML 寫入。
     */
    function go(url, options) {
        options = options || {};
        var absolute = new URL(url, window.location.origin).href;

        if (window.navigator.onLine && !options.forceOffline) {
            window.location.href = absolute;
            return Promise.resolve();
        }

        if (swControlling() && !options.forceOffline) {
            window.location.href = absolute;
            return Promise.resolve();
        }

        return matchCachedResponse(absolute).then(function (response) {
            if (!response) {
                notifyMissingPage(absolute);
                return;
            }
            return response.text().then(function (html) {
                writeHtml(html, absolute);
            });
        });
    }

    function onLinkClick(e) {
        if (!config.interceptLinks) {
            return;
        }
        if (window.navigator.onLine) {
            return;
        }
        if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
        }
        var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!link) {
            return;
        }
        if (link.target && link.target !== '_self') {
            return;
        }
        var href = link.getAttribute('href');
        if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) {
            return;
        }
        var absolute;
        try {
            absolute = new URL(href, window.location.origin);
        } catch (err) {
            return;
        }
        if (absolute.origin !== window.location.origin) {
            return;
        }
        if (!isInScope(absolute.pathname)) {
            return;
        }
        e.preventDefault();
        go(absolute.href, { forceOffline: true });
    }

    function bindOfflineNavigation() {
        document.addEventListener('click', onLinkClick);
    }

    function registerServiceWorker() {
        if (!('serviceWorker' in navigator)) {
            hasWarmedCache().then(renderBanner);
            return Promise.resolve(null);
        }
        return navigator.serviceWorker.register(config.swUrl, {
            scope: config.swScope || '/',
            updateViaCache: 'none',
        }).then(function (reg) {
            return navigator.serviceWorker.ready.then(function () {
                return reg;
            });
        }).then(function (reg) {
            if (config.warmOnLoad) {
                return warmShellCache().then(function () {
                    return reg;
                });
            }
            return hasWarmedCache().then(function (warmed) {
                renderBanner(warmed);
                return reg;
            });
        }).catch(function (err) {
            if (window.console && console.warn) {
                console.warn('[OfflinePages] Service Worker register failed', err);
            }
            if (config.warmOnLoad) {
                return warmShellCache().then(function () {
                    return null;
                });
            }
            return hasWarmedCache().then(function (warmed) {
                renderBanner(warmed);
                return null;
            });
        });
    }

    function bindUi() {
        var btn = document.querySelector(config.warmButtonSelector);
        if (btn) {
            btn.addEventListener('click', function () {
                btn.disabled = true;
                warmShellCache().then(function () {
                    btn.disabled = false;
                }, function () {
                    btn.disabled = false;
                });
            });
        }
        window.addEventListener('online', function () {
            hasWarmedCache().then(renderBanner);
        });
        window.addEventListener('offline', function () {
            hasWarmedCache().then(renderBanner);
        });
        if (navigator.serviceWorker) {
            navigator.serviceWorker.addEventListener('controllerchange', function () {
                if (config.warmOnLoad) {
                    warmShellCache();
                } else {
                    hasWarmedCache().then(renderBanner);
                }
            });
        }
    }

    function init() {
        bindOfflineNavigation();
        bindUi();
        registerServiceWorker();
        hasWarmedCache().then(renderBanner);
    }

    window.OfflinePages = {
        init: init,
        go: go,
        warm: warmShellCache,
        renderBanner: function () {
            return hasWarmedCache().then(renderBanner);
        },
        registerServiceWorker: registerServiceWorker,
        matchCachedResponse: matchCachedResponse,
        collectWarmUrls: collectWarmUrls,
        isOffline: isOffline,
        config: config,
    };
    window.OfflinePagesGo = go;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
