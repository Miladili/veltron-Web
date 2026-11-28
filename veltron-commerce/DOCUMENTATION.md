# Veltron Commerce v7.9.0 — Developer & Store Administrator Documentation

Complete reference for installing, configuring, customizing, and extending **Veltron Commerce** (`veltron-commerce`).

---

## Table of Contents
1. [Installation & Quick Start](#1-installation--quick-start)
2. [Admin Navigation Architecture](#2-admin-navigation-architecture)
3. [Module Reference](#3-module-reference)
   - [3.1 Single Product Builder (`wsp_full_product` + Modular Widgets)](#31-single-product-builder)
   - [3.2 Universal Template Takeover (`wsp-template-takeover`)](#32-universal-template-takeover)
   - [3.3 Smart Filter, Indexer & Batch Processor (`wsp-smart-suite`)](#33-smart-filter-indexer--batch-processor)
   - [3.4 Product Showcase (`wsp-luxury-showcase`)](#34-product-showcase)
   - [3.5 Smart Cart (`wsp-luxury-cart`)](#35-smart-cart)
   - [3.6 My Account Dashboard (`wsp-account-dashboard`)](#36-my-account-dashboard)
   - [3.7 Loyalty Points, VIP Tiers & Notifications (`wsp-loyalty-points`)](#37-loyalty-points-vip-tiers--notifications)
   - [3.8 Gift Wrapping & Greeting Cards (`wsp-gift-wrapping`)](#38-gift-wrapping--greeting-cards)
   - [3.9 Growth Intelligence: Recommendations, Price Alerts, Back-in-Stock Waitlist, Second Purchase & Contacts](#39-growth-intelligence)
   - [3.10 Product Reviews & Media Hub (`wsp-reviews-media`)](#310-product-reviews--media-hub)
   - [3.11 Commercial Conversion Suite: Checkout Builder, Order Bumps, Bundles, Abandoned Cart, Live Search & ROI](#311-commercial-conversion-suite)
   - [3.12 AI Sales Layer: Hub, Semantic Search, Concierge, Live Chat, Copywriter & RFM](#312-ai-sales-layer)
   - [3.13 Growth Automation: Flow Builder, 1-Click Upsell, Dynamic Pricing, A/B Testing & Webhook Hub](#313-growth-automation)
   - [3.14 Store Experience: Header, Stories, Quiz, Spin & Win, Size Guide, Social Proof & Promo Bar](#314-store-experience)
   - [3.15 Customers & Orders: Store Credit, Customizer, Pre-Order, Wholesale & Order Tracking](#315-customers--orders)
   - [3.16 Performance & SEO: Funnel Analytics, Asset Optimizer, Structured Data & Merchant Feeds](#316-performance--seo)
4. [Global Dashboard Overrides & Sync](#4-global-dashboard-overrides--sync)
5. [Security & Diagnostics](#5-security--diagnostics)
6. [Shortcodes & Elementor Slugs Reference](#6-shortcodes--elementor-slugs-reference)
7. [Developer Filters & Actions](#7-developer-filters--actions)
8. [Automated Testing](#8-automated-testing)

---

## 1. Installation & Quick Start
1. Ensure WordPress **6.0+**, PHP **7.4+** (8.1+ recommended), and **WooCommerce 7.0+** are active.
2. Upload `veltron-commerce-7.9.0.zip` via **Plugins -> Add New -> Upload Plugin** and activate **Veltron Commerce**.
3. Open **Veltron Commerce -> Dashboard & Modules** (`admin.php?page=wsp-dashboard`) to inspect the **Environment & Dependency Readiness Advisor**, toggle individual modules/widgets, run the **Magic Setup Wizard** (`wsp-setup-wizard`), and set your **Store Brand Display Name**.
4. All modules, presets, Loop Builder widgets, Smart Cart, Showcase, Filter Suite, Loyalty Engine, and Growth features are 100% unlocked out of the box with no license keys required.
5. Note: **Template Takeover is OFF by default** on every surface (`single_product`, `shop_archive`, `cart`, `checkout`, `my_account`), ensuring your current store layout stays untouched until explicitly enabled.

---

## 2. Admin Navigation Architecture
All screens inside **Veltron Commerce** share a unified 2-tier categorized navigation header and grouped WordPress sidebar menu:

| Category | Screens |
|---|---|
| **Overview & Setup** | `Dashboard & Modules` (`wsp-dashboard`), `Magic Setup Wizard` (`wsp-setup-wizard`), `Template Takeover` (`wsp-template-takeover`) |
| **AI** | `AI Hub` (`wsp-ai-hub`), `AI Concierge` (`wsp-ai-concierge-settings`), `AI Search` (`wsp-ai-search-settings`), `Copywriter` (`wsp-ai-copywriter`), `Live Chat` (`wsp-ai-live-chat`), `RFM & Risk Guard` (`wsp-ai-rfm`) |
| **Growth Automation** | `Flow Builder` (`wsp-flow-builder`), `1-Click Upsell` (`wsp-upsell-oneclick`), `Dynamic Pricing` (`wsp-dynamic-pricing`), `A/B Testing` (`wsp-ab-testing`), `Webhook Hub` (`wsp-webhook-hub`) |
| **Store Experience** | `Header & Mega Menu` (`wsp-header-builder`), `Stories & Lookbook` (`wsp-stories`), `Quiz Finder` (`wsp-quiz-finder`), `Spin & Win` (`wsp-spin-win`), `Size Guide` (`wsp-size-guide`), `Social Proof` (`wsp-social-proof`), `Promo Bar` (`wsp-promo-bar`) |
| **Customers & Orders** | `Store Credit` (`wsp-store-credit`), `Product Customizer` (`wsp-product-customizer`), `Pre-Order & ETA` (`wsp-preorder-eta`), `Wholesale Portal` (`wsp-wholesale`), `Order Tracking` (`wsp-order-tracking`) |
| **Performance & SEO** | `Funnel Analytics` (`wsp-funnel-analytics`), `Asset Optimizer` (`wsp-asset-optimizer`), `SEO & Merchant Feeds` (`wsp-seo-feeds`) |
| **Storefront Builders** | `Product Page Design` (`wsp-product-design`), `Smart Filter & Indexer` (`wsp-smart-suite`), `Product Showcase` (`wsp-luxury-showcase`), `Smart Cart` (`wsp-luxury-cart`), `Account Dashboard` (`wsp-account-dashboard`) |
| **Growth & Loyalty** | `Loyalty & Points` (`wsp-loyalty-points`), `Points Holders` (`wsp-loyalty-points-awarded`), `Recommendations` (`wsp-recommendations`), `Price Alerts & Wishlist` (`wsp-price-alerts`), `Second Purchase` (`wsp-second-purchase`), `Contacts & Messaging` (`wsp-contacts-messaging`), `Gift Wrapping & Cards` (`wsp-gift-wrapping`), `Reviews & Media` (`wsp-reviews-media`) |
| **Docs & Diagnostics** | `Docs & Guides` (`wsp-docs`), `Security & Diagnostics` (`wsp-diagnostics`) |

Foreign third-party `admin_notices` are automatically quarantined on all Hub screens (`Admin_Hub::isolate_hub_admin_notices()`), keeping the workspace free of unrelated plugin notices.

---

## 3. Module Reference

### 3.1 Single Product Builder
- **Widgets**: `wsp_full_product` (all-in-one builder) plus 14 modular widgets (`wsp_breadcrumbs`, `wsp_title`, `wsp_rating_meta`, `wsp_price`, `wsp_short_highlights`, `wsp_add_to_cart`, `wsp_gift_wrap`, `wsp_shipping_bar`, `wsp_info_notice`, `wsp_trust_actions`, `wsp_gallery`, `wsp_tabs`, `wsp_related`, `wsp_sticky_bar`).
- **Presets**: `Modern Bento Studio`, `Editorial`, `Classic`, `Obsidian Velvet Dark`, `Nordic Frost Minimal`.
- **Compatibility**: Supports WCBoost Variation Swatches, WoodMart galleries/size guides, and standard WooCommerce variable/simple/grouped/external products.

### 3.2 Universal Template Takeover
- Path: **Veltron Commerce -> Template Takeover** (`wsp-template-takeover`).
- Each of the 5 store surfaces (`Single Product`, `Shop & Archives`, `Cart`, `Checkout`, `My Account`) independently supports:
  - `off` — Yield completely to your active theme or Theme Builder.
  - `builtin` — Render Veltron Commerce's built-in responsive layout (including overriding WooCommerce Checkout Blocks when `Checkout` takeover is enabled).
  - `elementor` — Render any saved Elementor template ID (Free or Pro), with optional Polylang per-language overrides and wrapper modes (`Theme Header/Footer`, `FSE Block Template`, or `Canvas`).

### 3.3 Smart Filter, Indexer & Batch Processor
- Path: **Veltron Commerce -> Smart Filter & Indexer** (`wsp-smart-suite`).
- Widgets: `aurashop_smart_filter`, `aurashop_product_archive`, `aurashop_product_showcase`.
- Smart Spec Table: `{prefix}aurashop_smart_index` stores normalized facets (color, material, purity, stone, sizes, dietary, fragrance notes, gender) extracted from attributes + product content.
- **Chunked Batch Processor (`Batch_Processor`)**: Processes large product catalogs in safe AJAX chunks (10–200 products/request) for full rebuilds, incremental missing/stale indexing, swatch cache refreshes, and orphan row cleanup.
- Automatic hooks keep the index synchronized on `save_post_product`, `woocommerce_update_product`, `wp_trash_post`, `untrash_post`, and `before_delete_post`.

### 3.4 Product Showcase
- Path: **Veltron Commerce -> Product Showcase** (`wsp-luxury-showcase`).
- Widget: `likadeo_ultimate_products` · Shortcodes: `[veltron_showcase]` / `[veltron_products]` (legacy `[likadeo_showcase]` / `[likadeo_products]` preserved).
- Supports 5 card styles (`studio`, `maison`, `arch`, `cameo`, `float`), 5 color moods, source presets (`all`, `featured`, `on_sale`, `best_selling`, `manual`), category/tag inclusion & exclusion, live swatch photo preview, and AJAX add-to-cart.

### 3.5 Smart Cart
- Path: **Veltron Commerce -> Smart Cart** (`wsp-luxury-cart`).
- Widget: `likadeo_luxury_cart` · Shortcodes: `[veltron_cart]` (legacy `[likadeo_cart]` / `[wsp_cart]` preserved).
- Presets: `classic`, `minimal_pure`, `obsidian_vip`, `warm_sand`, `aurora_glass`, `grocery_market`, `bistro_warm`, `perfume_noir`.
- Features a streamlined `fast_2step` express cart (default), `single_page` 1-view express mode, and full `multistep` guided cart mode, 7-layer auto-replenishing smart pairings, multi-tier reward milestones, shareable signed bag links (`wsp_share_bag_<token>`), save-for-later, quick-view variant switcher, and instant loyalty redemption.

### 3.6 My Account Dashboard
- Path: **Veltron Commerce -> Account Dashboard** (`wsp-account-dashboard`).
- Widget: `likadeo_account_dashboard` · Shortcodes: `[veltron_dashboard]` / `[veltron_account]` (legacy `[likadeo_dashboard]` / `[wsp_account_dashboard]` preserved).
- Endpoints: `loyalty-points`, `wsp-gifts`, `wsp-price-alerts`, `widerruf` (Withdrawal / Easy Return configurable via shortcode, URL, or Terms/Privacy fallback).

### 3.7 Loyalty Points, VIP Tiers & Notifications
- Path: **Veltron Commerce -> Loyalty & Points** (`wsp-loyalty-points`) and **Points Holders** (`wsp-loyalty-points-awarded`).
- Shortcodes: `[veltron_loyalty_account]`, `[veltron_loyalty_card]`, `[veltron_cart_loyalty_bar]` (legacy `[wsp_loyalty_*]` & `[wsp_cart_loyalty_bar]` preserved).
- Ledger Table: `{prefix}wsp_loyalty_ledger`.
- Features: Order/signup/review/photo/referral/birthday point rules, configurable VIP Tier multipliers, automatic Polylang customer language tracking, RTL/LTR HTML emails, and multi-driver SMS (`WP SMS`, `PWooSMS`, `Digits`, `Twilio`, `Kavenegar`, `IPPanel`, `Melipayamak`, `Webhook`).

### 3.8 Gift Wrapping & Greeting Cards
- Path: **Veltron Commerce -> Gift Wrapping & Cards** (`wsp-gift-wrapping`).
- Widget: `wsp_gift_wrap` (single-product selector, cart/checkout dynamic fee & order metadata integration, HPOS-compatible).

### 3.9 Growth Intelligence
- **Personalized Recommendations** (`wsp-recommendations`): Affinity-ranked archive strips, smart related products, and lazy-loaded similar-product nudges (`wsp_personalized_carousel`, `[wsp_personalized_carousel]`).
- **Price Drop Alerts & Wishlist Analytics** (`wsp-price-alerts`): Tracks watchlists & behavioral signals in `{prefix}wsp_product_signals`, dispatches automated or manual price-drop alerts, and syncs WooCommerce, WoodMart, YITH, TI, and WPC wishlists.
- **Second Purchase Engine** (`wsp-second-purchase`): Recommends the best next item per buyer, renders My Account spotlight cards (`[wsp_second_purchase]`), provides an admin draft/edit email studio, and supports single-customer security locks on WooCommerce coupons.
- **Contacts & Messaging** (`wsp-contacts-messaging`): Unified customer contact directory (`{prefix}wsp_contacts_messages`), `[wsp_contact_form]` capture shortcode, and direct Email/SMS/WhatsApp outreach.

### 3.10 Product Reviews & Media Hub
- Path: **Veltron Commerce -> Reviews & Media** (`wsp-reviews-media`).
- Supports photo & short video customer uploads (`wsp_review_nonce` verified + IP/product rate-limited), bulk moderation following standard WordPress Discussion & WooCommerce rules, and media deletion with product featured/gallery attachment safety checks.

### 3.11 Commercial Conversion Suite
- **Checkout Studio, WoodMart Protection, Polylang Intelligence & Order Bumps (`wsp-checkout-bump`)**: Elementor widget `wsp_checkout_builder` and shortcode `[veltron_checkout layout="step_2_express|step_3_luxury|modern_split|standard" preset="atelier_gold|minimal_pure|obsidian_vip|nordic_glass"]`, WoodMart & Bootstrap `.col-1`/`.col-2` grid guard (`syncThemeGridAdapters()`), custom Elementor template protection (`is_user_elementor_checkout()`), 8-language Polylang UI/field localization with per-language admin tabs and anti-Persian-leakage protection, Interactive Split-Screen Live Preview Studio, visual Checkout Field Builder (toggle/reorder/resize 50%/100%, rename, add HPOS-safe custom fields displayed in Order Admin & Emails), inline `+/-` checkout qty controls (`wsp_co_update_item_qty`), broken payment icon healer, live AJAX `wsp_toggle_order_bump`, and post-purchase Loyalty & Friend Referral Thank-You cards.
- **Tiered Bulk Pricing, Category Rules & FBT Bundles (`wsp-bundles-pricing`)**: Storewide, category-level (`Product > Category > Storewide`), and per-product bulk quantity discount tiers (`[veltron_tiered_pricing]`) with variation-aware live recalculation and cart badges alongside customizable Polylang-aware Frequently Bought Together bundles (`[veltron_fbt]`, AJAX `wsp_add_fbt_bundle`) in a 3-tab visual admin builder.
- **Abandoned Cart Recovery, Email Studio & Admin Reports (`wsp-abandoned-carts`)**: Action Scheduler (`900s`) + WP-Cron capture & recovery flow in `{prefix}wsp_abandoned_carts` (schema `1.1.0` with `sent_lang` & `last_error`), per-language editable Stage 1 & Stage 2 email templates with Live Preview & Test Email sender, 8-language zero-Persian-leakage defaults, language filter audit log, HMAC `?wsp_recover_cart` one-click restore links, auto-generated single-use `VELTRON-*` coupons, and automated (`daily`/`weekly`) + instant + on-demand Admin Summary Reports sent to `admin_email`.
- **Back-in-Stock Waitlist (`wsp-price-alerts&tab=waitlist`)**: Extends `{prefix}wsp_product_signals` (`signal_type='restock'`) with automatic stock-restoration hooks and Action Scheduler email dispatch.
- **Instant SKU Live Search & Native Compare Drawer (`wsp_live_search`, `[veltron_live_search]`)**: Cached Polylang-aware live product/SKU dropdown and theme-agnostic floating Compare Dock & Differences-Only Matrix.
- **Revenue Attribution & ROI Analytics (`wsp-roi-analytics`)**: `{prefix}wsp_attribution_ledger` tracking attributed orders and revenue per growth module alongside the Dashboard ROI banner.

### 3.12 AI Sales Layer

All six AI screens live under the **AI** tab and share one settings store (`wsp_ai_settings`): provider, model, API key, temperature and the per-module on/off switches. A connection test writes its result to the `wsp_ai_last_test` transient. Usage is rolled up in `{prefix}wsp_ai_usage_log`, so token spend is visible per module.

| Module | Class | What it does |
|---|---|---|
| **AI Hub** | `class-ai-hub.php` | Central settings + connection test + usage rollup. |
| **AI Catalog** | `class-ai-catalog.php` | Builds the semantic index (`wsp_ai_catalog_idx_*` transients, `wsp_ai_catalog_rev` version) and provides `index()`, `card()` and `cart_complements()`. Variable products are never marked addable from a card. |
| **AI Search** | `class-ai-search.php` | `[veltron_ai_search]` + the `wsp_ai_search` Elementor widget. Natural-language → product matches. |
| **AI Concierge** | `class-ai-concierge.php` | `[veltron_ai_concierge]` conversational product finder with a floating launcher. |
| **AI Live Chat** | `class-ai-live-chat.php` | Visitor ↔ agent desk over `{prefix}wsp_ai_chat_sessions` / `wsp_ai_chat_messages`, with AI drafts and polling. |
| **AI Copywriter** | `class-ai-copywriter.php` | Generates product titles/descriptions and stores the result as `_wsp_seo_title` / `_wsp_seo_description`. |
| **AI RFM** | `class-ai-rfm.php` | Scores every customer into `{prefix}wsp_ai_rfm` (R/F/M quintiles, segment, churn risk, second-purchase likelihood, COD risk) and sends win-back mail. |

**Behaviour to know:** every module is off until an API key is saved, and each one is feature-flagged in the Dashboard. `AI_RFM` fires `wsp_rfm_segment_changed( $email, $old, $new )` only when a customer actually moves segment (previous segment is cached 45 days), so Webhook Hub flows do not fire on every re-score.

### 3.13 Growth Automation

| Module | Option | Storage | Notes |
|---|---|---|---|
| **Flow Builder** | `wsp_flows` | `{prefix}wsp_flow_runs` | Visual nodes: condition → action → wait → end. Cron `wsp_flows_tick` advances waiting runs. Fires `wsp_flow_run_completed` on **both** the explicit `end` node and the fall-through path. |
| **1-Click Upsell** | `wsp_upsell_config` | order meta `_wsp_upsell_*` | Post-purchase offer charged to the saved card. Fires `wsp_upsell_accepted`. |
| **Dynamic Pricing** | `wsp_pricing_rules` | — | Bulk / role / BOGO / cart-total / scheduled rules. |
| **A/B Testing** | `wsp_ab_tests` | cookies `wsp_ab`, `wsp_ab_uid` | Assignment is deterministic (`crc32(uid|test_id)`), never random — a visitor always sees the same variant. A winner is only declared at ≥95 % confidence **and** ≥30 orders. |
| **Webhook Hub** | `wsp_webhooks` | `{prefix}wsp_webhook_log` (200 rows) | Outbound HMAC `sha256=`, retries at 60/300/1800 s. Inbound endpoint `?wsp_webhook=<token>`. |

### 3.14 Store Experience

| Module | Option / storage | Public surface |
|---|---|---|
| **Header Builder** | `wsp_header_config` | Replaces/pads the site header; cookie `wsp_hb_hide` remembers a collapsed mobile bar. |
| **Stories & Lookbook** | CPT `wsp_story`, meta `_wsp_slides` (≤12) | `[veltron_stories]`; AJAX `wsp_story_add_to_cart` (variable products redirect to the product page). |
| **Quiz Finder** | `wsp_quizzes` | `[veltron_quiz]`; answers scored against the catalog, ≤6 simple in-stock suggestions, e-mail captured to `wsp_quiz_lead_{md5}`. |
| **Spin & Win** | `wsp_spin_config` | `[veltron_spin_win]`; the winner is drawn **server-side** (`draw()` weighted), replay blocked by `wsp_spin_{md5(fingerprint)}`. |
| **Size Guide** | `wsp_size_guides` + `wsp_size_guides_cfg` | `[veltron_size_guide]`; ring-size and bracelet-size templates, cm/mm/inch conversion, JSON payload in `data-wsp-size`. |
| **Social Proof** | `wsp_social_proof` | `.wsp-sp` block carrying `data-product`; viewers = distinct 15-minute `product_view` sessions + `viewer_base`; low-stock and bestseller (`total_sales` ≥ 20) nudges. |
| **Promo Bar** | `wsp_promo_config` | `[veltron_countdown to="..."]` / `[wsp_countdown]`; dismissal cookie `wsp_promo_hide` (7 days); sticky CTA below 900 px. |

### 3.15 Customers & Orders

| Module | Option | What it adds |
|---|---|---|
| **Store Credit** | `wsp_credit_config` | Ledger `{prefix}wsp_credit_ledger` (schema `wsp_credit_db`). HMAC customer keys, checkout redemption capped by `max_percent` of the subtotal, refund-to-credit, My Account `wsp-credit` endpoint, `[veltron_store_credit]`. Fires `wsp_store_credit_adjusted`. |
| **Product Customizer** | `wsp_customizer_config` | Field builder (text / textarea / select / checkbox / file ≤10) targeted by product or category — **both empty means every product**. Fee added in `woocommerce_before_calculate_totals`; the guard is request-local on purpose, so the price never reverts between requests. Values land on the order line as `_wsp_custom_{key}`. |
| **Pre-Order & ETA** | `wsp_preorder_config` | Status `wc-wsp-preordered`, release date `_wsp_release_date`, hourly cron `wsp_preorder_release`, scope `dates` or `out_of_stock` (+14-day fallback), quantity cap, e-mail note. |
| **Wholesale Portal** | `wsp_wholesale_config` | Role `wsp_wholesale`, three tiers (default 20/30/40 % at 6/12/24 units), per-product `_wsp_wholesale_price` wins over the tier, min-qty and min-order-value validation, `[veltron_wholesale_list]` / `[veltron_wholesale_apply]`. |
| **Order Tracking** | `wsp_tracking_config` | Guest lookup by order number + billing e-mail (or a signed `key`), step timeline from real status, up to 6 parcels per order (`_wsp_shipments`) with carrier deep links, `[veltron_order_tracking]`. |

### 3.16 Performance & SEO

| Module | Option | What it does |
|---|---|---|
| **Funnel Analytics** | `wsp_funnel_config` | Records `funnel_product_view` → `funnel_add_to_cart` → `funnel_checkout_start` → `funnel_order_placed` in `{prefix}wsp_events`, deduplicated by an anonymous visitor id (cookie `wsp_vid`, 90 days), first-touch channel in `wsp_src`. Order meta `_wsp_source` / `_wsp_visitor`. Honours `DNT: 1`. |
| **Asset Optimizer** | `wsp_asset_config` | Defer / emoji / embed / jQuery-Migrate / cart-fragments / LCP preload / lazy iframes / head cleanup, plus a **measured** loopback report (scripts, styles, inline CSS, local asset bytes, images without alt). jQuery, WooCommerce and checkout handles are never deferred. |
| **SEO & Merchant Feeds** | `wsp_seo_config` | JSON-LD graph (`Organization`, `WebSite` + `SearchAction`, `Product`, `AggregateOffer`, `BreadcrumbList`) that **replaces** WooCommerce's duplicate, visible breadcrumbs, robots.txt rules, and three feeds: `?wsp_feed=google` (RSS + `g:`), `?wsp_feed=meta` (CSV), `?wsp_feed=bing` (TSV). Cached `wsp_feed_cache_*`, rebuilt on product save. |

**Operational note:** the three feeds are public URLs by design (merchant centres must fetch them unauthenticated). They expose product title, price, stock, SKU and image URL — nothing customer-related.

---

## 4. Global Dashboard Overrides & Sync
When **Enforce Global Override** is active on **Product Page Design** (`wsp-product-design` / `#wsp-global-product-defaults`) or within `Smart Cart`, `Account Dashboard`, `Product Showcase`, or `Smart Filter & Indexer`, Dashboard settings immediately override pre-saved Elementor widget defaults site-wide via `Admin_Hub::apply_global_product_settings()` without manually re-editing Elementor pages.

---

## 5. Security & Diagnostics
- Open **Veltron Commerce -> Security & Diagnostics** (`wsp-diagnostics`) to verify:
  - PHP & required extensions (`json`, `mbstring`, `openssl`, `gd`)
  - WooCommerce + HPOS compatibility status
  - `{prefix}wsp_loyalty_ledger` & `{prefix}aurashop_smart_index` schema health
  - Smart Spec Index coverage, stale records & orphaned rows
  - Privileged AJAX & `admin_post_` hook presence
  - Absence of `extract()` & enforcement of publish/password/nonce/rate-limit guards in public endpoints
  - Admin notice quarantine & translation `.mo` presence
- Export sanitized JSON diagnostic reports via **Download Sanitized Report (.json)**.
- Security highlights introduced in v7.0.0:
  - Public review submission requires a valid `wsp_review_nonce` and enforces a transient rate limit of 5 submissions per 10 minutes per IP+product, respecting WordPress moderation settings unconditionally.
  - Review media uploads validate `wsp_review_nonce` and restrict extensions strictly to server-verified image/video MIME mappings.
  - Shared Cart Bag URLs store cart items server-side in single-use, 24-hour HMAC-verified `wsp_share_bag_<token>` transients rather than encoding raw cart payloads into query strings.

---

## 6. Shortcodes & Elementor Slugs Reference
- **Primary & Legacy-Compatible Shortcodes**:
  - Showcase: `[veltron_showcase]`, `[veltron_products]` (aliases: `[likadeo_showcase]`, `[likadeo_products]`)
  - Cart: `[veltron_cart]` (aliases: `[likadeo_cart]`, `[wsp_cart]`)
  - Account Dashboard: `[veltron_dashboard]`, `[veltron_account]` (aliases: `[likadeo_dashboard]`, `[wsp_account_dashboard]`)
  - Loyalty: `[veltron_loyalty_account]`, `[veltron_loyalty_card]`, `[veltron_cart_loyalty_bar]` (aliases: `[wsp_loyalty_account]`, `[wsp_loyalty_dashboard_card]`, `[wsp_cart_loyalty_bar]`, `[wsp_cart_progress_bar]`)
  - Growth & Utility: `[wsp_personalized_carousel]`, `[wsp_price_alert_button]`, `[wsp_second_purchase]`, `[wsp_contact_form]`
  - AI (v7.9.0): `[veltron_ai_search]`, `[veltron_ai_concierge]`
  - Store Experience (v7.9.0): `[veltron_stories]`, `[wsp_stories]`, `[veltron_quiz]`, `[wsp_quiz]`, `[veltron_spin_win]`, `[wsp_spin_win]`, `[veltron_size_guide]`, `[wsp_size_guide]`, `[veltron_countdown to=""]`, `[wsp_countdown to=""]`
  - Customers & Orders (v7.9.0): `[veltron_store_credit]`, `[wsp_store_credit]`, `[veltron_wholesale_list]`, `[veltron_wholesale_apply]`, `[veltron_order_tracking]`, `[wsp_order_tracking]`
- **Backward-Compatible Elementor Widget Slugs**:
  - `wsp_full_product` + 14 `wsp_*` modular slugs + 8 `wsp_loop_*` Loop Builder slugs + `wsp_personalized_carousel`
  - `likadeo_account_dashboard`, `likadeo_luxury_cart`, `likadeo_ultimate_products`
  - `aurashop_smart_filter`, `aurashop_product_archive`, `aurashop_product_showcase`

---

## 7. Developer Filters & Actions
- `wsp_loyalty_send_sms` — Hook custom SMS provider transport (`$phone, $message, $event, $lang, $user_id`).
- `aurashop_before_filter_query` / `aurashop_after_filter_query` — Customize filtered product queries.
- `wsp_cart_smart_strings` — Filter Smart Cart multilingual UI string dictionary.
- `wsp_flow_run_completed` — `(int $run_id, string $flow_id, array $context)`; fired when a flow run finishes.
- `wsp_rfm_segment_changed` — `(string $email, string $old, string $new)`; fired only on a real segment move.
- `wsp_store_credit_adjusted` — `(int $user_id, float $amount, string $reason, float $balance)`.
- `wsp_wholesale_application` — `(int $user_id, array $fields)` after a B2B application is submitted.
- `wsp_upsell_accepted` — `(\WC_Order $order, \WC_Product $product)`.
- `wsp_asset_lcp_image` / `wsp_asset_protected_handles` — Override the preloaded LCP image and the never-defer script list.

---

## 8. Automated Testing
Run the included verification suites from the plugin root directory:
- **PHP Unit & Integration Suite** (works standalone CLI or under WP):
  ```bash
  php tests/run-tests.php
  ```
- **Static AST, Security, JS/CSS & i18n Integrity Suite**:
  ```bash
  python3 tests/verify-all.py
  ```

The release gate used for v7.9.0 also includes:

```bash
# PHP 7.4 compatibility (the plugin's floor)
php -l <file>            # or an AST pass over all 160 files
# Every front-end script
for f in assets/js/*.js; do node --check "$f"; done
```

Expected at v7.9.0: **18/18 verify-all checks PASS**, 160 PHP files with 0 syntax errors,
0 PHP 7.4 parse failures, 35 JS files with 0 errors, and 0 missing assets referenced from PHP.
