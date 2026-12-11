# Boostify Docs

A documentation / knowledge base plugin for WordPress, built for [boostifythemes.com](https://boostifythemes.com/documentation/). It is a drop-in replacement for weDocs: it keeps your existing data, URLs and front-end look, and comes with a one-click migration tool.

- **Requires:** WordPress 6.0+, PHP 7.4+
- **License:** GPL-2.0-or-later

## Why you don't need to re-import your data

| weDocs data | Stored in | Boostify Docs |
|---|---|---|
| Doc → Section → Article | `wp_posts`, post type `docs` | Shared, **not copied** |
| Tags | taxonomy `doc_tag` | Shared |
| Section / article order | `menu_order` | Shared. Top-level docs (themes) are always listed newest first |
| URLs `/docs/...`, `/doc-tag/...` | rewrite slugs | Unchanged |
| "Was this helpful?" votes | meta `positive` / `negative` | Copied to `_bdocs_positive` / `_bdocs_negative` |
| Settings | option `wedocs_settings` | Copied to `bdocs_settings` |
| `[wedocs]` shortcode | Page content / Elementor | Still works (alias). Optional conversion to `[boostify_docs]`, with backup and rollback |

The front end uses `boostifydoc-*` classes (renamed from `wedocs-*`), plus its own CSS and icon font (`assets/fonts/boostifydoc.*`). Any custom theme CSS that targets `.wedocs-*` needs to be updated to `.boostifydoc-*`.

## Migrating from weDocs (on a live site)

1. Back up the database.
2. Upload the `boostify-docs` folder to `wp-content/plugins/` and **activate** it. While weDocs is still active, Boostify Docs stays in standby mode.
3. Go to **Docs → Migrate from weDocs**, review the "What was found" table, then click **Run migration**.
4. Click **Deactivate weDocs** on the same page. Don't delete weDocs yet.
5. Purge your page cache (e.g. LiteSpeed Cache) and check `/documentation/` and a few articles.
6. To roll back, simply re-activate weDocs — your posts are untouched.

WP-CLI:

```bash
wp boostify-docs migrate              # add --shortcodes to also convert shortcodes
```

## Features

### Content & admin

- Hierarchical Doc / Section / Article post type, tags, block editor support.
- **Docs Manager**: a tree view of all docs with drag-and-drop ordering for sections and articles, plus quick "add section / add article". Themes are sorted by creation date, newest first, matching the public listing.
- **Votes** column in the admin list.

### Docs listing page

Card-style layout via shortcode:

```
[boostify_docs col="2" items="10" more="Explore More" search="yes" theme_filter="yes"]
```

(`[wedocs ...]` works too.)

- Search box with a theme dropdown: live results as you type (title and content), limited to the selected theme. Pressing Enter / Search opens the results page `?s=…&post_type=docs&bdocs_theme=ID`, also filtered by theme.
- Accent color is configurable in **Docs → Settings → Accent color**; card icons come from each doc's featured image.

### Single article page

Three-column layout:

- **Left:** theme name, a ⌘K search box that **only searches the current theme** (title and content), and the section/article list with counts; the current item opens automatically.
- **Center:** breadcrumb, title, reading time, last-updated date, print button; the content; "Was this helpful?"; previous/next links following the reading order of the whole theme; a "Still stuck? How can we help?" box linking to your contact page.
- **Right:** an "In This Documentation" outline built from headings (H2–H4) and bold-only lines, highlighting the section you're reading as you scroll; share buttons for Facebook / X / LinkedIn / Pinterest.
- Below 1200px the outline moves to the top of the article (collapsed); below 860px the sidebar becomes a toggle button.

### Other

- **Image lightbox:** click an image to view the full-size original (the largest `srcset` candidate), navigate with arrow keys or swipe, close with Esc. Can be disabled in **Docs → Settings**. To exclude a single image, add the `bdocs-no-lightbox` class to its block.
- **"How can we help?" link:** set it in **Docs → Settings → "How can we help?" link** (pick a page or enter a custom URL). Defaults to `/contact/`.
- **Quick search** modal with ⌘K / Ctrl+K.
- **"Was this article helpful?"** voting, with duplicate-vote protection (cookie + per-IP limit).
- **"Still stuck?" contact form** that sends email. The nonce is fetched fresh on submit so it works behind page caches; includes a honeypot and rate limiting.
- `#` anchor links on H2/H3 headings.

### Doc Templates

**Docs → Templates** lets you define a reusable Doc → Section → Article set that can be applied to any theme.

- **Create a template** from existing docs ("Create a template from existing docs"): pick a theme's doc and the plugin copies the whole tree, replacing the theme name with variables (image/link URLs are kept as-is). Or use **Add New Template** to write one from scratch.
- **Variables:** `{{theme_name}}` (Woostify), `{{THEME_NAME}}` (WOOSTIFY), `{{theme_slug}}` (woostify). They are replaced in titles, content, excerpts and custom fields (including Elementor data).
- **Generate docs for a new theme:** choose a template, enter the theme name (the slug is generated automatically) and a status (Draft by default), then click **Generate docs**. The root doc lives at `/docs/{slug}/`; you'll get an error if the slug already exists.
- Templates use a separate, non-public post type `bdocs_template`: they never appear on the site, in search or in sitemaps. They support the same drag-and-drop ordering as the Docs Manager.
- WP-CLI:

```bash
wp boostify-docs generate <template-id> --name="Woostify" [--slug=woostify] [--status=publish] [--thumbnail]
```

### Theme overrides

Copy any file from `templates/` into `{your-theme}/boostify-docs/` to override it.

## Project structure

```
boostify-docs.php             bootstrap; standby mode while weDocs is active
uninstall.php                 cleanup on uninstall
includes/functions.php        settings, template tags (breadcrumb, nav, listing)
includes/class-post-types.php post types and taxonomy
includes/class-frontend.php   template loader, assets, shortcode
includes/class-ajax.php       voting, search index, contact form, ordering
includes/class-admin.php      Docs Manager, Settings
includes/class-migrator.php   migration tool, rollback, WP-CLI
includes/class-templates.php  doc templates and new-theme doc generation
templates/                    single-docs, shortcode-grid, search-modal
assets/                       CSS, JS, icon font
```

## License

GPL-2.0-or-later. See the [GNU General Public License v2](https://www.gnu.org/licenses/gpl-2.0.html).
