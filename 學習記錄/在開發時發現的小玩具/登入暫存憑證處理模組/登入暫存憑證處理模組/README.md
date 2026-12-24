# 登入／暫存憑證處理模組（SessionAuthGuard）

AJAX 遇到 **401／419**（未登入、CSRF token mismatch、頁面閒置後 session 過期）時，自動導向登入頁，避免只跳出難懂錯誤。

來源實作專案：`C150402`（`public/js/session-auth-guard.js` + `resources/views/partials/session-auth-guard.blade.php`）。

---

## 目錄結構

```text
登入暫存憑證處理模組/
  README.md                              ← 本說明
  assets/
    session-auth-guard.js                ← 核心邏輯（複製到專案）
    session-auth-guard.blade.php         ← Blade 設定注入（複製到專案）
```

---

## 快速套用

### 1. 複製檔案

```text
assets/session-auth-guard.js
  → 目標專案 public/js/session-auth-guard.js

assets/session-auth-guard.blade.php
  → 目標專案 resources/views/partials/session-auth-guard.blade.php
```

若目標沒有 `partials`，可改路徑並調整下方 `@include`。

### 2. Layout 確認 CSRF meta

```html
<meta name="csrf-token" content="{{ csrf_token() }}">
```

建議 AJAX 帶 CSRF header：

```js
$.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    }
});
```

### 3. 在 layout 引入

**方式 A：專案已有 `$(document).ajaxError`（推薦，與 C150402 後台相同）**

```blade
@include('partials.session-auth-guard', [
    'loginUrl' => route('backend.login.index'),  {{-- 改成你的登入 route --}}
    'statuses' => [401, 419],
    'autoBind' => false,
])
```

在既有 `ajaxError` **最前面**：

```js
$(document).ajaxError(function (event, jqxhr, settings, thrownError) {
    if (thrownError === 'abort') {
        return;
    }
    if (window.SessionAuthGuard && SessionAuthGuard.handle(jqxhr)) {
        return; // 已導向登入，不要再 Swal
    }
    // …原本的錯誤處理
});
```

**方式 B：沒有自訂 ajaxError**

```blade
@include('partials.session-auth-guard', [
    'loginUrl' => route('login'),
    'statuses' => [401, 419],
    'autoBind' => true,
])
```

需在 **jQuery 載入之後** include。

### 4. 驗證

1. 登入後開著會打 AJAX 的頁面。
2. 清除 session／Cookie，或等 CSRF 過期。
3. 再操作查詢／儲存等 AJAX。
4. 應直接跳轉登入頁，不要先跳 alert／Swal 再導向。

> 有設定 `SessionAuthGuardConfig` 時，腳本會自動裝上 jQuery `ajaxPrefilter`，在各頁 `error`／`.fail()` 之前攔截 401／419，並一併處理 DataTables 預設的 `errMode=alert`。

---

## API

```js
SessionAuthGuard.handle(xhr)        // true = 已判定失效並開始導向
SessionAuthGuard.shouldRedirect(xhr)
SessionAuthGuard.bindJquery()
SessionAuthGuard.init({ loginUrl, statuses, autoBind, buildRedirectUrl })
```

可選帶 intended：

```js
window.SessionAuthGuardConfig = {
    loginUrl: '/backend/login',
    statuses: [401, 419],
    autoBind: true,
    buildRedirectUrl: function (url, xhr) {
        return url + '?intended=' + encodeURIComponent(location.href);
    }
};
```

---

## 狀態碼

| 狀態 | 意義 | 預設是否導向 |
|------|------|----------------|
| 419 | CSRF mismatch／session 過期 | 是 |
| 401 | 未登入 | 是 |
| 403 | 多半是權限不足 | **否**（必要時自行加入 `statuses`） |

---

## 注意

1. 依賴 **jQuery**（`ajaxError`／`autoBind`）。純 `fetch` 需自行呼叫 `SessionAuthGuard.handle({ status: res.status })`。
2. `loginUrl` 請用各專案 route，勿寫死錯路徑。
3. Blade 內 `?v=` 改版時請 bump，避免瀏覽器快取舊 JS。
4. C150402 改動正式檔後，請同步更新本資料夾 `assets/` 副本。
