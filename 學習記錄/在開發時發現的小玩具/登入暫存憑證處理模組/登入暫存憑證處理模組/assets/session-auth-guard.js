/**
 * Session / CSRF 失效導向登入（可跨專案複用）
 *
 * 典型狀態碼：
 * - 419：CSRF token mismatch / 頁面閒置後 session 過期
 * - 401：未登入（API / AJAX）
 * - 403：可選；預設不導向（多半是權限不足，應顯示錯誤），需時再加入 statuses
 *
 * 接入方式（二擇一或並用）：
 * 1) 設定 window.SessionAuthGuardConfig 後引入本檔，設 autoBind: true
 * 2) 既有 $(document).ajaxError 內呼叫 SessionAuthGuard.handle(jqXHR)，true 表示已導向
 *
 * 有 Config 時會自動安裝 jQuery ajaxPrefilter，在各頁面的 error／.fail() 之前
 * 攔截 401／419，避免先 alert／Swal 再跳登入。
 *
 * 其他專案複製本檔即可；loginUrl / statuses 由各專案 layout 注入。
 */
(function (global) {
    'use strict';

    var DEFAULTS = {
        loginUrl: '/login',
        statuses: [401, 419],
        autoBind: false,
        /** 導向前可改寫 URL，例如帶 intended：function (url, xhr) { return url + '?...'; } */
        buildRedirectUrl: null,
    };

    var cfg = Object.assign({}, DEFAULTS, global.SessionAuthGuardConfig || {});
    var redirecting = false;
    var bound = false;
    var prefilterBound = false;

    function statusOf(xhr) {
        if (!xhr) {
            return 0;
        }
        return Number(xhr.status || 0);
    }

    function isAuthFailureStatus(xhr) {
        var status = statusOf(xhr);
        var list = cfg.statuses || DEFAULTS.statuses;
        for (var i = 0; i < list.length; i++) {
            if (Number(list[i]) === status) {
                return true;
            }
        }
        return false;
    }

    function shouldRedirect(xhr) {
        if (redirecting || !xhr) {
            return false;
        }
        return isAuthFailureStatus(xhr);
    }

    function resolveLoginUrl(xhr) {
        var url = cfg.loginUrl || DEFAULTS.loginUrl;
        if (typeof cfg.buildRedirectUrl === 'function') {
            try {
                var built = cfg.buildRedirectUrl(url, xhr);
                if (built) {
                    return built;
                }
            } catch (e) {
                // ignore
            }
        }
        return url;
    }

    /** 導向當下擋掉同一次錯誤鏈上的 alert／Swal（保險） */
    function silenceErrorUi() {
        try {
            global.alert = function () {};
        } catch (e) {
            // ignore
        }
        try {
            if (global.Swal && typeof global.Swal.fire === 'function') {
                global.Swal.fire = function () {
                    return {
                        then: function () {
                            return this;
                        },
                    };
                };
            }
        } catch (e2) {
            // ignore
        }
    }

    function redirect(xhr) {
        if (redirecting) {
            return;
        }
        redirecting = true;
        silenceErrorUi();
        global.location.href = resolveLoginUrl(xhr);
    }

    /**
     * @param {XMLHttpRequest|JQueryXHR} xhr
     * @returns {boolean} true = 已判定為 session/CSRF 失效並開始導向
     */
    function handle(xhr) {
        if (!xhr || !isAuthFailureStatus(xhr)) {
            return false;
        }
        // 已在導向中：仍回 true，讓後續 error／.fail／ajaxError 不要再跳錯誤
        if (!redirecting) {
            redirect(xhr);
        }
        return true;
    }

    function wrapFailCallback(fn) {
        if (typeof fn !== 'function') {
            return fn;
        }
        return function (xhr, textStatus, errorThrown) {
            if (handle(xhr) || redirecting) {
                return;
            }
            return fn.apply(this, arguments);
        };
    }

    function patchJqXhrFail(jqXHR) {
        if (!jqXHR || jqXHR.__sessionAuthGuardFailPatched) {
            return;
        }
        jqXHR.__sessionAuthGuardFailPatched = true;
        var originalFail = jqXHR.fail;
        if (typeof originalFail !== 'function') {
            return;
        }
        jqXHR.fail = function () {
            var args = [];
            for (var i = 0; i < arguments.length; i++) {
                args.push(wrapFailCallback(arguments[i]));
            }
            return originalFail.apply(jqXHR, args);
        };
    }

    function bindAjaxPrefilter() {
        if (prefilterBound || !global.jQuery) {
            return;
        }
        prefilterBound = true;
        global.jQuery.ajaxPrefilter(function (options, originalOptions, jqXHR) {
            patchJqXhrFail(jqXHR);

            var userError = options.error;
            options.error = function (xhr, textStatus, errorThrown) {
                if (handle(xhr) || redirecting) {
                    return;
                }
                if (typeof userError === 'function') {
                    return userError.apply(this, arguments);
                }
            };
        });

        // DataTables 預設 errMode=alert，419 時也會跳原生 alert
        try {
            var dt = global.jQuery.fn && global.jQuery.fn.dataTable;
            if (dt && dt.ext) {
                var prevErrMode = dt.ext.errMode;
                dt.ext.errMode = function (settings, techNote, message) {
                    var xhr = settings && settings.jqXHR;
                    if (handle(xhr) || redirecting) {
                        return;
                    }
                    if (typeof prevErrMode === 'function') {
                        return prevErrMode(settings, techNote, message);
                    }
                    if (prevErrMode === 'none') {
                        return;
                    }
                    if (prevErrMode === 'throw') {
                        throw new Error(message);
                    }
                    global.alert(message);
                };
            }
        } catch (e) {
            // ignore
        }
    }

    function bindJquery() {
        if (bound || !global.jQuery) {
            return;
        }
        bound = true;
        bindAjaxPrefilter();
        global.jQuery(document).ajaxError(function (event, jqXHR, settings, thrownError) {
            if (thrownError === 'abort') {
                return;
            }
            handle(jqXHR);
        });
    }

    function init(options) {
        if (options && typeof options === 'object') {
            cfg = Object.assign({}, cfg, options);
        }
        if (global.jQuery) {
            bindAjaxPrefilter();
        } else {
            document.addEventListener('DOMContentLoaded', bindAjaxPrefilter);
        }
        if (cfg.autoBind) {
            if (global.jQuery) {
                bindJquery();
            } else {
                document.addEventListener('DOMContentLoaded', bindJquery);
            }
        }
        return api;
    }

    var api = {
        init: init,
        handle: handle,
        shouldRedirect: shouldRedirect,
        bindJquery: bindJquery,
        bindAjaxPrefilter: bindAjaxPrefilter,
    };

    global.SessionAuthGuard = api;

    // 有 Config 時一律安裝 early intercept（避免 local alert 搶先）
    // autoBind 另決定是否掛 document.ajaxError
    if (global.SessionAuthGuardConfig) {
        init();
    } else if (cfg.autoBind) {
        init();
    }
})(window);
