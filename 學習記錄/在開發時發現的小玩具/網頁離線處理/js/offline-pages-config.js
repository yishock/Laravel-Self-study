/**
 * 網頁離線處理：可選設定。
 * 不必列出頁面網址。模組會快取目前頁、頁內資源，以及同範圍連結。
 */
(function (root) {
    'use strict';

    root.OFFLINE_PAGES_CONFIG = {
        cacheName: 'offline-pages-v1',
        swUrl: '/sw.js',
        swScope: '/',
        scopePrefix: '/',
        interceptLinks: true,
        warmOnLoad: true,
        warmLinkedPages: true,
        warmUrls: [],
        networkFirstPaths: [],
        staticPathPrefixes: ['/css/', '/js/', '/assets/', '/images/'],
    };
})(typeof self !== 'undefined' ? self : window);
