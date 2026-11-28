# Veltron Commerce 7.9.0 — فهرست کامل افزوده‌ها

مقایسهٔ بستهٔ نهایی با نسخهٔ ۷.۸.۷ (آرشیو رسمی).

---

## خلاصهٔ عددی

| سنجه | ۷.۸.۷ | ۷.۹.۰ | افزوده |
|---|---|---|---|
| فایل کل | ۱۶۳ | ۲۵۰ | **+۸۷** |
| کلاس PHP | — | — | **+۳۱** |
| ویجت المنتور | — | — | **+۲** |
| فایل CSS | — | — | **+۲۷** |
| فایل JS | — | — | **+۲۷** |
| خط کد | — | — | **+۳۴٬۱۱۵** (PHP ۲۱٬۵۶۶ / JS ۵٬۹۷۵ / CSS ۶٬۵۷۴) |
| هوک (`add_action`/`add_filter`) | ۵۶۳ | ۸۱۳ | **+۲۵۰** |
| رشتهٔ ترجمه در `.pot` | ۵٬۹۴۱ | ۶٬۶۷۵ | **+۷۳۴** |
| صفحهٔ مدیریت جدید | — | — | **+۲۵** |
| شورت‌کد جدید | — | — | **+۱۸** |

---

## ۱) کلاس‌های PHP جدید (۳۱ فایل)

### لایهٔ هوش مصنوعی (۹ فایل)
| فایل | کار |
|---|---|
| `class-ai-core.php` | هستهٔ تنظیمات، کلید API، جدول‌های گفتگو، مصرف توکن |
| `class-ai-hub.php` | صفحهٔ مرکزی AI + تست اتصال |
| `class-ai-catalog.php` | ایندکس معنایی کاتالوگ، `index()`، `card()`، پیشنهاد مکمل سبد |
| `class-ai-search.php` | جست‌وجوی زبان طبیعی (`[veltron_ai_search]`) |
| `class-ai-concierge.php` | مشاور خرید گفتگویی (`[veltron_ai_concierge]`) + لانچر شناور |
| `class-ai-live-chat.php` | میز پشتیبانی زندهٔ بازدیدکننده ↔ اپراتور |
| `class-ai-copywriter.php` | تولید عنوان/توضیح محصول (`_wsp_seo_title`، `_wsp_seo_description`) |
| `class-ai-rfm.php` | امتیازدهی RFM، ریسک ریزش، خرید دوم، ریسک COD، کمپین بازگشت |
| `class-ai-settings.php` | صفحهٔ تنظیمات مشترک مدل/ارائه‌دهنده |

### زیرساخت و اتوماسیون رشد (۶ فایل)
| فایل | کار |
|---|---|
| `class-suite-util.php` | ابزار مشترک: جدول `wsp_events`/`wsp_flow_runs`، ردگیری، هدر/فوتر پنل، فیلدها، ۱۴ رشته × ۹ زبان |
| `class-flow-builder.php` | فلو‌ساز بصری با گره‌های شرط/اکشن/انتظار/پایان |
| `class-oneclick-upsell.php` | آپ‌سل بعد از خرید با یک کلیک |
| `class-dynamic-pricing.php` | قیمت‌گذاری پویا (عمده، نقش، BOGO، سبد، زمان‌بندی‌شده) |
| `class-ab-testing.php` | تست A/B با تخصیص قطعی و شرط معناداری آماری |
| `class-webhook-hub.php` | وبهوک خروجی با HMAC + اندپوینت ورودی + لاگ ۲۰۰ ردیفی |

### تجربهٔ فروشگاه (۷ فایل)
`class-header-builder.php` (هدر و مگامنو) · `class-stories.php` (استوری/لوک‌بوک) · `class-quiz-finder.php` (کوییز محصول) · `class-spin-win.php` (گردونهٔ شانس با قرعه‌کشی سمت سرور) · `class-size-guide.php` (راهنمای سایز با تبدیل واحد) · `class-social-proof.php` (اثبات اجتماعی زنده) · `class-promo-bar.php` (نوار تبلیغاتی + شمارش معکوس)

### مشتریان و سفارش‌ها (۵ فایل)
| فایل | کار |
|---|---|
| `class-store-credit.php` | کیف پول اعتباری با دفتر تراکنش و کلید HMAC |
| `class-product-customizer.php` | سفارشی‌ساز محصول (متن/متن بلند/انتخابی/چک‌باکس/فایل) با قیمت زنده |
| `class-preorder-eta.php` | پیش‌سفارش با تاریخ انتشار و وضعیت اختصاصی |
| `class-wholesale.php` | پورتال عمده‌فروشی با نقش و سه سطح تخفیف |
| `class-order-tracking.php` | ردیابی سفارش با تایم‌لاین واقعی و لینک شرکت‌های حمل |

### کارایی و سئو (۳ فایل)
| فایل | کار |
|---|---|
| `class-funnel-analytics.php` | قیف فروش چهار مرحله‌ای با انتساب کانال |
| `class-asset-optimizer.php` | بهینه‌سازی Core Web Vitals + گزارش اندازه‌گیری‌شده |
| `class-seo-feeds.php` | JSON-LD، بردکرامب، robots و سه فید تجاری |

### کمکی (۱ فایل)
`class-wsp-helpers.php` — توابع کمکی مشترک (از جمله `wsp_csv_safe()` برای جلوگیری از CSV Injection)

### ویجت‌های المنتور (۲ فایل)
`includes/widgets/class-ai-search-widget.php` · `includes/widgets/class-ai-concierge-widget.php`

---

## ۲) فایل‌های CSS جدید (۲۷ فایل)

```
wsp-suite.css              پوستهٔ مشترک پنل (متغیرها، کارت، جدول، دکمه، تاگل)
wsp-ai-admin.css           wsp-ai-chat.css          wsp-ai-concierge.css
wsp-ai-copywriter.css      wsp-ai-rfm.css           wsp-ai-search.css
wsp-flow-builder.css       wsp-oneclick-upsell.css  wsp-dynamic-pricing.css
wsp-ab-testing.css         wsp-header-builder.css
wsp-stories.css            wsp-stories-admin.css    wsp-quiz-finder.css
wsp-spin-win.css           wsp-size-guide.css       wsp-social-proof.css
wsp-promo-bar.css          wsp-store-credit.css     wsp-product-customizer.css
wsp-preorder.css           wsp-wholesale.css        wsp-order-tracking.css
wsp-funnel.css             wsp-asset-report.css     wsp-seo.css
```

هر فایل با پیشوند اختصاصی، پالت طلایی `#ad8348` / زغالی `#1f1d1b` / کرم `#faf6ef`، CSS منطقی برای RTL، و ریسپانسیو.

---

## ۳) فایل‌های JS جدید (۲۷ فایل)

```
wsp-ai-admin.js            wsp-ai-chat.js           wsp-ai-concierge.js
wsp-ai-copywriter.js       wsp-ai-rfm.js            wsp-ai-search.js
wsp-flow-builder.js        wsp-oneclick-upsell.js   wsp-dynamic-pricing.js
wsp-header-builder.js      wsp-stories.js           wsp-stories-admin.js
wsp-quiz-finder.js         wsp-quiz-admin.js        wsp-spin-win.js
wsp-spin-admin.js          wsp-size-guide.js        wsp-social-proof.js
wsp-promo-bar.js           wsp-store-credit.js      wsp-product-customizer.js
wsp-custom-admin.js        wsp-order-tracking.js    wsp-tracking-admin.js
wsp-funnel.js              wsp-asset-report.js      wsp-seo.js
```

همه vanilla JS (بدون وابستگی جز jQuery جاافتاده)، همه با `node --check` تأییدشده.

---

## ۴) وجوه ذخیره‌سازی جدید

### جدول‌های دیتابیس (۶ جدول)
| جدول | کاربرد |
|---|---|
| `{prefix}wsp_ai_chat_sessions` | نشست‌های گفتگوی زنده |
| `{prefix}wsp_ai_chat_messages` | پیام‌های گفتگو |
| `{prefix}wsp_ai_usage_log` | مصرف توکن به تفکیک ماژول |
| `{prefix}wsp_ai_rfm` | امتیاز RFM هر مشتری |
| `{prefix}wsp_events` | رخدادهای تحلیلی قیف |
| `{prefix}wsp_flow_runs` | نمونه‌های اجرای فلو |
| `{prefix}wsp_credit_ledger` | دفتر تراکنش کیف پول |

### گزینه‌ها (۲۱ گزینه)
`wsp_suite_db_version` · `wsp_flows` · `wsp_upsell_config` · `wsp_pricing_rules` · `wsp_ab_tests` · `wsp_webhooks` · `wsp_header_config` · `wsp_quizzes` · `wsp_spin_config` · `wsp_size_guides` · `wsp_size_guides_cfg` · `wsp_social_proof` · `wsp_promo_config` · `wsp_credit_config` · `wsp_credit_db` · `wsp_customizer_config` · `wsp_preorder_config` · `wsp_wholesale_config` · `wsp_tracking_config` · `wsp_funnel_config` · `wsp_asset_config` · `wsp_seo_config` (به‌علاوهٔ `wsp_ai_*`)

### متای جدید (۳۷ کلید `_wsp_*`)
سفارش: `_wsp_upsell*`، `_wsp_custom_*`، `_wsp_custom_fee`، `_wsp_release_date(s)`، `_wsp_is_preorder`، `_wsp_shipments`، `_wsp_source`، `_wsp_visitor`، `_wsp_credit_used`، `_wsp_refund_credited`، `_wsp_order_lang`، `_wsp_cod_risk`، `_wsp_risk_flagged`، `_wsp_needs_verification`، `_wsp_locked_email`
محصول: `_wsp_slides`، `_wsp_custom_fields`، `_wsp_release_date`، `_wsp_wholesale_price`، `_wsp_wholesale_min_qty`، `_wsp_seo_title/description`، `_wsp_highlights`، `_wsp_base_price`، `_wsp_tracking_number/url`
کاربر: `wsp_wholesale_tier`، `wsp_company`، `wsp_vat`، `wsp_wholesale_pending`

### نقش و کوکی جدید
- نقش `wsp_wholesale` (پورتال B2B)
- کوکی‌ها: `wsp_vid` + `wsp_src` (قیف)، `wsp_hb_hide` (هدر)، `wsp_promo_hide` (نوار)، `wsp_ab` + `wsp_ab_uid` (تست A/B)

---

## ۵) شورت‌کدهای جدید (۱۸ عدد)

```
[veltron_ai_search]  [veltron_ai_concierge]
[veltron_stories]    [wsp_stories]
[veltron_quiz]       [wsp_quiz]
[veltron_spin_win]   [wsp_spin_win]
[veltron_size_guide] [wsp_size_guide]
[veltron_countdown to=""]  [wsp_countdown to=""]
[veltron_store_credit]     [wsp_store_credit]
[veltron_wholesale_list]   [veltron_wholesale_apply]
[veltron_order_tracking]   [wsp_order_tracking]
```

---

## ۶) صفحه‌های مدیریت جدید (۲۵ صفحه در منوی Veltron Commerce)

**AI**: AI Hub · Concierge · Search · Copywriter · Live Chat · RFM
**رشد**: Flow Builder · 1-Click Upsell · Dynamic Pricing · A/B Testing · Webhook Hub
**تجربه**: Header · Stories · Quiz · Spin & Win · Size Guide · Social Proof · Promo Bar
**مشتریان**: Store Credit · Customizer · Pre-Order · Wholesale · Order Tracking
**کارایی/سئو**: Funnel Analytics · Asset Optimizer · SEO & Feeds

منو به ۶ دستهٔ تازه سازمان‌دهی شد: `ai` / `growth` / `experience` / `customers` / `insights` (+ دو دستهٔ قبلی).

---

## ۷) اندپوینت‌ها

- **۲۳ اکشن AJAX** عمومی/مدیر (`wsp_ai_*`, `wsp_story_add_to_cart`, `wsp_quiz_submit`, `wsp_spin_play`, `wsp_sp_created`، `wsp_credit_toggle`، `wsp_asset_scan` و…)
- **۳۹ هندلر `admin-post.php`** برای فرم‌های پنل
- **۳ فید عمومی**: `?wsp_feed=google` (RSS + `g:`) · `?wsp_feed=meta` (CSV) · `?wsp_feed=bing` (TSV)
- **۱ اندپوینت وبهوک ورودی**: `?wsp_webhook=<token>`
- **۲ صفحهٔ عمومی**: `?wsp_track=1` (ردیابی) و اندپوینت «حساب من» → `wsp-credit`
- **۲ کرون جدید**: `wsp_flows_tick` · `wsp_preorder_release`

---

## ۸) اصلاحات (Fixes) روی کد موجود

| فایل | اصلاح |
|---|---|
| `includes/class-product-customizer.php` | **باگ قیمت**: گارد `set_price()` در `cart_contents` (و در نتیجه در سشن WC) ذخیره می‌شد و در درخواست بعدی قیمت خط به قیمت خرده برمی‌گشت. حالا گارد فقط در محدودهٔ همان درخواست است و اگر WC دوباره محاسبه کند، قیمت نهایی بازاعمال می‌شود |
| `wsp-product-customizer.js` | قیمت فیلدها از `data-price` خوانده می‌شود، نه از پارس متن ارز (`+ €12.00`) که با جداکنندهٔ اعشار `,` و ارزهای غیر یورو می‌شکست |
| `includes/class-flow-builder.php` | `wsp_flow_run_completed` در مسیر fall-through هم شلیک می‌شود (قبلاً فقط در گرهٔ `end`) |
| `includes/class-ai-rfm.php` | `wsp_rfm_segment_changed` واقعاً شلیک می‌شود (فقط با تغییر سگمنت؛ سگمنت قبلی ۴۵ روز کش می‌شود) |
| `includes/class-ai-concierge.php` | هوک‌های تکراری `*_set_stock` حذف شد (`AI_Catalog` خودش ثبت کرده بود → flush دوباره) |
| `includes/class-abandoned-cart.php` | ۴ پارامتر `$_GET` با `sanitize_key( wp_unslash() )` پاک‌سازی شد |
| `includes/class-loyalty-points.php` | ۳ فیلد خروجی CSV با `wsp_csv_safe()` محافظت شد (جلوگیری از CSV Injection) |
| `includes/class-price-drop-wishlist.php` | همان محافظت CSV روی ۳ فیلد |
| `includes/class-diagnostics.php` | نام جدول اشتباه `wsp_loyalty_ledger` → `wsp_points_ledger` |
| `includes/class-plugin.php` | ثبت دو ویجت المنتور AI با try/catch و ثبت خطا در دیباگ |
| `templates/checkout/form-checkout.php` | گارد `WC()->cart` (جلوگیری از فتال در صورت نبود سبد) |
| `templates/checkout/review-order.php` | همان گارد |
| `tests/verify-all.py` | توکن نسخه به 7.9.0 و لیست زیرمنو به ۱۱ آیتم به‌روز شد |
| `uninstall.php` | پوشش کامل: ۷ جدول، همهٔ گزینه‌ها، نقش، آپشن‌های پیشوندی، کرون‌ها |

---

## ۹) مستندات و ابزار

- `CHANGELOG.md` → ۷۹ خط تازه برای 7.9.0 (رونوشت کامل ماژول‌ها + رفع باگ‌ها)
- `readme.txt` → `Stable tag: 7.9.0` + بخش چنجلاگ 7.9.0
- `DOCUMENTATION.md` → از **۷.۳.۰** به **۷.۹.۰** ارتقا یافت: ۵ بخش تازه (3.12 تا 3.16)، جدول ناوبری ۹ دسته‌ای، شورت‌کدها، هوک‌های توسعه‌دهنده، و بندهای تست. ۲۴ لینک فهرست بررسی و همه سالم
- `languages/wsp-elementor-product.pot` → **+۷۳۴ رشته** (۵٬۹۴۱ → ۶٬۶۷۵)
- `build-zip.sh` (تازه) → ساخت بازتولیدپذیر بستهٔ نصبی، نسخه از هدر افزونه خوانده می‌شود
- `veltron-commerce-7.9.0.zip` (تازه) → بستهٔ نصبی، ۲۶۸ فایل، ۳.۱ مگابایت

---

## ۱۰) وضعیت دروازه‌های نهایی

| بررسی | نتیجه |
|---|---|
| `tests/verify-all.py` | **۱۸/۱۸ PASS** |
| PHP 8.0 lint | **۱۶۰ فایل، ۰ خطا** |
| PHP 7.4 parse | **۰ خطا** |
| `node --check` | **۳۵ فایل JS، ۰ خطا** |
| ارجاعات دارایی | **۶۶ مرجع، ۰ گمشده** |
| `require_once` | **۷۴ مسیر، ۰ شکسته** |
| `::init()` | **۵۷ کلاس، ۰ ناموجود** |
| متدهای `Suite_Util::` | **۱۹ استفاده، ۰ ناموجود** |
| callback تایپو | **۰** |
| بالانس آکولاد CSS | همه فایل‌ها سالم |
| لینک‌های فهرست DOCUMENTATION | **۲۴ لینک، ۰ شکسته** |

---

## ۱۱) آنچه اضافه **نشد** (شفاف)

- **ترجمه‌های fa/de/fr** برای ۷۳۴ رشتهٔ جدید: رشته‌ها به `.pot` اضافه شدند ولی ترجمه‌شان خالی است — روی سایت انگلیسی نمایش داده می‌شوند. (ترجمهٔ ماشینی روی این حجم رابط کاربری، مخصوصاً فارسی، کیفیت قابل قبولی نمی‌دهد.)
- تست روی وردپرس/ووکامرس زنده: من در این محیط سایت اجرا نکردم؛ همهٔ بررسی‌ها ایستا/ساختاری‌اند.
