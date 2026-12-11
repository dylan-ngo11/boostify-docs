# Boostify Docs

Plugin tài liệu (knowledge base) thay thế weDocs cho boostifythemes.com — giữ nguyên dữ liệu, URL và giao diện.

## Vì sao không phải nhập lại dữ liệu

| Dữ liệu weDocs | Nơi lưu | Boostify Docs |
|---|---|---|
| Doc → Section → Article | `wp_posts`, post type `docs` | Dùng chung, **không copy** |
| Tag | taxonomy `doc_tag` | Dùng chung |
| Thứ tự section / bài viết | `menu_order` | Dùng chung. Riêng các theme (doc cấp cao nhất) luôn xếp mới tạo lên trước |
| URL `/docs/...`, `/doc-tag/...` | rewrite slug | Giữ nguyên |
| Lượt vote "Was this helpful?" | meta `positive` / `negative` | Copy sang `_bdocs_positive` / `_bdocs_negative` |
| Cài đặt | option `wedocs_settings` | Copy sang `bdocs_settings` |
| Shortcode `[wedocs]` | Nội dung trang / Elementor | Vẫn chạy (alias). Có tuỳ chọn đổi sang `[boostify_docs]`, có backup + rollback |

Giao diện dùng markup với class `boostifydoc-*` (đổi từ `wedocs-*`), kèm CSS + icon font `assets/fonts/boostifydoc.*`. CSS tuỳ biến của theme đang nhắm `.wedocs-*` cần đổi sang `.boostifydoc-*`.

## Các bước chuyển đổi (trên site thật)

1. Backup database.
2. Upload thư mục `boostify-docs` vào `wp-content/plugins/` và **Activate** (weDocs vẫn bật — Boostify Docs ở chế độ chờ).
3. Vào **Docs → Migrate from weDocs**, xem bảng "What was found", bấm **Run migration**.
4. Bấm **Deactivate weDocs** (cùng trang). Chưa xoá weDocs vội.
5. Purge LiteSpeed Cache, kiểm tra `/documentation/` và vài bài viết.
6. Muốn quay lại: bật lại weDocs (dữ liệu bài viết không đổi).

WP-CLI: `wp boostify-docs migrate` (thêm `--shortcodes` để đổi luôn shortcode).

## Tính năng

- Post type phân cấp Doc / Section / Article, tag, block editor.
- **Docs Manager**: cây tài liệu, kéo-thả sắp xếp section/bài viết, thêm section/article nhanh. Theme xếp theo ngày tạo, mới nhất lên đầu, giống trang danh sách ngoài site.
- Trang danh sách (giao diện card kiểu BetterDocs): `[boostify_docs col="2" items="10" more="Explore More" search="yes" theme_filter="yes"]` (hoặc `[wedocs ...]`).
  - Ô tìm kiếm có dropdown chọn theme: kết quả hiện ngay khi gõ (tìm cả tiêu đề và nội dung), chỉ trong theme đã chọn; Enter/Search mở trang kết quả `?s=…&post_type=docs&bdocs_theme=ID` cũng đã lọc theo theme.
  - Màu nhấn đổi trong Docs → Settings → Accent color; icon card lấy từ Featured image của doc (theme).
- Trang bài viết (giao diện mới, kiểu BetterDocs, 3 cột):
  - Trái: tên theme, ô tìm kiếm ⌘K **chỉ tìm trong theme đang xem** (tìm cả tiêu đề lẫn nội dung), danh sách section/bài có số lượng, mục đang xem tự mở.
  - Giữa: breadcrumb, tiêu đề, thời gian đọc, ngày cập nhật, nút in; nội dung; "Was this helpful?"; bài trước/sau theo thứ tự đọc của cả theme; hộp "Still stuck? How can we help?" dẫn tới trang contact.
  - Phải: outline "In This Documentation" tự lấy từ heading (H2–H4) và các dòng chỉ có chữ in đậm, tô sáng mục đang đọc khi cuộn; nút chia sẻ Facebook / X / LinkedIn / Pinterest.
  - Dưới 1200px outline chuyển vào đầu bài (thu gọn); dưới 860px sidebar thành nút mở.
- Lightbox ảnh: bấm vào ảnh trong bài để xem ảnh gốc full size (lấy bản lớn nhất trong srcset), chuyển ảnh bằng mũi tên / vuốt, Esc để đóng. Tắt ở **Docs → Settings**. Muốn bỏ lightbox cho một ảnh: thêm class `bdocs-no-lightbox` vào khối ảnh.
- Link "How can we help?": **Docs → Settings → "How can we help?" link** (chọn trang, hoặc nhập URL riêng). Để trống thì dùng `/contact/`.
- Tìm nhanh ⌘K / Ctrl+K (modal).
- "Was this article helpful?" (chống vote trùng bằng cookie + giới hạn theo IP), cột Votes trong danh sách admin.
- Form "Still stuck? How can we help?" gửi mail (nonce lấy mới khi gửi nên chạy tốt với page cache, có honeypot + giới hạn).
- Anchor `#` cho H2/H3.
- **Doc Templates** (Docs → Templates): bộ bài mẫu Doc → Section → Article dùng chung cho mọi theme.
  - Tạo template: "Create a template from existing docs" — chọn doc của một theme có sẵn, plugin copy cả cây và thay tên theme bằng biến (URL ảnh/link giữ nguyên). Hoặc "Add New Template" để soạn từ đầu.
  - Biến: `{{theme_name}}` (Woostify), `{{THEME_NAME}}` (WOOSTIFY), `{{theme_slug}}` (woostify) — được thay trong tiêu đề, nội dung, excerpt, custom field (cả dữ liệu Elementor).
  - Tạo docs cho theme mới: chọn template, nhập tên theme (slug tự sinh) và trạng thái (mặc định Draft) → bấm **Generate docs**. Doc gốc có URL `/docs/{slug}/`; báo lỗi nếu slug đã tồn tại.
  - Template là post type riêng `bdocs_template`, không public: không hiện trên site, search hay sitemap. Kéo-thả sắp xếp như Docs Manager.
  - WP-CLI: `wp boostify-docs generate <template-id> --name="Woostify" [--slug=woostify] [--status=publish] [--thumbnail]`.
- Override template từ theme: copy file trong `templates/` vào `{theme}/boostify-docs/`.

## Cấu trúc

```
boostify-docs.php            bootstrap, chế độ chờ khi weDocs còn bật
includes/functions.php       settings, template tags (breadcrumb, nav, listing)
includes/class-post-types.php
includes/class-walker.php    sidebar walker (wd-state-*, boostifydoc-caret)
includes/class-frontend.php  template loader, assets, shortcode
includes/class-ajax.php      vote, search index, contact, sắp xếp
includes/class-admin.php     Docs Manager, Settings
includes/class-migrator.php  công cụ migrate + rollback + WP-CLI
includes/class-templates.php doc templates + generate docs theme mới
templates/                   single-docs, shortcode-grid, search-modal
assets/                      css, js, icon font
```
