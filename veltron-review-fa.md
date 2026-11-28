# بررسی فنی پلاگین Veltron Commerce 7.8.7

> فایل بررسی‌شده: `veltron-commerce-7.8.7.zip` (تنها فایل موجود در ریپو) — تاریخ بررسی: ۲۰۲۶‑۱۱‑۲۸

---

## ۱. خلاصهٔ اجرایی

**این یک افزونهٔ واقعی و بسیار بزرگ وردپرسی است** (نه اسکریپت مخرب): یک سوئیت فروشگاهی برای ووکامرس + المنتور با ۱۵۸ فایل، ۱۲۷ فایل PHP (~۱۱۹ هزار خط)، ~۱۱٫۸ هزار خط JS و ~۲۶٫۸ هزار خط CSS.

- ✅ **بدون کد مبهم/مخفی**، بدون `eval`، بدون فراخوانی سرور لایسنس، بدون ارسال اطلاعات به سرور سازنده.
- ✅ امنیت پایه (nonce، capability، sanitize/escape، SQL آماده‌شده) در سطح خوبی رعایت شده؛ در اسکن‌ها هیچ بک‌دور یا رفتار مشکوکی پیدا نشد.
- ⚠️ چند **باگ واقعی و قابل رفع** دارد (ثابت تعریف‌نشده، عدم تطابق نام جدول لویالتی، تست‌های خراب) و چند **ریسک امنیتی متوسط** (اندپوینت عمومی بدون nonce، CSV Injection در دو خروجی، حذف اعلان‌های سایر افزونه‌ها).
- ⚠️ ادعای «سازگاری تست‌شده» به‌روز نیست (WC تا 9.5 / WP تا 6.8 / Elementor تا 3.26).

**نتیجه:** قابل استفاده است، اما قبل از استقرار روی سایت واقعی، لیست «اقدامات اولویت‌دار» انتهای سند را انجام دهید.

---

## ۲. روش بررسی

| بررسی | ابزار / روش | نتیجه |
|---|---|---|
| استخراج و سالم‌بودن آرشیو | `unzip` + مقایسهٔ فهرست فایل‌ها | سالم، flat ZIP، بدون فایل اضافه |
| سینتکس PHP (گرامر 7.4 و 8.0) | پارسر `php-parser` (چون PHP روی سندباکس نصب نیست) | **۰ خطا در ۱۲۷ فایل** |
| سینتکس JS | `node --check` روی ۸ فایل + بلوک‌های inline | **۰ خطا** |
| اسکن توابع خطرناک | grep روی eval/exec/unserialize/base64_decode/… | فقط ۲ مورد `base64_decode` که هر دو با HMAC امضا شده‌اند (سالم) |
| اسکن تماس‌های خارجی | grep روی `wp_remote_*`, `curl_*`, دامنه‌های hardcode | فقط درگاه‌های SMS اختیاری + Google OAuth — بدون phone-home |
| بازبینی امنیتی دستی | خواندن هندلرهای AJAX/REST، ذخیرهٔ تنظیمات، آپلود، خروجی CSV | جزئیات در بخش ۵ |
| اجرای تست‌های خود افزونه | `python3 tests/verify-all.py` | همه PASS (اما تست «توکن‌محور» است، نه عملکردی) |
| بررسی i18n | شمارش مدخل‌های pot/po/mo | ۵۹۴۲ رشته؛ fa: ۵۶ رشتهٔ ترجمه‌نشده، de/fr: ۸۵ |

**آنچه انجام نشد (محدودیت):** اجرای واقعی روی وردپرس/ووکامرس/MySQL و تست مرورگری E2E — یعنی خطاهای runtime (نه سینتکس) فقط با بازبینی کد ارزیابی شده‌اند.

---

## ۳. شناخت معماری (پلاگین چه می‌کند؟)

- **نام/نسخه:** Veltron Commerce 7.8.7، Text Domain `wsp-elementor-product`، Namespace `WSP_Elementor_Product` (به‌همراه کلاس‌های قدیمی‌تر `AuraShop_*` بدون namespace).
- **وابستگی‌ها:** ووکامرس **اجباری** است (در `wsp_bootstrap_plugin` چک می‌شود، بدون آن فقط اخطار نمایش می‌دهد). المنتور برای ویجت‌ها لازم است ولی شورت‌کدها بدون المنتور هم کار می‌کنند.
- **بوت‌استرپ:** `veltron-commerce.php` → ۴۱ فایل `require_once` (بدون autoloader) → فراخوانی `::init()` برای **۲۸ ماژول** در هر درخواست.
- **قابلیت‌ها (۳۷ ویجت المنتور + ۳۸ شورت‌کد + ۹ ویجت Loop Builder):**
  - Single Product Builder (ویجت all-in-one + ۱۴ ویجت ماژولار، ۵ پریست طراحی)
  - Template Takeover برای ۵ سطح (پیش‌فرض **خاموش** — رفتار درست)
  - Smart Cart (۷۹۹۵ خط!)، Checkout Studio (۵۹۷۷ خط)، Account Dashboard، Auth Studio (ورود/ثبت‌نام/OTP/Google OAuth)
  - Smart Filter + Indexer (جدول `aurashop_smart_index` با استخراج NLP مشخصات، ایندکس‌ریزی تکه‌ای AJAX)
  - Loyalty Points + VIP Tiers + SMS چند‑درگاهی (Twilio, Kavenegar, IPPanel, Melipayamak، Webhook)
  - Growth: Popup Studio (کمپین، کانت‌داون، کوپن)، Recommendations، Price Alerts/Waitlist، Abandoned Cart، Bundles، Revenue Attribution
  - Reviews & Media با آپلود عکس/ویدیو
- **پایگاه دادهٔ اختصاصی:** `wsp_points_ledger`، `wsp_product_signals`، `wsp_contacts_messages`، `wsp_abandoned_carts`، `wsp_attribution_ledger`، `wsp_ad_spend_ledger`، `aurashop_smart_index` (با گارد `dbDelta` و نسخهٔ DB).
- **لایسنس:** `License_Manager` عملاً یک stub است؛ همه‌چیز باز و هیچ اتصال خارجی ندارد (طبق ادعای readme: GPL، بدون کلید).

---

## ۴. نقاط قوت

1. **صداقت کد:** هیچ کد مبهم، دامنهٔ ناشناس، obfuscation یا cron مخفی وجود ندارد. تنها تماس‌های خارجی، درگاه‌های SMS و OAuth است که در UI قابل تنظیم‌اند.
2. **آمار sanitize/escape بالا:** `esc_attr` ۱۷۰۳، `esc_html` ۱۶۱۷، `wp_unslash` ۶۱۹، `absint` ۵۵۵ مورد.
3. **nonce و capability:** ۴۱ `check_ajax_referer`، ۲۷۰ `current_user_can`. ذخیره/ایمپورت تنظیمات ادمین هم capability دارد هم `check_admin_referer`.
4. **SQL:** ۱۶۱ کوئری `$wpdb`؛ محل‌های حساس با `prepare` پارامتری شده‌اند؛ interpolateهای بدون prepare عمدتاً نام جدول ثابت + `phpcs:ignore` مستند هستند.
5. **امضای داده‌ها:** دو blob base64 (cookie اتریبوشن و cfg سبد) با `hash_hmac` + `hash_equals` + `wp_salt` امضا شده‌اند — پیاده‌سازی درست.
6. **آپلود ریویو:** محدود به mime مجاز (jpg/png/gif/webp/mp4/webm/mov)، nonce + rate-limit بر اساس IP و محصول.
7. **CSV Injection:** تابع `csv_cell()` در Revenue Attribution درست پیاده شده (خنثی‌سازی `= + - @`).
8. **بارگذاری شرطی assets:** CSS/JS اصلی فقط روی صفحات product/cart/checkout/account یا صفحاتی که ویجت دارند لود می‌شود (`should_preload_assets`) — کار خوبی است.
9. **i18n و RTL:** فایل‌های pot/po/mo کامل (fa_IR, de_DE, fr_FR)، پشتیبانی RTL در JS (`isRtl`) و CSS.
10. **Takeover پیش‌فرض خاموش** و DB با version-guard ساخته می‌شود (نه در هر درخواست).

---

## ۵. یافته‌های امنیتی (با شدت)

| # | شدت | یافته | محل | توضیح |
|---|---|---|---|---|
| ۱ | 🟠 متوسط | اندپوینت فیلتر فروشگاه **بدون nonce** و REST با `permission_callback => __return_true` | `includes/suites/aurashop/includes/class-aurashop-ajax-handler.php:38,60,255-259` | `wp_ajax_nopriv_aurashop_filter` و `/wp-json/aurashop/v1/filter` هر payload ای را می‌پذیرند. فقط-خواندنی است ولی کوئری‌های سنگین DB را بدون احراز هویت اجرا می‌کند → سطح حملهٔ DoS/abuse. |
| ۲ | 🟠 متوسط | چند اندپوینت `nopriv` عمداً nonce ندارند | `class-popup-studio.php:49,52` (track/apply_coupon)، `class-price-drop-wishlist.php:116-121`، `class-smart-recommendations.php:96-98`، `class-luxury-showcase.php:158` | برای سازگاری با کش کامل صفحه، منطقی است؛ اما `ajax_track_popup_event` و `ajax_apply_coupon` **هیچ rate-limit ندارند** (برخلاف subscribe که دارد). |
| ۳ | 🟠 متوسط | CSV Injection در دو خروجی | `class-loyalty-points.php:5931` (display_name/email کاربر)، `class-price-drop-wishlist.php` export | دادهٔ کاربر با `fputcsv` خام نوشته می‌شود. `=cmd()` در نام کاربر می‌تواند در Excel اجرا شود. راه‌حل: همان `csv_cell()` موجود. |
| ۴ | 🟡 کم | حذف اعلان‌های سایر افزونه‌ها در صفحات هاب | `class-admin-hub.php:1783` (`isolate_hub_admin_notices`) | `remove_action` روی همهٔ callbackهای `admin_notices` غیر-WSP. فقط در صفحات خود افزونه اما می‌تواند اعلان امنیتی افزونهٔ دیگر (مثلاً هشدار آپدیت) را پنهان کند. |
| ۵ | 🟡 کم | حذف هوک‌های قالب/المنتور/WoodMart | `class-template-manager.php:230,847` | `strip_competing_template_hooks` با `template_include` قالب را کنار می‌زند؛ فقط وقتی Takeover روشن است — ولی تداخل با Theme Builderهای دیگر محتمل است. |
| ۶ | 🟡 کم | Client Secret گوگل در DOM فرم ادمین | `class-auth-studio.php:3375` | با `-webkit-text-security:disc` پنهان شده اما `value="..."` در HTML هست. استاندارد وردپرس است، ولی بهتر است placeholder + بازنویسی فقط در صورت تغییر. |
| ۷ | 🟡 کم | `$_GET['ac_test']` مستقیم در شرط/کلاس | `class-abandoned-cart.php:1745,1747` | فقط مقایسه با `'ok'` است و escape شده؛ ریسک ناچیز ولی بهتر است `isset` + `sanitize_key`. |
| ۸ | ⚪ اطلاع | ۱۲۲ مورد `WC()->cart` بدون گارد null | عمدتاً `templates/checkout/*.php` | در context واقعی مشکل‌ساز نیست (فقط در checkout لود می‌شوند) ولی اگر template از جای دیگری include شود → Fatal. `class-luxury-cart.php` خودش گارد درست دارد. |

**نبودِ ریسک‌های کلاسیک:** هیچ `eval`/`assert`/`shell_exec`/`unserialize` روی ورودی، هیچ `phpinfo`، هیچ `error_reporting(0)` پنهان‌کننده، هیچ iframe/script خارجی، هیچ فایل PHP با BOM یا کد قبل از `<?php`.

---

## ۶. باگ‌ها و ناسازگاری‌های واقعی

| # | شدت | مشکل | مدرک |
|---|---|---|---|
| ۱ | 🔴 بالا | **ثابت تعریف‌نشده:** `WSP_PLUGIN_BASENAME` هیچ‌جا `define` نشده ولی در Updater استفاده می‌شود. خوشبختانه `Updater::init()` هیچ‌جا صدا زده نمی‌شود (کد مرده)، اما اگر وصل شود → Fatal Error. | `includes/class-updater.php:36` — تنها occurrence در کل کد |
| ۲ | 🔴 بالا | **تست PHP خود افزونه خراب است:** `Updater::check_now()` وجود ندارد ولی تست صدایش می‌زند → `tests/run-tests.php` روی هر محیطی Fatal می‌شود. | `tests/run-tests.php:144` |
| ۳ | 🔴 بالا | **عدم تطابق نام جدول لویالتی:** کد جدول را `{prefix}wsp_points_ledger` می‌سازد و کوئری می‌زند، اما `uninstall.php` و `Diagnostics` دنبال `{prefix}wsp_loyalty_ledger` می‌گردند. نتیجه: Diagnostics همیشه «Missing» نشان می‌دهد و حذف کامل داده، جدول اصلی را **جا می‌گذارد**. | `class-loyalty-points.php:483` vs `uninstall.php:89` و `class-diagnostics.php:80` |
| ۴ | 🟠 متوسط | جدول `wsp_ad_spend_ledger` و `wsp_points_ledger` در لیست DROP حذف افزونه نیستند (`wsp_attribution_ledger` هست ولی ad_spend نه). | `uninstall.php:86-95` vs `class-revenue-attribution.php:103` |
| ۵ | 🟠 متوسط | **نسخه‌های ناهمگون مستندات:** DOCUMENTATION.md = v7.3.0، tests/run-tests.php = 7.3.0، verify-all.py = 7.5.0، readme/plugin = 7.8.7. | `DOCUMENTATION.md:1,32` |
| ۶ | 🟠 متوسط | **ادعای سازگاری قدیمی:** `WC tested up to: 9.5`، `Tested up to: 6.8`، `Elementor tested up to: 3.26` در حالی که در پایان ۲۰۲۶ نسخه‌های WP/WC/Elementor جلوترند. هیچ‌جا هم سازگاری با WC 10.x تست/اعلام نشده (و template overrideهای checkout حساس‌اند). | `veltron-commerce.php:13-17`، `readme.txt:4-7` |
| ۷ | 🟡 کم | هدر `Requires Plugins: woocommerce` (WP 6.5+) وجود ندارد؛ و المنتور به‌عنوان نیازمندی ویجت‌ها هیچ‌جا ذکر نشده. | `veltron-commerce.php` |
| ۸ | 🟡 کم | قیمت‌های دمو hardcode شده در Live Preview ادمین چک‌اوت (`$189`, `€284,00`) — فقط ادمین، ولی در فروشگاه‌های غیر دلاری گیج‌کننده است. | `class-checkout-conversion.php:5516-5625` |
| ۹ | 🟡 کم | کلاس‌های غول‌پیکر (Luxury_Cart ۷۹۹۵ خط، Loyalty ۶۵۳۷، Checkout ۵۹۷۷) → نگهداری و بازبینی سخت، ریسک رگرسیون بالا با هر تغییر. | اندازهٔ فایل‌ها |

---

## ۷. کارایی و کیفیت کد

- **وزن:** ۱۱ مگابایت کل افزونه که ۴ مگابایت آن فقط فایل‌های ترجمه است. `wsp-frontend.css` = ۲۹۲KB (~۴۶KB gzip)، `wsp-frontend.js` = ۱۶۹KB (~۳۹KB gzip).
- **بار بوت‌استرپ:** ۲۸ ماژول + ۴۱ require در هر request؛ بدون autoloader و بدون lazy-loading ماژول‌ها. روی هاست اشتراکی ضعیف محسوس است.
- **مثبت:** ایندکس‌ریزی و کوئری‌ها cache دارند (transient)، assets شرطی لود می‌شوند، schema با نسخه گارد شده، batch processor برای دسته‌های بزرگ وجود دارد.
- **گزارش خطا:** هوک `wp_should_handle_php_error` + نمایش خطای دقیق به ادمین (فقط `manage_options`) — برای دیباگ خوب، استاندارد همدلانه با وردپرس.
- **multisite:** هیچ آگاهی از multisite وجود ندارد؛ در شبکه‌ها تنظیمات per-site جدا می‌شود (برای اکثر فروشگاه‌ها اوکی).

## ۸. i18n و چندزبانی

- ۵۹۴۲ رشته در `.pot`؛ `fa_IR` (۵۶ ترجمهٔ خالی)، `de_DE`/`fr_FR` (۸۵ خالی).
- **الگوی دوگانه:** علاوه بر gettext، ۶۱۳۱ توکن فارسی/عربی به‌صورت دیکشنری‌های داخلی در ۳۶ فایل PHP hardcode شده (سبک افزونه‌های ایرانی). کار می‌کند اما با ترجمهٔ `.po` هم‌پوشانی دارد و متن یکسان دو مسیر ترجمه دارد.
- یکپارچگی با Polylang (کلاس اختصاصی ۳۲KB) و تشخیص زبان روی popup‌ها به‌خوبی پیاده شده است.

## ۹. تست‌ها

- `tests/verify-all.py` (۲۳۹۲ خط): ۱۹ دسته check، همه PASS — اما ماهیتش **grep روی توکن‌ها** است (مثلاً وجود یک نام متد در فایل)، نه تست رفتار. برای جلوگیری از رگرسیون اسمی مفید است، اما خطاهای منطقی را نمی‌گیرد.
- `tests/run-tests.php`: تست واحد شبیه‌سازی‌شده، ولی به‌خاطر `check_now()` **قابل اجرا نیست**.
- PHPUnit/تست یکپارچه با WC واقعی وجود ندارد.

---

## ۱۰. اقدامات اولویت‌دار پیشنهادی

**P1 — قبل از استفاده روی سایت واقعی:**
1. `WSP_PLUGIN_BASENAME` را تعریف کنید (`plugin_basename( __FILE__ )`) **یا** کد مردهٔ `Updater` را حذف و `Updater::init()` را وصل کنید.
2. تست `run-tests.php` را درست کنید (حذف `check_now` یا افزودن متد).
3. نام جدول لویالتی را یکدست کنید (`wsp_points_ledger` در Diagnostics/uninstall) و جدول‌های `wsp_ad_spend_ledger` را به DROP اضافه کنید.
4. برای `aurashop_filter` (AJAX/REST) rate-limit یا تأیید nonce (با گارد سازگار با کش) اضافه کنید؛ REST را حداقل به متدهای فقط-خواندنی محدود کنید.

**P2 — به‌زودی:**
5. `csv_cell()` را به خروجی‌های Loyalty و Price-Drop هم اعمال کنید.
6. نسخه‌های تست‌شده (WP/WC/Elementor) را به‌روز کنید و `Requires Plugins: woocommerce` اضافه کنید.
7. گارد `WC()->cart` در templateهای checkout یا اطمینان از context-only بودن آن‌ها.
8. `isolate_hub_admin_notices` را محدود کنید که اعلان‌های امنیتی/آپدیت افزونه‌های دیگر را حذف نکند (مثلاً فیلتر بر اساس prefix یا فقط `admin_notices` با priority خاص).

**P3 — بهبود مستمر:**
9. شکستن کلاس‌های غول‌پیکر (Luxury_Cart, Checkout, Loyalty) به سرویس‌های کوچک‌تر.
10. همگام‌کردن نسخهٔ DOCUMENTATION.md و تست‌ها با 7.8.7؛ افزودن CI (php -l + node --check + verify-all).
11. جایگزینی قیمت‌های دموی Live Preview با مقادیر واقعی/placeholder.
12. لود تنبل ماژول‌ها (فقط ماژول‌هایی که feature آن‌ها روشن است) برای کاهش overhead هر request.

---

## ۱۱. جمع‌بندی

این افزونه یک محصول جدی و پرکار است که تجربهٔ زیادی در ووکامرس/المنتور و بازار ایران (SMS، RTL، Polylang، قالب‌های فارسی) دارد. از نظر امنیتی **پاک** است و هیچ نشانه‌ای از بک‌دور یا تماس مخفی ندارد. مشکلات اصلی‌اش «بدهی فنی» است: تست خراب، نام جدول ناهماهنگ، مستندات عقب‌مانده و چند اندپوینت عمومی که سخت‌گیرانه‌تر باید گارد شوند. با انجام موارد P1/P2 آمادهٔ استفادهٔ عملیاتی است.
