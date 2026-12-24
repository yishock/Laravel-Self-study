# 網頁離線處理

讓網站在斷網時繼續打開**原本的頁面**，並避開瀏覽器原生離線頁。

模組不快取專用離線頁，也不附示範網站。頁面仍是專案自己的頁；這裡只負責註冊 Service Worker、把已開啟與可到達的頁寫進 Cache Storage，以及離線跳轉。

## 目錄

```text
網頁離線處理/
  README.md
  說明.md
  搬遷.md
  sw.js
  js/offline-pages.js
  js/offline-pages-config.js
  css/offline-pages.css
```

## 它解決什麼

1. 連網開啟頁面時，自動快取目前頁、頁內 CSS／JS，以及同範圍連結指向的頁。
2. 註冊根目錄 `sw.js`。之後導覽若網路失敗，回傳已快取的原頁。
3. iOS Safari 離線時可能不走標準導覽。模組攔截頁內連結，從本機 Cache 取出原頁 HTML 寫入畫面。
4. 目標頁從未下載過時，由模組直接回備援 HTML，不必另做離線頁。

## 快速套用

1. 把 `sw.js` 放到網站根目錄，其餘放到對應靜態路徑。
2. 在既有 layout 引入：

```html
<script src="/js/offline-pages-config.js"></script>
<script src="/js/offline-pages.js"></script>
```

3. 用 localhost 或 HTTPS 開啟。連網走一遍要離線使用的頁，再斷網用頁內連結切換。

設定可省略。只有要改快取名稱或路徑範圍時，才動 `js/offline-pages-config.js`。細節見 [搬遷.md](搬遷.md) 與 [說明.md](說明.md)。
