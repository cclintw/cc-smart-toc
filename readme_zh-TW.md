# Smart Table of Contents

一款功能強大且高度可自訂的 WordPress 文章目錄外掛，支援 H2–H6 標題層級、自動編號、ScrollSpy 導覽與多種顯示位置。

## 外掛資訊

| 項目 | 說明 |
| --- | --- |
| 作者 | cclin |
| 標籤 | table of contents, toc, headings, navigation, scrollspy |
| 最低需求 | WordPress 5.8 |
| 測試版本 | WordPress 6.9 |
| PHP 需求 | 7.4 |
| 穩定版本 | 1.0.1 |
| 授權 | GPLv2 或更新版本 |
| 授權網址 | https://www.gnu.org/licenses/gpl-2.0.html |

## 外掛介紹

Smart Table of Contents 是一款專為文章結構整理與讀者導覽所設計的 WordPress 目錄外掛。

它會自動擷取文章中的標題，建立清晰的目錄導航結構，幫助讀者快速瀏覽內容、定位段落，並提升整體閱讀體驗。

## 功能特色

- 支援擷取 **H2 至 H6** 標題層級（可自訂）
- 支援自動標題編號，例如 `1`、`1.1`、`1.1.1`
- 多種目錄顯示位置：
  - 文章頂部內嵌目錄
  - 左側固定目錄搭配 ScrollSpy
- 左側固定目錄可在捲動頁面時自動高亮目前章節
- 完整後台設定：
  - 選擇標題層級
  - 開啟或關閉編號
  - 自動在文章開頭插入目錄
  - 設定支援的文章類型，包含 `topic` 等自訂文章類型
- 內嵌目錄與左側目錄可各自獨立展開或收合
- 相容 Gutenberg 編輯器
- 完整國際化支援（i18n ready）
- 採用清楚的 OOP 架構
- JavaScript 與 CSS 檔案分離，方便維護與擴充

## 安裝方式

1. 將外掛資料夾 `cc-smart-toc` 上傳到 `/wp-content/plugins/`
2. 在 WordPress 後台的 **外掛** 選單啟用此外掛
3. 前往 **設定 → Smart TOC**
4. 依需求調整設定

## 更新紀錄


### 1.0.1
- Remove Custom CSS feature
- Improve security compliance
- Minor code cleanup

### 1.0.0

- 初始版本發佈

## 第三方函式庫

本外掛包含以下第三方函式庫：

### Select2

- 專案網址：https://github.com/select2/select2
- 授權：MIT
- 完整授權檔位置：`/assets/vendor/select2/LICENSE`

## 作者

Chance Lin  
https://cclin.cc