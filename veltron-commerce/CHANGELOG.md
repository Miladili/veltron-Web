# Changelog — Veltron Commerce (`veltron-commerce`)

All notable changes to **Veltron Commerce** are documented in this file.

---

## [7.9.3] — 2026-11-28

### Fixed — Concierge live handoff was rejected by its own nonce (403 on every poll)
- The floating concierge opened a chat session and then polled `wsp_ai_chat_visitor_poll` with
  `AI_Concierge::NONCE_ACTION`, while `AI_Live_Chat::route_visitor_ajax()` verifies against
  `AI_Live_Chat::NONCE_VISITOR`. **Every handoff conversation got `403 invalid_nonce` and the
  thread never refreshed.** `payload()` now emits a dedicated `chatNonce` (plus `sendAction`), and
  the JS sends it on both `poll` and `send`.
- The two `AI_Live_Chat` constants are resolved through `class_exists()` — that class is required
  *after* `AI_Concierge` in the bootstrap, and an unguarded constant fetch would have blanked the
  whole storefront. When live chat is absent the concierge degrades to AI-only answers.

### Fixed — New AI modules were silently disabled on upgraded sites
- `AI_Core::sync_hub_features()` ran exactly once behind the `wsp_ai_hub_synced` boolean, and
  `Admin_Hub::is_feature_enabled()` treated a **missing** key as **off**. Any shop upgrading from
  7.9.2 to a release with new feature keys (Smart Search, Copywriter, RFM) would have found those
  modules dead with no visible switch to turn back on.
  - `is_feature_enabled()` now returns `true` for a key that is not present yet, so upgrades fail
    open rather than closed.
  - The sync is **version-stamped** (`wsp_ai_hub_synced` stores `WSP_VERSION`), so each release
    re-seeds newly added keys on existing installs.

### Added — Per-module AI switches
- The feature catalogue only had `ai_hub`, `ai_live_chat` and `ai_concierge`; turning `ai_hub` off
  killed Concierge, Smart Search, Copywriter **and** RFM together. It now also exposes
  **`ai_search`**, **`ai_copywriter`** and **`ai_rfm`**, and each module reads its own flag
  (`AI_Search`, `AI_Copywriter`, `AI_RFM` no longer piggy-back on `ai_hub`).
- RFM is gated on the **admin surface only**: scoring, the nightly cron and the COD-risk order
  hooks keep running when the dashboard is hidden, so hiding a screen can never stop the store
  from protecting itself.

### Added — A3: translate popups and automation e-mails (the pipeline was unreachable)
- `AI_Copywriter::translate_popup()` had shipped in 7.9.0 with **no AJAX route and no UI**, so no
  code path could ever call it. Now:
  - new endpoint `wsp_ai_copy_assets` (`AI_Copywriter::AJAX_ASSETS`) with `kind=list|popup|email`,
  - `translatable_popups()`, `translatable_emails()` and a new `translate_email()` that walks
    `Flow_Builder` `send_email` nodes, keeps `{name}{order}{coupon}{shop}` placeholders, writes the
    result back through `Flow_Builder::save_flow()` and returns the exact field count,
  - a `<details>` panel in the copywriter screen listing every popup campaign and automation e-mail
    with a one-click **Translate** action per row and a live reload button.

### Added — A1: paste-a-brief product picking in the live-chat desk (Tidio-style)
- `ajax_admin_ai_draft` accepted only the transcript tail. Agents can now paste what the customer
  wrote in a **"From a brief"** panel; the text (≤800 chars) becomes the search query for
  `AI_Catalog::search()`, and the AI drafts the reply around the matched products. Wired with
  toggle, cancel, empty-input validation and Ctrl/Cmd+Enter.

### Internationalisation
- **67 new strings** translated into Persian, German and French (20,340 translations total).
  Catalogues now hold **6,780 entries each with 0 empty msgstr and 0 placeholder mismatches**;
  `.mo` files recompiled.

---

## [7.9.2] — 2026-11-28

### Fixed — AI Hub white screen
- **`Undefined constant "WSP_AI_ADMIN_NONCE"`** fatalled the AI Hub page at
  `includes/class-ai-hub.php:246` and `:371`. The constant never existed; the real one is
  `AI_Core::NONCE_ADMIN` (`'wsp_ai_admin_nonce'`), which is what `AI_Core::handle_save()` verifies
  through `check_admin_referer()`. Both `wp_nonce_field()` calls now use it, so **Veltron → AI Hub
  opens and saving engine settings works**.

### Fixed — Invisible hub navigation
- The admin header (`.wsp-hub-header`) that every Veltron screen shares is a dark panel, but the
  tab links inherited WordPress' own link colour, so **the inactive tabs were invisible on white
  until hovered**. `assets/css/wsp-admin-hub.css` now pins the tab colour, background, icon colour
  and active state explicitly (with enough specificity to beat core's `.wrap a`), keeps the caret
  readable, and stops the dropdown items from inheriting the light header colour. This applies to
  all 25 new screens at once.

### Added — Storefront live chat widget (it did not exist)
- **The live chat had no visitor-facing UI at all.** `AI_Live_Chat` only registered the admin desk;
  the visitor AJAX endpoints (`wsp_ai_chat_visitor_open|poll|send`) were reachable but nothing drew
  a widget. Now there is one:
  - a **floating bubble** in the corner of every storefront page (`wp_footer`, opt-in),
  - an **inline panel** via `[veltron_live_chat]` / `[wsp_live_chat]`,
  - a real conversation flow: name/e-mail handshake → token kept in `localStorage` → polling thread
    with cursor diffs → product cards → composer that sends on Enter,
  - `assets/js/wsp-ai-chat-front.js` + `assets/css/wsp-ai-chat-front.css`, RTL-aware, mobile
    full-height, `prefers-reduced-motion` honoured.
- **Widget settings screen** added to the Live Chat Desk page: master on/off, floating bubble,
  hide on cart/checkout, sound, display name, avatar, working hours, refresh interval, greeting and
  offline message, with a save handler (`admin_post_wsp_livechat_save`, nonce-checked).
- The chat still ships **off by default**, so upgrading changes nothing on the storefront until the
  switch is turned on.

### Fixed — Translations
- **All 734 new 7.9.0 strings are now translated into Persian, German and French**, and the 56
  strings that had never been filled in the Persian catalog were completed too.
  `fa_IR`, `de_DE` and `fr_FR` are at **6713/6713 entries, 0 empty**, verified for placeholder
  integrity (`%s`, `%1$d`, `%%`) across all 20,139 translated strings.
- The `.pot` gained the 38 strings introduced by the new chat widget.
- Compiling the `.mo` files is what makes the new admin screens appear in Persian; previously the
  compiled catalogs stopped at 5941 entries.

## [7.9.1] — 2026-11-28

### Fixed — Storefront Breaking on Activation (Blank/Broken Pages)
- **Asset Optimizer was ON by default with `defer` enabled (`class-asset-optimizer.php`)** — the single
  cause of "every page is broken". It added `defer` to every `<script src>` on the site, including
  Elementor's and WoodMart's, whose inline initialisation runs immediately and therefore fired
  against a runtime that had not loaded yet. Now:
  - `enabled` and `defer` both default to **`no`**; the toggle is labelled *advanced*.
  - `defer` never touches Elementor, WooCommerce, WoodMart, theme or page-builder assets — checked
    by handle (`elementor-frontend`, `swiper`, `flatpickr`, `jquery-ui-*`, `wp-util` …) **and** by
    source path (`/plugins/elementor/`, `/plugins/woocommerce/`, `/themes/woodmart` …).
- **Header Builder was ON by default** and injected an announcement bar plus a fixed utility bar on
  every page through `wp_body_open`, shifting the layout on themes that do not expect it.
  `bar_enabled`, `sticky` and `mobile_bar` now default to **`no`**.
- **Promo Bar defaulted to enabled**; now `bar_enabled` = `no`.
- **AI Concierge and AI Live Chat floated a widget on every storefront page by default**; both now
  default to `enabled` = `no`, `floating` = `no`.

### Added — Safe Mode
- `define( 'WSP_SAFE_MODE', true );` in `wp-config.php` loads the plugin with **all 21 storefront
  modules skipped** while keeping every admin screen available, so the cause can be isolated without
  touching files or losing settings.
- `?wsp_safe_mode=1` does the same for a logged-in administrator, and is honoured on the first
  request — the fastest way back into wp-admin when the front end is unusable.

### Added — Veltron Recovery screen (`includes/class-recovery.php`)
A top-level **Veltron Recovery** menu (`wsp-recovery`, `manage_options`) that stays reachable even
when a hub screen is what broke. One click turns off every v7.9.0 storefront module without deleting
any setting, clears only this plugin's transients, exports all settings as JSON first, and shows the
last captured PHP fatal.

---

## [7.9.0] — 2026-11-28

### Added — 20-Module Growth Suite, AI Sales Layer & Three Measured Insight Tools
Ten new storefront modules and three analytics/performance tools, all reachable from a single
**Veltron Commerce** hub menu. Every module is feature-flagged, off-critical-path, and stores its
own config in a `wsp_*` option; nothing is enabled without an explicit admin save.

**Experience (D1–D5)**
- **Store Credit & Refund Wallet (`class-store-credit.php`)**: A real ledger table (`wsp_credit_ledger`)
  with `adjust/credit/debit/balance/history`, HMAC-signed per-customer keys so balances cannot be
  guessed, a checkout fee redemption capped by percentage of subtotal, automatic partial refund to
  credit, and a My Account `wsp-credit` endpoint with a shortcode wallet.
- **Product Customizer (`class-product-customizer.php`)**: Per-product/-category field builder
  (text, textarea, select, checkbox, upload) with live price recalculation, cart/order line metadata,
  and a JSON-backed admin builder. Fixed a price-guard defect: the fee guard now lives for one
  request instead of being persisted into the WC session, where it silently reverted lines to retail
  pricing on later requests.
- **Pre-Order & Release Dates (`class-preorder-eta.php`)**: A `wc-wsp-preordered` status, release-date
  product meta, hourly release cron, availability/button copy, quantity caps and an order e-mail note.
- **Wholesale Portal (`class-wholesale.php`)**: A dedicated `wsp_wholesale` role, three configurable
  tiers (min quantity + min order value), per-product wholesale prices that win over the tier
  discount, cart-level validation, an application flow and an admin approval/creation screen.
- **Order Tracking (`class-order-tracking.php`)**: Privacy-safe guest lookup (order number + billing
  e-mail, or a signed order-key link), a real step timeline derived from order status and shipment
  data, up to six parcels per order with carrier deep links (PostNL/DHL/UPS/FedEx/DPD/GLS), account
  and transactional-email links.

**Insights (E1–E3)**
- **Funnel Analytics (`class-funnel-analytics.php`)**: First-party funnel
  `product view → add to cart → checkout → order`, deduplicated by an anonymous visitor id, with
  first-touch channel attribution (`utm_*`, `gclid`, `fbclid`, referrer), revenue/AOV per channel,
  a 30-day trend, an abandonment rate, Do-Not-Track support and configurable retention pruning.
- **Asset Optimizer (`class-asset-optimizer.php`)**: Deferred scripts (jQuery/WooCommerce/checkout
  handles protected), emoji/embed/jQuery-Migrate removal, cart fragments limited to WooCommerce pages,
  LCP image preload with `fetchpriority`, lazy iframes, resource hints and a *measured* loopback
  report of scripts, styles, inline CSS, asset bytes and images lacking alt text.
- **SEO & Feeds (`class-seo-feeds.php`)**: `Product`/`Offer`/`AggregateOffer`/`BreadcrumbList`/
  `Organization`/`WebSite` JSON-LD that replaces WooCommerce's duplicate graph, visible breadcrumbs,
  robots.txt rules, and Google Merchant (RSS + `g:`), Meta Commerce (CSV) and Bing (TSV) feeds
  generated from live catalog data — variations exported as separate items, out-of-stock kept.

**AI sales layer (A)**
- **AI Hub & Sales Copilot**: A single AI settings screen with provider/model/key handling, usage
  rollup, a connection test, and RFM-driven segments. Modules: AI semantic catalog search
  (`[veltron_ai_search]`), shopping concierge (`[veltron_ai_concierge]`), live chat, copywriter, and
  an RFM engine (`wsp_ai_rfm`) with win-back campaigns and COD risk scoring.

**Growth automation (B)**
- **Flow Builder** (`wsp_flows`, `wsp_flow_runs`, cron `wsp_flows_tick`) with condition/action/wait/end
  nodes evaluated against real order and customer data.
- **1-Click Upsell**, **Dynamic Pricing** (bulk, role, BOGO, cart, scheduled), **A/B Testing** with
  deterministic `crc32` assignment and significance gating, and a **Webhook Hub** (outbound HMAC
  `sha256=`, retries 60/300/1800 s, inbound token endpoint, 200-row log).

**Storefront experience (C)**
- **Header Builder**, **Stories** (12-slide CPT), **Quiz Finder** with lead capture, **Spin & Win**
  (server-side weighted draw), **Size Guide** with ring/bracelet templates and unit conversion,
  **Social Proof** (live viewers, low stock, bestsellers, shipping nudge) and a **Promo Bar** with
  countdown shortcodes and a sticky mobile CTA.

### Fixed
- `Flow_Builder` now fires `wsp_flow_run_completed` on the fall-through completion path too, so
  webhooks see every finished run.
- `AI_RFM` now fires `wsp_rfm_segment_changed` when a customer actually moves segment between scoring
  runs (previous segment kept for 45 days), instead of leaving the Webhook Hub subscription dead.
- Removed duplicate `woocommerce_product_set_stock` / `woocommerce_variation_set_stock` listeners from
  the AI concierge — `AI_Catalog` already registers them.
- Product customizer price guard no longer survives in the cart session (see above).
- Product customizer front-end now reads field prices from `data-price` instead of regex-parsing
  formatted currency text, which broke for non-`€` locales and `,` decimal separators.

### Uninstall
- `uninstall.php` covers every new table (`wsp_credit_ledger`, `wsp_ai_rfm`, `wsp_events`,
  `wsp_flow_runs`), all suite options, the `wsp_wholesale` role, prefix-based options
  (`wsp_quiz_lead_*`, `wsp_spin_*`, `wsp_feed_cache_*`) and the new cron hooks (`wsp_flows_tick`,
  `wsp_preorder_release`).

---

## [7.8.7] — 2026-11-14

### Fixed — Strict Language-Only Popup Isolation (`de` -> German Only) & Natural-Case Countdown Typography
- **Eliminated Cross-Language `de` Leakage via Cookies / Cached `ajaxUrl` / Multi-Domain Routes (`class-popup-studio.php`, `wsp-growth-engine.js`)**:
  - Updated `detectPageLang()` to check `?lang=` -> subdomain (`de.`/`en.`/`fr.`/`fa.`/...) -> URL path prefixes -> non-English `<html lang>` -> server-localized `cfg.lang` **before** reading `pll_language` / `wp-wpml_current_language` cookies, so stale cookies from visiting German pages never trigger `lang = 'de'` campaigns on unprefixed English pages (`cfg.lang === 'en'` + `<html lang="en-US">`).
  - Added `?lang=` query parameter synchronization in `postAjax()` so cached `ajaxUrl?lang=de` values never override the active page's language on `admin-ajax.php`, added `cfg_lang` verification and `pll_home_url()` multi-domain/custom-prefix matching inside `Popup_Studio::resolve_storefront_lang()`, and added a `pageshow` bfcache handler to re-evaluate campaigns when navigating Back/Forward between languages.
- **Natural-Case Countdown Labels (`wsp-growth-engine.css`, `class-popup-studio.php`)**:
  - Removed forced `text-transform: uppercase;` on `.wsp-pop-poster-cd-meta`, `.wsp-pop-cd-lbl`, `.wsp-pop-cd-box small`, and Admin `renderPreview()` so German countdown headers render cleanly as **`Endet in`** (`Tage`, `Std.`, `Min.`, `Sek.`) instead of all-caps `ENDET IN`, and unified `Popup_Studio::i18n()` English (`Days`/`Hours`/`Min`/`Sec`) and Persian (`پایان تخفیف تا`) keys with frontend JS.

---

## [7.8.6] — 2026-11-14

### Fixed & Improved — Complete Smart Countdown Timer & Cart Reservation Localization
- **12-Language Storefront Countdown Engine & Cached-Page Immunity (`class-popup-studio.php`, `wsp-growth-engine.js`, `wsp-growth-engine.css`)**:
  - Expanded `Popup_Studio::i18n()` and `get_all_frontend_i18n_bundles()` to 12 languages (`en, de, fr, fa, ar, es, it, nl, tr, pt, pl, ru`) with explicit, unmistakable countdown unit words (`Days`/`Hours`/`Min`/`Sec`, `Tage`/`Std.`/`Min.`/`Sek.`, `Jours`/`Heures`/`Min`/`Sec`, `روز`/`ساعت`/`دقیقه`/`ثانیه`, `أيام`/`ساعات`/`دقائق`/`ثوانٍ`, etc.) instead of ambiguous single letters.
  - Upgraded `detectPageLang()` and `resolve_storefront_lang()` to inspect `?lang=` query parameters, subfolder/regional paths, multilingual cookies (`pll_language`, `wp-wpml_current_language`), TranslatePress/Weglot globals, and non-English `<html lang>` attributes before accepting `'en'`, while refreshing `POP_I18N` and `AJAX_DETECTED_LANG` from `wsp_get_active_popups` (`detectedLang` + `popupI18n`) and adding a 12-language `CD_FALLBACK_I18N` fallback in `wsp-growth-engine.js`.
  - Widened `.wsp-pop-cd-box` / `.is-luxury` tiles with `white-space: nowrap` and reset `[dir="rtl"]` / `.is-rtl` `letter-spacing: 0` & `text-transform: none` so Persian/Arabic timer titles stay cleanly legible and connected.
- **Cart Reservation Timer & Complete Admin/Preview Translation Catalogs (`class-cart-smart-engine.php`, `class-luxury-cart.php`, `class-popup-studio.php`, `languages/*.po/*.mo`)**:
  - Added 12-language support to `Cart_Smart_Engine::strings()['reserved_msg']`, unlocked `Cart_Smart_Engine::t()` across all dictionary languages, and resolved `$reserve_lang` via `Polylang_Compat::current_lang()` in `.wsp-cart-reserve-bar`.
  - Synced Admin Live Preview across `poster_image`, `rich_card` (4 countdown boxes + `endsIn`), and `announcement_bar` (defaulting `All Languages` preview to `adminHubLang`), and added all 241 Popup Studio / Smart Countdown / Smart Recommendations admin strings into `wsp-elementor-product.pot` and `fa_IR`, `de_DE`, and `fr_FR` `.po`/`.mo` catalogs.

---

## [7.8.5] — 2026-11-14

### Improved — Luxury Above-Box Floating Close Icons
- **Unobstructed Above-Box Close Controls (`wsp-growth-engine.js`, `wsp-growth-engine.css`, `class-popup-studio.php`)**: Moved close icons above the card/poster frame across Popup Studio (`poster_image`, `rich_card`, `custom_elementor` modals and corner slides via `.wsp-pop-close-bar`, `.wsp-pop-poster-wrap`, and `.wsp-pop-card-surface`) and Similar Product Nudges (`.wsp-nudge-popup`, `.wsp-nudge-slide`), replacing `&times;` text with a centered geometric SVG `X` inside frosted glass circular badges with theme-accent border glow, specular rim highlights, light/dark surface contrast adaptation, 90-degree hover rotation, click-through backdrop dismissal on `.wsp-pop-close-bar`, and synced Admin Live Preview rendering.

---

## [7.8.4] — 2026-11-14

### Improved — Smart Single-Dropdown Popup Studio Localization & Polylang Storefront Resolution
- **Zero-Clutter Smart Language Targeting & Auto-Localization (`class-popup-studio.php`, `wsp-growth-engine.js`, `class-smart-recommendations.php`)**: Placed the single **Campaign Language** dropdown cleanly next to Name/Priority (adding zero extra fields or boxes), added compact inline language badges in the campaign table, updated **Test Live** URLs via `Polylang_Compat::home_url_for_lang()`, and updated both Admin Live Preview (`renderPreview()`) and storefront rendering (`popText(k, fallback, c)` + `c.i18n` + `c.isRtl`) so selecting German (`de`), English (`en`), French (`fr`), Persian (`fa`), or Arabic (`ar`) immediately targets that storefront route, switches countdown/button/toast UI copy (`Endet in`, `T`/`Std`/`Min`/`Sek`, `Code kopieren`, `Rabatt anwenden`, `Schließen`), translates linked Elementor templates & WooCommerce products (`translate_post_id(..., $ui_lang)`), and auto-localizes built-in preset copy via `smart_localize_preset_text()` without overwriting custom merchant copy.
- **Uncached AJAX Storefront Language Accuracy (`resolve_storefront_lang()`, `detectPageLang()`)**: Passed explicit client URL + `<html lang>`-derived `page_lang` into `wsp_get_active_popups` and `wsp_popup_apply_coupon` and prioritized URL prefix -> `page_lang` -> live multilingual state -> `Polylang_Compat::get_site_default_lang()` so an admin's personal WordPress profile locale (e.g. `fa`) never leaks onto unprefixed default-language routes (e.g. `https://likadeo.com/` in German).

---

## [7.8.3] — 2026-11-14

### Improved — Luxury Below-Poster Countdown Timer Design
- **Non-Overlapping Poster Countdown Dock (`wsp-growth-engine.js`, `wsp-growth-engine.css`, `class-popup-studio.php`)**: Separated poster artwork into `.wsp-pop-poster-stage` (keeping close button and artwork clean and 100% unobstructed) and moved `.wsp-pop-poster-cd` directly **below** the poster box as a luxury glass/velvet countdown dock featuring a pulsing accent dot, `Endet in` / `Ends in` eyebrow label, theme-accented glowing borders, layered `tabular-nums` digit cards with bottom accent rims and `:` separators (`.wsp-pop-cd-sep`), responsive mobile sizing, and updated Admin Live Preview rendering.

---

## [7.8.2] — 2026-11-14

### Fixed — Popup Studio Live Delivery, Schedule Timezone Clarity, Cache Purging, Polylang Homepage Matching & RTL Admin UI
- **Schedule Timezone Clarity & One-Click Live Activation (`class-popup-studio.php`)**: Replaced ambiguous `Live` badges with accurate `get_campaign_status()` states (`Live`, `Scheduled` with exact countdown + Store Timezone, `Expired`, `Paused`), added a Studio Store Clock bar, added **"Run Now"** and **"Test Live"** table actions, and added **"Start Immediately (Clear)"**, **"Set Store Now"**, **"No End Date"**, an in-builder future-schedule warning banner, and live JS store-time offset checking inside `render_campaign_builder()`.
- **LiteSpeed & Full-Page Cache Flushing (`class-popup-studio.php`)**: Added `purge_store_caches()` inside `save_campaigns()` (plus a manual **"Purge Store Page Cache"** button) dispatching `litespeed_purge_all`, `rocket_clean_domain`, `w3tc_flush_posts`, `wp_cache_clear_cache`, `wpfc_clear_all_cache`, `sg_cachepress_purge_cache`, `Breeze_PurgeCache`, and `wp_cache_flush`, plus `should_load_storefront_runtime()` 24-hour scheduled lookahead so cached storefront pages always load updated popups immediately.
- **Asset Enqueue Decoupling & Polylang Front-Page Matching (`class-smart-recommendations.php`, `class-popup-studio.php`)**: Removed Popup Studio dependency on the `smart_recommendations` feature flag and `is_woocommerce()` early gate; added `is_front_page_context()` (translated `page_on_front`) and `is_matching_home_url()` (`/`, `/de/`, `/en/`, Polylang home URLs) so `Homepage Only` targeting matches cleanly across multilingual routes.
- **Runtime AJAX/JS Hardening, Poster Coupon Click & Updated Session Handling (`wsp-growth-engine.js`, `wsp-growth-engine.css`, `class-popup-studio.php`)**: Added `ob_start()`/`ob_end_clean()` output guards in `ajax_get_active_popups()`, lazy `refreshRuntimeCfg()` + `parseJsonTextSafe()` + fallback `admin-ajax.php` retry, clickable `.wsp-pop-poster-btn` + `.wsp-pop-toast.is-poster-toast` when `poster_image` popups specify a coupon with no CTA URL, tight poster-image modal framing, `updatedAt`-aware dismissal resets on campaign save, and `?wsp_preview_popup=` storefront admin testing.
- **RTL Admin `<select>` Arrow Overlap (`wsp-admin-hub.css`)**: Added `.wsp-hub-wrap.is-hub-ltr` and `.is-hub-rtl` `<select:not([multiple])>` padding and arrow alignment rules so option labels never collide with WordPress RTL dropdown arrows.

---

## [7.8.1] — 2026-11-14

### Fixed — Smart Filter Shop Execution, Dual Price Slider & Query Fallbacks
- **Strict-Mode `executeFilter()` Runtime Fix (`aurashop-frontend.js`)**: Hoisted `auraShopUsedHistory` and `lastSearch` from `bindGlobalEvents()` into the outer IIFE scope so `executeFilter()` no longer throws `ReferenceError: auraShopUsedHistory is not defined` in `'use strict'` mode before sending AJAX/PJAX requests on price slider, facet, search, sort, or pagination interactions.
- **Dual Price Slider & Localized Input Hardening (`aurashop-frontend.js`, `aurashop-frontend.css`)**: Added `parseLocalizedNumber()` (Persian/Arabic digit + thousands-separator normalization), `Enter`-key and debounced numeric box filtering, `input` + `change` slider debouncing, dynamic thumb `z-index` layering so min/max thumbs never trap each other, computed `direction`-aware `.as-range-fill` bar positioning across RTL/LTR, `syncMirrorPriceWraps()` across responsive filter widgets, `popstate` price slider restoration, cross-origin `pushState`/`replaceState` guards, and full-height dual-range track/thumb CSS hit targets.
- **WooCommerce Shortcode & Price Lookup Fallbacks (`class-aurashop-query-engine.php`, `aurashop-frontend.js`)**: Hooked `woocommerce_shortcode_products_query`, applied URL `orderby` inside `hook_woocommerce_product_query()`, added `$wpdb->postmeta` (`_price`, including child variations) fallback inside `get_price_bounds_for_products()` and `get_product_ids_by_price_range()` when `wc_product_meta_lookup` is un-indexed, and added 0-result PJAX container recovery.

---

## [7.8.0] — 2026-11-14

### Added & Fixed — Unified Smart Filter / Showcase Reliability & Multi-Campaign Occasion, Poster & Product Popup Studio
- **Unified Smart Filter & Showcase Reliability (`class-widget-smart-filter.php`, `class-widget-product-archive.php`, `class-aurashop-module.php`, `class-aurashop-i18n.php`, `class-aurashop-query-engine.php`, `class-aurashop-ajax-handler.php`, `class-aurashop-woodmart-bridge.php`, `class-aurashop-showcase-query.php`, `class-template-manager.php`, `class-loop-grid-carousel-widget.php`, `class-widget-product-showcase.php`, `aurashop-frontend.js`, `aurashop-showcase.js`, `aurashop-frontend.css`)**:
  - Unified horizontal quick-tabs bar (`.as-horiz-bar`) and sidebar filter panel with real-time state sync, `quick_tabs_mode` (`single` / `multi`), pointer drag-to-scroll on `.as-horiz-quick-pills`, sticky desktop sidebar toggle, `zero_count_behavior` (`dim` / `hide` / `keep`), `featured` product filter switch & facet counter, `custom_groups` facet counters, inline search clear buttons, and mobile drawer dual Reset + Apply footer.
  - Resolved hidden responsive Elementor widget & stale localized-config issues via `isElementVisible()`, `getPrimaryFilterWidget()`, `getAllFilterWidgets()`, `getAllArchiveWidgets()`, dynamic `getRuntimeConfig()` / `getConfig()`, early+late config localization (`register_assets()` + `wp_enqueue_scripts` priority `98`), and widget-level `data-as-endpoint`/`data-as-rest`/`data-as-nonce` attributes.
  - Hardened AJAX/PJAX reliability with `ob_start()`/`ob_end_clean()` stdout guards, HTTP `res.ok` + JSON validation, automatic REST `/aurashop/v1/filter` fallback, inline retry error banners (`[data-as-retry-filter]`), top progress bars (`.as-filter-progress-bar`), PJAX multi-container loading overlays (`.as-pjax-loader-overlay`), preserved custom-page archive URLs, kept `.wsp-loop-collection` target containers present on zero-match filters, and complete `popstate` URL-to-DOM synchronization.
- **Advanced Occasion, Announcement, Poster & Product Popup Studio (`class-popup-studio.php`, `class-smart-recommendations.php`, `class-admin-hub.php`, `wsp-growth-engine.js`, `wsp-growth-engine.css`)**:
  - Added `Popup_Studio` multi-campaign orchestration alongside Personalized Carousel & Similar Product Nudge (`Smart_Recommendations`), with 9 1-click templates (*Black Friday*, *24h Flash Sale*, *Seasonal Occasion*, *New Collection*, *Welcome Gift*, *Sticky Announcement Bar*, *Desktop + Mobile Visual Poster*, *Exit-Intent Cart Rescue*, *Custom Elementor*), WordPress Media Library Desktop & Mobile poster image pickers, live WooCommerce product search & AJAX Add-to-Cart cards, 1-click coupon copy & auto-apply (including session/cookie queue for empty carts), fixed-date & evergreen countdown timers, 6 behavioral trigger types, granular page/URL/category/audience/device/language targeting, analytics counters, and non-overlapping priority coordination with Similar Product Nudges.

---

## [7.7.0] — 2026-11-14

### Added & Improved — Any-Theme Palette Inheritance, Lighters & Vape Vertical, Gutenberg Block Guard, TranslatePress/Weglot & Global Store Portability
- **Universal Theme Palette Detection & Zero-Config Propagation (`class-environment-detector.php`, `class-industry-presets.php`, `class-setup-wizard.php`, `class-plugin.php`, `veltron-commerce.php`)**:
  - Added `Environment_Detector::detect_site_theme_palette()` & `sync_site_theme_palette_option()` extracting real brand accent, secondary, surface, card background, text, border, and muted colors across **WoodMart, Astra, Kadence, Blocksy, GeneratePress, OceanWP, Flatsome, Storefront, Elementor Global Kit (`__globals__` & custom colors), `theme.json` / `wp_get_global_styles()`, and Customizer `theme_mod`s**.
  - Wired automatic refresh on plugin activation, `switch_theme`, `customize_save_after`, and `elementor/core/files/clear_cache`.
  - Enabled zero-config palette inheritance in `Industry_Presets::get_active_derived_tokens()`, `get_global_palette_css()`, `Checkout_Conversion::get_css_vars_string()`, and `Plugin::maybe_print_global_palette_css()` across WooCommerce Cart/Checkout/Account and `[veltron_*]` / `[aurashop_*]` shortcode pages, alongside Step 2 **"Adopt Website Colors"** + `wsp_auto_theme_palette` toggle in the Magic Setup Wizard.
- **`lighter_vape` Industry Vertical & NLP Spec Extraction (`class-industry-presets.php`, `class-setup-wizard.php`, `class-aurashop-smart-extractor.php`, `class-aurashop-i18n.php`, `class-aurashop-card-renderer.php`, `class-aurashop-module.php`, `class-storefront-builder.php`)**:
  - Added the `lighter_vape` vertical (*Lighters, Vape, Pod Kits & E-Liquids*) with 4 curated palettes (*Titanium Matte*, *Smoked Charcoal Ember*, *Mint Pod Studio*, *Brass Collector Atelier*) and 2 Shop/Archive blueprints (`vape_pod_studio`, `lighter_collector_vault`).
  - Added multilingual NLP extraction + attribute aliases (`INDEX_VERSION` `3.6`) for `nicotine`, `battery_mah`, `resistance`, `puff_count`, `flame_type`, and `eliquid_ratio` with Persian/Arabic digit normalization, 11-language facet/term labels, and monochrome `bolt`/`droplet`/`flame` domain pills.
- **Multilingual, Block Checkout & Store Portability Hardening (`class-polylang-compat.php`, `class-store-benefits.php`, `class-store-benefits-widget.php`, `class-checkout-conversion.php`, `class-auth-studio.php`, `class-aurashop-i18n.php`, `class-widget-home-collections.php`, `aurashop-frontend.js`)**:
  - Added TranslatePress & Weglot runtime language & active-language enumeration in `Polylang_Compat` + `Environment_Detector`.
  - Decoupled `Store_Benefits` and `Store_Benefits_Widget` from `'Likadeo'` / `'likadeo.com'` / `'50 €'` Germany defaults using live `get_bloginfo('name')`, `Environment_Detector::get_free_shipping_min_amount()`, `'en'` fallback + `ar`/`es`/`it`/`nl`/`tr` packs, and safe Shop/Home URL fallbacks.
  - Added Gutenberg WooCommerce Checkout Block (`has_block('woocommerce/checkout')`) protection inside `Checkout_Conversion::is_user_elementor_checkout()`.
  - Expanded `Auth_Studio::get_smart_default_country_code()` international country/locale coverage and changed global fallback from `'+98'` to `'+1'`.
  - Replaced jewelry-assumed generic strings in `AuraShop_I18n` (`search_products` FR) & `Home_Collections` (`de`/`nl`/`pl`), and guarded `aurashop-frontend.js` `popstate` reloads strictly to AuraShop URL parameters / `e.state.aurashop`.

---

## [7.6.7] — 2026-11-14

### Improved — External Borderless Category Arrows, Spacious Cart Typography (No Quick View), Checkout Per-Row Delete & Vector iOS-Safe UI
- **External Borderless Category-Tab Arrows (`class-aurashop-showcase-renderer.php`, `aurashop-showcase.css`)**:
  - Updated `.as-showcase-categories-wrap` (both standalone and `.as-home-sections-widget`) to a clean horizontal flex container (`align-items: center; gap: 6px;`) so prev/next `.as-showcase-cat-scroll` buttons sit completely **outside** `<nav class="as-showcase-categories">` instead of overlapping tabs, and styled them strictly as sleek `20×20` stem-arrow vector icons with transparent backgrounds and zero circular borders or shadows.
- **Cart Quick-View Removal & Legible Editorial Typography (`class-luxury-cart.php`, `class-luxury-cart-widget.php`, `class-cart-smart-engine.php`, `wsp-frontend.css`)**:
  - Removed Cart Quick-View triggers and `.wsp-sp-qv-btn` / item eye buttons from the live cart experience (defaulting `enable_quick_view` and `show_item_quick_view` to `'no'`, defaulting `pairing_card_density` to `'balanced'`), enabled inline variant dropdowns cleanly, and increased typography sizes, thumbnails (`88px` desktop / `74px` mobile), spacing, and Loyalty progress card legibility across Cart.
- **Checkout Order Summary Per-Product Delete Button (`templates/checkout/review-order.php`, `class-checkout-conversion.php`, `wsp-frontend.css`)**:
  - Added localized `'remove_item'` labels across 8 languages, rendered `<button type="button" class="wsp-co-remove-btn">` inside `.wsp-co-sum-actions` for every customer product row on Checkout, wired `remove=1` AJAX cart deletion in `ajax_update_checkout_item_qty()` with live `update_checkout` refresh (and clean empty-cart reload), and upgraded Checkout product row typography.
- **iOS-Safe Monochrome Vector Icons (`class-loyalty-points.php`, `class-gift-wrapping.php`, `class-account-dashboard.php`, `class-aurashop-smart-extractor.php`, `class-aurashop-card-renderer.php`, `class-widget-smart-filter.php`, `class-auth-studio.php`, `class-second-purchase-engine.php`, `class-smart-recommendations.php`, `wsp-growth-engine.js`, `templates/checkout/*`, `class-luxury-showcase-widget.php`, `class-loop-meta-widget.php`)**:
  - Replaced storefront Unicode emojis & toy-prone symbols (`🎁`, `✉️`, `🎉`, `⏱`, `🔥`, `⚖`, `🌱`, `✨`, `★`, `✓`, `▾`, `✦`) across Cart, Checkout, Account Dashboard, Gift Wrapping, Loyalty Badges, Growth Nudges, Auth Studio, Second Purchase cards, Smart Filter ratings, and Domain Pills with crisp monochrome inline `<svg>` icons so iPhones never render Apple Color Emojis for storefront UI icons (preserving the intentional customer review emoji picker in `templates/single-product/tabs.php`).

---

## [7.6.6] — 2026-11-14

### Improved — Desktop Category Tab Mouse Scrolling, No "All Categories" Default & Watches-First Ordering
- **Desktop Mouse Drag, Wheel Horizontal Scroll & Edge Chevrons (`aurashop-showcase.js`, `aurashop-showcase.css`, `aurashop-frontend.css`, `class-aurashop-showcase-renderer.php`)**:
  - Added desktop mouse click-and-drag scrolling (`pointerdown` + `window` `pointermove`/`pointerup` with `> 5px` threshold so normal clicks stay 100% responsive, native `dragstart` blocking, and `is-dragging` `scroll-behavior: auto` override), mouse wheel horizontal translation (LTR & RTL coordinate safe, yielding naturally back to page scroll at start/end boundaries), edge fade masks (`--as-cat-fl` / `--as-cat-fr`), and circular desktop chevron buttons (`.as-showcase-cat-prev` / `.as-showcase-cat-next`) excluded from `.as-btn-reset` flattening.
- **Removed "All Categories" Default Tab & Synchronized Initial Active Tab SSR (`class-aurashop-showcase-renderer.php`, `class-widget-home-collections.php`, `class-widget-product-showcase.php`, `aurashop-showcase.js`)**:
  - Removed the default leading `"All Categories"` tab (replaced with an off-by-default `category_nav_include_all` opt-in in `Home_Collections` and off-by-default `category_nav_show_all` in `Product_Showcase`), pre-highlighted Tab #1 (`.is-active`, `aria-pressed="true"`), filtered the initial SSR query to Tab #1 via `resolve_initial_category_override()`, cached initial SSR slides under `this.activeCategory`, and updated `scheduleInitialPrefetch()` to target the first inactive tab.
- **Multilingual Watches-First Tab Ordering (`class-aurashop-showcase-query.php`, `class-widget-home-collections.php`, `class-widget-product-showcase.php`)**:
  - Added `AuraShop_Showcase_Query::get_watch_category_priority()` and `category_nav_watches_first` (default `'yes'`), keeping Watches (`Uhren`, `Montres`, `Watches`, `ساعت`, plus watch subcategories) pinned at position #1 across all detection/ordering modes and before automatic Sale tab insertion, plus bumped `SUITE_VERSION` to `4.5.6`.

---

## [7.6.5] — 2026-11-14

### Added — Multilingual Store Benefits Showcase Elementor Widget (`wsp_store_benefits`)
- **Dedicated Editorial Store Benefits Widget & Shortcodes (`class-store-benefits.php`, `class-store-benefits-widget.php`, `assets/css/wsp-benefits.css`)**:
  - Built the new Elementor widget (`wsp_store_benefits`) and `[veltron_benefits]` / `[lkd_benefits]` shortcodes styled by default with the Final Site Palette (`#171717` Obsidian Charcoal, `#8A9298` Silver Slate, `#F5F0E8` Ivory, `#FFFFFF` Pure White, `#252525` Ink Text, `#D5D0C7` Soft Beige dividers, `18px` rounded Ivory framing matching `Veltron Home Sections`) alongside optional theme presets (`ivory_silver_soft`, `obsidian_atelier`, `espresso_gold`) and `card`/`band` container frames, while preserving exact `.lkd-benefits` / `.lkd-benefit` semantic DOM structure and vector icons.
  - Added intelligent Polylang / WPML / URL / Elementor-post language detection across German (`de`), French (`fr`), English (`en`), and Persian (`fa`), automatically resolving language-matched destination URLs (`/de/exklusive-vorteile/#lkpd-...` vs `/fr/avantages-exclusifs/#lkpd-...` and optional shipping pages `/de/zahlung-und-versand/` vs `/fr/paiement-et-envoi/`) while keeping all header/CTA/card titles, descriptions, badges, codes, links, and styles fully editable in Elementor.

---

## [7.6.4] — 2026-11-14

### Fixed & Polished — Zero-Jitter Category Tab Hover & Sculpted Carousel Arrow Shadows
- **Eliminated Category Tab Hover Jitter & Geometry Collapse (`aurashop-frontend.css`, `aurashop-showcase.css`, `aurashop-showcase.js`)**:
  - Diagnosed and resolved a CSS specificity collision where `html body .as-archive-widget button.as-btn-reset:hover/:focus/:active` (`0,3,3`) overrode `.as-showcase-category` (`padding: 0`, `border: none`, `min-height: 0`, `font-size/weight: inherit`, `box-shadow: none !important`), causing hovered tabs to shrink under the pointer and jitter continuously.
  - Scoped `.as-archive-widget button.as-btn-reset` using zero-specificity `:where(:not(.as-showcase-category):not(.as-showcase-arrow):not(.as-showcase-dot))`, raised all standalone and Home Collection showcase tab, dot, and arrow selectors strictly above `(0,3,3)`, locked identical tab box geometry (`min-height: 48px` desktop / `42px` mobile, `margin: 0` on thumbnails, GPU `translateZ(0)`, `overflow-y: hidden` with expanded shadow padding on `.as-showcase-categories`) across all interactive states, smoothed the satin-ivory + center hairline hover animation, and tightened `pointerenter` prefetching to match `[data-as-showcase-category]` directly.
- **Sculpted Multi-Layered Shadows on Carousel Prev/Next Arrows (`aurashop-showcase.css`, `class-aurashop-module.php`)**:
  - Freed `.as-showcase-arrow` from `.as-btn-reset` `box-shadow: none !important` suppression and added refined multi-layered ambient + inner top highlight shadows on desktop edge-hover arrows, inline header/bottom buttons, and mobile iPhone header controls, alongside a `SUITE_VERSION` bump to `4.5.5`.

---

## [7.6.3] — 2026-11-14

### Polished — iOS/Mobile Icon Refinement, Silky Carousel Glide, Stable Hover Arrows, Slow Tab Hover & Clean Ivory Footer
- **iPhone / iOS Safari Crisp Vector Sizing (`class-widget-home-collections.php`, `class-widget-product-showcase.php`, `aurashop-showcase.css`)**:
  - Locked explicit `width`/`height`/`max-width` styles and light `1.5` stroke weights on all arrow SVGs, replaced `↗` text glyph in View All with an `11px` crisp SVG arrow, forced `padding: 0; line-height: 0; font-size: 0` on arrow buttons, styled mobile header arrows cleanly (`30px`, border-only minimal circles, `13px` SVGs), and refined mobile product action circles inside Home Sections (`28px` buttons / `13px` icons).
- **Smooth Carousel Glide & Stable Desktop Hover Arrows (`aurashop-showcase.js`, `aurashop-showcase.css`, `class-widget-home-collections.php`)**:
  - Added `.as-showcase-track.is-animating` (`scroll-snap-type: none !important`) and suppressed conflicting scroll listener updates while `requestAnimationFrame` runs `easeInOutCubic` easing, added `smooth` default step (`2` slides desktop / `1` mobile-tablet) and `proximity` default snap, moved desktop edge-hover arrows inside `.as-showcase-shell` (`inset-inline: 14px`) without `!important` transform lock, and added a `140ms` hover exit grace delay so arrows never flicker or vanish unexpectedly.
- **Slow Editorial Tab Hover, Integrated Ivory Pagination & Extra Line Removal (`aurashop-showcase.css`)**:
  - Replaced abrupt tab hover transitions with a silky `.48s–.62s cubic-bezier(0.16, 1, 0.3, 1)` motion curve + center-expanding `::after` hairline accent.
  - Removed the detached tinted footer bar and border lines on `.as-home-section--ivory .as-home-controls-ivory-dock`, placing refined micro-indicators directly inside the bottom of the `#F5F0E8` card, and prevented `.as-home-div-hairline` from rendering a redundant horizontal border immediately beneath Ivory sections.

---

## [7.6.2] — 2026-11-14

### Fixed & Polished — Responsive Arrows, Tab Hover, Editorial Loader, Ivory-Docked Pagination & Mobile Grid Layout
- **Responsive Carousel Arrows (`smart_hover` Default, `class-widget-home-collections.php`, `aurashop-showcase.css`)**:
  - Desktop (`> 768px`) renders edge-positioned `.as-showcase-arrow-desktop` buttons that reveal softly on hover/focus (`opacity: 0 -> 1`).
  - Mobile (`<= 768px`) hides desktop edge arrows and displays `.as-home-nav-mobile-only` (`<` `>`) opposite `View All` inside the same horizontal `.as-home-head-actions--smart` bar (`justify-content: space-between`).
- **Category Tab Hover & Editorial Skeleton Loading (`aurashop-showcase.css`, `aurashop-showcase.js`)**:
  - Replaced clipped `-2px` gold hover jumps on `.as-showcase-category` with smooth ivory/obsidian transitions and subtle thumbnail zoom (`scale(1.07)`).
  - Replaced the heavy blurred popup badge loader with a crisp top progress beam (`.as-sc-loader-bar`), layout-aware carousel/grid skeleton cards (`--as-sc-skel-slide`), zero-shift tab sweep animation (`is-tab-loading::before`), and staggered `is-revealing` card entry.
- **Minimal Pagination & Bestsellers Ivory-Attached Dock (`class-widget-home-collections.php`, `aurashop-showcase.css`)**:
  - Streamlined `.as-showcase-dots` into a clean expanding capsule indicator and added `.as-home-controls-ivory-dock` so Bestsellers pagination attaches seamlessly to the bottom edge of its `#F5F0E8` Warm Ivory container with matching warm tones.
- **Cleaner Default Cards, Better New Arrivals Grid Proportions & Zero Mobile Bottom Whitespace (`class-widget-home-collections.php`, `aurashop-showcase.css`)**:
  - Defaulted `show_category` and `show_rating` to OFF (`''`) and passed them in `$explicit_card` so Dashboard presets never force-enable them unless toggled on in the widget.
  - Tightened mobile 2-column New Arrivals grid gaps (`10px` / `12px`) and card padding (`6px`), added proper screen-reader clipping for `.as-showcase-sr-only`, enforced `min-height: 0; height: auto` across section wrappers, and set `container-type: normal` on mobile grid tracks to eliminate blank trailing vertical space.

---

## [7.6.1] — 2026-11-14

### Improved — Variable Qty Photo Dock, Flush 1.5-Peek Carousel, Sale-First Subcategories & High-Speed Category Loader
- **Restored Photo-Bottom Variable Quantity Stepper (`class-aurashop-card-renderer.php`, `class-aurashop-showcase-renderer.php`, `class-widget-product-showcase.php`, `class-widget-home-collections.php`, `aurashop-frontend.js`, `aurashop-frontend.css`, `aurashop-showcase.css`)**:
  - Removed all `.as-var-atc-inline` and `.as-atc-morph` wrappers beside Add to Cart and restored `.as-card-media .as-var-atc-dock` sliding smoothly from the bottom of the product photo with frosted Liquid Glass styling whenever any variation swatch is selected.
- **Flush 1.5-Slide Peek Carousel, Capsule Pagination & Split/Header Arrows (`class-widget-home-collections.php`, `aurashop-showcase.js`, `aurashop-showcase.css`)**:
  - Added `.as-showcase-has-peek` pre-paint and resize detection so fractional peek carousels (`1.5` mobile / `2.5` tablet on `bestsellers`) extend flush to the clipped container wall without gap artifacts, fixed `[data-as-showcase-pagination]` rendering with animated capsule indicators, and added `bottom_split` (default) and `header` arrow placements.
- **Smart User-Focused Subcategory Curation & `Sale` First (`class-aurashop-showcase-query.php`, `class-aurashop-showcase-renderer.php`)**:
  - Added `best_subcategories`, `smart_user_pick`, SQL sales popularity transient scoring (`as_cat_pop_*`), and automatic `sale`-first sorting plus virtual `'onsale'` tab fallback (`category_nav_inject_sale`, `.is-sale-tab`).
- **High-Speed Category Filter Caching, Prefetch & Skeleton Loading State (`class-aurashop-showcase-query.php`, `class-aurashop-module.php`, `aurashop-showcase.js`, `aurashop-showcase.css`)**:
  - Added server-side 10-minute AJAX payload caching (`as_sc_ax_*`) and fallback thumbnail caching (`as_cat_thumbs_*`), client `categoryCache` + `pointerenter` & idle prefetching, active-tab `.is-tab-loading` spinner, and frosted `.as-showcase-loader-overlay` shimmer cards with localized status label.

---

## [7.6.0] — 2026-11-14

### Added — Multilingual Homepage Merchandising Sections Widget (`aurashop_home_collections`)
- **Drag-and-Drop 3-Section Homepage Merchandising Builder (`includes/suites/aurashop/includes/widgets/class-widget-home-collections.php`)**:
  - Ships ready out of the box with 3 configurable stacked sections — **1. Curated Collections & Categories** (Carousel with luxury photo category filter bar & product counts), **2. Bestsellers (`UNSERE BESTSELLER`)** (Carousel on `#F5F0E8` Warm Ivory surface), and **3. New Arrivals (`NEU EINGETROFFEN`)** (4-column Product Grid on `#FFFFFF`) — each supporting independent `carousel` / `grid` mode switching, custom per-section overrides, and full AuraShop Showcase card, swatch, quick-purchase, badge, and style settings.
  - **Smart Multilingual Headings & Active-Language Controls**: Automatically generates translated eyebrows, titles, subtitles, and View-All labels across 11 languages (`de`, `en`, `fr`, `fa`, `ar`, `it`, `es`, `nl`, `tr`, `pt`, `pl`) plus per-active-language Repeater title/subtitle controls and Polylang/WPML Shop/Category URL resolution.
  - **Scoped LIKADEO Section Palette Preserving Native Product Cards (`aurashop-showcase.css`, `class-widget-home-collections.php`)**: Applies `#171717`, `#8A9298`, `#F5F0E8`, `#FFFFFF`, `#252525`, and `#D5D0C7` via zero-specificity `:where(#uid)` `--as-hm-*` variables strictly to section wrappers, headers, category filter tabs, and slider controls while defaulting cards to `'inherit'` so existing AuraShop product cards and colors remain completely intact.
- **Smart Language-Locked Category & Bestseller Query Enhancements (`class-aurashop-showcase-query.php`, `class-aurashop-showcase-renderer.php`, `class-aurashop-module.php`, `class-admin-hub.php`, `aurashop-showcase.js`, `aurashop-frontend.js`)**:
  - Locked `get_category_nav_items()` strictly to the active visitor language (`lang` + `pll_get_term_language` check), excluded `uncategorized` and translated default categories, added `category_nav_orderby` (`popular_first` / `menu_order` / `name`), added `category_fallback_product_img` product thumbnail fallback for category cards without term thumbnails, added `bestseller_fallback` (`featured_then_latest` / `rating_then_latest`) so Bestseller sections stay populated even before `total_sales` accrues in new languages, and wired `aurashop_home_collections.default` Elementor hooks.

---

## [7.5.4] — 2026-11-14

### Fixed & Changed — Elementor-First Style Precedence, Custom Loop Cards & Luxury Archive Polish
- **True Elementor-First Override Architecture (`class-plugin.php`, `class-industry-presets.php`, `class-aurashop-module.php`, `class-admin-hub.php`, `class-setup-wizard.php`, `class-luxury-cart.php`, `class-luxury-showcase.php`, `class-account-dashboard.php`, `class-auth-studio.php`, `class-smart-recommendations.php`, `templates/single-product/full-product.php`, Widgets)**:
  - Switched `enforce_global` default to `'no'` across `AuraShop_Module`, `Admin_Hub`, `Luxury_Showcase`, and `Setup_Wizard` (in addition to `Luxury_Cart`, `Account_Dashboard`, `Auth_Studio`), and added a one-time v7.5.4 migration (`Plugin::maybe_migrate_elementor_first_mode()`, option `wsp_migrated_elementor_first_754`) that automatically unlocks legacy `enforce_global = 'yes'` sites and upgrades legacy mustard-gold setup defaults (`#B8965A`) to Obsidian Ink (`#181715`) + Champagne Gold (`#C5A059`).
  - Converted root CSS variable emission from high-specificity inline `style="..."` HTML attributes and `!important` button locks to zero-specificity `:where(...)` `<style>` blocks across `Industry_Presets::get_global_palette_css()`, `Plugin::get_global_dashboard_css_overrides()`, `AuraShop_Module::get_scoped_fallback_style_tag()`, `Luxury_Cart`, `Luxury_Showcase_Widget`, `Account_Dashboard`, `Base_Product_Widget`, `full-product.php`, `Smart_Recommendations`, `Auth_Studio`, and `Checkout_Builder_Widget`, ensuring Elementor `{{WRAPPER}}` Style controls always win.
  - Set AuraShop Archive (`card_design`), Smart Filter (`filter_design`), and Showcase (`showcase_style`) widget defaults to `'inherit'` so Dashboard presets apply only when widgets do not explicitly override them, preserved `custom_template` against Dashboard overrides, and passed `$explicit_raw` through `AuraShop_Ajax_Handler::process_filter_payload()` so AJAX filtering never drops widget-level styling.
  - Enabled Elementor CSS compilation in `Loop_Card_Helper` (`get_builder_content_for_display( $template_id, true )`), added editor notice for missing loop templates, expanded Elementor Style controls across Archive/Filter widgets, and standardized all AuraShop widget labels into English `__()`.
- **Luxury Jewelry Storefront Visual Overhaul (`aurashop-frontend.css`, `class-aurashop-card-renderer.php`, `aurashop-frontend.js`, `class-industry-presets.php`, `class-storefront-builder.php`)**:
  - Refined `jewelry_luxury`, `atelier_likadeo`, and `atelier_gold` palettes to `#181715` Obsidian Ink + `#C5A059` Champagne Gold (`#FFFFFF` light `$stage_bg`), switched default `stage_tone` to `'pure_white'` across `Storefront_Builder`, `AuraShop_Card_Renderer`, and `AuraShop_Showcase_Renderer`, and switched `jewelry_crown` / `chic_boutique` defaults to pure white stage + `minimal_outline` badges.
  - Replaced photo-blocking archive variable quantity overlays with a clean footer `.as-var-atc-inline` pill (opened by `syncCardAtc()` only once a complete in-stock variation is chosen), styled showcase `.as-var-atc-dock` as a centered frosted capsule, enforced equal-height stretch grids + aligned horizontal card footers, softened `.as-fp-header`, filter search boxes, `.as-price-pill`, toolbar surfaces, and `820px` tablet / `767px` mobile grid breakpoints.

---

## [7.5.3] — 2026-11-14

### Changed — Cohesive Single-Page Boutique Cart Redesign & Unified Top Strip
- **Streamlined Single-Page Cart by Default (`class-luxury-cart.php`, `class-luxury-cart-widget.php`, `class-setup-wizard.php`, `class-industry-presets.php`)**:
  - Switched default `cart_layout_mode` / `cart_layout` from `fast_2step` to `single_page` so the Cart opens directly with items, shipping, coupons, gift wrapping, and checkout summary in one cohesive view without an unnecessary 2-step wizard (`SCHRITT 1 VON 2`) unless explicitly chosen.
  - Changed `Luxury_Cart_Widget` `cart_layout_mode` default to `'inherit'` (following the Veltron Commerce dashboard), and added a one-time upgrade (`Luxury_Cart::maybe_upgrade_to_single_page()` guarded by `wsp_cart_v753_single_page_sync`) that cleanly upgrades saved `fast_2step` dashboard configs and existing Elementor `_elementor_data` `likadeo_luxury_cart` widgets to `single_page` while clearing `_elementor_css`.
- **Unified Top Status Strip & Anti-Fragmentation UI (`class-luxury-cart.php`, `assets/css/wsp-frontend.css`, `class-storefront-builder.php`)**:
  - Replaced the separate stacked full-width gold/cream Loyalty card, green Free-Shipping card, and Stepper block above `.likadeo-cart-grid` with a single compact, unified `.wsp-cart-unified-bar` strip (`is-dual` side-by-side on desktop with a subtle `1px` divider, `is-single` when only one indicator is active, and seamlessly stacked inside one card on `<= 860px` screens).
  - Neutralized nested card backgrounds/borders inside `.wsp-unified-loyalty` and `.wsp-unified-ship` (including dark `obsidian_vip` theme support), refined `.wsp-cart-top-progress-card` & `.wsp-cart-loyalty-banner` in `wsp-frontend.css`, flattened `.wsp-cart-reserve-bar` into a sleek inline divider row inside `.likadeo-pane-inner`, unified card shadows & spacing across the bag and summary columns, and removed the redundant hero banner above Cart widgets in `Storefront_Builder::build_elementor_data_for_surface('cart')` so cart items and totals appear right above the fold.

---

## [7.5.2] — 2026-11-14

### Fixed — Shop Product Quantity Accuracy, Idempotent AJAX ATC & Card Design Style Switching Integrity
- **Shop Simple & Variable Card Quantity Precision (`aurashop-frontend.js`, `class-aurashop-card-renderer.php`, `class-aurashop-ajax-handler.php`, `wsp-frontend.js`, `class-loop-atc-widget.php`)**:
  - Fixed `triggerAjaxAddToCart()` ignoring `.as-simple-stepper [data-as-ss-val]` and `data-quantity` on simple product cards (which caused entering `3` or any custom quantity to always submit `1`).
  - Added stock-aware `data-max` bounds (`get_max_purchase_quantity()`), bilingual Persian/Arabic digit normalization (`parseStepQty()`), post-ATC stepper reset back to `1`, and `e.stopPropagation()` isolation on all stepper `+`/`-` and ATC controls across AuraShop cards and Loop Builder cards.
  - Added client-side click lock (`dataset.asPending`), single-bind listener guard (`__wspAuraShopBound`), strict final-validation stop (`final: true` prevents fallback retry loops after real stock/validation errors), PHP stdout isolation (`ob_start()`/`ob_end_clean()`), and 15-second `wsp_atc_token` idempotency protection inside `AuraShop_AJAX_Handler::handle_ajax_add_to_cart()`.
- **Shop Card Design & CTA Style Switching Fixes (`aurashop-frontend.css`, `class-aurashop-card-renderer.php`, `class-aurashop-module.php`, `class-industry-presets.php`, `wsp-frontend.css`)**:
  - Resolved CSS specificity collisions where legacy `36px` `.as-card-atc-btn` and `.as-cta-text { display: none !important; }` rules stripped button labels, crushed `cta_style` presets (`gold_foil`, `outline_hairline`, `pill_glass`, `icon_circle`), and turned outline buttons white-on-white.
  - Restored full contrast and layout resilience across every card style (`likadeo_minimal`, `modern_editorial`, `jewelry_crown`, `chic_boutique`, `obsidian_atelier`, `glass_modern`, `grocery_fresh`, `restaurant_bistro`, `menu_row`, `perfume_atelier`, and `as-showcase-widget`), including LTR-locked stepper direction, dark Obsidian Atelier steppers/docks/sale prices, mobile/center-aligned footer wrapping, and `AuraShop_Module::apply_dashboard_overrides()` cascading `card_align` & `simple_qty_stepper` cleanly on preset switch.
- **Shop Page Elementor Editor & Preview Reliability (`class-template-manager.php`, `class-woodmart-compat.php`, `templates/elementor-editor-shell.php`, `class-storefront-builder.php`, `class-aurashop-module.php`, `class-aurashop-query-engine.php`, `class-aurashop-smart-extractor.php`, AuraShop Widgets, `aurashop-frontend.js`)**:
  - Intercepted `?elementor-preview=` for `page` (including `/shop/`), `elementor_library`, and Elementor-built `product` entries directly at `request` (`PHP_INT_MAX`) and `pre_handle_404` (`PHP_INT_MAX`) BEFORE `WP_Query::parse_query()`, `Polylang`, and `WC_Query::pre_get_posts()` can attach product-archive clauses or trigger `404`.
  - Neutralized `WC_Template_Loader::unsupported_theme_init` (`template_redirect`), `WC_Template_Loader::unsupported_theme_shop_content_filter` (`the_content`), `XTS\Modules\Layouts`, WoodMart Shop PJAX (`ajax_shop` / `shop_ajax` / `woodmart_is_shop_archive` / `woodmart_page_title`), and Elementor Pro Theme Builder `single_page` / `product_archive` overrides inside Elementor preview frames.
  - Moved `Template_Manager::protect_elementor_editor_preview()` to `template_redirect:-999` (ahead of `Elementor\Preview::init()` at priority `0`), synced `$GLOBALS['wp_the_query']`, cleared `is_404` + sent `status_header( 200 )`, blocked canonical/Polylang/WC redirects during preview, guarded `aurashop-frontend.js` against `pushState`/`replaceState`/`popstate` reloads inside Elementor previews, and restored `$wsp_restore_preview_loop` right after `get_header()` in `templates/elementor-editor-shell.php`.
  - Normalized `_elementor_template_type` and publish state inside `Storefront_Builder::ensure_page_ready_for_elementor_edit()`, hooked `elementor/preview/enqueue_scripts`, removed `defer` inside Elementor frames, added immediate + `elementor/frontend/init` JS hook registration, guarded `AuraShop_Query_Engine` / `AuraShop_Smart_Extractor`, and wrapped AuraShop widget `render()` methods in `try / catch ( \Throwable )` + `wp_reset_postdata()`.
- **Button Loading Spinners & Single-Product Gift Drawer Default Collapse (`aurashop-frontend.css`, `aurashop-showcase.css`, `wsp-frontend.css`, `wsp-frontend.js`, `class-loop-atc-widget.php`, `class-luxury-showcase.php`, `class-gift-wrapping.php`)**:
  - Removed the `transform: scale(1) !important;` override on `.as-atc-spinner svg` inside `aurashop-frontend.css` that froze `@keyframes asSpin` rotation, enforced `0% -> 100%` spin keyframes with `transform-origin: center center !important; will-change: transform;`, exempted `.as-spin-svg` and `.as-luxury-spinner` from `prefers-reduced-motion` duration clamps in `aurashop-showcase.css`, and added `.wsp-btn-spinner` markup + spin CSS to `Loop_Atc_Widget` and `wsp-frontend.css`.
  - Added `.wsp-gift-wrap-box .wsp-gift-drawer[hidden], .wsp-gift-wrap-box:not(.is-active) .wsp-gift-drawer { display: none !important; }` in `wsp-frontend.css`, added `autocomplete="off"` + `data-default-expanded` in `Gift_Wrapping::render_product_selector()`, and ran `initGiftWrapping( $container )` on DOM ready inside `bootScope()` so the Gift Wrapping & Greeting Card drawer starts cleanly collapsed by default across every theme and browser cache state.

---

## [7.5.1] — 2026-11-14

### Added — Enterprise Profit Intelligence, Cost of Goods (COGS), Ad Spend ROAS/POAS & WooCommerce Analytics Studio
- **True Store P&L, COGS & Accounting Engine (`includes/class-revenue-attribution.php`, `includes/class-admin-hub.php`)**:
  - Added per-product and per-variation **Cost of Goods (`_veltron_cogs`)** fields inside the WooCommerce Product Editor with a real-time JS **Margin %, Markup %, Unit Profit & Break-Even Max Discount** calculator, plus seamless zero-migration read fallback for `_wc_cog_cost`, `_alg_wc_cog_cost`, and parent product costs.
  - Added automatic historical order-item COGS snapshots (`_veltron_item_cogs`) on checkout/paid hooks, an order-level **Net Profit / Margin** column across both **HPOS (`woocommerce_shop_order_list_table_columns`)** and **Legacy Orders**, and a **Veltron Profit, COGS & Margin Breakdown** side meta box.
  - Built a 5-tab Profit & ROI Studio (`wsp-roi-analytics`) featuring:
    1. **Executive P&L & Funnel ROI**: period comparison (`Today` / `7d` / `30d` / `90d` / `YTD` / `All` / `Custom`), 8 KPI cards with deltas, interactive offline **SVG Daily Revenue/COGS/Net Profit chart**, complete P&L Accounting Waterfall (Gross → Discounts → Refunds → Net ex-Tax → COGS → Actual Shipping → Gateway Fees → Packaging → Ad Spend → True Net Profit), Break-Even ROAS, MER, POAS, and Veltron Module Attribution ROI.
    2. **Products, Categories, Coupons & Stock Valuation**: live Inventory Capital & Potential Profit valuation, product profitability matrix (*Star / Cash Cow*, *Healthy Margin*, *Thin Margin*, *Loss Maker*, *Missing COGS*), category margin breakdown, and coupon net-profit impact.
    3. **Live Inline COGS Manager & Bulk Cost Rules**: instant AJAX inline cost editing for simple products & variations, category `% of Regular Price` bulk rules, Catalog COGS CSV Export/Import (`product_id` or `sku`), and 1-Click Historical Order Cost Backfill.
    4. **Customer Intelligence, CLV & RFM Segments**: New vs. Returning revenue split, Repeat Purchase Rate, CAC, Mean Period LTV, and RFM segmentation (*VIP Champion*, *Loyal Repeater*, *Recent Buyer*, *At-Risk*).
    5. **Ad Spend Ledger & Accounting Rules**: dedicated `wsp_ad_spend_ledger` SQL table tracking paid channels (`google_ads`, `meta_ads`, `tiktok_ads`, etc.), plus configurable payment gateway `% + fixed` fees, packaging cost/order, actual shipping cost modes, VAT tax exclusion, and full **Orders P&L Accounting CSV Export**.
  - Fixed `Admin_Hub` missing `echo` on `Revenue_Attribution::render_dashboard_roi_banner()` so the live 30-day Store Net Profit & Attribution hero card displays directly at the top of the Veltron Overview.
  - Added full UTF-8 `.pot` / `.po` / `.mo` translations across `fa_IR`, `de_DE`, and `fr_FR`.

### Fixed — Cart Stray Background Frame & Shop/Archive Tablet Layout Collapse
- **Cart Unwanted Background/Container Removal (`includes/class-luxury-cart.php`, `includes/class-industry-presets.php`, `includes/class-setup-wizard.php`)**:
  - Prevented light surface palette presets from injecting `--lk-bg` tint frames around `.likadeo-cart-root`, and added luminance-aware suppression (`Industry_Presets::hex_luminance()`, `.wsp-has-dark-cart-bg`) so light-theme Cart pages render transparently on the page canvas without an unintended cream/beige box frame.
- **Shop & Category Smart Tablet Responsiveness (`includes/class-storefront-builder.php`, `includes/suites/aurashop/class-aurashop-module.php`, `includes/suites/aurashop/includes/class-aurashop-card-renderer.php`, `includes/suites/aurashop/assets/css/aurashop-frontend.css`, `includes/suites/aurashop/assets/js/aurashop-frontend.js`)**:
  - Bumped `AuraShop_Module::SUITE_VERSION` to `'4.5.4'` and added `flex_direction_tablet => 'column'`, `flex_wrap_tablet => 'wrap'`, and `100%` tablet/mobile column widths inside `Storefront_Builder::wrap_shop_archive_layout()`.
  - Added zero-CLS `:has()` CSS media queries plus JS `syncTabletResponsiveLayout()` fallback at `<= 1024px` to collapse empty off-canvas filter sidebar columns and expand the product archive grid to 100% width, paired with 2-column responsive tablet grids (`<= 820px`) and `white-space: nowrap` toolbar formatting eliminating `Anzeigen :` line-wrapping.

---

## [7.5.0] — 2026-11-14

### Added & Upgraded — Multi-Section Elementor Storefront Blueprints, Luxury Card Presets, Jewelry Extraction & WCAG 2.1 Global Palette Sync
- **Curated Industry & Luxury Palette Engine (`includes/class-industry-presets.php`, `includes/class-plugin.php`)**:
  - Expanded `jewelry_luxury` to 8 curated luxury palettes (`atelier_likadeo`, `atelier_gold`, `cartier_crimson`, `royal_emerald`, `tiffany_celadon`, `imperial_sapphire`, `obsidian_diamond`, `rose_blush`) and added enriched light & dark variants across Fragrance (`oud_obsidian`), Grocery, Restaurant, and Modern (`midnight_studio`).
  - Added 12 industry-tailored multi-section Elementor page blueprints (`get_page_style_presets()`, `get_page_style()`) and 10 curated product card presets (`get_card_design_presets()`).
  - Built a WCAG 2.1 relative-luminance & contrast derivation engine (`derive_palette_tokens()`, `contrast_ratio()`, `pick_contrast_ink()`, `best_text_contrast()`, `get_active_derived_tokens()`, `get_global_palette_css()`) automatically emitted in `<head>` via `Plugin::maybe_print_global_palette_css()` & `print_global_palette_css_once()`, propagating `--wsp-pal-*`, `--wsp-*`, `--as-*`, and `--lk-*` contrast-safe tokens across every surface.
- **Luxury Card Designs, Jewelry Domain Pills, Showcase & Loop Builder (`includes/suites/aurashop/*`, `includes/widgets/loop/*`, `includes/class-luxury-showcase.php`, `assets/css/wsp-frontend.css`)**:
  - Added 4 luxury card & showcase modes (`jewelry_crown`, `chic_boutique`, `obsidian_atelier`, `glass_modern`) with gold hairline frames, dark velvet spotlight stages (`champagne_glow`, `obsidian_spotlight`), `REF. <SKU>` lines, stock labels, and couture hover/CTA/badge/swatch/shadow/color Elementor controls across `AuraShop_Card_Renderer`, `AuraShop_Showcase_Renderer`, `AuraShop_Widget_Product_Archive`, `AuraShop_Widget_Product_Showcase`, and `AuraShop_Module`.
  - Added `jewelry_luxury` priority facet ordering and `_wsp_karat`/`purity`/`_wsp_gemstone`/`_wsp_case_size`/`_wsp_weight` domain pills in `AuraShop_Smart_Extractor::get_product_domain_pills()`, and fixed `Loop_Meta_Widget` to pass `$product->get_id()`.
  - Added 5 `card_preset` skins (`minimal`, `jewelry_crown`, `chic_boutique`, `obsidian_vault`, `glass_modern`) and style variables to `Loop_Grid_Carousel_Widget` + `wsp-frontend.css`, and synced `Luxury_Showcase` (`--lk-*` tokens) while keeping `.is-overlay` glass actions intact on `cameo`/`maison` cards.
- **Multi-Section Elementor Page Builder, Magic Wizard & Downstream WCAG Sync (`includes/class-storefront-builder.php`, `includes/class-template-manager.php`, `includes/class-setup-wizard.php`, `includes/class-luxury-cart.php`, `includes/class-checkout-conversion.php`, `includes/class-account-dashboard.php`, `assets/css/wsp-admin-hub.css`)**:
  - Upgraded `Storefront_Builder::build_elementor_data_for_surface()` across all 5 WooCommerce surfaces (`shop_archive`, `single_product`, `cart`, `checkout`, `my_account`) to generate ready-made multi-section Elementor Container (or Section/Column fallback) layouts with editorial hero banners, 4-pillar trust strips (`.wsp-sf-trust-strip`), curated `aurashop_product_showcase` carousels, smart filter + grid sections, and automatic dark-surface adaptation.
  - Upgraded `Setup_Wizard` Steps 1–4 with interactive multi-section `wiz_page_style` blueprint selector, `wiz_card_design`/hover/CTA/SKU controls, 8 luxury jewelry palettes, real-time WCAG contrast readout (`Text` & `Button` AA/AAA ratios), multi-style `create_starter_loop_template()`, `wiz_force_rebuild`, and optional `Auth_Studio` accent sync.
  - Added `page_style` persistence, new card preset dropdowns, and 1-click **Force Rebuild All 5 Pages** (`wsp_tm_force`, `wsp_tm_style`) to `Template_Manager`, and enforced contrast-safe button/canvas tokens in `Luxury_Cart` (`--lk-btn-text`), `Checkout_Conversion` (`best_text_contrast`), and `Account_Dashboard` (`--wsp-acc-canvas`/`--wsp-acc-surface`/`--wsp-acc-border`).

### Fixed & Refined — Shop Carousel Opt-In Widget, Filter Overflow Containment, Live Stability Hotfixes & Automatic Preset/Color Synchronization
- **Hotfix — Palette Sync `TypeError`, Filter Design 3 Search Clipping, Single-Product Double ATC / FBT Integrity & Strict Review Pre-Approval (`includes/class-industry-presets.php`, `includes/class-setup-wizard.php`, `includes/class-storefront-builder.php`, `includes/suites/aurashop/*`, `assets/js/wsp-frontend.js`, `includes/class-ajax-handler.php`, `includes/class-woodmart-compat.php`, `includes/class-dynamic-bundles.php`, `includes/class-plugin.php`, `includes/class-admin-reviews-dashboard.php`, `includes/widgets/class-full-product-widget.php`)**:
  - Fixed `Storefront_Builder::sync_surface_widget_palette()` argument order in `Industry_Presets::apply_surface_palette_sync()` and `Setup_Wizard::apply_wizard_settings()`, and made `sync_surface_widget_palette()` defensively normalize arguments so mismatched/legacy callers never raise a PHP `TypeError`.
  - Bumped `AuraShop_Module::SUITE_VERSION` to `'4.5.3'` with `filemtime()` cache-busting on all AuraShop CSS/JS handles and added high-specificity `html body .as-filter-widget` / `.as-filter-portal` flex sizing (`min-width: 0`, `min-inline-size: 0`, `max-width: 100%`, `box-sizing: border-box !important`, `overflow-x: clip !important`, RTL padding guards) so `as-filter-design_3` search inputs never clip on desktop or mobile.
  - Eliminated single-product double Add-to-Cart submissions via a document capture-phase click/submit isolator (`__wspAtcCaptureBound`), `.off('.wspAtc')`/`.off('.wspSticky')` idempotent bindings, timed submit lock, server-side `wsp_atc_token` transient deduplication (`Ajax_Handler::handle_add_to_cart`), and WoodMart `single_ajax_add_to_cart` option suppression (`Woodmart_Compat`).
  - Hardened `Dynamic_Bundles` Frequently Bought Together (FBT): added `.wsp-fbt-btn:disabled` styling, strict companion whitelist (`allowed_companion_ids`) & Polylang main-translation exclusion, live variable main-product `found_variation` price/variation forwarding, automatic deduplication upgrading 1 existing cart unit of the main product into the bundle instead of creating duplicates, `woocommerce_cart_item_price` discounted unit formatting, and full `fragments` + `cart_hash` AJAX return.
  - Enforced strict product review moderation by default (`Plugin::OPTION_REQUIRE_REVIEW_APPROVAL` defaulting to `'yes'`): forces newly submitted product reviews to `'0'` (`hold`) via `pre_comment_approved` and `Ajax_Handler::handle_submit_review()`, strips `include_unapproved` across `pre_get_comments` / `comments_template_query_args` / `woocommerce_product_review_list_args`, gates `Plugin::render_review_item_html()` and `get_product_reviews_data()` strictly to approved (`'1'`) reviews, sets `Full_Product_Widget` `review_moderation_mode` default to `'always_moderate'`, and adds a 1-click **Strict Pre-Approval** toggle + `wc_delete_product_transients()` cache clear inside **Reviews & Media**.
- **Opt-In Personalized Carousel Widget (`includes/class-smart-recommendations.php`, `includes/widgets/class-personalized-carousel-widget.php`, `assets/css/wsp-growth-engine.css`, `assets/js/wsp-growth-engine.js`)**:
  - Removed automatic shop archive injection (`woodmart_before_shop_content` / `AuraShop_Widget_Product_Archive`) so Elementor shop pages remain cleanly controlled by the user's widgets (`archive_carousel_enabled` defaults to `'no'`).
  - Converted the Personalized Recommendations Carousel into an opt-in Elementor Shop widget (`wsp_personalized_carousel` in the `aurashop-suite` panel) & shortcode `[veltron_personalized_carousel]`, upgraded with **6 luxury/modern styles** (`luxury_atelier`, `obsidian_vault`, `modern_glass`, `minimal_editorial`, `gallery_showcase`, `compact_boutique`), **8 palettes** (including `auto_sync`), responsive columns, aspect ratios, discount/rating/wishlist toggles, and AJAX Add-to-Cart pills.
- **Smart Filter Overflow Containment & AuraShop CSS Tokens (`includes/suites/aurashop/assets/css/aurashop-frontend.css`, `includes/suites/aurashop/assets/css/aurashop-showcase.css`, `class-widget-product-archive.php`, `class-aurashop-ajax-handler.php`)**:
  - Fixed horizontal search & price input overflow inside Smart Filter `design_3` glass cards and all filter panels (`box-sizing: border-box !important; max-width: 100% !important; min-width: 0 !important;`).
  - Converted `design_1`/`design_3`–`design_6`, `.as-btn-pill`, vertical cards, and `aurashop-showcase.css` from hardcoded hex values to `--as-*` CSS custom properties, and applied `AuraShop_Module::apply_dashboard_overrides()` consistently across initial archive render and AJAX filter pagination.
- **1-Click Ready-Made Surface Styles & Automatic Palette Sync (`includes/class-industry-presets.php`, `includes/class-storefront-builder.php`, `includes/class-admin-hub.php`, `includes/suites/aurashop/class-aurashop-module.php`, `includes/class-luxury-cart.php`, `includes/class-checkout-conversion.php`, `includes/class-account-dashboard.php`, `includes/class-template-manager.php`, `includes/class-setup-wizard.php`, `includes/class-plugin.php`)**:
  - Added dedicated per-surface Ready-Made Styles (`get_surface_page_styles()`, `resolve_palette_for_preset()`, `apply_surface_palette_sync()`) and interactive visual style-picker cards across Single Product, Shop & Archive, Cart, Checkout, Account Lounge, and Page Takeover.
  - Changing any preset or style card automatically updates matching colors/radii on save and recursively synchronizes saved Elementor widget palettes (`Storefront_Builder::sync_surface_widget_palette()`) while flushing Elementor post CSS caches for immediate storefront reflection.

---

## [7.4.0] — 2026-11-20

### Added — Theme-Agnostic Auth Studio (Login, Register, SMS OTP, Email OTP, Email Verification & Google OAuth 2.0)
- **Complete Auth Studio Engine (`includes/class-auth-studio.php`, `includes/widgets/class-auth-studio-widget.php`, `templates/myaccount/form-login.php`, `assets/css/wsp-auth-studio.css`, `assets/js/wsp-auth-studio.js`)**:
  - Built a standalone, theme-independent authentication system (`Auth_Studio`) featuring **Password Login**, **Password Registration**, **Inline AJAX Password Reset**, **Passwordless SMS OTP** (Kavenegar Lookup/Verify, IPPanel Pattern, MelliPayamak Shared BodyId, Twilio, WP SMS/PWooSMS/Digits, and inherited `Loyalty_Notifications::send_sms()` drivers), **Passwordless Email OTP**, **Toggleable Email Verification** (both 6-digit code & 1-click verification link), and **Google OAuth 2.0** sign-in.
  - Added 4 luxury visual presets (`atelier_split`, `noir_card`, `glass_minimal`, `editorial_tabs`), refined Desktop/Laptop Split Architecture (`1080px` gallery width, glassmorphic perk cards, SSL trust footer, SVG method icons, 2-column registration grid), logical RTL/LTR styles (`wsp-auth-studio.css`), Zero-FOUC `<head>` inline-CSS caching & early enqueue (`maybe_print_head_css()`, `should_preload_auth_assets()`, deferred JS, skipped guest store CSS payload in `Account_Dashboard` / `Plugin`, explicit SVG dimensions, automatic `myaccount/form-login.php` template filter), Persian/Arabic digit normalization, scoped tab & OTP digit UX (`wsp-auth-studio.js`), browser-autofill-safe anti-bot honeypot (`wsp_hp_guard` with `readonly` + `data-lpignore`), hourly rate-limiting, role/account safety guards, live Google OAuth launcher (`/?wsp_auth_go=google`) with RFC 3986 `http_build_query`, language-neutral `Redirect URI`, 1-click Copy Redirect URI + client-side Google JSON (`client_secret_*.json`) Importer & Redirect-URI Validator, Chrome Password-Manager Autofill protection (`-webkit-text-security:disc`) + `.apps.googleusercontent.com` Client ID validation/sanitization preventing `Error 401: invalid_client`, explicit Google error reporting, and 4-language built-in copy (`en`, `fa`, `de`, `fr`) with admin overrides.
  - Upgraded the Account Dashboard product spotlight card (`Second_Purchase_Engine::render_account_second_purchase_card()` with isolated `.wsp-sp-spotlight` class in `assets/css/wsp-growth-engine.css`) into a prominent gallery showcase with `148px` framed product media, sale discount badge, live stock pill, and prominent CTA button, and completed `fa_IR` Admin Hub translations cleanly without UTF-8 Mojibake.
  - Integrated Auth Studio directly into **Account & Auth Builder** (`Account_Dashboard` subtab `auth`), **Elementor Widget Catalog** (`wsp_auth_studio` supporting both full inline cards and theme-agnostic `trigger` header buttons), **WooCommerce Guest My Account (`templates/myaccount/form-login.php`)**, optional **Smart Modal Header Trigger Bridge** (`[veltron_auth]`, `[veltron_auth_trigger]`), optional dedicated Elementor Sign-In Page creation, live SMS/Email test buttons, and **Loyalty Points Registration Source Attribution** (`wsp_auth_source`: `veltron_sms_otp`, `veltron_email_otp`, `veltron_google`, `veltron_auth`).

### Fixed & Upgraded — Elementor Cart Editor Compatibility, Safe Multilingual Page Provisioning, FBT Defaults & Universal Theme Polish
- **Elementor Multilingual Cart & Editor Persistence (`includes/class-luxury-cart.php`, `includes/widgets/class-luxury-cart-widget.php`, `includes/class-account-dashboard.php`, `includes/class-template-manager.php`, `includes/class-storefront-builder.php`)**:
  - Fixed `"WooCommerce is not active."` errors when editing German (`DE`) and other translated WooCommerce Cart pages in Elementor by allowing `Luxury_Cart::ensure_cart()` during `Plugin::is_elementor_editor()` and REST requests, falling back cleanly to live demo preview (`$demo = true`) inside Elementor when cart sessions are uninitialized or empty.
  - Changed `enforce_global` default from `'yes'` to `'no'` in both `Luxury_Cart` and `Account_Dashboard` so merchant customizations saved inside Elementor widgets always apply without being silently overwritten by dashboard defaults.
  - Added `Template_Manager` quick action `open_surface_el` + `Storefront_Builder::ensure_page_ready_for_elementor_edit()` so opening any Polylang/WPML translated Cart/Checkout/Account/Shop page (e.g., `Edit FA ↗`, `Edit DE ↗`) safely injects its Elementor widget only when blank or unbuilt while leaving already-customized Elementor layouts untouched.
  - Guarded `Template_Manager::maybe_replace_inline_surface_content()` empty-Cart fallback with `! self::$protecting_elementor && ! Plugin::is_elementor_editor()`, and corrected widget catalog slugs in `Admin_Hub::render_surface_widgets_card()` (`likadeo_luxury_cart`, `wsp_checkout_builder`, `likadeo_account_dashboard`, `wsp_auth_studio`).
- **Dynamic FBT Companion Bundles Unchecked by Default (`includes/class-dynamic-bundles.php`)**:
  - Disabled pre-selection of complementary products (`! $is_m`) by default (`fbt_preselect_companions => 'no'`) so shoppers actively opt in to recommended add-on items, updating initial raw/net/savings display and live JavaScript price toggling cleanly when fewer than 2 items are selected.
- **Global Shop/Archive Shipping-Zone Debug Notice Suppression & Theme-Agnostic UI Labels (`includes/class-woodmart-compat.php`, `includes/class-template-manager.php`, `includes/widgets/class-full-product-widget.php`, `includes/widgets/modular/*`, `includes/class-checkout-conversion.php`, `includes/class-luxury-cart.php`, `includes/class-loyalty-points.php`, `includes/class-luxury-showcase.php`)**:
  - Extended `Woodmart_Compat::suppress_geo_debug_notices()`, `suppress_shop_geo_zone_boxes()`, and `is_geo_debug_notice()` across Shop, Product Taxonomy Archives, Single Product, Cart, and Checkout whenever `hide_geolocation_notices` is active (even when Page Takeover is OFF), suppressing lingering WooCommerce/WoodMart `"zone"` / shipping-progress / geolocation banners.
  - Standardized widget titles, admin controls, and deployment cards across all themes (`Theme Layout`, `Veltron Full WooCommerce Product`, `Active Theme Compatibility`) while keeping conditional WoodMart compatibility bypasses intact when WoodMart is active.

---

## [7.3.0] — 2026-11-19

### Fixed & Upgraded — Theme-Agnostic Elementor `the_content()` Protection, Storefront Builders Consolidation & Loyalty Points Holders Deletion
- **Elementor `the_content` Missing Content Area Fix, Multilingual WC Sync & Theme-Agnostic Compatibility (`templates/elementor-editor-shell.php`, `templates/takeover-canvas.php`, `includes/class-template-manager.php`, `includes/class-storefront-builder.php`, `includes/class-loyalty-points.php`)**:
  - Added dedicated `templates/elementor-editor-shell.php` supporting Classic WordPress themes, WordPress Block/FSE themes (`wp_is_block_theme()`), and `elementor_canvas`, guaranteeing `the_content()` runs inside WordPress's main loop (`while ( have_posts() ) { the_post(); the_content(); }`) when editing Storefront pages (Shop, Cart, Checkout, My Account, Single Product, and Elementor Library templates).
  - Hardened `Template_Manager::maybe_suppress_competing_layout_queries()`, `protect_elementor_editor_preview()`, `strip_competing_template_hooks()`, and `maybe_override_template()` to suppress competing `woodmart_layout` queries/hooks, restore singular page `WP_Query` on WooCommerce Shop/Storefront pages across all Polylang & WPML translations (`get_all_wc_page_ids_multilingual()`), neutralize narrow/sidebar theme columns (`print_elementor_editor_shell_css()`), and guard `Loyalty_Points::maybe_prepend_cart_top_progress_bar()` with `Plugin::is_elementor_editor()`.
  - Extended `Storefront_Builder` (`get_multilingual_pages()`, `sync_single_wc_page_post()`, `lang_edit_links`) so Elementor provisioning automatically builds and synchronizes every Polylang/WPML translation of Shop, Cart, Checkout, and My Account pages, and updated `templates/takeover-canvas.php` + `Template_Manager::print_takeover_layout_css_once()` for clean full-width layout across Astra, Storefront, Kadence, Hello Elementor, Block/FSE, and WoodMart.
- **Page-Centric Storefront Builders Consolidation (`includes/class-admin-hub.php`, `includes/suites/aurashop/class-aurashop-module.php`, `includes/class-dynamic-bundles.php`, `includes/class-luxury-showcase.php`, `includes/class-luxury-cart.php`, `includes/class-checkout-conversion.php`, `includes/class-account-dashboard.php`, `assets/css/wsp-admin-hub.css`)**:
  - Consolidated `Storefront Builders` navigation (`Admin_Hub::get_nav_categories()`) cleanly around the 5 core storefront pages: **Single Product Builder** (`wsp-product-design` with integrated tabs for *Product Page Design & Elements*, *Bulk Pricing & FBT Bundles*, and *Single Product Elementor Widgets & Shortcodes*), **Shop & Archive Builder** (`wsp-smart-suite` with tabs for *Shop & Filter Settings*, *Smart Spec Indexer & Caches*, *Product Showcase Cards*, and *Shop, Filter & Loop Widgets*), **Cart Builder** (`wsp-luxury-cart`), **Checkout & Thank-You Builder** (`wsp-checkout-bump`), and **Account Builder** (`wsp-account-dashboard`), while moving **Smart Recs & Nudge** (`wsp-recommendations`) cleanly under **Loyalty, Growth & Retention**.
  - Added unified `Admin_Hub::render_surface_builder_bar()` (live Takeover status pill, WC page linkage, 1-click Build & Activate in Elementor, multilingual Edit in Elementor buttons, Open Live Page, and Takeover Settings shortcut) and `Admin_Hub::render_surface_widgets_card()` (live Elementor widget toggles synced with Dashboard + copyable shortcodes) across every Storefront Builder screen, preserving legacy routes (`wsp-bundles-pricing`, `wsp-luxury-showcase`) with `wsp_return_page` seamless save redirects.
- **Loyalty Points Holders Single & Bulk Deletion (`includes/class-loyalty-points.php`, `assets/css/wsp-admin-hub.css`)**:
  - Added `Loyalty_Points::delete_holder_loyalty_data()`, `delete_single_holder` and `delete_selected_holders` handlers in `handle_admin_bulk_action()`, per-row selection checkboxes (`form="wsp-holders-bulk-form"` avoiding nested `<form>` collisions), a multi-select bulk deletion bar (`.wsp-holder-bulk-bar`), and per-row **Delete** buttons (`data-wsp-delete-holder`) on the **Points Holders (Awarded)** tab to cleanly clear a member's ledger rows, loyalty balance/lifetime/tier/birthday/referral metadata, and unredeemed loyalty vouchers while leaving their WordPress user account intact.

### Fixed & Upgraded — AuraShop Mobile Filter Drawer Framing, Body Portal & Scroll Unification
- **Body Portal & Stacking-Context Isolation (`includes/suites/aurashop/assets/js/aurashop-frontend.js`)**:
  - Added `mountFilterDrawerPortal()` / `unmountFilterDrawerPortal()` (plus `getPrimaryFilterWidget()`, `getFilterRoots()`, `getFilterPanelRoot()`, and synced `syncMirrorInputs()` / `removeSingleChip()` / `executeFilter()` helpers) so opening the Smart Filter off-canvas drawer safely moves `.as-drawer-backdrop` and `.as-filter-panel` into a direct `document.body` `.as-filter-portal` host (matching Quick View's portal pattern), preventing Elementor animations/transforms, `.wsp-shop-takeover-sidebar`, or WoodMart wrappers from clipping `position: fixed`, exposing underlying white backgrounds, or letting floating chat buttons overlap `Filter anwenden`.
- **Clean Slide-Over Drawer Geometry, Zero Corner Bleed & Unified Scroll (`includes/suites/aurashop/assets/css/aurashop-frontend.css`, `assets/css/wsp-frontend.css`)**:
  - Eliminated exposed white corner triangles behind `.as-filter-design_1 .as-fp-header` (`border-radius: 0 !important;` inside `overflow: hidden !important;` `.as-filter-panel` with crisp `0 20px 20px 0` / RTL `20px 0 0 20px` outer rounding, `min(344px, 86vw)` mobile sheet width, `100dvh` height, `env(safe-area-inset-*)` padding, and `z-index: 2147483010`).
  - Removed nested per-group `.as-fi-list` (`max-height: 260px`) scroll trapping inside mobile/portaled drawers (`max-height: none !important; overflow-y: visible !important;`) so swatches and attribute options never clip mid-row, neutralized Design 3/Design 6 nested card framing inside mobile/portaled drawers, refined `.as-price-slider-wrap` / `.as-price-field` spacing so price sliders never clip or stretch, hid `.as-mobile-float-trigger` while the drawer is open, and aligned `.wsp-shop-takeover-sidebar` mobile stacking breakpoint to `<= 1024px`.

### Fixed — Guaranteed Luxury Thank-You Page Override & Duplicate Table Elimination (`order-received`)
- **Thank-You Page Template Takeover & Elementor/WoodMart Endpoint Guard (`includes/class-template-manager.php`, `includes/class-checkout-conversion.php`)**:
  - Removed the blocking `! self::is_custom_elementor_surface( 'checkout' )` condition from `Template_Manager::filter_woocommerce_locate_template()` for `checkout/thankyou.php` and `checkout/form-pay.php`, and raised `woocommerce_locate_template` / `wc_get_template` filter priorities to `PHP_INT_MAX` with late `wp` (`PHP_INT_MAX`) hook stripping on `XTS\Modules\Layouts` so Elementor Checkout templates and WoodMart `thank_you_page` layouts can never hijack `order-received` or `order-pay`.
  - Added `Template_Manager::is_active_checkout_endpoint_studio()` and `render_checkout_endpoint_studio()` so `order-received` and `order-pay` always render inside the theme header/footer with a single clean `[woocommerce_checkout]` pass (even when Storefront Builder Checkout mode is `'off'`, `'canvas'`, or `'elementor_template'` with duplicate desktop/mobile Elementor checkout widgets), preventing double-printed order tables and fallback-only VIP card rendering.
  - Added WoodMart thank-you/order-table stylesheet handles (`woo-page-thank-you`, `woo-mod-order-table`, `thank-you`) to `Checkout_Conversion::dequeue_competing_checkout_styles()`.
- **Thank-You Receipt De-Duplication & Legal/Invoice Action Slot (`templates/checkout/thankyou.php`, `assets/css/wsp-frontend.css`)**:
  - Preserved Germanized cancellation & PDF invoice action buttons (`woocommerce_order_details_after_order_table` inside `.wsp-ty-after-table`, without redundant `Order Again`) directly inside the luxury receipt card while temporarily unhooking WooCommerce core `woocommerce_order_details_table` during `do_action( 'woocommerce_thankyou' )` so order tables never duplicate below `.wsp-ty-shell`.
- **WoodMart Sticky Off-Canvas Sidebar Opener Isolation (`includes/class-woodmart-compat.php`, `includes/class-template-manager.php`, `templates/takeover-canvas.php`, `templates/single-product/full-product.php`, `assets/css/wsp-frontend.css`)**:
  - Eliminated the stray floating WoodMart sticky sidebar hamburger toggle (`.wd-sidebar-opener`, `.wd-sticky-sidebar-opener`, `.wd-show-sidebar-btn`, `woodmart_sticky_sidebar_opener`) appearing over Single Product & taken-over pages after WoodMart Layouts were bypassed, by filtering `woodmart_option`/`woodmart_get_opt`/`xts_get_opt` (`single_product_layout`, `*_hide_sidebar_*`, `sticky_sidebar_btn`), stripping `wd-off-canvas-sidebar-*` body classes, removing sticky sidebar opener hooks, and hiding stray sidebar openers on `body.wsp-takeover-active` and `body.single-product:has(.wsp-shell)` while leaving `.whb-header` navigation and non-takeover WoodMart pages 100% untouched.

### Fixed & Upgraded — Smart Payment Return & Order-Pay Redesign, Checkout Price & Loyalty Transparency, Compact Mobile Cart Actions & Coupon Eligibility Feedback
- **Smart Payment Return Engine & Redesigned `order-pay` Experience (`templates/checkout/form-pay.php`, `includes/class-template-manager.php`, `includes/class-checkout-conversion.php`, `includes/class-abandoned-cart.php`, `assets/css/wsp-frontend.css`)**:
  - Eliminated remaining WoodMart layout takeovers and cluttered tables on `/order-pay/` by activating `Template_Manager::detect_surface()` for `is_wc_endpoint_url('order-pay')`, dequeueing WoodMart checkout/order-pay stylesheets, hiding duplicate theme page headers, and routing `checkout/form-pay.php` to a dedicated two-column `.wsp-pay-shell` preserving `#order_review`, all gateway payment fields/scripts, terms, and `woocommerce-pay-nonce`.
  - Built `Checkout_Conversion::maybe_smart_recover_failed_checkout()` & `restore_cart_and_customer_from_order()` (`wsp_resume_checkout` + automatic failed/cancelled gateway recovery) using Polylang-aware `Abandoned_Cart::get_localized_checkout_url()` so shoppers who cancel or retry never hit an empty-cart dead end and jump cleanly back to payment (`?wsp_step=2`) or edit their bag/address with one click.
  - Guarded `Checkout_Conversion::shortcode_checkout()` against `is_wc_endpoint_url()` so endpoint pages (`order-pay`, `order-received`) never nest mismatched checkout step wrappers.
- **Checkout Price Transparency & Clear Loyalty Points Callout (`templates/checkout/review-order.php`, `templates/checkout/form-pay.php`, `includes/class-loyalty-points.php`, `includes/class-checkout-conversion.php`, `assets/css/wsp-frontend.css`)**:
  - Enabled itemized order summary items by default (`show_summary_items = 'yes'` + `wsp_co_v73_cwc_v5_upgrade`), added explicit VAT-included breakdown rows (`.wsp-vat-included-row`) even when WooCommerce prices include tax (`display_prices_including_tax()`), and surfaced an unmistakable, live-updating Loyalty Points highlight card (`.wsp-co-loyalty-callout`, showing exact points earned, currency equivalent via `points_to_currency()`, and projected post-order balance) inside both Checkout AJAX fragments and `order-pay` (`get_order_preview_earn_points()`).
- **Compact Single-Row Mobile Cart Item Actions (`includes/class-luxury-cart.php`)**:
  - Restructured `.likadeo-item-card` using responsive CSS Grid and elevated `.wsp-item-inline-actions` (`data-act-count`) into a dedicated full-width single-row action strip below the item thumbnail/details on mobile (`<= 767px`), eliminating cramped two-row vertical bloat next to the thumbnail.
- **Cart Coupon Eligibility Validation & Immediate Inline Feedback (`includes/class-cart-smart-engine.php`, `includes/class-luxury-cart.php`)**:
  - Upgraded `Cart_Smart_Engine::get_eligible_cart_coupons()` with real `\WC_Discounts::is_coupon_valid()` checks, zero-discount detection, and localized threshold guidance (`coupon_min_err`, `coupon_zero_err`).
  - Made unmet `.wsp-cpn-chip.is-locked` chips interactive buttons showing exact minimum-spend requirements inside `.wsp-coupon-inline-feedback` on click, and hardened `Luxury_Cart::ajax_handler()` (`apply_coupon`) to calculate totals, auto-remove deceptive zero-discount coupons, and immediately display the exact reason why a coupon cannot yet be applied.

## [7.3.0] — 2026-11-18

### Fixed & Upgraded — Order-Placement AJAX Fix, Multilingual Gateway Localization, WoodMart Checkout De-Coupling, Address Grid Alignment & Full Thank-You Page Studio
- **Order-Placement `/?wc-ajax=checkout` Failure Root-Cause Fix & Hook Isolation (`includes/class-loyalty-notifications.php`, `includes/class-checkout-conversion.php`, `includes/class-loyalty-points.php`, `includes/class-abandoned-cart.php`, `includes/class-cart-smart-engine.php`, `includes/class-contacts-messaging.php`, `includes/class-revenue-attribution.php`, `includes/class-second-purchase-engine.php`, `includes/class-smart-recommendations.php`, `includes/class-gift-wrapping.php`)**:
  - Fixed a critical PHP 8 warning inside `Loyalty_Notifications::notify_points_event()` where `$lang` was referenced before initialization during WooCommerce order processing, corrupting JSON responses and displaying *"Bei der Verarbeitung deiner Bestellung ist ein Fehler aufgetreten"* despite orders saving in the database.
  - Hardened every `woocommerce_checkout_create_order*`, `woocommerce_new_order`, `woocommerce_order_status_*`, and `dbDelta()` hook across all modules with `try / catch (\Throwable)` guards and `$wpdb->suppress_errors` / output-buffering so non-critical analytics/loyalty/email side effects can never break checkout AJAX JSON responses.
  - Also fixed a stray string-indexing bug (`$and_word`) in `Checkout_Conversion::filter_checkout_privacy_policy_text()`.
- **8-Language Gateway Title & Description Localization (`includes/class-checkout-conversion.php`)**:
  - Added `Checkout_Conversion::get_gateway_localized_catalog()` and filters on `woocommerce_gateway_title`, `woocommerce_gateway_description`, and `woocommerce_order_get_payment_method_title` (supporting `en`, `de`, `fr`, `fa`, `ar`, `es`, `it`, `nl`) plus per-language optional overrides in Checkout Studio Tab 1, eliminating stale cross-language gateway titles (e.g., French *"Paiement à la livraison"* appearing on German `/de/kasse/` and order confirmation pages).
- **Independent Checkout Form Shell, Select2 Styling, Typography & Locale-Priority Field Order (`includes/class-checkout-conversion.php`, `templates/checkout/form-checkout.php`, `assets/css/wsp-frontend.css`)**:
  - Neutralized WoodMart `font-variant-caps: small-caps`, dark-taupe floating Select2 dropdowns (`body.wsp-co-enhanced .select2-*`), and narrow/vertical checkout error banners (`ul.woocommerce-error`).
  - Added crisp standalone card containers around `#customer_details` and `#payment` (`.wsp-cwc-pay-heading`), reordered default fields into ergonomic European pairs (`wsp_co_v73_cwc_v4_upgrade`), locked `woocommerce_default_address_fields` & `woocommerce_get_country_locale` priorities against `address-i18n.js` reordering (`DE` postcode/city/state gaps), and added dynamic `syncHiddenAddressGrid(shell)` + `.wsp-co-span-full` for orphan half-width rows across `updated_checkout` / `country_to_state_changed`.
- **Independent Luxury Thank-You Page & Studio Tab 4 (`templates/checkout/thankyou.php`, `includes/class-template-manager.php`, `includes/class-checkout-conversion.php`, `assets/css/wsp-frontend.css`)**:
  - Created an independent, theme-isolated `templates/checkout/thankyou.php` template routed cleanly via `Template_Manager::filter_woocommerce_locate_template()` (with `order-received` surface support, WoodMart `thank_you_page` condition stripping, and `wsp-ty-enhanced` body classes).
  - Features 3 selectable layouts (`luxury_split`, `centered_editorial`, `minimal_receipt`), an animated confirmation hero with key order chips, live order progress timeline, thumbnail receipt with clean totals, payment-gateway-specific details (e.g., BACS), bilingual/multilingual payment-aware *What happens next?* guidance (`COD` / `BACS` / `Paid`), Loyalty/Referral VIP card, Next-Order Coupon card, Customer Concierge card, Print Receipt button, and Smart Complementary Product Picks.
  - Added **Tab `4. Thank-You Page`** + **Checkout / Thank-You Real-Time Preview** switcher + **1-Click `Auto-Generate Best Copy for All Languages`** button in Checkout Studio, syncing `4213` verified translation keys across `fa_IR`, `de_DE`, and `fr_FR`.

### Fixed & Upgraded — Totals-Only Order Summary, Shipping Wrap Fix, Multilingual Privacy Gate & Cart/Checkout Hover Isolation
- **Clean Totals-Only Checkout Summary & Full-Width Shipping Selector (`templates/checkout/form-checkout.php`, `templates/checkout/review-order.php`, `includes/class-checkout-conversion.php`, `assets/css/wsp-frontend.css`)**:
  - Removed cluttered product rows from the right-hand Checkout Order Summary sidebar by default (`show_summary_items = 'no'` + `wsp_co_v73_cwc_v3_upgrade` migration), replacing them with a crisp item count & `Edit` link in `.wsp-cwc-summary-head` plus a clean financial breakdown (Subtotal, Coupons, Shipping, Loyalty Points, Taxes, and Order Total).
  - Converted `.wsp-cwc-ro-table` `tfoot` and `tr.shipping` / `tr.woocommerce-shipping-totals` across all viewports into full-width flexbox cards so long shipping method labels (e.g. `Standardversand innerhalb Deutschlands`) never wrap letter-by-letter into narrow price columns, and strictly disabled uppercase transforms (`text-transform: none !important`) on Subtotal/Shipping/Loyalty/Total rows.
- **Multilingual Legal Page Discovery & Required Privacy Acceptance (`includes/class-checkout-conversion.php`, `assets/css/wsp-frontend.css`)**:
  - Eliminated corrupted/placeholder `woocommerce_checkout_privacy_policy_text` values (such as stray `"متن"`) via `filter_privacy_policy_option_raw()`, `filter_checkout_privacy_policy_text()`, and one-time cleanup in `wsp_co_v73_cwc_v3_upgrade`.
  - Added `Checkout_Conversion::resolve_legal_page()` to automatically scan published site pages across active languages (Polylang / WPML / WP Core) for matching Privacy Policy (`Datenschutzerklärung`, `Privacy Policy`, `Politique de confidentialité`, `سیاست حفظ حریم خصوصی`) and Terms/AGB pages, linking dynamically in `filter_terms_checkbox_text()` and rendering an explicit required acceptance checkbox (`render_privacy_acceptance_checkbox()`, `wsp_privacy_accepted`) validated server-side (`woocommerce_checkout_process`) and logged on HPOS orders (`_wsp_privacy_accepted`).
- **Cart & Checkout Button, Link & Hover Protection (`includes/class-luxury-cart.php`, `assets/css/wsp-frontend.css`)**:
  - Added `!important` theme-isolated base, link, and `:hover` rules across both Luxury Cart (`.likadeo-cart-root`) and Checkout (`.wsp-co-shell`) overriding WoodMart global `button:hover`, `.button:hover`, and `a:hover` styles with high-contrast Atelier Noir & Champagne Gold hover states.

### Fixed & Upgraded — Zero-FOUC Checkout Templates, WoodMart Checkout Isolation, Order Bump Removal & Responsive Account Dashboard Menu
- **Native Zero-FOUC Checkout Templates & Step 2 Payment Alignment (`templates/checkout/form-checkout.php`, `templates/checkout/review-order.php`, `includes/class-template-manager.php`, `includes/class-checkout-conversion.php`, `assets/css/wsp-frontend.css`)**:
  - Replaced theme-injected WooCommerce checkout grids (`.row` / `display: contents` row-spanning) with native server-rendered CheckoutWC Lite templates (`.wsp-cwc-grid` containing independent `.wsp-cwc-main-col` and `.wsp-cwc-aside-col`) routed through `Template_Manager::filter_woocommerce_locate_template()`. On Step 2, `#payment` inside `.wsp-cwc-payment-wrap` now aligns directly beneath `.wsp-co-recap` in Column 1 with zero vertical gap regardless of Order Summary height.
  - Added server-rendered mobile accordion toggle (`.wsp-cwc-mob-accordion`), sticky `#order_review.wsp-cwc-summary-card` header (`wsp-cwc-has-coupon` class + critical Zero-FOUC head CSS in `print_dynamic_vars_once()`), clean tax-free net total sync in `ensureCheckoutWCSummary()`, and refined responsive breakpoints (`860px` / `540px` via `is-narrow`/`is-xs`, `@container wsp-co`, and `@media`).
- **Complete WoodMart Checkout Isolation & Redesigned Order Summary (`includes/class-woodmart-compat.php`, `includes/class-checkout-conversion.php`, `templates/checkout/review-order.php`, `assets/css/wsp-frontend.css`)**:
  - Added `Checkout_Conversion::dequeue_competing_checkout_styles()` (hooked at priority `99999` on `wp_enqueue_scripts` / `wp_print_styles`) to unload WoodMart checkout-specific stylesheets (`woo-page-checkout`, `woo-mod-checkout`, `checkout-order-table`, `woo-mod-shop-table`, `checkout-fields`) without touching global site headers/footers.
  - Added `Woodmart_Compat::suppress_checkout_theme_options()` (`woodmart_option` / `woodmart_get_opt` / `xts_get_opt`) to disable WoodMart's `checkout_product_sku`, `checkout_remove_button`, `checkout_product_quantity`, `checkout_show_product_image`, and `shipping_progress_bar_location_checkout`, plus `Checkout_Conversion::clean_checkout_item_data()` stripping injected SKU rows while preserving real product variation attributes.
  - Neutralized WoodMart uppercase (`text-transform: uppercase`) clutter across `.wsp-cwc-ro-table`, styled clean product summary cards with optional thumbnails (`compact_summary`), inline `− N +` steppers (`show_qty_in_checkout`), crisp totals & subtotal typography, and expanded SVG gateway badge matching (`KBC/CBC`, `Belfius`, `Przelewy24`, `BLIK`, `Amazon Pay`) ahead of generic card/Stripe rules.
- **Checkout Order Bump Removal (`includes/class-checkout-conversion.php`)**:
  - Disabled product recommendation / Order Bump display on the checkout page (`enable_order_bump` default `'no'`, `wsp_co_v73_cwc_v2_upgrade` one-time migration, unhooked `render_order_bump_box` & `display_bump_cart_badge` guarded by `apply_filters( 'wsp_checkout_enable_order_bump', false )`, and updated Studio Tab 3 UI).
- **Responsive Account Dashboard Menu & Order Table (`includes/class-account-dashboard.php`, `assets/js/wsp-frontend.js`, `assets/css/wsp-frontend.css`)**:
  - Fixed long German/localized sidebar menu labels (e.g. `Bestandsbenachrichtigungen`) overflowing into the Orders table on narrow/tablet viewports (`overflow-wrap: anywhere; word-break: break-word; hyphens: auto;` + container `ResizeObserver` `is-compact` / `is-mobile` classes synced immediately on load).
  - Synchronized single-column stacking and responsive menu switching at `<= 1024px` (matching WooCommerce/WoodMart mobile table breakpoints), added mobile collapsible `wsp-acc-mob-toggle` menu bar (`Kontomenü`) synced across AJAX tab switches, and neutralized uppercase WoodMart styling on order action buttons (`Anzeigen`, `Invoice`, `Vertrag widerrufen`, `Widerruf`).
  - Synced `4168` verified translation entries across `fa_IR`, `de_DE`, and `fr_FR`.

### Fixed & Upgraded — Live CheckoutWC Lite Layout, Mobile Overflow, Gateway Badges, Geo Notice Suppression, Abandoned Cart Totals & Smart Nudge Formatting
- **Live CheckoutWC Lite Regression Polish (`includes/class-checkout-conversion.php`, `includes/class-woodmart-compat.php`, `includes/class-template-manager.php`, `assets/css/wsp-frontend.css`)**:
  - **Next Button Column & Step Visibility**: Hooked `render_step_next_button()` inside `#customer_details` (`woocommerce_checkout_shipping:999` with `woocommerce_checkout_after_customer_details` fallback), relocated `.wsp-co-next-btn` cleanly inside `#customer_details` in `syncThemeGridAdapters()`, enforced `grid-column: 1` in CSS, and hid it on Payment steps (`[data-active-step="2|3"]`), preventing it from floating into the summary sidebar or above `#customer_details` on mobile.
  - **Single Summary Card & Deduplicated Table Rows**: Replaced `:scope > .wsp-cwc-summary-card` lookup in `ensureCheckoutWCSummary()` with a deep `#order_review` scan and active unwrapping of any duplicate cards/headers/coupon boxes; flattened `.woocommerce-checkout-review-order` and `.wd-table-wrapper` borders; upgraded `enhance_checkout_summary_item_name()` to priority `999` with clean `wd-checkout-prod-title` extraction, suppressed redundant `× 1` labels in `clean_checkout_cart_item_quantity()`, added `wsp_co_shell=1` hidden form markers for `update_order_review` AJAX detection in `is_user_elementor_checkout()`, extended `Template_Manager::filter_woocommerce_locate_template()` path normalization across `/themes/`, and upgraded `cleanDuplicateOrderTableMarkup()` + CSS to purge duplicate thumbnails, `×` remove buttons, and extra `<td>` columns across entire `tr.cart_item` rows.
  - **Mobile Shipping (`SENDUNG`) & Coupon Row Overflow**: Switched review order table to fluid `table-layout: auto`, removed `white-space: nowrap` from `tr.shipping`/`tr.woocommerce-shipping-totals` cells, stacked shipping rows vertically on mobile (`<= 780px` / `is-narrow`), and constrained `.wsp-cwc-coupon-input` (`flex: 1 1 0%; width: 1%; min-width: 0`) with wrapping on extra-narrow viewports (`is-xs` / `<= 520px`).
  - **Localized Geo Notice Suppression, Recap Button i18n & Accurate Payment Logos**: Expanded `Woodmart_Compat::is_geo_debug_notice()` with `'customer matched zone'`, Persian (`'منطقه منطبق با مشتری'`, `'منطقه حمل'`), German (`'kunde stimmt mit'`, `'passende versandzone'`), and French needles, added creation-time `woocommerce_add_notice` / `woocommerce_add_success` filtering (`filter_add_geo_notice()`), hooked `option_woocommerce_shipping_debug_mode` (`maybe_disable_checkout_shipping_debug()`) + `wp` (20) + `woocommerce_checkout_update_order_review` (1); updated `resolve_ui_text()` to ignore stale legacy English defaults (`'Edit Details'`, `'Continue to Payment'`) on non-English pages so German renders `'Ändern'`; and added SVG brand pills for `iDEAL`, `Satispay`, `SOFORT`, `giropay`, `Bancontact`, `EPS`, and `TWINT` matched before generic `stripe`/`woocommerce_payments`/`mollie` rules in both PHP (`filter_gateway_icon_html()`) and JS (`getPaymentBrandHtml()`).
- **CheckoutWC Lite Layout, Persistent Order Summary Sidebar, Payment Gateway Icons & Duplicate Image Removal (`includes/class-checkout-conversion.php`, `assets/css/wsp-frontend.css`, `includes/class-template-manager.php`, `includes/widgets/class-checkout-builder-widget.php`)**:
  - Redesigned Checkout UI to follow **CheckoutWC Lite**: replaced boxed outer borders and heavy capsule tabs with a minimal European breadcrumb bar (`Cart › 1. Customer & Shipping › 2. Payment`), borderless clean left input column, and persistent sticky `#FAF8F4` Order Summary sidebar (`Bestellübersicht`) across all steps (`>= 780px`) via CSS Grid + `display:contents` on theme/WooCommerce wrappers (keeping `#payment` intact in `#order_review` so WooCommerce AJAX fragments and Stripe/PayPal/Klarna gateways never lose event bindings).
  - Added mobile collapsible Order Summary accordion (`Bestellübersicht anzeigen ▾`) and embedded right-sidebar discount code box (`wsp-cwc-coupon-box`), eliminating nested borders and mobile overflow.
  - Added crisp inline SVG brand badges (`filter_gateway_icon_html()`, `get_payment_badge_svgs()`, JS `injectPaymentMethodIcons()`) for VISA/Mastercard/Stripe, PayPal, Klarna, Apple Pay, Google Pay, SEPA, Bank Transfer, and COD across all payment options.
  - Fixed duplicate product thumbnails on checkout by removing residual theme wrappers/images (`cleanDuplicateOrderTableMarkup()`, strict CSS hiding, and extending `Template_Manager::filter_woocommerce_locate_template()` AJAX coverage to `apply_coupon`/`remove_coupon`/`update_shipping_method` plus Polylang checkout ID lookup in `is_user_elementor_checkout()`), added thumbnail quantity badge (`wsp-co-thumb-qty`), added `wsp_co_v73_cwc_upgrade` auto-migration + Elementor CSS flush, and added `filemtime()` cache-busting on `wsp-frontend` and `wsp-growth-engine` assets.
- **Abandoned Cart Reliable Totals & Direct Cart Recovery (`includes/class-abandoned-cart.php`, `includes/class-plugin.php`)**:
  - Fixed `Abandoned_Cart::init()` hook signature collision where `woocommerce_add_to_cart` passed `$cart_item_key` into `$override_email` and captured before `calculate_totals()`: introduced `hook_capture_cart()` and `hook_capture_cart_from_totals()` (`woocommerce_after_calculate_totals` priority 99), accurate display-price/subtotal fallbacks in `capture_current_cart()` and `build_email_payload()` (preventing `0.00€` totals even on older stored rows), and saved variation attributes per item.
  - Hardened `handle_recovery_link()` with explicit `wc_load_cart()` and guest session cookie initialization, Polylang product/variation resolution, auto-selection of the first valid in-stock variation for variable items, stock/purchasability checks with graceful unavailable-item notices (no harsh `"Leider kann dieses Produkt nicht gekauft werden"` checkout crash), coupon validation, and redirect to localized Cart (`get_localized_cart_url()`).
- **Smart Recommendations Nudge Colors & Sale Price Cleanup (`includes/class-plugin.php`, `includes/class-smart-recommendations.php`, `assets/js/wsp-growth-engine.js`, `assets/css/wsp-growth-engine.css`)**:
  - Upgraded `Plugin::clean_price_text()` to strip `<span class="screen-reader-text">...</span>` spans completely and insert clean spacing between `</del>` and `<ins>`, removing duplicated WooCommerce accessibility strings (*"Ursprünglicher Preis war... Aktueller Preis ist..."*).
  - Added automatic legacy `#4f46e5`/`#6366f1`/`#4338ca`/`#312e81` sanitization in `Smart_Recommendations::get_config()`, split `price` & `regularPrice` in `format_nudge_price_pair()` and AJAX/shortcode outputs, styled crossed-out regular vs. champagne-gold sale prices cleanly, and synced `4078` verified translation entries across `fa_IR`, `de_DE`, and `fr_FR`.
- **Elementor Editor Compatibility, Storefront Builder Layout Fixes, Atelier Noir & Gold Palette Unification & Full Wizard Sync (`includes/class-plugin.php`, `includes/class-storefront-builder.php`, `includes/class-template-manager.php`, `includes/class-checkout-conversion.php`, `includes/class-smart-recommendations.php`, `includes/class-second-purchase-engine.php`, `includes/class-luxury-cart.php`, `includes/class-industry-presets.php`, `includes/class-setup-wizard.php`, `assets/css/wsp-frontend.css`, `assets/css/wsp-growth-engine.css`, `assets/js/wsp-growth-engine.js`)**:
  - Added `Plugin::is_elementor_editor()` and protected Elementor Editor / Preview mode across `Template_Manager` (`protect_elementor_editor_preview()`, `resolve_active_surface()`, `strip_competing_template_hooks()`, `filter_woodmart_page_meta()`, `maybe_override_template()`, and WoodMart/Elementor Pro bypass filters) and `Checkout_Conversion`, ensuring **Edit with Elementor** always loads cleanly without layout takeover conflicts.
  - Fixed `Storefront_Builder` Flexbox Container layout controls (`flex_grow`/`flex_shrink` numeric `'0'`/`'1'` instead of `'yes'`/`'no'`), forced clean `'elementor_header_footer'` page template metadata, added WooCommerce `Shop` page Elementor fallback and automatic Elementor CSS cache clearing on provisioning, and added dedicated live Elementor Editor previews to `Checkout_Builder_Widget` (`wsp_checkout_builder`).
  - Redesigned Checkout Studio (`Checkout_Conversion`, `wsp-frontend.css`) with the **Atelier Obsidian & Champagne Gold** (`likadeo_noir`) default aesthetic (`#1C1917` noir CTAs, `#B8965A` champagne gold accents, `#FAF8F4` warm cream canvas, `#EAE2D3` 1px borders, `#FFFFFF` crisp form/summary cards, 10 dynamic `--wsp-co-*` tokens), eliminated stale indigo defaults (`#4f46e5`/`#eef2ff`/`#312e81`) across Checkout, Growth Engine (`--wsp-ge-*` CSS variables), Second Purchase emails/cards, Personalized Carousel Widget, and Industry Presets (`atelier_likadeo`, `modern_general`).
  - Added `Plugin::clean_price_text()` & JS `decodeEntities()` across Luxury Cart, Checkout, Growth Engine, Loyalty Points, Second Purchase, Gift Wrapping, Abandoned Cart, Dynamic Bundles, Live Search, and Price Drop Wishlist so currency symbols (`€`, `$`, etc.) never render as escaped HTML entities (`&euro;` / `&#8364;`) in plain-text notices, emails, or JSON payloads.
  - Fixed `Luxury_Cart::get_admin_defaults()` and `default_cfg()` so page surface tokens (`bg_color`, `sp_bg_color`, `qv_bg_color`, `saved_bg_color`) persist cleanly, and expanded `Setup_Wizard` with Step 2 Cart/Checkout flow selectors, Step 3 `apply_checkout` & `apply_growth` toggles, and full palette/radius/preset synchronization across Single Product, AuraShop, Luxury Cart, Showcase, Account Dashboard, Loyalty Tiers, Checkout Studio, and Growth Engine, along with updated `fa_IR`, `de_DE`, and `fr_FR` translations (`4075` entries).
- **Unified Storefront Auto-Builder & Page Provisioning (`includes/class-storefront-builder.php`, `includes/class-template-manager.php`, `includes/class-setup-wizard.php`, `includes/class-admin-hub.php`, `includes/widgets/class-checkout-builder-widget.php`, `templates/takeover-canvas.php`, `veltron-commerce.php`)**:
  - Added `Storefront_Builder` to automatically create/publish missing core WooCommerce pages (`shop`, `cart`, `checkout`, `myaccount`), snapshot original content safely in `_wsp_page_backup_v1` (with 1-click Restore Backup), detect Elementor Flexbox Containers (`container` vs legacy `section`/`column`) automatically, and generate ready-to-edit Elementor layouts using native Veltron widgets (`wsp_full_product`, `aurashop_smart_filter` + `aurashop_product_archive`, `likadeo_luxury_cart`, `wsp_checkout_builder`, `likadeo_account_dashboard`).
  - Synchronized page-based surfaces (`cart`, `checkout`, `my_account`) directly onto the real WooCommerce WP pages (dual-populated with `[veltron_cart]` / `[veltron_checkout]` / `[veltron_dashboard]` + Elementor `_elementor_data` + clean full-width page metadata) so **Pages -> Edit with Elementor** and live frontend rendering share a single source of truth.
  - Eliminated critical WoodMart & Elementor takeover failure modes in `Template_Manager`: removed the sticky `$competing_hooks_stripped` lock so `template_redirect:PHP_INT_MAX` and `template_include` clean late hooks reliably; added `woocommerce_locate_template:99999` bypass reverting theme-directory overrides (`woodmart/woocommerce/checkout/form-checkout.php`, `cart/cart.php`, etc.) back to clean WooCommerce Core templates while preserving payment/shipping plugin overrides and `is_wc_endpoint_url()`; fixed `woodmart_get_page_layout` (`'without'`) and `_woodmart_main_layout`/`_woodmart_title_off` metadata filtering; stripped `woodmart-ajax-shop-on` PJAX on `shop_archive` takeover; and scoped `.site-content` in `takeover-canvas.php` strictly to WoodMart.
  - Eliminated the `Checkout_Conversion::$shell_rendered` double-render collision & WooCommerce Gutenberg Block asset leakage via `the_content:-999` (`pre_inline_surface_content()`) placeholder slot + pass-through handling when `active_template_id === $q_id`, suspended `Elementor\Frontend::apply_builder_in_content` during slot replacement so stale `_elementor_data` never overrides active Takeover surfaces, added `is_dynamic_content()` to `Checkout_Builder_Widget` & `Live_Search_Widget` against Elementor ElementCache staleness, and updated `Checkout_Conversion::is_user_elementor_checkout()` + `Checkout_Builder_Widget` (`inherit` controls + live Elementor editor preview) so custom Elementor pages using `wsp_checkout_builder` receive full Checkout Studio assets and step interactivity.
  - Fixed live Checkout fatal `TypeError` in `Checkout_Conversion::resolve_bump_product()` (`Cart_Smart_Engine::get_smart_pairings()` argument order `$lang, $cart_cfg, 'all'`), stripped competing WoodMart `Checkout_Order_Table` duplicate remove buttons / thumbnails / quantity inputs both on initial load and `wc-ajax=update_order_review` fragments (`strip_competing_order_table_filters()`, `clean_checkout_cart_item_quantity()`, `woocommerce_checkout_update_order_review`, multi-pass nested `.wd-checkout-*` DOM/regex stripping, and `filter_wc_get_template()` / `$is_co_enhanced` theme template bypass even when Takeover is OFF), fixed AJAX `is_user_elementor_checkout()` (`get_queried_object_id() === 0` fallback to checkout page/referer), suppressed WC Geolocation debug banners on checkout (`Woodmart_Compat::suppress_geo_debug_notices()`, `Checkout_Conversion::suppress_checkout_geo_notices()`), added one-time migration `maybe_upgrade_to_multistep_v73()` (`wsp_co_v73_step2_upgrade`) upgrading legacy `modern_split`/`standard` installations and Elementor widget overrides to `step_2_express`, and redesigned the multi-step Checkout UI (`assets/css/wsp-frontend.css`, `syncPaymentMethodCards()`, `cleanDuplicateOrderTableMarkup()`, `@container wsp-co`, `ResizeObserver`) with luxury stepper header + completion checkmarks, balanced `table-layout: fixed` wrapping, 2-column Step 2 payment cards, clean Order Bump card, and sticky Step 1 summary.
  - Added 1-click **"Auto-Build & Activate All 5 Store Pages"** actions, per-surface Elementor/Built-in/Backup controls, live status cards, and Magic Setup Wizard storefront provisioning across `Admin_Hub`, `Setup_Wizard`, `Template_Manager` (`Store Pages & Takeover`), `Checkout_Conversion`, and `Luxury_Cart`, plus fixed `Admin_Hub::render_dependency_advisory_notice()` array key matching.
- **Definitive WoodMart Layouts (`XTS\Modules\Layouts`) Override & Independent Storefront Rendering (`includes/class-template-manager.php`, `includes/class-luxury-cart.php`, `includes/class-checkout-conversion.php`, `templates/takeover-canvas.php`, `assets/css/wsp-frontend.css`)**:
  - Updated `Template_Manager::resolve_active_surface()` to run at `wp` priority `-999` (ahead of `XTS\Modules\Layouts\Main`), filtering `option_wd_layouts_conditions`, `woodmart_layout_id`, and `xts_layout_id`, and removing `XTS\Modules\Layouts\*` and `ElementorPro\Modules\ThemeBuilder\*` hooks from `template_include` and WoodMart layout actions **even in inline page takeover mode** (`is_inline_content_takeover()`).
  - Extended `is_inline_content_takeover()` to cover all three page-based WooCommerce surfaces (`cart`, `checkout`, and `my_account` in `theme_header_footer` mode on classic themes), guarding `template_include` against returning any stray `woodmart/inc/modules/layouts` or `elementor/modules/page-templates` file ahead of the theme's native `page.php` — keeping WoodMart's header, footer, and outer containers 100% intact.
  - Added `Luxury_Cart::print_head_css_once()` + empty-Cart safety recovery (`maybe_replace_inline_surface_content()`) so disabling WoodMart's Cart layout on a blank Cart page never renders an empty page, plus published WoodMart Layout detection (`get_active_woodmart_layouts()`) and 1-click surface takeover toggles across `Template Takeover`, `Cart Widget`, and `Checkout Studio`.
  - Protected WoodMart Checkout Layouts from partial CSS/JS injection when Veltron Checkout Takeover is explicitly OFF (`Checkout_Conversion::is_user_elementor_checkout()`), while cleanly overriding them whenever Takeover is ON.
  - Replaced `template_include` hijacking with clean inline `the_content` replacement (`is_inline_content_takeover()`) when Checkout Takeover uses `builtin_suite` + `theme_header_footer`, keeping WoodMart's native `page.php`, full-width header/footer, and outer containers 100% untouched.
  - Moved all inline CSS (`Plugin::print_inline_css_once`, `#wsp-co-dynamic-vars`, and `#wsp-takeover-layout-css`) strictly inside `wp_head` (never echoing inside `wp_enqueue_scripts` or inside `<body>`), fixed WoodMart `woodmart_get_page_layout` (`full-width` instead of `'without'`), wrapped classic canvas mode in `.site-content col-lg-12 col-md-12 col-12`, and neutralized WoodMart `.checkout-order-review` zigzag pseudo-elements (`::before`/`::after`).
  - Added server-side `.wsp-co-next-btn` (`woocommerce_checkout_after_customer_details`) & `.wsp-co-recap` (`woocommerce_checkout_before_order_review`) rendering with duplicate-shell guards, zero-FOUC CSS `:has(> .row)` 2-column grid rules alongside `syncThemeGridAdapters()`, refined `.shop_table` / `.wc_payment_methods` styling, and per-section field/order-notes isolation (`maybe_toggle_order_notes`).
- **Complete Polylang Multilingual Checkout Intelligence (`includes/class-checkout-conversion.php`, `includes/class-live-search-compare.php`)**:
  - Replaced hardcoded/unlocalized UI labels with 8-language localized defaults (`en`, `de`, `fr`, `fa`, `ar`, `es`, `it`, `tr`) for steps, buttons, summary headings, trust badges, and order bumps.
  - Added per-language Checkout Studio admin tabs (`lang_overrides`) + automatic `enforce_non_persian_ui_text()` anti-leakage protection so non-Persian stores never receive stale Persian labels even if saved from a Persian wp-admin session.
  - Wired `Polylang_Compat::get_ajax_url()`, frontend language hints (`data-co-lang`), and explicit `dir="rtl|ltr"` alignment into checkout quantity updates, order bumps, and live search/compare calls.
- **Abandoned Cart Recovery Studio, Language Accuracy & Admin Reports (`includes/class-abandoned-cart.php`)**:
  - Upgraded DB schema to `1.1.0` (`sent_lang`, `last_error` columns) with accurate multi-layer capture language detection (`FRONT_LANG` -> `HTTP_REFERER` URL prefix -> `Polylang_Compat`) and anti-Persian-leakage fallback (`enforce_non_persian_text()` + 8-language templates).
  - Added an interactive **Per-Language Editable Email Template Studio** (Stage 1 & Stage 2 Subject, Greeting, Headline, Body, CTA, Footer), real-time **Email Live Preview Modal**, **Send Test Email** tool, **Language Audit Filter Pills** (`sent_lang` + captured `lang` + error trace), and automated (`daily`/`weekly`) + instant-recovery + on-demand **Admin Summary Reports** delivered directly to the site Admin Email (`admin_email` or custom recipient).
- **Dynamic Bundles & Tiered Bulk Pricing Overhaul (`includes/class-dynamic-bundles.php`)**:
  - Added clear merchant guidance cards, **Category-Level Bulk Pricing Rules** (`Product > Category > Storewide` priority), Polylang-aware translated product/bundle resolution (`Polylang_Compat::translate_post_id()`), `found_variation` dynamic tier recalculation, cart-item tier discount badges (`display_cart_item_badge()`), synchronized `.wsp-fbt-*` & `.wsp-tier-card.is-selected` styling, and a 3-tab visual Admin Hub with searchable product picker, live preview, and active rules directory.

---

## [7.2.0] — 2026-11-18

### Added & Improved — Checkout Studio, Field Builder, Real-Time Live Preview & Faster Cart
- **Interactive Checkout Studio & Live Preview (`includes/class-checkout-conversion.php`, `includes/widgets/class-checkout-builder-widget.php`)**:
  - Added a split-screen **Checkout Studio** in WP Admin (`wsp-checkout-bump`) with an interactive **Real-Time Live Preview** (Desktop & Mobile views, live step switching, live preset colors, card/button radii, order bump, trust badges, and live field updates before saving).
  - Added **4 Visual Design Presets** (`atelier_gold`, `minimal_pure`, `obsidian_vip`, `nordic_glass`) plus custom Accent, Surface, and Card radius/color tokens.
  - Added **4 Flow Modes**: **Fast 2-Step Express** (`step_2_express`, default — Customer & Shipping -> Payment & Complete with inline guest recap), **Luxury 3-Step Guided** (`step_3_luxury`), **1-Page Modern Split** (`modern_split`), and **Theme Default** (`standard`).
  - Added **Visual Checkout Field Builder**: Enable/disable/hide WooCommerce checkout fields, reorder fields, customize labels & placeholders, toggle required status, set 50% (Half) / 100% (Full) responsive columns with smart `form-row-first`/`form-row-last` pairing, assign step 1/2 placement, and add unlimited **Custom Fields** (`text`, `select`, `date`, `tel`, `textarea`, `checkbox`) with server validation, HPOS-safe order meta persistence (`_wsp_co_custom_fields`), and display in Order Admin & Emails.
  - Added **Inline Checkout Qty Controls (`wsp_co_update_item_qty`)**, compact proportional product thumbnails (`object-fit: contain`), optional secondary shipping address toggle, and **Auto-Hide Broken Payment Gateway Icons** (`healPaymentIcons`) on both classic and WooCommerce Blocks checkouts.
- **Universal Checkout Takeover (`includes/class-template-manager.php`)**:
  - Added the `checkout` takeover surface (`off` by default; `is_checkout() && ! is_wc_endpoint_url()`) plus one-click toggle directly inside Checkout Studio to cleanly replace WooCommerce Checkout Blocks or theme layouts while preserving `order-received` / `order-pay` endpoints.
- **Faster Default Cart Experience (`includes/class-luxury-cart.php`, `includes/widgets/class-luxury-cart-widget.php`)**:
  - Added `fast_2step` layout mode (2 fast steps: Bag/Perks/Coupon -> Final Review & Checkout) as the streamlined default alongside `single_page` (Instant 1-View Express) and full `multistep`, with an inline flow summary preview in Cart Admin.

---

## [7.1.0] — 2026-11-18

### Added — Commercial Conversion & Growth Expansions
- **Revenue Attribution & ROI Analytics (`includes/class-revenue-attribution.php`, `wsp-roi-analytics`)**:
  - Added `{prefix}wsp_attribution_ledger` SQL table tracking conversions via WooCommerce sessions, HMAC-signed `wsp_veltron_src` cookies (`?wsp_src` / `?wsp_pid`), and cart-item metadata across Smart Cart Pairings, Order Bumps, Tiered Bulk Pricing, FBT Bundles, Abandoned Cart Recovery, Price/Restock Alerts, and Second-Purchase campaigns.
  - Added HPOS-safe order recording hooks, Admin Hub Dashboard ROI Banner, and detailed module ROI breakdown screen.
- **Abandoned Cart Recovery & Winback (`includes/class-abandoned-cart.php`, `wsp-abandoned-carts`)**:
  - Added `{prefix}wsp_abandoned_carts`, live checkout guest email/phone JS capture, Action Scheduler (`900s`) + WP-Cron fallback sweeps, Stage 1 & Stage 2 localized HTML emails routed via `Loyalty_Notifications::deliver_custom_email()`, HMAC-signed `?wsp_recover_cart` one-click recovery URLs, and single-use `VELTRON-*` coupons.
- **Back-in-Stock Waitlist (`includes/class-price-drop-wishlist.php`, `includes/class-smart-recommendations.php`, `assets/js/wsp-growth-engine.js`)**:
  - Extended `wsp_product_signals` (`signal_type='restock'`) with stock-status hooks, Action Scheduler `wsp_restock_dispatch_product` queue, dynamic variation stock-state toggling on single product pages, My Account waitlist management, and `'waitlist'` admin tab.
- **Tiered Bulk Pricing & Frequently Bought Together Bundles (`includes/class-dynamic-bundles.php`, `wsp-bundles-pricing`)**:
  - Added global + per-product metabox bulk tiers and FBT bundles, `[veltron_tiered_pricing]` & `[veltron_fbt]` shortcodes, AJAX `wsp_add_fbt_bundle`, and idempotent priority-`18` cart discount engine skipping auto free gifts and order bumps.
- **Checkout Builder, 1-Click Order Bumps & Thank-You Card (`includes/class-checkout-conversion.php`, `includes/widgets/class-checkout-builder-widget.php`, `wsp-checkout-bump`)**:
  - Added `Checkout_Builder_Widget` (`wsp_checkout_builder`) & `[veltron_checkout]` supporting `modern_split`, `multistep_checkout`, and `standard` modes, AJAX `wsp_toggle_order_bump` with exclusive discount pricing (priority `19`), trust strip, and post-purchase Loyalty & Friend Referral Thank-You cards.
- **Instant SKU Live Search & Native Compare Drawer (`includes/class-live-search-compare.php`, `includes/widgets/class-live-search-widget.php`)**:
  - Added `Live_Search_Widget` (`wsp_live_search`) & `[veltron_live_search]` with 30s cached Polylang-aware SKU/title search and theme-agnostic floating Compare Dock & Differences-Only Matrix.
- **Localization, Cleanup & Verification**:
  - Added 213 new localized entries across `.pot`, `fa_IR`, `de_DE`, and `fr_FR` `.po`/`.mo` catalogs, updated `uninstall.php` for new tables/options/crons, and expanded `tests/verify-all.py` to 12 static/security/feature suites.

---

## [7.0.0] — 2026-11-17

### Changed — Open-Source Rebrand & Full Feature Unlock
- **Rebranded to Veltron Commerce (`veltron-commerce`)**:
  - Renamed plugin root package to `veltron-commerce/` (`veltron-commerce.php`), updated plugin header, admin navigation, SVG logo emblem (`V`), Elementor categories and widget titles, Polylang string group, CSS/JS headers, documentation, and translation catalogs (`de_DE`, `fr_FR`, `fa_IR`).
  - Added new intuitive shortcodes (`[veltron_cart]`, `[veltron_dashboard]`, `[veltron_account]`, `[veltron_showcase]`, `[veltron_products]`, `[veltron_loyalty_account]`, `[veltron_loyalty_card]`, `[veltron_cart_loyalty_bar]`) while preserving 100% backward compatibility with all legacy `wsp_*`, `likadeo_*`, and `aurashop_*` shortcodes, widget slugs, database tables, post meta keys, and options.
  - Added dual theme template override lookup (`veltron-commerce/` with fallback to `wsp-elementor-product/`) in `Plugin::load_template()`.
- **All Features Unlocked Out of the Box**:
  - Removed all license gates, tier capability clamping, donation portals, payment gateways, receipt verification queues, remote update phone-home checks, and runtime hook stripping (`includes/class-code-guard.php` deleted).
  - Kept minimal, always-unlocked compatibility stubs (`License_Manager`, `Updater`) so external integrations calling legacy class methods never error.
  - Cleaned `.pot`, `.po`, and `.mo` translation catalogs by pruning obsolete license/donation entries while preserving active translations across all supported languages.
- **Standards & Packaging**:
  - Added `uninstall.php` cleaning transient caches and scheduled cron hooks on uninstall (with opt-in full data removal via `wsp_delete_data_on_uninstall`).
  - Added `index.php` directory guards across all plugin folders.

### Security
- **Hardened Product Review Submissions (`includes/class-ajax-handler.php`, `templates/single-product/tabs.php`, `assets/js/wsp-frontend.js`, `includes/widgets/class-full-product-widget.php`)**:
  - Enforced unconditional `wsp_review_nonce` verification and IP+product rate limiting (maximum 5 submissions per 10 minutes) in `Ajax_Handler::handle_submit_review()`.
  - Removed `_wsp_mod_token` HMAC bypass and widget-level `$allow_auto_publish` override so all reviews strictly follow WordPress Discussion and WooCommerce moderation settings.
- **Hardened Review Media Uploads (`includes/class-ajax-handler.php`)**:
  - Enforced `wsp_review_nonce` verification on `Ajax_Handler::handle_upload_review_media()` and removed the permissive `clip.$ext` extension fallback so only server-validated image and video MIME types are accepted.
- **Cryptographic Shared-Bag Snapshots (`includes/class-cart-smart-engine.php`)**:
  - Replaced raw base64-encoded query strings in `Cart_Smart_Engine::build_share_bag_url()` / `maybe_import_shared_bag()` with HMAC-signed, single-use, 24-hour `wsp_share_bag_<token>` server transients.

---

## [6.2.8] — 2026-11-16

### Fixed & Improved
- **Uncropped Images & Minimal Responsive Design for My Account Cards (`assets/css/wsp-growth-engine.css`, `assets/css/wsp-frontend.css`, `includes/class-second-purchase-engine.php`, `includes/class-price-drop-wishlist.php`, `includes/class-smart-recommendations.php`)**:
  - Switched Second-Purchase spotlight card, Price Alerts & Wishlist cards, and Smart Recommendations cards/nudges from cropped `woocommerce_thumbnail` to proportional `medium` attachments and replaced `object-fit: cover` with `object-fit: contain !important` inside padded square frames.
  - Redesigned `.wsp-sp-card` with a refined, minimal white-and-warm-gold layout staying compact and horizontal on mobile viewports.

---

## [6.2.7] — 2026-11-16

### Fixed & Improved
- **Strict Active-Site Language Detection & Zero Admin-Locale Leakage in Emails (`includes/class-polylang-compat.php`, `includes/class-second-purchase-engine.php`, `includes/class-loyalty-notifications.php`, `includes/class-price-drop-wishlist.php`, `includes/class-contacts-messaging.php`)**:
  - Added `Polylang_Compat::get_site_frontend_languages()`, `get_site_default_lang()`, `is_lang_active_on_site()`, `clamp_customer_lang()`, `switch_email_locale()`, and `restore_email_locale()` so customer emails resolve strictly to active storefront languages and never inherit an admin user's locale or RTL direction.
- **Price-Alert Request Red Badges & Frontend Cache Invalidation (`includes/class-price-drop-wishlist.php`, `includes/class-admin-hub.php`)**:
  - Added unseen price-alert request tracking (`wsp_pda_seen_max_signal_id`, `get_unseen_alert_requests_count()`, `ajax_mark_requests_seen`) and moved `Admin_Hub` invalidation hooks outside `is_admin()` so customer activity immediately refreshes pending counters.
- **Fixed WordPress Sidebar Menu Layout (`includes/class-admin-hub.php`, `assets/css/wsp-admin-hub.css`)**:
  - Replaced `.wp-menu-name { display: inline-flex; flex-wrap: wrap }` with single-row `.wsp-top-menu-inner` alignment across LTR, RTL, and folded sidebars.

---

## [6.2.6] — 2026-11-16

### Fixed
- Removed a duplicate unclosed `foreach` loop in `Admin_Hub::render_hub_header()` and wrapped `Admin_Hub::get_pending_action_counts()` in a `\Throwable` guard.

---

## [6.2.5] — 2026-11-16

### Added & Improved
- Added **Ready & Editable Price Drop Emails** (`Price_Drop_Wishlist`), **Contacts & Messaging Directory** (`Contacts_Messaging`, `[wsp_contact_form]`), and unified Admin Hub red action notification badges (`Admin_Hub`, `Loyalty_Points`).

---

## [6.2.4] — 2026-11-16

### Fixed & Added
- Fixed `hash_identifier()` SQL strict-mode length overflow in `wsp_product_signals` (`DB_VERSION = '1.0.3'`), added removable matched category pills and Last-Viewed-First sorting on archive carousels, and added per-buyer security locks + inline WooCommerce Coupon Builder inside `Second_Purchase_Engine`.

---

## [6.2.3] — 2026-11-16

### Fixed & Improved
- Routed Second Purchase & Price Drop emails through `Loyalty_Notifications::deliver_custom_email()`, upgraded category affinity scoring and behavior tracking, and fixed desktop Smart Filter scroll-wheel trapping in `aurashop-frontend.css`.

---

## [6.2.0 – 6.2.2] — 2026-11-14 – 2026-11-16

### Added
- Introduced the 3-Pillar Growth Intelligence Suite (`Smart_Recommendations`, `Price_Drop_Wishlist`, `Second_Purchase_Engine`, `Personalized_Carousel_Widget`, `wsp-growth-engine.js`, `wsp-growth-engine.css`) with WoodMart, YITH, TI, and WPC wishlist syncing.

---

## [6.1.0] — 2026-11-15

### Added & Refined
- Added 4-step Guided Smart Cart (`aurora_glass`), Magic Store Setup Wizard (`Industry_Presets`, `Setup_Wizard`), 8-Widget Elementor Loop Card Builder (`Loop_Card_Helper`), unlimited custom meta/taxonomy filters, Chunked Batch Processor (`Batch_Processor`), Documentation Center (`Docs_Center`), and Diagnostics (`Diagnostics`).
- Eliminated `extract()` in `Plugin::load_template()`, added strict publish/visibility/password guards in AJAX endpoints, and parameterized SQL `IN (...)` queries.

---

## [5.5.0 – 6.0.0] — Earlier Integrated Suite Milestones
- Integrated Smart Filter, Archive & Showcase suite (`includes/suites/aurashop/`), Account Dashboard (`Account_Dashboard`), Smart Cart (`Luxury_Cart`), Product Showcase (`Luxury_Showcase`), Universal Template Takeover (`Template_Manager`), and Environment Auto-Detector (`Environment_Detector`).
