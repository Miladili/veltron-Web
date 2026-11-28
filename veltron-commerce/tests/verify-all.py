#!/usr/bin/env python3
"""
Veltron Commerce v7.5.0 — Comprehensive Static, Security, Open-Source, JS/CSS, Branding & i18n Verifier.

Usage:
    python3 tests/verify-all.py
"""

from __future__ import annotations

import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent


def _join(*parts: str) -> str:
    return "".join(parts)


def check_js() -> list[str]:
    import tempfile
    errors: list[str] = []
    js_files = sorted(ROOT.rglob("*.js"))
    for p in js_files:
        r = subprocess.run(["node", "--check", str(p)], capture_output=True, text=True)
        if r.returncode != 0:
            errors.append(f"JS syntax error in {p.relative_to(ROOT)}: {r.stderr.strip()}")
    # Also validate embedded inline JS inside Luxury_Cart::get_js() and Checkout_Conversion::render_checkout_runtime_enhancer().
    lc = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    m_js = re.search(r"function get_js\(\)[\s\S]*?<<<'?JS'?\n([\s\S]*?)\nJS;", lc)
    if not m_js:
        errors.append("Missing Luxury_Cart::get_js() heredoc block")
    else:
        with tempfile.NamedTemporaryFile("w", suffix=".js", delete=False) as tf:
            tf.write(m_js.group(1))
            tmp_p = pathlib.Path(tf.name)
        r2 = subprocess.run(["node", "--check", str(tmp_p)], capture_output=True, text=True)
        tmp_p.unlink(missing_ok=True)
        if r2.returncode != 0:
            errors.append(f"Embedded JS syntax error in class-luxury-cart.php: {r2.stderr.strip()}")

    co = (ROOT / "includes/class-checkout-conversion.php").read_text(encoding="utf-8")
    co_scripts = re.findall(r"<script>\s*([\s\S]*?)\s*</script>", co)
    if len(co_scripts) < 2:
        errors.append("Missing Checkout_Conversion runtime or admin <script> blocks")
    else:
        for idx, raw_co_js in enumerate(co_scripts):
            co_js = re.sub(r"<\?php echo (?:wp_json_encode|esc_js|esc_url).*?\?>", "\"PLACEHOLDER\"", raw_co_js)
            co_js = re.sub(r"<\?php .*?\?>", "0", co_js)
            with tempfile.NamedTemporaryFile("w", suffix=".js", delete=False) as tf2:
                tf2.write(co_js)
                tmp_p2 = pathlib.Path(tf2.name)
            r3 = subprocess.run(["node", "--check", str(tmp_p2)], capture_output=True, text=True)
            tmp_p2.unlink(missing_ok=True)
            if r3.returncode != 0:
                errors.append(f"Embedded JS syntax error in class-checkout-conversion.php (script #{idx+1}): {r3.stderr.strip()}")

    ty_php = ROOT / "templates/checkout/thankyou.php"
    if ty_php.is_file():
        m_ty_js = re.search(r"<script>\s*([\s\S]*?)\s*</script>", ty_php.read_text(encoding="utf-8"))
        if m_ty_js:
            with tempfile.NamedTemporaryFile("w", suffix=".js", delete=False) as tf3:
                tf3.write(m_ty_js.group(1))
                tmp_p3 = pathlib.Path(tf3.name)
            r4 = subprocess.run(["node", "--check", str(tmp_p3)], capture_output=True, text=True)
            tmp_p3.unlink(missing_ok=True)
            if r4.returncode != 0:
                errors.append(f"Embedded JS syntax error in templates/checkout/thankyou.php: {r4.stderr.strip()}")

    for rel_inline_php in (
        "includes/class-loyalty-points.php",
        "includes/class-dynamic-bundles.php",
        "includes/class-admin-hub.php",
    ):
        php_src = (ROOT / rel_inline_php).read_text(encoding="utf-8")
        for idx, raw_blk in enumerate(re.findall(r"<script>\s*([\s\S]*?)\s*</script>", php_src)):
            cleaned = re.sub(r"<\?php[\s\S]*?\?>", '"PLACEHOLDER"', raw_blk)
            with tempfile.NamedTemporaryFile("w", suffix=".js", delete=False) as tfi:
                tfi.write(cleaned)
                tmp_pi = pathlib.Path(tfi.name)
            r_in = subprocess.run(["node", "--check", str(tmp_pi)], capture_output=True, text=True)
            tmp_pi.unlink(missing_ok=True)
            if r_in.returncode != 0:
                errors.append(f"Embedded JS syntax error in {rel_inline_php} (script #{idx+1}): {r_in.stderr.strip()}")
    return errors


def check_php_structural() -> list[str]:
    errors: list[str] = []
    php_files = sorted(ROOT.rglob("*.php"))
    for p in php_files:
        txt = p.read_text(encoding="utf-8")
        if not txt.lstrip().startswith("<?php"):
            errors.append(f"Missing <?php header in {p.relative_to(ROOT)}")
        if p.name == "uninstall.php":
            if "WP_UNINSTALL_PLUGIN" not in txt:
                errors.append("Missing WP_UNINSTALL_PLUGIN guard in uninstall.php")
        elif "ABSPATH" not in txt and p.name != "run-tests.php":
            errors.append(f"Missing direct-access ABSPATH guard in {p.relative_to(ROOT)}")

        # Lexical brace/paren balance across non-HTML, non-string, non-comment PHP blocks.
        i = 0
        n = len(txt)
        in_php = False
        braces = 0
        parens = 0
        while i < n:
            if not in_php:
                idx = txt.find("<?php", i)
                if idx == -1:
                    idx2 = txt.find("<?=", i)
                    if idx2 == -1:
                        break
                    in_php = True
                    i = idx2 + 3
                else:
                    in_php = True
                    i = idx + 5
                continue

            ch = txt[i]
            if txt.startswith("?>", i):
                in_php = False
                i += 2
                continue
            if ch in ("'", '"'):
                q = ch
                i += 1
                while i < n:
                    if txt[i] == "\\":
                        i += 2
                        continue
                    if txt[i] == q:
                        i += 1
                        break
                    i += 1
                continue
            if txt.startswith("<<<", i):
                m = re.match(r"<<<[ \t]*['\"]?([A-Za-z_][A-Za-z0-9_]*)['\"]?\r?\n", txt[i:])
                if m:
                    tag = m.group(1)
                    i += len(m.group(0))
                    end_m = re.search(rf"(?m)^{re.escape(tag)};?", txt[i:])
                    if end_m:
                        i += end_m.end()
                        continue
            if txt.startswith("//", i) or ch == "#":
                nl = txt.find("\n", i)
                i = n if nl == -1 else nl + 1
                continue
            if txt.startswith("/*", i):
                end = txt.find("*/", i + 2)
                i = n if end == -1 else end + 2
                continue
            if ch == "{":
                braces += 1
            elif ch == "}":
                braces -= 1
            elif ch == "(":
                parens += 1
            elif ch == ")":
                parens -= 1
            i += 1

        if braces != 0 or parens != 0:
            errors.append(f"Unbalanced PHP delimiters in {p.relative_to(ROOT)}: braces={braces} parens={parens}")

    # Deep PhpLexer token & alternative control-structure balance (if/endif, foreach/endforeach, etc.).
    try:
        from pygments.lexers import PhpLexer
        from pygments.token import Token, Keyword, Punctuation, Text

        lex = PhpLexer(startinline=False)
        for p in php_files:
            txt = p.read_text(encoding="utf-8")
            stream = []
            for tok, val in lex.get_tokens(txt):
                if tok in (
                    Token.Other, Token.Comment.Single, Token.Comment.Multiline, Token.Comment.Doc,
                    Token.Comment.Preproc, Token.Comment.PreprocFile,
                    Token.Literal.String.Single, Token.Literal.String.Double,
                    Token.Literal.String.Doc, Token.Literal.String.Heredoc,
                    Token.Literal.String.Backtick, Token.Literal.String.Interpol,
                    Token.Literal.String.Escape,
                ):
                    continue
                if tok is Text and val.strip() == "":
                    continue
                if tok is Punctuation and len(val) > 1:
                    for c in val:
                        stream.append((Punctuation, c))
                else:
                    stream.append((tok, val))

            stack = []
            idx = 0
            slen = len(stream)
            while idx < slen:
                tok, val = stream[idx]
                low = val.lower() if tok in Keyword else val
                if tok is Token.Error:
                    errors.append(f"PhpLexer syntax token error in {p.relative_to(ROOT)}: {val!r}")
                    break
                if tok is Punctuation and val in ("{", "(", "["):
                    stack.append(val)
                elif tok is Punctuation and val in ("}", ")", "]"):
                    exp = {"}": "{", ")": "(", "]": "["}[val]
                    if not stack or stack[-1] != exp:
                        errors.append(f"Unexpected {val!r} in {p.relative_to(ROOT)} (top={stack[-1] if stack else 'EMPTY'})")
                        break
                    stack.pop()
                elif tok in Keyword and low in ("if", "foreach", "for", "while", "switch"):
                    j = idx + 1
                    if j < slen and stream[j][1] == "(":
                        depth = 1
                        j += 1
                        while j < slen and depth > 0:
                            if stream[j][1] == "(":
                                depth += 1
                            elif stream[j][1] == ")":
                                depth -= 1
                            j += 1
                        if j < slen and stream[j][1] == ":":
                            stack.append("alt:" + low)
                elif tok in Keyword and low in ("endif", "endforeach", "endfor", "endwhile", "endswitch"):
                    target = "alt:" + low[3:]
                    if not stack or stack[-1] != target:
                        errors.append(f"Unexpected {low} in {p.relative_to(ROOT)} (top={stack[-1] if stack else 'EMPTY'})")
                        break
                    stack.pop()
                idx += 1
            else:
                if stack:
                    errors.append(f"Unclosed PHP block(s) in {p.relative_to(ROOT)}: {stack[-4:]}")
    except ImportError:
        pass
    return errors


def check_security() -> list[str]:
    errors: list[str] = []

    for p in sorted(ROOT.rglob("*.php")):
        if "tests" in p.parts:
            continue
        raw = p.read_text(encoding="utf-8")
        stripped = re.sub(r"'(?:\\.|[^'])*'|\"(?:\\.|[^\"])*\"|/\*[\s\S]*?\*/|//.*$", "", raw, flags=re.M)
        if re.search(r"\bextract\s*\(", stripped):
            errors.append(f"Forbidden extract() call found in {p.relative_to(ROOT)}")
        if _join("WSP-", "CREATOR-", "MASTER-") in raw:
            errors.append(f"Legacy secret token leaked in {p.relative_to(ROOT)}")

    qv = (ROOT / "includes/suites/aurashop/includes/class-aurashop-ajax-handler.php").read_text(encoding="utf-8")
    if "post_password_required" not in qv or "'publish'" not in qv:
        errors.append("AuraShop AJAX handler missing publish/password guard")

    ajax_h = (ROOT / "includes/class-ajax-handler.php").read_text(encoding="utf-8")
    if "post_password_required" not in ajax_h or "'publish'" not in ajax_h:
        errors.append("Core Ajax_Handler missing publish/password guard")

    # Section C (v7.0.0) Review & Media Security Hardening
    if "wsp_review_nonce" not in ajax_h or "wsp_rev_rl_" not in ajax_h:
        errors.append("Ajax_Handler missing unconditional wsp_review_nonce or rate limit guard")
    for removed_rev_tok in ("_wsp_mod_token", "allow_auto_publish", "review_auto_approve"):
        if removed_rev_tok in ajax_h:
            errors.append(f"Removed review auto-approve/token bypass '{removed_rev_tok}' still present in class-ajax-handler.php")
    tabs_php = (ROOT / "templates/single-product/tabs.php").read_text(encoding="utf-8")
    if "_wsp_mod_token" in tabs_php or "review_auto_approve" in tabs_php:
        errors.append("Removed review token/auto-approve logic still present in templates/single-product/tabs.php")
    if "wsp_review_nonce" not in tabs_php:
        errors.append("templates/single-product/tabs.php missing wsp_review_nonce field")
    front_js = (ROOT / "assets/js/wsp-frontend.js").read_text(encoding="utf-8")
    if "wsp_mod_token" in front_js or "allow_auto_publish" in front_js:
        errors.append("Removed review token field still referenced in assets/js/wsp-frontend.js")
    if re.search(r"'clip\.'\s*\.", ajax_h):
        errors.append("Unsafe clip.$ext media filename fallback still present in class-ajax-handler.php")

    # Section C (v7.0.0) HMAC Share-Bag Transients
    cse = (ROOT / "includes/class-cart-smart-engine.php").read_text(encoding="utf-8")
    for sb_tok in ("wsp_share_bag_", "hash_hmac", "hash_equals", "delete_transient"):
        if sb_tok not in cse:
            errors.append(f"Cart_Smart_Engine missing HMAC transient Share-Bag guard: {sb_tok}")

    for rel in (
        "includes/suites/aurashop/includes/class-aurashop-query-engine.php",
        "includes/suites/aurashop/includes/class-aurashop-smart-extractor.php",
    ):
        txt = (ROOT / rel).read_text(encoding="utf-8")
        if re.search(r"IN\s*\(\s*\{\$(?:ids_sql|f_sql|tids_sql)\}\s*\)", txt):
            errors.append(f"Unprepared IN ({{$ids_sql}}) query remaining in {rel}")

    return errors


def check_open_source_unlocked_and_global_sync() -> list[str]:
    errors: list[str] = []

    # Code_Guard file must be deleted in v7.0.0
    if (ROOT / _join("includes/class-", "code-guard", ".php")).exists():
        errors.append("Obsolete Code_Guard file must be removed in 7.0.0")

    lic = (ROOT / "includes/class-license-manager.php").read_text(encoding="utf-8")
    for req in ("final class License_Manager", "can_use_feature", "get_tier_level", "return true;", "return 'commercial';"):
        if req not in lic:
            errors.append(f"Unlocked License_Manager stub missing {req}")
    if "can_receive_updates" not in lic:
        errors.append("License_Manager::can_receive_updates() stub missing")
    for forbidden_lic in ("6104", "IR4901", "09165", "zarinpal", "nowpayments", "plisio", "wsp-license"):
        if forbidden_lic.lower() in lic.lower():
            errors.append(f"License/donation string '{forbidden_lic}' leaked in License_Manager stub")

    # Ensure no module or widget still invokes License_Manager::can_use_feature or render_locked_notice
    for p in sorted(ROOT.rglob("*.php")):
        if "tests" in p.parts or p.name == "class-license-manager.php":
            continue
        txt = p.read_text(encoding="utf-8")
        if "can_use_feature" in txt or "render_locked_notice" in txt:
            errors.append(f"Residual License_Manager feature gate found in {p.relative_to(ROOT)}")

    sync_files = [
        ("includes/widgets/class-full-product-widget.php", "apply_global_product_settings"),
        ("includes/widgets/class-base-product-widget.php", "apply_global_product_settings"),
        ("includes/widgets/class-base-product-widget.php", "get_global_inline_style_attr"),
        ("templates/single-product/full-product.php", "apply_global_product_settings"),
        ("templates/single-product/full-product.php", "get_global_inline_style_attr"),
        ("includes/class-admin-hub.php", "free_shipping_custom_threshold"),
        ("includes/class-template-manager.php", "maybe_block_elementor_pro_location"),
        ("includes/class-template-manager.php", "strip_competing_template_hooks"),
        ("includes/class-template-manager.php", "begin_template_include_guard"),
        ("includes/class-woodmart-compat.php", "filter_geo_debug_notices"),
        ("includes/class-luxury-cart.php", "enforce_global"),
        ("includes/class-account-dashboard.php", "enforce_global"),
        ("includes/widgets/class-luxury-showcase-widget.php", "enforce_global"),
        ("includes/suites/aurashop/class-aurashop-module.php", "apply_dashboard_overrides"),
    ]
    for rel, token in sync_files:
        txt = (ROOT / rel).read_text(encoding="utf-8")
        if token not in txt:
            errors.append(f"Global dashboard sync '{token}' missing in {rel}")

    return errors


def check_admin_hub_coverage() -> list[str]:
    errors: list[str] = []
    hub = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    required_pages = [
        "wsp-product-design",
        "wsp-template-takeover",
        "wsp-gift-wrapping",
        "wsp-loyalty-points",
        "wsp-loyalty-points-awarded",
        "wsp-account-dashboard",
        "wsp-luxury-cart",
        "wsp-luxury-showcase",
        "wsp-smart-suite",
        "wsp-reviews-media",
        "wsp-contacts-messaging",
        "wsp-docs",
        "wsp-diagnostics",
        "wsp-setup-wizard",
    ]
    for slug in required_pages:
        if f"'{slug}'" not in hub:
            errors.append(f"Admin_Hub missing route slug: {slug}")
    if _join("'", "wsp-", "license", "'") in hub:
        errors.append("Removed license page slug still referenced in Admin_Hub")
    if "isolate_hub_admin_notices" not in hub or "wp-header-end" not in hub:
        errors.append("Admin_Hub missing notice isolation or .wp-header-end boundary")

    m_screen = re.search(r"function is_hub_admin_screen[\s\S]*?\n\t\}", hub)
    if not m_screen or "'wsp-setup-wizard'" not in m_screen.group(0) or "self::PROD_DESIGN_SLUG" not in m_screen.group(0):
        errors.append("is_hub_admin_screen() must include 'wsp-setup-wizard' and self::PROD_DESIGN_SLUG")

    m_dash = re.search(r"function render_dashboard_page[\s\S]*?\n\tpublic static function render_product_design_page", hub)
    m_pd = re.search(r"function render_product_design_page[\s\S]*?\n\tpublic static function handle_export_settings", hub)
    if not m_dash or 'id="wsp-global-product-defaults"' in m_dash.group(0):
        errors.append("Global Single Product Defaults must NOT be rendered inside render_dashboard_page()")
    if not m_pd or 'id="wsp-global-product-defaults"' not in m_pd.group(0):
        errors.append("Global Single Product Defaults must be rendered inside render_product_design_page()")

    for req_tok in (
        "get_available_dashboard_languages",
        "handle_switch_hub_lang",
        "is_hub_page_request",
        "get_admin_locale_diagnostics",
        "handle_sync_admin_locale",
        "render_locale_mismatch_notice",
        "wsp-hub-lang-bar",
        "Elementor + WooCommerce commerce suite",
        "Veltron Commerce",
    ):
        if req_tok not in hub:
            errors.append(f"Admin_Hub missing multilingual/UX token: {req_tok}")
    if "pll_current_language" in hub.split("function get_smart_default_locale")[1].split("function get_saved_hub_lang_choice")[0]:
        errors.append("Admin_Hub::get_smart_default_locale() must not use Polylang frontend language (keep WP admin isolated)")

    for p in sorted(ROOT.rglob("*.php")):
        ptxt = p.read_text(encoding="utf-8")
        if re.search(r"add_filter\s*\(\s*['\"](?:locale|determine_locale)['\"]", ptxt):
            errors.append(f"Forbidden core locale filter found in {p.relative_to(ROOT)}")
    pll_php = (ROOT / "includes/class-polylang-compat.php").read_text(encoding="utf-8")
    if "doing_action( 'pll_language_defined' )" not in pll_php:
        errors.append("Polylang_Compat::maybe_reload_domain() must ignore pll_language_defined on non-Hub wp-admin pages")
    as_mod = (ROOT / "includes/suites/aurashop/class-aurashop-module.php").read_text(encoding="utf-8")
    if "doing_action( 'pll_language_defined' )" not in as_mod:
        errors.append("AuraShop_Module::load_suite_textdomain() must ignore pll_language_defined on non-Hub wp-admin pages")
    as_i18n = (ROOT / "includes/suites/aurashop/includes/class-aurashop-i18n.php").read_text(encoding="utf-8")
    if "is_admin() && ! ( function_exists( 'wp_doing_ajax' )" not in as_i18n:
        errors.append("AuraShop_I18n::switch_language_context() must guard against non-AJAX/REST wp-admin execution")

    wiz = (ROOT / "includes/class-setup-wizard.php").read_text(encoding="utf-8")
    for req_w in ("wsp_wiz_modal", "wsp-wiz-stepper-bar", 'data-wiz-pane="1"', 'data-wiz-pane="4"', "get_friendly_pills"):
        if req_w not in wiz:
            errors.append(f"Setup_Wizard missing windowed step token: {req_w}")
    if "$v['filter_design']" in wiz and "wsp-wiz-ind-pills" in wiz.split("$v['filter_design']")[0][-260:]:
        errors.append("Raw preset slug rendered inside Setup_Wizard industry card pills")

    hub_css = (ROOT / "assets/css/wsp-admin-hub.css").read_text(encoding="utf-8")
    for req_css in (".wsp-hub-form-grid {", ".wsp-hub-lang-bar {", ".wsp-wiz-modal-window {", ".wsp-wiz-stepper-bar {"):
        if req_css not in hub_css:
            errors.append(f"wsp-admin-hub.css missing required layout rule: {req_css}")

    return errors


def check_wizard_loop_and_verticals() -> list[str]:
    errors: list[str] = []

    for rel in (
        "includes/class-license-manager.php",
        "includes/class-updater.php",
        "includes/class-admin-hub.php",
        "includes/class-docs-center.php",
        "includes/class-diagnostics.php",
        "includes/class-industry-presets.php",
        "includes/class-setup-wizard.php",
        "includes/class-template-manager.php",
        "includes/class-loop-card-helper.php",
    ):
        txt = (ROOT / rel).read_text(encoding="utf-8")
        if not re.search(r"(?m)^final class ", txt):
            errors.append(f"Expected `final class` in {rel}")

    ip = (ROOT / "includes/class-industry-presets.php").read_text(encoding="utf-8")
    for vert in ("grocery_fresh", "restaurant_bistro", "perfume_atelier", "jewelry_luxury", "modern_general", "get_active_vertical"):
        if vert not in ip:
            errors.append(f"Industry_Presets missing vertical/helper '{vert}'")
    wiz = (ROOT / "includes/class-setup-wizard.php").read_text(encoding="utf-8")
    for req_w in ("wsp-setup-wizard", "handle_apply_wizard", "create_starter_loop_template"):
        if req_w not in wiz:
            errors.append(f"Setup_Wizard missing {req_w}")

    plugin_php = (ROOT / "includes/class-plugin.php").read_text(encoding="utf-8")
    if "wsp-loop-builder" not in plugin_php:
        errors.append("Plugin::register_category() missing wsp-loop-builder")
    loop_widgets = (
        ("class-loop-grid-carousel-widget.php", "wsp_loop_grid_carousel"),
        ("class-loop-image-widget.php", "wsp_loop_image"),
        ("class-loop-title-widget.php", "wsp_loop_title"),
        ("class-loop-price-widget.php", "wsp_loop_price"),
        ("class-loop-swatches-widget.php", "wsp_loop_swatches"),
        ("class-loop-atc-widget.php", "wsp_loop_atc"),
        ("class-loop-meta-widget.php", "wsp_loop_meta"),
        ("class-loop-actions-widget.php", "wsp_loop_actions"),
    )
    for fname, wslug in loop_widgets:
        fpath = ROOT / "includes/widgets/loop" / fname
        if not fpath.is_file():
            errors.append(f"Missing Loop Builder widget file: includes/widgets/loop/{fname}")
        elif f"'{wslug}'" not in plugin_php:
            errors.append(f"Loop widget slug '{wslug}' not registered in class-plugin.php")
    loop_actions_php = (ROOT / "includes/widgets/loop/class-loop-actions-widget.php").read_text(encoding="utf-8")
    if "data-as-quickview" not in loop_actions_php or "mark_assets_active" not in loop_actions_php:
        errors.append("Loop_Actions_Widget missing data-as-quickview or AuraShop mark_assets_active()")

    qe = (ROOT / "includes/suites/aurashop/includes/class-aurashop-query-engine.php").read_text(encoding="utf-8")
    for tok in ("as_meta_", "as_tax_", "build_custom_filter_groups"):
        if tok not in qe:
            errors.append(f"AuraShop_Query_Engine missing unlimited filter token: {tok}")
    as_js = (ROOT / "includes/suites/aurashop/assets/js/aurashop-frontend.js").read_text(encoding="utf-8")
    for tok in ("as_meta_", "as_tax_"):
        if tok not in as_js:
            errors.append(f"aurashop-frontend.js clearAllFilters missing reset token: {tok}")
    sf = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-smart-filter.php").read_text(encoding="utf-8")
    for tok in ("custom_filter_groups", "design_4", "design_5", "design_6"):
        if tok not in sf:
            errors.append(f"AuraShop_Widget_Smart_Filter missing token: {tok}")
    cr = (ROOT / "includes/suites/aurashop/includes/class-aurashop-card-renderer.php").read_text(encoding="utf-8")
    for tok in ("grocery_fresh", "restaurant_bistro", "menu_row", "perfume_atelier", "custom_template", "render_loop_template_for_product", "data-as-simple-stepper", "as-card-domain-pills"):
        if tok not in cr:
            errors.append(f"AuraShop_Card_Renderer missing multi-vertical/loop token: {tok}")

    return errors


def check_css_balance() -> list[str]:
    errors: list[str] = []
    for p in sorted(ROOT.rglob("*.css")):
        txt = re.sub(r"/\*[\s\S]*?\*/", "", p.read_text(encoding="utf-8"))
        opens = txt.count("{")
        closes = txt.count("}")
        if opens != closes:
            errors.append(f"Unbalanced CSS braces in {p.relative_to(ROOT)}: {{={opens} }}={closes}")
    lc = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    m_css = re.search(r"function get_css\(\)[\s\S]*?<<<'?CSS'?\n([\s\S]*?)\nCSS;", lc)
    if not m_css:
        errors.append("Missing Luxury_Cart::get_css() heredoc block")
    else:
        c_txt = re.sub(r"/\*[\s\S]*?\*/", "", m_css.group(1))
        if c_txt.count("{") != c_txt.count("}"):
            errors.append(f"Unbalanced embedded CSS braces in class-luxury-cart.php: {{={c_txt.count('{')} }}={c_txt.count('}')}")
    return errors


def check_smart_cart_conversion() -> list[str]:
    errors: list[str] = []
    main_php = ROOT / "veltron-commerce.php"
    if not main_php.is_file():
        return ["Missing main plugin bootstrap veltron-commerce.php"]
    boot = main_php.read_text(encoding="utf-8")
    if "class-cart-smart-engine.php" not in boot or "Cart_Smart_Engine::init()" not in boot:
        errors.append("Cart_Smart_Engine not required/initialized in veltron-commerce.php")
    engine = (ROOT / "includes/class-cart-smart-engine.php").read_text(encoding="utf-8")
    for req in (
        "score_candidate",
        "get_smart_pairings",
        "evaluate_milestones",
        "sync_auto_free_gifts_and_prices",
        "apply_cart_conversion_fees",
        "get_eligible_cart_coupons",
        "calculate_total_savings",
        "resolve_cart_gift_wrap_fee",
        "get_quick_view_payload",
        "save_item_for_later",
        "pop_saved_item",
        "get_saved_items",
        "build_share_bag_url",
        "maybe_import_shared_bag",
        "get_estimated_delivery_text",
    ):
        if f"function {req}(" not in engine:
            errors.append(f"Cart_Smart_Engine missing method: {req}()")
    lc = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    if re.search(r"[^\n]*(?:cross_limit|pairing_visible_count)[^\n]*min\s*\(\s*8\s*,", lc):
        errors.append("Artificial 8-item cap min(8, ...) still present on cross_limit/pairing_visible_count in class-luxury-cart.php")
    for act in (
        "dismiss_smart_pair",
        "filter_smart_pairs",
        "add_smart_pair",
        "set_cart_gift_wrap",
        "set_order_note",
        "quick_view_product",
        "switch_cart_variant",
        "save_for_later",
        "move_saved_to_bag",
        "remove_saved_item",
        "estimate_shipping",
    ):
        if f"'{act}'" not in lc:
            errors.append(f"Missing AJAX action '{act}' in class-luxury-cart.php")
    if "wsp-qv-modal" not in lc or "wsp-sp-carousel-shell" not in lc:
        errors.append("Missing Quick-View modal (#wsp-qv-modal) or minimalist carousel shell in class-luxury-cart.php")

    lw = (ROOT / "includes/widgets/class-luxury-cart-widget.php").read_text(encoding="utf-8")
    m_cl = re.search(r"'cross_limit'[\s\S]{0,260}\)", lw)
    if m_cl and re.search(r"'max'\s*=>\s*8\b", m_cl.group(0)):
        errors.append("Artificial cross_limit max=>8 cap still present in class-luxury-cart-widget.php")

    parity_keys = (
        "pairing_layout",
        "pairing_card_density",
        "pairing_cols_desktop",
        "pairing_cols_tablet",
        "pairing_cols_mobile",
        "pairing_arrows",
        "pairing_dots",
        "pairing_autoplay",
        "pairing_autoplay_speed",
        "pairing_img_ratio",
        "pairing_hover_second_img",
        "enable_quick_view",
        "qv_show_gallery",
        "qv_show_rating",
        "qv_show_sku",
        "qv_show_stock",
        "qv_show_short_desc",
        "qv_show_specs",
        "qv_show_full_link",
        "show_share_bag",
        "show_save_for_later",
        "show_line_savings",
        "show_item_loyalty_pts",
        "show_item_quick_view",
        "show_item_variant_switch",
        "show_est_delivery",
        "est_delivery_min",
        "est_delivery_max",
        "show_shipping_estimator",
        "show_payment_icons",
        "payment_methods",
        "cart_layout_mode",
        "stepper_style",
        "step_navigation_mode",
        "show_step_progress_pct",
        "enable_step_delivery",
        "enable_step_rewards",
        "show_quick_note_chips",
        "require_final_confirm",
        "auto_scroll_step",
        "stepper_bg_color",
        "stepper_active_bg",
        "stepper_active_text",
        "stepper_done_color",
        "stepper_line_color",
        "confirm_box_bg",
        "confirm_box_border",
        "stepper_radius",
    )
    for key in parity_keys:
        if f"'{key}'" not in lc or f'name="{key}' not in lc:
            errors.append(f"Dashboard Luxury_Cart missing form/setting parity for: {key}")
        if f"'{key}'" not in lw:
            errors.append(f"Elementor Luxury_Cart_Widget missing control parity for: {key}")

    tm_php = (ROOT / "includes/class-template-manager.php").read_text(encoding="utf-8")
    for p_slug in ("aurora_glass", "grocery_market", "bistro_warm", "perfume_noir"):
        if f"'{p_slug}'" not in lc or f"'{p_slug}'" not in lw or f"'{p_slug}'" not in tm_php:
            errors.append(f"Cart preset '{p_slug}' missing across Luxury_Cart / Luxury_Cart_Widget / Template_Manager")
    for req_ms in (
        "wsp-cart-stepper",
        "wsp-step-panel",
        "wsp-final-confirm-box",
        "wsp-final-confirm-cb",
        "wsp-quick-note-chip",
        "wsp-readiness-card",
        "wsp-review-stage-grid",
        "wsp-ms-ledger-card",
        "wsp-ms-footer-summary",
        "render_multistep_final_ledger",
        "if ( ! $is_multistep )",
        "public static function langs()",
        "%1\\$d",
        "confirm_checkout_ready",
        "goToStep",
        "data-confirm-gate",
    ):
        if req_ms not in lc:
            errors.append(f"Luxury_Cart missing dedicated multistep/confirmation token: {req_ms}")
    for removed_tok in ("render_delivery_slots_box", "set_delivery_slot", "wsp-delivery-slots-card", "self::langs()"):
        if removed_tok in lc:
            errors.append(f"Removed/unsafe token still present in Luxury_Cart: {removed_tok}")

    if re.search(r"if\s*\(\s*\$pid\s*>=\s*9000\s*\)", lc):
        errors.append("Unsafe demo hijack 'if ( $pid >= 9000 )' still present in class-luxury-cart.php")
    if re.search(r"if\s*\(\s*\$product_id\s*>=\s*9001\s*&&\s*\$product_id\s*<=\s*9010\s*\)\s*\{", engine):
        errors.append("Un-gated demo hijack '$product_id >= 9001 && <= 9010' still present in class-cart-smart-engine.php")
    for req_eng in (
        "build_product_swatch_bundle",
        "get_default_gallery_images",
        "get_variations_gallery_payload",
        "swatch_groups",
        "var_matrix",
        "variation_galleries",
        "selected_attrs",
        "bool $allow_demo = false",
    ):
        if req_eng not in engine:
            errors.append(f"Cart_Smart_Engine missing gallery/swatch token: {req_eng}")
    for req_lc in (
        "wsp-lk-sw-stack",
        "wsp-qv-swatches",
        "object-fit:contain!important",
        "woocommerce_single",
        "variation_galleries",
        "syncQuickViewVariant",
        "is-swatch-previewing",
        "wsp-qv-portal",
        "qvActiveXhr",
        "qvOpenedAt",
    ):
        if req_lc not in lc:
            errors.append(f"Luxury_Cart missing gallery/swatch token: {req_lc}")
    if "img:first-child{opacity:0}" not in lc:
        errors.append("Missing primary-image fade-out rule on hover for dual-image carousel cards in class-luxury-cart.php")

    if ".likadeo-cart-grid{grid-template-columns:1fr}" in lc:
        errors.append("Unsafe mobile grid 'grid-template-columns:1fr' still present; must use minmax(0,1fr)")
    for req_resp in (
        ".elementor-widget-likadeo_luxury_cart",
        ".likadeo-cart-items-pane{min-width:0",
        "overflow-x:clip",
        "@media (max-width:1199px)",
        "@media (max-width:1024px)",
        "@media (max-width:991px)",
        "@media (max-width:767px)",
        "@media (max-width:640px)",
        "@media (max-width:480px)",
        "@media (max-width:380px)",
        "grid-template-columns:minmax(0,1fr)!important",
        "margin-inline-start:auto",
        "max-height:92dvh",
        ".wsp-sp-track.is-carousel-track .wsp-sp-card{flex:0 0 78%}",
        "perPage >= 3 ? 2 : 1",
    ):
        if req_resp not in lc:
            errors.append(f"Luxury_Cart missing responsive token: {req_resp}")
    front_css = (ROOT / "assets/css/wsp-frontend.css").read_text(encoding="utf-8")
    for req_fc in (".wsp-cart-top-progress-card {", ".wsp-cart-top-progress-foot {"):
        if req_fc not in front_css:
            errors.append(f"wsp-frontend.css missing loyalty cart card rule: {req_fc}")
    if "flex-direction: column;\n\t\talign-items: stretch;" not in front_css:
        errors.append("wsp-frontend.css missing mobile stacking for .wsp-cart-top-progress-foot")

    m_strs = re.search(r"function strings\(\)[\s\S]*?apply_filters\(\s*'wsp_cart_smart_strings',\s*array\(([\s\S]*?)\n\t\t\t\)\s*\);", engine)
    if not m_strs:
        errors.append("Failed to locate Cart_Smart_Engine::strings() dictionary block for verification")
    else:
        str_body = m_strs.group(1)
        defined_keys = set(re.findall(r"^\t+'([a-z0-9_]+)'\s*=>\s*array\(", str_body, re.M))
        used_keys = set(re.findall(r"Cart_Smart_Engine::t\(\s*'([a-z0-9_]+)'", lc))
        missing_keys = sorted(k for k in used_keys if k not in defined_keys)
        if missing_keys:
            errors.append(f"Undefined Cart_Smart_Engine::t() keys called by Luxury_Cart: {missing_keys}")
    return errors


def check_branding_shortcodes_and_repo_audit() -> list[str]:
    errors: list[str] = []

    # 1. Verify Veltron Commerce v7.9.2 main file, uninstall, and directory index.php files
    main_txt = (ROOT / "veltron-commerce.php").read_text(encoding="utf-8")
    for tok in ("Plugin Name:       Veltron Commerce", "Version:           7.9.2", "WSP_VERSION', '7.9.2'", "https://veltroncommerce.com/"):
        if tok not in main_txt:
            errors.append(f"veltron-commerce.php missing expected header/version token: {tok}")
    if not (ROOT / "uninstall.php").is_file():
        errors.append("Missing uninstall.php in plugin root")
    for dp in (ROOT, ROOT / "includes", ROOT / "assets", ROOT / "languages", ROOT / "templates", ROOT / "includes/suites/aurashop"):
        if not (dp / "index.php").is_file():
            errors.append(f"Missing index.php directory guard in {dp.relative_to(ROOT) if dp != ROOT else '.'}")

    # 2. Verify [veltron_*] shortcodes exist alongside preserved legacy shortcodes
    sc_checks = [
        ("includes/class-account-dashboard.php", ("'veltron_dashboard'", "'veltron_account'", "'likadeo_dashboard'")),
        ("includes/class-loyalty-points.php", ("'veltron_loyalty_account'", "'veltron_loyalty_card'", "'veltron_cart_loyalty_bar'", "'wsp_loyalty_account'")),
        ("includes/class-luxury-cart.php", ("'veltron_cart'", "'likadeo_cart'", "'wsp_cart'")),
        ("includes/class-luxury-showcase.php", ("'veltron_showcase'", "'veltron_products'", "'likadeo_showcase'")),
    ]
    for rel, tags in sc_checks:
        txt = (ROOT / rel).read_text(encoding="utf-8")
        for tag in tags:
            if tag not in txt:
                errors.append(f"Missing shortcode {tag} in {rel}")

    # 3. Repo-wide audit for legacy branding, licensing, donation, gateway & secret strings (skip tests/)
    forbidden_terms = [
        _join("Woo", "Product Pro"),
        _join("woo", "productpro"),
        _join("Code_", "Guard"),
        _join("wsp-", "license"),
        _join("6104-", "3378-0588-3368"),
        _join("IR4901", "20010000005778613520"),
        _join("09165", "116515"),
        _join("+90553", "3726473"),
        _join("+491575", "4247575"),
        _join("zarin", "pal"),
        _join("now", "payments"),
        _join("pli", "sio"),
        _join("id", "pay"),
    ]
    for p in sorted(ROOT.rglob("*")):
        if not p.is_file() or "tests" in p.parts:
            continue
        if p.suffix.lower() not in (".php", ".js", ".css", ".md", ".txt", ".po", ".pot"):
            continue
        txt = p.read_text(encoding="utf-8", errors="replace")
        low = txt.lower()
        for ft in forbidden_terms:
            if ft.lower() in low:
                errors.append(f"Forbidden legacy/removed token '{ft}' found in {p.relative_to(ROOT)}")

    # 4. Verify no visible legacy UI branding inside gettext calls
    gettext_re = re.compile(r"(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\s*\(\s*'((?:\\.|[^'])*)'")
    legacy_brand_word = re.compile(r"\b" + _join("lika", "deo") + r"\b", re.I)
    for p in sorted(ROOT.rglob("*.php")):
        if "tests" in p.parts:
            continue
        for i, line in enumerate(p.read_text(encoding="utf-8").splitlines(), 1):
            for m in gettext_re.finditer(line):
                literal = m.group(1)
                cleaned = re.sub(r"\[?" + _join("lika", "deo_") + r"[a-z0-9_]+\]?", "", literal, flags=re.I)
                if legacy_brand_word.search(cleaned):
                    errors.append(f"Visible legacy UI branding at {p.relative_to(ROOT)}:{i}: {literal[:100]}")

    return errors


def check_growth_intelligence_suite() -> list[str]:
    errors: list[str] = []
    required_files = [
        "includes/class-price-drop-wishlist.php",
        "includes/class-smart-recommendations.php",
        "includes/class-second-purchase-engine.php",
        "includes/class-contacts-messaging.php",
        "includes/widgets/class-personalized-carousel-widget.php",
        "assets/js/wsp-growth-engine.js",
        "assets/css/wsp-growth-engine.css",
    ]
    for rf in required_files:
        if not (ROOT / rf).is_file():
            errors.append(f"Missing growth suite file: {rf}")
    if errors:
        return errors

    pda = (ROOT / "includes/class-price-drop-wishlist.php").read_text(encoding="utf-8")
    rec = (ROOT / "includes/class-smart-recommendations.php").read_text(encoding="utf-8")
    spe = (ROOT / "includes/class-second-purchase-engine.php").read_text(encoding="utf-8")
    cm  = (ROOT / "includes/class-contacts-messaging.php").read_text(encoding="utf-8")
    lp  = (ROOT / "includes/class-loyalty-points.php").read_text(encoding="utf-8")
    gjs = (ROOT / "assets/js/wsp-growth-engine.js").read_text(encoding="utf-8")
    gcss = (ROOT / "assets/css/wsp-growth-engine.css").read_text(encoding="utf-8")
    hub = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    acc = (ROOT / "includes/class-account-dashboard.php").read_text(encoding="utf-8")
    main_php = (ROOT / "veltron-commerce.php").read_text(encoding="utf-8")

    for cls_txt, name in ((pda, "Price_Drop_Wishlist"), (rec, "Smart_Recommendations"), (spe, "Second_Purchase_Engine"), (cm, "Contacts_Messaging")):
        if f"final class {name}" not in cls_txt:
            errors.append(f"{name} must be declared final")
    for slug in ("wsp-recommendations", "wsp-price-alerts", "wsp-second-purchase", "wsp-contacts-messaging"):
        if f"'{slug}'" not in hub:
            errors.append(f"Hub screen slug '{slug}' missing from Admin_Hub")

    for tok in ("wsp_product_signals", "get_canonical_product_price", "min_drop_percent", "wsp_price_drop_dispatch_product", "wsp_pda_unsub", "wsp_price_alert_subscribe", "wsp_price_alert_toggle", "wsp_price_alert_remove", "wsp_track_product_signal", "sync_external_wishlists", "woodmart_add_to_wishlist", "shortcode_price_alert_button", "ensure_frontend_assets", "ascii_general_ci", "record_behavior_signal", "hook_wc_add_to_cart", "hook_track_product_page_visit", "hook_tinvwl_added", "Wishlists & User Behavior", "deliver_custom_email", "VARCHAR(80)", "'uid:'", "get_pending_dropped_alerts", "get_pending_dropped_count", "get_watcher_email_draft", "send_manual_watcher_email", "wsp_pda_get_draft", "wsp_pda_send_email", "wsp_pda_send_all_dropped"):
        if tok not in pda:
            errors.append(f"Price_Drop_Wishlist missing token: {tok}")
    if "Price_Drop_Wishlist::unschedule_cron()" not in main_php:
        errors.append("Main plugin deactivation must call Price_Drop_Wishlist::unschedule_cron()")

    for tok in ("wsp_contacts_messages", "get_unread_count", "dispatch_direct_message", "deliver_custom_email", "send_sms", "wsp_contact_form", "wsp_submit_contact_message", "sync_from_store_sources", "build_whatsapp_url", "clamp_customer_lang"):
        if tok not in cm:
            errors.append(f"Contacts_Messaging missing token: {tok}")
    for tok in ("get_unseen_awarded_count", "mark_awarded_seen", "wsp_loyalty_ledger_added", "wsp_lp_mark_alerts_seen", "AWARDED_SLUG"):
        if tok not in lp:
            errors.append(f"Loyalty_Points missing unseen-alert token: {tok}")
    for tok in ("get_pending_action_counts", "inject_admin_menu_badges", "register_admin_bar_badges", "invalidate_action_counts_cache", "wsp-menu-badge-red", "wsp-hub-action-strip", "price_requests", "wsp-top-menu-inner", "wspBrandGold", "wspMenuGrad"):
        if tok not in hub:
            errors.append(f"Admin_Hub missing unified notification badge / branding token: {tok}")
    if "flex-wrap: wrap;\n\t\t\t\tgap: 4px;" in hub:
        errors.append("Admin_Hub must NOT keep broken flex-wrap on #toplevel_page_wsp-dashboard .wp-menu-name")

    pll = (ROOT / "includes/class-polylang-compat.php").read_text(encoding="utf-8")
    ln  = (ROOT / "includes/class-loyalty-notifications.php").read_text(encoding="utf-8")
    for tok in ("get_site_frontend_languages", "get_site_default_lang", "is_lang_active_on_site", "clamp_customer_lang", "switch_email_locale", "restore_email_locale"):
        if tok not in pll:
            errors.append(f"Polylang_Compat missing helper: {tok}")
    for tok in ("clamp_customer_lang", "switch_email_locale", "restore_email_locale", "<html dir="):
        if tok not in ln:
            errors.append(f"Loyalty_Notifications missing locale/dir safeguard: {tok}")
    for tok in ("get_unseen_alert_requests_count", "mark_alert_requests_seen", "wsp_pda_mark_requests_seen", "clamp_customer_lang", "switch_email_locale"):
        if tok not in pda:
            errors.append(f"Price_Drop_Wishlist missing request badge / locale token: {tok}")

    for tok in ("get_customer_affinity_profile", "get_smart_related_ids", "shortcode_personalized_carousel", "veltron_personalized_carousel", "wsp_get_smart_nudge", "wsp_get_personalized_row", "wsp-pers-strip", "wsp-pers-track", "minimal_card", "glass_spotlight", "custom_elementor", "nudge_elementor_template_id", "shortcode_nudge_product_card", "html_entity_decode", "cat_weights", "cats_html", "render_category_pills_html", "excluded_cats", "last_viewed_id", "last_viewed_badge", "data-wsp-remove-cat"):
        if tok not in rec:
            errors.append(f"Smart_Recommendations missing token: {tok}")
    if "add_action( 'woodmart_before_shop_content'" in rec or "add_action( 'woocommerce_before_shop_loop'" in rec:
        errors.append("Smart_Recommendations must NOT auto-inject personalized strip into shop/archive hooks")

    for tok in ("determine_second_purchase", "get_customer_email_draft", "send_customer_email", "render_account_second_purchase_card", "wsp_sp_send_email", "wsp_sp_save_draft", "wsp_sp_get_draft_preview", "wsp_sp_save_coupon", "Send Ready Email", "Edit & Send", "Loyalty_Points::get_user_balance", "html_entity_decode", "resolve_buyer_order_language", "get_buyer_purchase_context", "format_product_stock", "{previous_product}", "{previous_price}", "{product_stock}", "deliver_custom_email", "wsp-sp-prev-select", "woocommerce_coupon_options_usage_restriction", "woocommerce_coupon_is_valid", "woocommerce_after_checkout_validation", "create_or_update_customer_coupon", "phones_match", "PICK_CACHE_VERSION   = 3", "clamp_customer_lang", "wsp-sp-ed-lang", "coupon_label"):
        if tok not in spe:
            errors.append(f"Second_Purchase_Engine missing token: {tok}")
    if "Previous Purchase Reference Pill" in spe:
        errors.append("Second_Purchase_Engine must NOT render the Previous Purchase Reference Pill in customer emails")
    if "Loyalty_Points::get_balance" in spe:
        errors.append("Second_Purchase_Engine must call Loyalty_Points::get_user_balance(), not non-existent get_balance()")

    for tok in ("wspSyncWishlistSignal", "wsp_price_alert_subscribe", "wsp_price_alert_toggle", "wsp_price_alert_remove", "wsp_track_product_signal", "wsp_get_smart_nudge", "wsp_get_personalized_row", "found_variation", "templateCssUrl", "wd-wishlist-btn", "catWeights", "syncStoredWishlists", "woodmart_wishlist_products", "added_to_cart", "cats_html", "excluded_cats", "data-wsp-remove-cat"):
        if tok not in gjs:
            errors.append(f"wsp-growth-engine.js missing parity token: {tok}")
    for tok in (".wsp-pers-strip", ".wsp-pda-box", ".wsp-sp-card", ".wsp-nudge-popup", ".wsp-nudge-slide", ".wsp-nudge-dock", ".is-design-glass_spotlight", ".is-design-custom_elementor", ".wsp-nudge-hero", ".wsp-pers-cat-star", ".wsp-pers-cat-chip", ".wsp-pers-last-badge", "object-fit: contain"):
        if tok not in gcss:
            errors.append(f"wsp-growth-engine.css missing style rule: {tok}")
    if ".wsp-sp-card-media { width: 100%; height: 150px; }" in gcss:
        errors.append("wsp-growth-engine.css must NOT reintroduce cropped 150px mobile .wsp-sp-card-media")

    af_css = (ROOT / "includes/suites/aurashop/assets/css/aurashop-frontend.css").read_text(encoding="utf-8")
    if "overflow-x: clip !important;" not in af_css or ".as-filter-widget.is-drawer-open .as-fp-scroll-body" not in af_css:
        errors.append("aurashop-frontend.css must keep Smart Filter sidebar overflow-x: clip and isolate contain to .is-drawer-open")
    m_fp = re.search(r"\n\.as-fp-scroll-body\s*\{([^}]+)\}", af_css)
    if m_fp and "overscroll-behavior: contain" in m_fp.group(1):
        errors.append(".as-fp-scroll-body must NOT trap desktop wheel scrolling with overscroll-behavior: contain")
    m_fi = re.search(r"\n\.as-fi-list\s*\{([^}]+)\}", af_css)
    if m_fi and "overscroll-behavior: contain" in m_fi.group(1):
        errors.append(".as-fi-list must NOT trap desktop wheel scrolling with overscroll-behavior: contain")

    class_methods: dict[str, set[str]] = {}
    class_vis: dict[str, dict[str, tuple[str, int]]] = {}
    php_texts: dict[pathlib.Path, str] = {}
    for p in sorted(ROOT.rglob("*.php")):
        if "tests" in p.parts:
            continue
        txt = p.read_text(encoding="utf-8")
        php_texts[p] = txt
        cur_c = None
        for ln in txt.splitlines():
            mc = re.match(r"^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z0-9_]+)", ln)
            if mc:
                cur_c = mc.group(1)
                class_methods.setdefault(cur_c, set())
                class_vis.setdefault(cur_c, {})
            mf = re.match(r"^\s*(public|protected|private)?\s*(?:static\s+)?function\s+([A-Za-z0-9_]+)\s*\(([^)]*)\)", ln)
            if mf and cur_c:
                vis = mf.group(1) or "public"
                mname = mf.group(2)
                pstr = mf.group(3).strip()
                min_a = 0 if not pstr else sum(1 for x in pstr.split(",") if x.strip() and "=" not in x and "..." not in x)
                class_methods[cur_c].add(mname)
                class_vis[cur_c][mname] = (vis, min_a)
    for p, txt in php_texts.items():
        cur_c = None
        for i, line in enumerate(txt.splitlines(), 1):
            mc = re.match(r"^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z0-9_]+)", line)
            if mc:
                cur_c = mc.group(1)
            stripped = line.lstrip()
            if stripped.startswith(("*", "//", "/*")):
                continue
            for m in re.finditer(r"(?:\\WSP_Elementor_Product\\(?:Suites\\|Widgets\\)?)?([A-Z][A-Za-z0-9_]+)::([a-zA-Z0-9_]+)\s*\(", line):
                cls, meth = m.group(1), m.group(2)
                if cls in class_methods and meth not in class_methods[cls]:
                    errors.append(f"Undefined static call {cls}::{meth}() in {p.relative_to(ROOT)}:{i}")
                elif cls in class_vis and meth in class_vis[cls]:
                    vis, min_a = class_vis[cls][meth]
                    if cls != cur_c and vis != "public":
                        errors.append(f"Cross-class call to {vis} method {cls}::{meth}() in {p.relative_to(ROOT)}:{i}")

    summary = (ROOT / "templates/single-product/summary.php").read_text(encoding="utf-8")
    related = (ROOT / "templates/single-product/related-upsells.php").read_text(encoding="utf-8")
    archive = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-product-archive.php").read_text(encoding="utf-8")
    if "render_price_alert_box" not in summary:
        errors.append("Single product summary.php missing render_price_alert_box")
    if "get_smart_related_ids" not in related:
        errors.append("Single product related-upsells.php missing get_smart_related_ids")
    if "render_personalized_archive_strip" in archive:
        errors.append("AuraShop archive widget must NOT auto-inject render_personalized_archive_strip above products")
    if "render_account_second_purchase_card" not in acc or "ALERTS_ENDPOINT" not in acc:
        errors.append("Account_Dashboard missing Second_Purchase or ALERTS_ENDPOINT integration")

    return errors


def check_v71_commercial_expansions() -> list[str]:
    errors: list[str] = []
    required_v71 = (
        "includes/class-revenue-attribution.php",
        "includes/class-abandoned-cart.php",
        "includes/class-dynamic-bundles.php",
        "includes/class-checkout-conversion.php",
        "includes/class-live-search-compare.php",
        "includes/widgets/class-checkout-builder-widget.php",
        "includes/widgets/class-live-search-widget.php",
    )
    for rel in required_v71:
        if not (ROOT / rel).is_file():
            errors.append(f"Missing v7.1.0 file: {rel}")

    main_txt = (ROOT / "veltron-commerce.php").read_text(encoding="utf-8")
    for cls_tok in (
        "Revenue_Attribution::init()",
        "Abandoned_Cart::init()",
        "Dynamic_Bundles::init()",
        "Checkout_Conversion::init()",
        "Live_Search_Compare::init()",
        "Abandoned_Cart::unschedule_cron()",
    ):
        if cls_tok not in main_txt:
            errors.append(f"veltron-commerce.php missing v7.1.0 wiring: {cls_tok}")

    hub_txt = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    for tok in (
        "'abandoned_cart'",
        "'dynamic_bundles'",
        "'checkout_conversion'",
        "'live_search_compare'",
        "'wsp_checkout_builder'",
        "'wsp_live_search'",
        "render_dashboard_roi_banner",
        "'wsp-abandoned-carts'",
        "'wsp-bundles-pricing'",
        "'wsp-checkout-bump'",
        "'wsp-roi-analytics'",
    ):
        if tok not in hub_txt:
            errors.append(f"Admin_Hub missing v7.1.0 integration token: {tok}")

    pdw_txt = (ROOT / "includes/class-price-drop-wishlist.php").read_text(encoding="utf-8")
    for tok in ("CRON_RESTOCK", "enable_restock_waitlist", "subscribe_restock_alert", "send_restock_email", "'waitlist'"):
        if tok not in pdw_txt:
            errors.append(f"Price_Drop_Wishlist missing restock waitlist token: {tok}")

    css_txt = (ROOT / "assets/css/wsp-frontend.css").read_text(encoding="utf-8")
    for tok in (".wsp-tiered-box", ".wsp-fbt-box", ".wsp-fbt-pill", ".wsp-fbt-btn", ".wsp-tier-card.is-selected", ".wsp-order-bump-card", ".wsp-thankyou-card", ".wsp-live-search-wrap", ".wsp-compare-dock", ".wsp-compare-modal", ".wsp-co-shell", ".wsp-cwc-summary-card", ".wsp-cwc-mob-accordion", ".wsp-co-pm-icons", ".wsp-co-step-pill", ".wsp-co-qty-stepper"):
        if tok not in css_txt:
            errors.append(f"assets/css/wsp-frontend.css missing v7.1+/v7.3 CSS rule: {tok}")

    co_txt = (ROOT / "includes/class-checkout-conversion.php").read_text(encoding="utf-8")
    for tok in ("get_presets", "get_default_fields", "filter_checkout_fields", "validate_custom_fields_on_checkout", "save_custom_fields_to_order", "ajax_update_checkout_item_qty", "step_2_express", "wsp-co-fields-json", "wsp-pv-canvas", "healPaymentIcons", "is_user_elementor_checkout", "syncThemeGridAdapters", "resolve_ui_text", "get_localized_ui_defaults"):
        if tok not in co_txt:
            errors.append(f"Checkout_Conversion missing v7.2+/v7.3 studio/field/preview/polylang token: {tok}")

    ac_txt = (ROOT / "includes/class-abandoned-cart.php").read_text(encoding="utf-8")
    for tok in ("'1.1.0'", "ADMIN_REPORT_HOOK", "sent_lang", "last_error", "enforce_non_persian_text", "get_localized_email_defaults", "send_admin_summary_report", "wsp-ac-preview-modal", "handle_send_test_email", "handle_send_admin_report_now", "by_language"):
        if tok not in ac_txt:
            errors.append(f"Abandoned_Cart missing v7.3 multilingual/report/editor token: {tok}")

    db_txt = (ROOT / "includes/class-dynamic-bundles.php").read_text(encoding="utf-8")
    for tok in ("category_rules", "translate_post_id", "get_meta_with_polylang_fallback", "display_cart_item_badge", "found_variation", "wsp-fbt-pill", "wsp-fbt-btn", "wsp-tier-card"):
        if tok not in db_txt:
            errors.append(f"Dynamic_Bundles missing v7.3 category/polylang/builder token: {tok}")

    tm_txt = (ROOT / "includes/class-template-manager.php").read_text(encoding="utf-8")
    for tok in (
        "'checkout'",
        "set_checkout_takeover",
        "render_builtin_checkout",
        "is_custom_elementor_surface",
        "woodmart_get_page_layout",
        "filter_woocommerce_locate_template",
        "filter_woodmart_page_meta",
        "filter_body_classes",
        "pre_inline_surface_content",
        "<!--WSP_TAKEOVER_INLINE_SLOT-->",
        "quick_action_url",
        "return 'without';",
    ):
        if tok not in tm_txt:
            errors.append(f"Template_Manager missing v7.3 storefront takeover/WoodMart token: {tok}")
    if "competing_hooks_stripped" in tm_txt:
        errors.append("Template_Manager must NOT use sticky $competing_hooks_stripped lock")

    sb_file = ROOT / "includes/class-storefront-builder.php"
    if not sb_file.is_file():
        errors.append("Missing includes/class-storefront-builder.php")
    else:
        sb_txt = sb_file.read_text(encoding="utf-8")
        for tok in (
            "ensure_wc_page",
            "sync_wc_page_with_elementor",
            "create_or_update_elementor_library_template",
            "provision_surface",
            "provision_all_surfaces",
            "backup_page_if_needed",
            "restore_page_backup",
            "use_elementor_containers",
            "get_surface_status",
            "wsp_full_product",
            "aurashop_smart_filter",
            "aurashop_product_archive",
            "likadeo_luxury_cart",
            "wsp_checkout_builder",
            "likadeo_account_dashboard",
        ):
            if tok not in sb_txt:
                errors.append(f"Storefront_Builder missing required token: {tok}")

    if "class-storefront-builder.php" not in main_txt:
        errors.append("veltron-commerce.php must require class-storefront-builder.php")

    co_w_txt = (ROOT / "includes/widgets/class-checkout-builder-widget.php").read_text(encoding="utf-8")
    if "'inherit'" not in co_w_txt or "wsp-co-editor-preview" not in co_w_txt or "is_dynamic_content" not in co_w_txt:
        errors.append("Checkout_Builder_Widget missing inherit controls, live Elementor editor preview, or is_dynamic_content()")

    ls_w_txt = (ROOT / "includes/widgets/class-live-search-widget.php").read_text(encoding="utf-8")
    if "is_dynamic_content" not in ls_w_txt:
        errors.append("Live_Search_Widget missing is_dynamic_content()")

    # Regression checks for live checkout TypeError, Elementor inline slot collision, WoodMart duplicate qty/img, and narrow-container CSS
    if "get_smart_pairings( 4" in co_txt or "get_smart_pairings(4" in co_txt:
        errors.append("Checkout_Conversion::resolve_bump_product has wrong argument order for Cart_Smart_Engine::get_smart_pairings()")
    if "get_smart_pairings( $lang" not in co_txt:
        errors.append("Checkout_Conversion::resolve_bump_product must call Cart_Smart_Engine::get_smart_pairings( $lang, ... )")
    for tok in ("strip_competing_order_table_filters", "clean_checkout_cart_item_quantity", "clean_checkout_item_data", "dequeue_competing_checkout_styles", "filter_gateway_icon_html", "get_payment_badge_svgs", "ensureCheckoutWCSummary", "injectPaymentMethodIcons", "ResizeObserver", "is-narrow", "maybe_upgrade_to_multistep_v73", "wsp_co_v73_cwc_upgrade", "wsp_co_v73_cwc_v2_upgrade", "wsp_co_v73_cwc_v3_upgrade", "wsp_co_v73_cwc_v4_upgrade", "wsp_co_v73_cwc_v5_upgrade", "show_summary_items", "resolve_legal_page", "filter_checkout_privacy_policy_text", "filter_privacy_policy_option_raw", "render_privacy_acceptance_checkbox", "wsp_privacy_accepted", "suppress_checkout_geo_notices", "maybe_disable_checkout_shipping_debug", "option_woocommerce_shipping_debug_mode", "wsp_co_shell=1", "satispay", "sofort", "ideal", "kbc", "belfius", "p24", "blik", "cleanDuplicateOrderTableMarkup", "syncPaymentMethodCards", "wsp_co_v73_step2_upgrade", "wsp_checkout_enable_order_bump", "wsp-cwc-has-coupon", "get_gateway_localized_catalog", "localize_gateway_title", "localize_gateway_description", "localize_order_payment_method_title", "filter_default_address_fields", "filter_country_locale", "get_thankyou_copy_catalog", "resolve_thankyou_text", "syncHiddenAddressGrid", "wsp-ty-autogen-btn", "gateways_i18n", "ty_i18n", "maybe_smart_recover_failed_checkout", "restore_cart_and_customer_from_order", "get_pay_ui_strings", "wsp_resume_checkout", "IS_ORDER_PAY"):
        if tok not in co_txt:
            errors.append(f"Checkout_Conversion missing checkout layout/WoodMart-cleanup/privacy/thankyou/order-pay token: {tok}")
    if "orderReview.querySelector(':scope > .wsp-cwc-summary-card')" in co_txt:
        errors.append("Checkout_Conversion must not use ':scope > .wsp-cwc-summary-card' (causes nested summary cards)")
    priv_body = co_txt.split("function filter_checkout_privacy_policy_text")[1].split("public static function ")[0]
    if "$and_word" in priv_body:
        errors.append("Checkout_Conversion::filter_checkout_privacy_policy_text() must not contain broken $and_word indexing")
    render_priv_body = co_txt.split("function render_privacy_acceptance_checkbox")[1].split("public static function ")[0]
    if "$and_word[ $lang ]" in render_priv_body and "$and_word    = array(" not in render_priv_body:
        errors.append("Checkout_Conversion::render_privacy_acceptance_checkbox() must initialize $and_word as an array")

    for tok in ("suspended_el_content_prio", "apply_builder_in_content", "update_order_review", "Checkout_Order_Table", "filter_wc_get_template", "wc_get_template", "checkout/form-checkout.php", "checkout/form-pay.php", "checkout/review-order.php", "checkout/thankyou.php", "order-received", "order-pay", "thank_you_page"):
        if tok not in tm_txt:
            errors.append(f"Template_Manager missing Elementor/AJAX/WoodMart checkout & thank-you/order-pay token: {tok}")

    co_tpl_form = (ROOT / "templates/checkout/form-checkout.php")
    co_tpl_pay  = (ROOT / "templates/checkout/form-pay.php")
    co_tpl_rev  = (ROOT / "templates/checkout/review-order.php")
    co_tpl_ty   = (ROOT / "templates/checkout/thankyou.php")
    if not co_tpl_form.is_file() or not co_tpl_pay.is_file() or not co_tpl_rev.is_file() or not co_tpl_ty.is_file():
        errors.append("Missing templates/checkout/form-checkout.php, form-pay.php, review-order.php, or thankyou.php")
    else:
        co_tf_txt = co_tpl_form.read_text(encoding="utf-8")
        co_tp_txt = co_tpl_pay.read_text(encoding="utf-8")
        co_tr_txt = co_tpl_rev.read_text(encoding="utf-8")
        co_ty_txt = co_tpl_ty.read_text(encoding="utf-8")
        for tok in ("wsp-cwc-grid", "wsp-cwc-main-col", "wsp-cwc-aside-col", "wsp-cwc-payment-wrap", "wsp-cwc-pay-heading", "woocommerce_checkout_payment", "wsp-cwc-mob-accordion", "render_recap_bar", "wsp-cwc-summary-edit"):
            if tok not in co_tf_txt:
                errors.append(f"templates/checkout/form-checkout.php missing token: {tok}")
        for tok in ("wsp-pay-shell", "id=\"order_review\"", "woocommerce_pay", "woocommerce-pay-nonce", "wsp_resume_checkout", "get_order_preview_earn_points", "get_checkout_points_callout_html", "wsp-vat-included-row", "wsp-pay-totals-table"):
            if tok not in co_tp_txt:
                errors.append(f"templates/checkout/form-pay.php missing token: {tok}")
        for tok in ("wsp-cwc-ro-table", "show_summary_items", "is-totals-only", "wsp-co-sum-row", "wsp-co-qty-stepper", "wc_get_formatted_cart_item_data", "wsp-vat-included-row", "wsp-co-loyalty-callout-row", "get_checkout_points_callout_html"):
            if tok not in co_tr_txt:
                errors.append(f"templates/checkout/review-order.php missing token: {tok}")
        for tok in ("wsp-ty-shell", "woocommerce_thankyou_", "woocommerce_thankyou", "mark_thankyou_template_rendered", "resolve_thankyou_text", "wsp-ty-timeline", "wsp-ty-recs-grid"):
            if tok not in co_ty_txt:
                errors.append(f"templates/checkout/thankyou.php missing token: {tok}")

    # Regression check for WooCommerce checkout AJAX order-creation crash (undefined $lang + unguarded order hooks)
    ln_txt = (ROOT / "includes/class-loyalty-notifications.php").read_text(encoding="utf-8")
    if "get_user_lang( $user_id, $order_id )" not in ln_txt or "catch ( \\Throwable" not in ln_txt:
        errors.append("Loyalty_Notifications missing initialized $lang or Throwable guard inside notify_points_event()")
    for rel_hook in (
        "includes/class-abandoned-cart.php",
        "includes/class-contacts-messaging.php",
        "includes/class-loyalty-points.php",
        "includes/class-revenue-attribution.php",
        "includes/class-cart-smart-engine.php",
        "includes/class-second-purchase-engine.php",
        "includes/class-smart-recommendations.php",
        "includes/class-gift-wrapping.php",
    ):
        if "catch ( \\Throwable" not in (ROOT / rel_hook).read_text(encoding="utf-8"):
            errors.append(f"{rel_hook} missing Throwable guard around order/checkout hook")

    wm_txt = (ROOT / "includes/class-woodmart-compat.php").read_text(encoding="utf-8")
    for w_tok in ("suppress_geo_debug_notices", "filter_add_geo_notice", "customer matched zone", "منطقه منطبق با مشتری", "suppress_checkout_theme_options", "filter_woodmart_checkout_option", "checkout_product_sku", "suppress_takeover_sidebar_chrome", "filter_woodmart_takeover_sidebar_option", "woodmart_sticky_sidebar_opener", "single_product_hide_sidebar_mobile", "sticky_sidebar_btn"):
        if w_tok not in wm_txt:
            errors.append(f"Woodmart_Compat missing geolocation/checkout/sidebar suppression token: {w_tok}")

    acc_php = (ROOT / "includes/class-account-dashboard.php").read_text(encoding="utf-8")
    if "wsp-acc-mob-toggle" not in acc_php or "is-compact" not in acc_php or "nav_menu" not in acc_php:
        errors.append("Account_Dashboard missing responsive menu toggle or container compact class hook")

    css_txt = (ROOT / "assets/css/wsp-frontend.css").read_text(encoding="utf-8")
    for tok in ("@container wsp-co", ".wsp-co-shell.is-narrow", ".wsp-cwc-grid", ".wsp-cwc-main-col", ".wsp-cwc-aside-col", ".wsp-cwc-payment-wrap", ".wsp-cwc-summary-card", ".wsp-cwc-coupon-box", ".wsp-cwc-mob-accordion", ".wsp-co-pm-icons", ".wsp-co-thumb-qty", ".wd-checkout-prod-img", ".wd-checkout-remove-btn", ".wd-checkout-prod-cont", ".payment_box.is-empty-box", ".wsp-co-steps-bar", "tr.woocommerce-shipping-totals", ".wsp-co-shell #customer_details .wsp-co-next-btn", ".wsp-acc-shell.is-compact", ".wsp-acc-mob-toggle", "overflow-wrap: anywhere", ".wsp-co-privacy-row", ".wsp-cwc-summary-edit", ".is-totals-only", "font-variant-caps: normal !important", ".select2-dropdown", ".wsp-co-span-full", ".wsp-cwc-pay-heading", ".wsp-ty-shell", ".wsp-ty-hero", ".wsp-ty-timeline", ".wsp-ty-recs-grid", ".wsp-ty-after-table", ".wsp-ty-hooks-extra", ".wsp-co-loyalty-callout", ".wsp-pay-shell", ".wsp-pay-status-banner", ".wsp-vat-included-row", ".wd-sidebar-opener:not(.wd-in-header)", ".wd-sticky-sidebar-opener", "body.single-product:has(.wsp-shell)"):
        if tok not in css_txt:
            errors.append(f"assets/css/wsp-frontend.css missing checkout/dashboard/thankyou/order-pay/sidebar layout guard token: {tok}")

    wiz_txt = (ROOT / "includes/class-setup-wizard.php").read_text(encoding="utf-8")
    if "wiz_takeover_mode" not in wiz_txt or "Storefront_Builder::provision_all_surfaces" not in wiz_txt:
        errors.append("Setup_Wizard missing Storefront_Builder page provisioning integration")
    for w_tok in ("wiz_cart_layout", "wiz_checkout_layout", "apply_checkout", "apply_growth", "Checkout_Conversion::save_config", "Smart_Recommendations::save_config", "Loyalty_Points::save_config"):
        if w_tok not in wiz_txt:
            errors.append(f"Setup_Wizard missing full sync/layout control token: {w_tok}")

    plg_txt = (ROOT / "includes/class-plugin.php").read_text(encoding="utf-8")
    for p_tok in ("function is_elementor_editor", "function clean_price_text", "screen-reader-text"):
        if p_tok not in plg_txt:
            errors.append(f"Plugin missing core helper: {p_tok}")

    for ac_tok in ("hook_capture_cart", "hook_capture_cart_from_totals", "get_localized_cart_url", "wc_load_cart", "computed_email_total"):
        if ac_tok not in ac_txt:
            errors.append(f"Abandoned_Cart missing recovery/total safety token: {ac_tok}")

    rec_php_txt = (ROOT / "includes/class-smart-recommendations.php").read_text(encoding="utf-8")
    for r_tok in ("format_nudge_price_pair", "regularPrice", "legacy_indigos"):
        if r_tok not in rec_php_txt:
            errors.append(f"Smart_Recommendations missing clean price / color migration token: {r_tok}")

    if "is_elementor_editor" not in tm_txt or "protect_elementor_editor_preview" not in tm_txt:
        errors.append("Template_Manager missing Elementor editor/preview bypass protection")

    for tm_ep_tok in (
        "is_active_checkout_endpoint_studio",
        "render_checkout_endpoint_studio",
        "add_filter( 'woocommerce_locate_template', array( __CLASS__, 'filter_woocommerce_locate_template' ), PHP_INT_MAX, 3 )",
        "add_filter( 'wc_get_template', array( __CLASS__, 'filter_wc_get_template' ), PHP_INT_MAX, 5 )",
        "add_action( 'wp', array( __CLASS__, 'strip_competing_template_hooks' ), PHP_INT_MAX )",
    ):
        if tm_ep_tok not in tm_txt:
            errors.append(f"Template_Manager missing order-received/order-pay takeover guarantee: {tm_ep_tok}")
    if "is_custom_elementor_surface( 'checkout' )" in tm_txt.split("filter_woocommerce_locate_template( string $template", 1)[-1].split("structural = array(", 1)[0]:
        errors.append("Template_Manager::filter_woocommerce_locate_template() must not block checkout/thankyou.php or checkout/form-pay.php on elementor_template checkout surfaces")

    ty_tpl_txt = (ROOT / "templates/checkout/thankyou.php").read_text(encoding="utf-8")
    for ty_tok in (
        "remove_action( 'woocommerce_thankyou', 'woocommerce_order_details_table'",
        "woocommerce_order_details_after_order_table",
        "wsp-ty-after-table",
        "wsp-ty-hooks-extra",
    ):
        if ty_tok not in ty_tpl_txt:
            errors.append(f"templates/checkout/thankyou.php missing duplicate-table guard or legal/invoice slot: {ty_tok}")

    if "woo-page-thank-you" not in co_txt or "woo-mod-order-table" not in co_txt:
        errors.append("Checkout_Conversion missing WoodMart thank-you/order-table stylesheet dequeue rules")

    sb_txt = sb_file.read_text(encoding="utf-8") if sb_file.is_file() else ""
    if "'flex_grow' => 'yes'" in sb_txt or "'flex_shrink' => 'yes'" in sb_txt:
        errors.append("Storefront_Builder must use numeric flex values ('0'/'1'), not 'yes'")
    if "elementor_header_footer" not in sb_txt or "wc_get_page_id" not in sb_txt:
        errors.append("Storefront_Builder missing elementor_header_footer page template meta or wc_get_page_id lookup")

    for tok_co in ("'likadeo_noir'", "--wsp-co-gold", "--wsp-co-surface", "--wsp-co-card"):
        if tok_co not in co_txt:
            errors.append(f"Checkout_Conversion missing Atelier Noir & Champagne Gold token: {tok_co}")

    # Ensure legacy indigo hex #4f46e5 does not creep back into storefront UI/emails/presets
    for rel_clean in (
        "includes/class-checkout-conversion.php",
        "includes/class-second-purchase-engine.php",
        "includes/class-industry-presets.php",
        "includes/class-smart-recommendations.php",
        "includes/widgets/class-personalized-carousel-widget.php",
        "assets/css/wsp-growth-engine.css",
    ):
        if "#4f46e5" in (ROOT / rel_clean).read_text(encoding="utf-8").lower():
            errors.append(f"Legacy indigo hex #4f46e5 must not remain in {rel_clean}")

    ge_js = (ROOT / "assets/js/wsp-growth-engine.js").read_text(encoding="utf-8")
    ge_css = (ROOT / "assets/css/wsp-growth-engine.css").read_text(encoding="utf-8")
    rec_php = (ROOT / "includes/class-smart-recommendations.php").read_text(encoding="utf-8")
    if "decodeEntities" not in ge_js or "--wsp-ge-accent" not in ge_css or "--wsp-ge-accent" not in rec_php:
        errors.append("Growth Engine missing dynamic CSS variables (--wsp-ge-accent) or HTML entity decoder")

    if "is_rendering_shell" not in co_txt:
        errors.append("Checkout_Conversion missing is_rendering_shell() method")

    if "Storefront Pages & Theme Takeover Control" not in hub_txt or "render_onboarding_storefront_notice" not in hub_txt:
        errors.append("Admin_Hub missing Storefront Pages control card or onboarding notice")

    tk_txt = (ROOT / "templates/takeover-canvas.php").read_text(encoding="utf-8")
    if ".wsp-takeover-checkout" not in tk_txt or ".wsp-takeover-container" not in tk_txt or "wsp-takeover-classic-wrap" not in tk_txt:
        errors.append("templates/takeover-canvas.php missing v7.3 full-width WoodMart/classic wrapper CSS")

    lc_txt = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    if "'fast_2step'" not in lc_txt or "build_surface_el" not in lc_txt or "'bg_color'" not in lc_txt or "Plugin::clean_price_text" not in lc_txt or "Theme-Safe Button, Link & Hover Isolation" not in lc_txt or "data-act-count" not in lc_txt or "wsp-coupon-inline-feedback" not in lc_txt or "coupon_feedback" not in lc_txt:
        errors.append("Luxury_Cart missing v7.3 'fast_2step', Elementor cart builder CTA, bg_color default, clean_price_text(), hover isolation, compact mobile action strip, or inline coupon feedback")

    cse_txt = (ROOT / "includes/class-cart-smart-engine.php").read_text(encoding="utf-8")
    if "\\WC_Discounts" not in cse_txt or "coupon_min_err" not in cse_txt or "coupon_zero_err" not in cse_txt:
        errors.append("Cart_Smart_Engine missing real WC_Discounts coupon eligibility & zero-discount feedback")

    lp_txt = (ROOT / "includes/class-loyalty-points.php").read_text(encoding="utf-8")
    for tok in ("get_checkout_points_callout_html", "get_order_preview_earn_points", "set_checkout_row_suppressed"):
        if tok not in lp_txt:
            errors.append(f"Loyalty_Points missing checkout/order-pay points helper: {tok}")

    as_js = (ROOT / "includes/suites/aurashop/assets/js/aurashop-frontend.js").read_text(encoding="utf-8")
    as_css = (ROOT / "includes/suites/aurashop/assets/css/aurashop-frontend.css").read_text(encoding="utf-8")
    for tok in ("mountFilterDrawerPortal", "unmountFilterDrawerPortal", "getPrimaryFilterWidget", "getFilterRoots", "getFilterPanelRoot"):
        if tok not in as_js:
            errors.append(f"aurashop-frontend.js missing mobile filter drawer portal helper: {tok}")
    for tok in (".as-filter-portal", "z-index: 2147483010", "border-radius: 0 20px 20px 0", "overflow: hidden !important"):
        if tok not in as_css:
            errors.append(f"aurashop-frontend.css missing mobile filter drawer framing guard: {tok}")
    if "height: 100dvh" not in as_css or "max-height: none !important" not in as_css:
        errors.append("aurashop-frontend.css missing unified drawer scroll / 100dvh viewport framing")

    # 1. Elementor `the_content` protection + multilingual WC page sync + theme-agnostic shell
    el_shell = ROOT / "templates/elementor-editor-shell.php"
    if not el_shell.is_file():
        errors.append("Missing templates/elementor-editor-shell.php")
    else:
        es_txt = el_shell.read_text(encoding="utf-8")
        for tok in ("the_content()", "have_posts()", "wp_is_block_theme"):
            if tok not in es_txt:
                errors.append(f"templates/elementor-editor-shell.php missing {tok}")
    for tok in (
        "maybe_suppress_competing_layout_queries",
        "get_all_wc_page_ids_multilingual",
        "print_elementor_editor_shell_css",
        "templates/elementor-editor-shell.php",
    ):
        if tok not in tm_txt:
            errors.append(f"Template_Manager missing Elementor editor / theme-agnostic protection token: {tok}")
    for tok in ("get_multilingual_pages", "sync_single_wc_page_post", "lang_edit_links"):
        if tok not in sb_txt:
            errors.append(f"Storefront_Builder missing multilingual WC page sync token: {tok}")
    if "Plugin::is_elementor_editor()" not in lp_txt.split("function maybe_prepend_cart_top_progress_bar", 1)[-1].split("public static function", 1)[0]:
        errors.append("Loyalty_Points::maybe_prepend_cart_top_progress_bar() must bypass Elementor editor preview")

    # 2. Storefront Builders page-centric consolidation (5 builders in Storefront category)
    m_cat = re.search(r"function get_nav_categories[\s\S]*?\n\t\}", hub_txt)
    if not m_cat:
        errors.append("Missing Admin_Hub::get_nav_categories()")
    else:
        cat_body = m_cat.group(0)
        m_sf = re.search(r"'storefront'\s*=>\s*array\([\s\S]*?'items'\s*=>\s*array\(([\s\S]*?)\n\t{4}\),\n\t{3}\),\n\t{3}'retention'", cat_body)
        if not m_sf:
            errors.append("Missing 'storefront' items block in Admin_Hub::get_nav_categories()")
        else:
            sf_items = [k.strip("'") for k in re.findall(r"^\t{5}(self::PROD_DESIGN_SLUG|'[^']+')\s*=>\s*array\(", m_sf.group(1), flags=re.M)]
            expected_sf = [
                "self::PROD_DESIGN_SLUG",
                "wsp-smart-suite",
                "wsp-luxury-cart",
                "wsp-checkout-bump",
                "wsp-account-dashboard",
                "wsp-ai-hub",
                "wsp-ai-concierge-settings",
                "wsp-ai-search-settings",
                "wsp-ai-copywriter",
                "wsp-ai-live-chat",
                "wsp-ai-rfm",
            ]
            if sf_items != expected_sf:
                errors.append(f"Storefront nav items mismatch: got {sf_items}, expected {expected_sf}")
        m_ret = re.search(r"'retention'\s*=>\s*array\([\s\S]*?'items'\s*=>\s*array\(([\s\S]*?)\n\t{4}\),\n\t{3}\),", cat_body)
        if not m_ret or "'wsp-recommendations'" not in m_ret.group(1):
            errors.append("wsp-recommendations must be grouped under 'retention' nav category")

    for tok in ("function render_surface_builder_bar", "function render_surface_widgets_card", "Single Product Builder", "'bundles' === $active_tab"):
        if tok not in hub_txt:
            errors.append(f"Admin_Hub missing consolidated builder token: {tok}")

    db_txt = (ROOT / "includes/class-dynamic-bundles.php").read_text(encoding="utf-8")
    ls_txt = (ROOT / "includes/class-luxury-showcase.php").read_text(encoding="utf-8")
    as_mod_txt = (ROOT / "includes/suites/aurashop/class-aurashop-module.php").read_text(encoding="utf-8")
    acc_txt = (ROOT / "includes/class-account-dashboard.php").read_text(encoding="utf-8")
    for label, content_txt, reqs in (
        ("Dynamic_Bundles", db_txt, ("render_embedded_panel", "wsp_return_page")),
        ("Luxury_Showcase", ls_txt, ("render_embedded_panel", "wsp_return_page")),
        ("AuraShop_Module", as_mod_txt, ("render_surface_builder_bar( 'shop_archive'", "render_surface_widgets_card", "Shop & Archive Builder", "'showcase' === $active_tab")),
        ("Luxury_Cart", lc_txt, ("render_surface_builder_bar( 'cart'", "render_surface_widgets_card(", "Cart Builder")),
        ("Checkout_Conversion", co_txt, ("render_surface_builder_bar( 'checkout'", "render_surface_builder_bar( 'thank_you'", "render_surface_widgets_card(", "Checkout & Thank-You Builder")),
        ("Account_Dashboard", acc_txt, ("render_surface_builder_bar( 'my_account'", "render_surface_widgets_card(", "Account Builder")),
    ):
        for req_tok in reqs:
            if req_tok not in content_txt:
                errors.append(f"{label} missing Storefront Builder consolidation token: {req_tok}")

    # 3. Loyalty Points Holders deletion (single + bulk, non-nested form="wsp-holders-bulk-form")
    for tok in (
        "function delete_holder_loyalty_data",
        "'delete_single_holder'",
        "'delete_selected_holders'",
        'form="wsp-holders-bulk-form"',
        "data-wsp-delete-holder=",
        "wsp-holder-bulk-bar",
        "wsp-holders-select-all",
    ):
        if tok not in lp_txt:
            errors.append(f"Loyalty_Points missing Points Holders deletion token: {tok}")

    uninst_txt = (ROOT / "uninstall.php").read_text(encoding="utf-8")
    for tok in ("wsp_abandoned_carts", "wsp_attribution_ledger", "wsp_abandoned_cart_sweep", "wsp_restock_dispatch_product"):
        if tok not in uninst_txt:
            errors.append(f"uninstall.php missing v7.1.0 cleanup entry: {tok}")

    # 4. v7.4.0 Auth Studio, Elementor Cart/Multilingual Safeguards, FBT & Theme-Agnostic Geo/Zone Fixes
    auth_files = (
        "includes/class-auth-studio.php",
        "includes/widgets/class-auth-studio-widget.php",
        "templates/myaccount/form-login.php",
        "assets/css/wsp-auth-studio.css",
        "assets/js/wsp-auth-studio.js",
    )
    for rel_af in auth_files:
        if not (ROOT / rel_af).is_file():
            errors.append(f"Missing v7.4.0 Auth Studio file: {rel_af}")
    auth_txt = (ROOT / "includes/class-auth-studio.php").read_text(encoding="utf-8")
    for a_tok in (
        "ajax_send_otp",
        "ajax_verify_otp",
        "ajax_password_login",
        "ajax_password_register",
        "ajax_forgot_password",
        "ajax_resend_verification",
        "handle_public_callbacks",
        "get_google_auth_url",
        "get_google_launch_url",
        "sanitize_google_cred",
        "is_valid_google_client_id",
        "PHP_QUERY_RFC3986",
        "filter_wc_login_template",
        "maybe_print_head_css",
        "should_preload_auth_assets",
        "get_minified_css",
        "wsp_auth_go",
        "wsp_hp_guard",
        "send_otp_sms",
        "wsp_auth_source",
        "atelier_split",
        "noir_card",
        "glass_minimal",
        "editorial_tabs",
        "smart_modal",
    ):
        if a_tok not in auth_txt:
            errors.append(f"Auth_Studio missing required token: {a_tok}")

    if "Auth_Studio::init()" not in main_txt or "class-auth-studio.php" not in main_txt:
        errors.append("veltron-commerce.php missing Auth_Studio wiring")
    if "Auth_Studio_Widget" not in plg_txt:
        errors.append("Plugin::register_widgets() missing Auth_Studio_Widget")
    if "'wsp_auth_studio'" not in hub_txt:
        errors.append("Admin_Hub missing 'wsp_auth_studio' widget catalog entry")

    if "is_elementor_editor()" not in lc_txt.split("function ensure_cart", 1)[-1].split("public static function", 1)[0]:
        errors.append("Luxury_Cart::ensure_cart() must allow Elementor editor/REST requests")
    if "'enforce_global'           => 'no'" not in lc_txt or "'enforce_global'       => 'no'" not in acc_txt:
        errors.append("Luxury_Cart and Account_Dashboard must default enforce_global to 'no' so Elementor edits persist")
    if "array( 'likadeo_luxury_cart' )" not in lc_txt or "array( 'wsp_checkout_builder' )" not in co_txt or "array( 'likadeo_account_dashboard', 'wsp_auth_studio' )" not in acc_txt:
        errors.append("Storefront Builder render_surface_widgets_card() slug mismatch detected")
    if "'fbt_preselect_companions'  => 'no'" not in db_txt:
        errors.append("Dynamic_Bundles must default fbt_preselect_companions to 'no'")
    if "open_surface_el" not in tm_txt or "ensure_page_ready_for_elementor_edit" not in sb_txt:
        errors.append("Template_Manager / Storefront_Builder missing open_surface_el safe multilingual Elementor preflight")
    if "suppress_shop_geo_zone_boxes" not in wm_txt:
        errors.append("Woodmart_Compat missing suppress_shop_geo_zone_boxes() shop/archive zone suppression")

    return errors


def check_i18n_catalogs() -> list[str]:
    import gettext as py_gettext
    errors: list[str] = []
    pot = ROOT / "languages/wsp-elementor-product.pot"
    if not pot.is_file():
        return ["Missing languages/wsp-elementor-product.pot"]
    for loc in ("fa_IR", "de_DE", "fr_FR"):
        po = ROOT / f"languages/wsp-elementor-product-{loc}.po"
        mo = ROOT / f"languages/wsp-elementor-product-{loc}.mo"
        if not po.is_file() or not mo.is_file():
            errors.append(f"Missing translation catalog for {loc}")
            continue
        po_raw = po.read_text(encoding="utf-8")
        if re.search(r"(?:Ø[\x80-\xbf]|Ù[\x80-\xbf]|Û[\x80-\xbf]|Ã[\x80-\xbf]|â[\x80-\xbf]{2})", po_raw):
            errors.append(f"Mojibake / double-encoded UTF-8 detected in {po.name}")
        try:
            with mo.open("rb") as fh:
                tr = py_gettext.GNUTranslations(fh)
                if tr.gettext("Veltron Commerce") == "":
                    errors.append(f"Empty translation result in {loc}.mo")
                if loc == "fa_IR" and "مرور" not in tr.gettext("Overview & Setup"):
                    errors.append("fa_IR.mo corrupted or missing UTF-8 Persian translation for 'Overview & Setup'")
                if loc == "de_DE" and "Übersicht" not in tr.gettext("Overview & Setup"):
                    errors.append("de_DE.mo corrupted or missing UTF-8 German translation for 'Overview & Setup'")
                if loc == "fr_FR" and "Aperçu" not in tr.gettext("Overview & Setup"):
                    errors.append("fr_FR.mo corrupted or missing UTF-8 French translation for 'Overview & Setup'")
                if tr.gettext("Storefront Pages & Theme Takeover Control") == "Storefront Pages & Theme Takeover Control":
                    errors.append(f"{loc}.mo missing v7.3 Storefront Builder translations")
                if tr.gettext("Checkout Studio, Steps & Order Bump") == "Checkout Studio, Steps & Order Bump":
                    errors.append(f"{loc}.mo missing v7.3 Checkout/Wizard Atelier translations")
                if tr.gettext("4. Thank-You Page") == "4. Thank-You Page":
                    errors.append(f"{loc}.mo missing v7.3 Thank-You Studio translations")
                if tr.gettext("Auto-Generate Best Copy for All Languages") == "Auto-Generate Best Copy for All Languages":
                    errors.append(f"{loc}.mo missing v7.3 Thank-You copy generator translations")
                if tr.gettext("Complete Payment") == "Complete Payment" or tr.gettext("Includes VAT / Tax") == "Includes VAT / Tax":
                    errors.append(f"{loc}.mo missing v7.3 Order-Pay & VAT transparency translations")
                for key_new in (
                    "Single Product Builder",
                    "Shop & Archive Builder",
                    "Delete Selected Holders Data",
                    "Theme-Independent Engine",
                    "2. Bulk Pricing & FBT Bundles",
                    "Login, Register & OTP Auth Studio",
                    "Veltron Login, Register & OTP Studio",
                    "Pre-select Suggested Companion Products by Default (Recommended OFF)",
                    "High Jewelry Crown (Double Gold Hairline)",
                    "Maison Haute Joaillerie (Parisian Atelier)",
                    "Obsidian Diamond Vault (Dark Luxury)",
                    "Elementor Multi-Section Blueprint",
                    "Veltron Personalized Recommendations Carousel",
                    "Luxury & Industry Page Style",
                    "Profit, COGS & ROI Studio",
                    "True Net Profit",
                    "Live Inline Cost of Goods (COGS) & Margin Editor",
                    "Store Accounting, Gateway Fees & Overhead Rules",
                    "Veltron Home Sections (Collections · Bestsellers · New Arrivals)",
                    "Smart Language & Category Detection",
                    "Product Cards (Preserves AuraShop Design)",
                    "Site Palette & Section Surfaces",
                    "Veltron Store Benefits Showcase",
                    "Smart Language & Link Resolution",
                    "Benefit Cards (4 Ready + Editable)",
                    "TranslatePress Active",
                    "Weglot Active",
                    "Lighters, Vape Pods & Collector Gear",
                    "Detected Website Palette: %s",
                    "Adopt Website Colors",
                    "Smart Auto Benefits / Store Page",
                    "Display Live Urgency Countdown Timer",
                    "Evergreen Visitor Timer (Hours from first view)",
                    "Fixed Campaign End Date & Time Below",
                    "Live Campaign Preview",
                    "Smart Popups & Recs",
                ):
                    if tr.gettext(key_new) == key_new:
                        errors.append(f"{loc}.mo missing v7.3/v7.5/v7.8.6 translation: {key_new}")
        except Exception as exc:
            errors.append(f"Invalid .mo binary for {loc}: {exc}")

    as_mo = ROOT / "includes/suites/aurashop/languages/aurashop-smart-suite-fa_IR.mo"
    if not as_mo.is_file():
        errors.append("Missing aurashop-smart-suite-fa_IR.mo")
    else:
        try:
            with as_mo.open("rb") as fh:
                tr_as = py_gettext.GNUTranslations(fh)
                if tr_as.gettext("Smart Filter Suite") == "Smart Filter Suite":
                    errors.append("aurashop-smart-suite-fa_IR.mo missing Smart Filter Suite translation")
        except Exception as exc:
            errors.append(f"Invalid aurashop .mo binary: {exc}")

    return errors


def check_v75_luxury_storefront_upgrade() -> list[str]:
    errors: list[str] = []
    ip_txt   = (ROOT / "includes/class-industry-presets.php").read_text(encoding="utf-8")
    sb_txt   = (ROOT / "includes/class-storefront-builder.php").read_text(encoding="utf-8")
    tm_txt   = (ROOT / "includes/class-template-manager.php").read_text(encoding="utf-8")
    wiz_txt  = (ROOT / "includes/class-setup-wizard.php").read_text(encoding="utf-8")
    plg_txt  = (ROOT / "includes/class-plugin.php").read_text(encoding="utf-8")
    cr_txt   = (ROOT / "includes/suites/aurashop/includes/class-aurashop-card-renderer.php").read_text(encoding="utf-8")
    sr_txt   = (ROOT / "includes/suites/aurashop/includes/class-aurashop-showcase-renderer.php").read_text(encoding="utf-8")
    wa_txt   = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-product-archive.php").read_text(encoding="utf-8")
    ws_txt   = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-product-showcase.php").read_text(encoding="utf-8")
    asm_txt  = (ROOT / "includes/suites/aurashop/class-aurashop-module.php").read_text(encoding="utf-8")
    ex_txt   = (ROOT / "includes/suites/aurashop/includes/class-aurashop-smart-extractor.php").read_text(encoding="utf-8")
    lg_txt   = (ROOT / "includes/widgets/loop/class-loop-grid-carousel-widget.php").read_text(encoding="utf-8")
    lm_txt   = (ROOT / "includes/widgets/loop/class-loop-meta-widget.php").read_text(encoding="utf-8")
    ls_txt   = (ROOT / "includes/class-luxury-showcase.php").read_text(encoding="utf-8")
    lc_txt   = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    co_txt   = (ROOT / "includes/class-checkout-conversion.php").read_text(encoding="utf-8")
    acc_txt  = (ROOT / "includes/class-account-dashboard.php").read_text(encoding="utf-8")
    as_css   = (ROOT / "includes/suites/aurashop/assets/css/aurashop-frontend.css").read_text(encoding="utf-8")
    sc_css   = (ROOT / "includes/suites/aurashop/assets/css/aurashop-showcase.css").read_text(encoding="utf-8")
    wsp_css  = (ROOT / "assets/css/wsp-frontend.css").read_text(encoding="utf-8")

    # 1. Industry_Presets: 8 jewelry palettes, 12 page styles, 10 card presets & WCAG contrast API
    for tok in (
        "'atelier_likadeo'", "'atelier_gold'", "'cartier_crimson'", "'royal_emerald'",
        "'tiffany_celadon'", "'imperial_sapphire'", "'obsidian_diamond'", "'rose_blush'",
        "function get_page_style_presets", "function get_page_style", "function get_card_design_presets",
        "function derive_palette_tokens", "function contrast_ratio", "function pick_contrast_ink",
        "function best_text_contrast", "function get_global_palette_css", "--wsp-pal-btn-text",
        "--wsp-pal-secondary", "--wsp-pal-card-bg",
    ):
        if tok not in ip_txt:
            errors.append(f"Industry_Presets missing v7.5.0 token/method: {tok}")

    # 2. Plugin <head> global palette output
    if "maybe_print_global_palette_css" not in plg_txt or "print_global_palette_css_once" not in plg_txt:
        errors.append("Plugin missing <head> global palette CSS hook/printer")

    # 3. 4 New luxury card/showcase designs across AuraShop + CSS + Template Manager
    for design_id in ("jewelry_crown", "chic_boutique", "obsidian_atelier", "glass_modern"):
        for label, content in (
            ("AuraShop_Card_Renderer", cr_txt),
            ("AuraShop_Showcase_Renderer", sr_txt),
            ("AuraShop_Widget_Product_Archive", wa_txt),
            ("AuraShop_Widget_Product_Showcase", ws_txt),
            ("AuraShop_Module", asm_txt),
            ("Template_Manager", tm_txt),
            ("aurashop-frontend.css", as_css),
            ("aurashop-showcase.css", sc_css),
        ):
            if design_id not in content:
                errors.append(f"{label} missing luxury card/showcase style '{design_id}'")

    # 4. Jewelry smart extractor & Loop Meta / Loop Grid Carousel / Luxury Showcase / Storefront Builder
    if "'jewelry_luxury' === $vertical" not in ex_txt:
        errors.append("AuraShop_Smart_Extractor missing jewelry_luxury priority facet order")
    if "get_product_domain_pills( $product->get_id()" not in lm_txt:
        errors.append("Loop_Meta_Widget must pass $product->get_id() to get_product_domain_pills()")
    if "card_preset" not in lg_txt or "is-card-" not in wsp_css:
        errors.append("Loop_Grid_Carousel_Widget / wsp-frontend.css missing card_preset skin support")
    if "--lk-accent: var(--wsp-pal-secondary" not in ls_txt or "--wsp-pal-btn-text" not in ls_txt:
        errors.append("Luxury_Showcase missing --wsp-pal-* palette inheritance")
    for tok in ("build_editorial_hero_node", "resolve_surface_blueprint", "aurashop_product_showcase", "wsp-sf-trust-strip"):
        if tok not in sb_txt:
            errors.append(f"Storefront_Builder missing multi-section token: {tok}")
    if ".wsp-sf-trust-strip" not in wsp_css:
        errors.append("wsp-frontend.css missing .wsp-sf-trust-strip styling")

    # 5. Template_Manager & Setup_Wizard upgrades (and no duplicate id="wsp_wiz_prev_btn")
    if "'page_style'" not in tm_txt or "wsp_tm_force" not in tm_txt:
        errors.append("Template_Manager missing page_style persistence or wsp_tm_force rebuild action")
    for tok in ("wiz_page_style", "wiz_card_design", "wiz_force_rebuild", "wsp_wiz_prev_cta_btn", "wcagBtnPill"):
        if tok not in wiz_txt:
            errors.append(f"Setup_Wizard missing v7.5.0 token: {tok}")
    if wiz_txt.count('id="wsp_wiz_prev_btn"') != 1:
        errors.append("Setup_Wizard has duplicate or missing id='wsp_wiz_prev_btn'")

    # 6. Downstream contrast sync
    if "--lk-btn-text" not in lc_txt or "best_text_contrast" not in co_txt or "--wsp-acc-canvas" not in acc_txt:
        errors.append("Downstream Cart/Checkout/Account missing WCAG contrast & canvas token sync")

    # 7. Follow-up fixes: Filter search containment, --as-* token usage, Personalized Carousel standalone widget, & Auto-Sync Palette Pipeline
    pc_txt  = (ROOT / "includes/widgets/class-personalized-carousel-widget.php").read_text(encoding="utf-8")
    rec_txt = (ROOT / "includes/class-smart-recommendations.php").read_text(encoding="utf-8")
    ah_txt  = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    ax_txt  = (ROOT / "includes/suites/aurashop/includes/class-aurashop-ajax-handler.php").read_text(encoding="utf-8")
    ge_css  = (ROOT / "assets/css/wsp-growth-engine.css").read_text(encoding="utf-8")

    if "box-sizing: border-box !important;" not in as_css or ".as-fg-search-box" not in as_css or "max-width: 100% !important;" not in as_css:
        errors.append("aurashop-frontend.css missing box-sizing containment for Smart Filter search box")
    for tok in ("get_surface_page_styles", "get_surface_page_style", "resolve_palette_for_preset", "apply_surface_palette_sync", "function is_dark"):
        if tok not in ip_txt:
            errors.append(f"Industry_Presets missing surface preset/palette sync method: {tok}")
    if "sync_surface_widget_palette" not in sb_txt or "update_elementor_nodes_palette" not in sb_txt:
        errors.append("Storefront_Builder missing recursive Elementor widget palette sync")
    for label, txt_check in (("Admin_Hub", ah_txt), ("AuraShop_Module", asm_txt), ("Luxury_Cart", lc_txt), ("Checkout_Conversion", co_txt), ("Account_Dashboard", acc_txt), ("Template_Manager", tm_txt)):
        if "apply_surface_palette_sync" not in txt_check:
            errors.append(f"{label} missing automatic Industry_Presets::apply_surface_palette_sync() call")
    if "apply_dashboard_overrides" not in wa_txt or "apply_dashboard_overrides" not in ax_txt:
        errors.append("AuraShop Archive Widget / AJAX Handler missing apply_dashboard_overrides()")
    if "'aurashop-suite'" not in pc_txt or "veltron_personalized_carousel" not in rec_txt or "get_carousel_design_styles" not in pc_txt:
        errors.append("Personalized Carousel missing aurashop-suite category, get_carousel_design_styles, or [veltron_personalized_carousel] shortcode")
    for style_id in ("luxury_atelier", "obsidian_vault", "modern_glass", "minimal_editorial", "gallery_showcase", "compact_boutique"):
        if style_id not in rec_txt or f".wsp-pers-style-{style_id}" not in ge_css:
            errors.append(f"Personalized Carousel missing style '{style_id}' across Smart_Recommendations/CSS")

    # 8. Live site stability hotfixes (Palette sync TypeError, Filter Design 3 clipping, Single-Product Double ATC + FBT, Strict Review Moderation)
    sw_txt  = (ROOT / "includes/class-setup-wizard.php").read_text(encoding="utf-8")
    aj_txt  = (ROOT / "includes/class-ajax-handler.php").read_text(encoding="utf-8")
    wm_txt  = (ROOT / "includes/class-woodmart-compat.php").read_text(encoding="utf-8")
    db_txt  = (ROOT / "includes/class-dynamic-bundles.php").read_text(encoding="utf-8")
    ar_txt  = (ROOT / "includes/class-admin-reviews-dashboard.php").read_text(encoding="utf-8")
    fp_txt  = (ROOT / "includes/widgets/class-full-product-widget.php").read_text(encoding="utf-8")
    fe_js   = (ROOT / "assets/js/wsp-frontend.js").read_text(encoding="utf-8")

    # Hotfix #4: sync_surface_widget_palette arg safety
    if "function sync_surface_widget_palette( string $surface, $tokens = array(), $preset_id = '' )" not in sb_txt:
        errors.append("Storefront_Builder::sync_surface_widget_palette missing defensive untyped parameter signature")
    if "sync_surface_widget_palette( $surface, $t, (string) $style_or_preset )" not in ip_txt:
        errors.append("Industry_Presets missing ($surface, $t, (string) $style_or_preset) call to sync_surface_widget_palette")
    if "$wiz_presets[" not in sw_txt or "sync_surface_widget_palette(\n\t\t\t\t\t$wiz_surf,\n\t\t\t\t\t$derived," not in sw_txt:
        errors.append("Setup_Wizard::apply_wizard_settings missing ($wiz_surf, $derived, string preset) mapping")

    # Hotfix #1: AuraShop Filter Design 3 search clipping & asset cache-busting
    if "SUITE_VERSION = '4.5.7'" not in asm_txt or "filemtime(" not in asm_txt:
        errors.append("AuraShop_Module missing SUITE_VERSION 4.5.7 bump or filemtime() cache-busting")
    if "min-inline-size: 0 !important;" not in as_css or "html body .as-filter-widget .as-fg-search-box" not in as_css:
        errors.append("aurashop-frontend.css missing high-specificity search box overflow-clip hardening")

    # Cart stray background frame removal + Shop/Category Tablet smart layout + Enterprise Profit/COGS Studio
    if "wsp-has-dark-cart-bg" not in lc_txt or "hex_luminance" not in lc_txt:
        errors.append("Luxury_Cart missing light-surface cart background suppression (.wsp-has-dark-cart-bg / hex_luminance)")
    if "is_dark_surface" not in ip_txt or "is_dark_surface" not in sw_txt:
        errors.append("Industry_Presets / Setup_Wizard still assigning light bg_color to Luxury Cart unconditionally")

    as_js_txt = (ROOT / "includes/suites/aurashop/assets/js/aurashop-frontend.js").read_text(encoding="utf-8")
    as_cr_txt = (ROOT / "includes/suites/aurashop/includes/class-aurashop-card-renderer.php").read_text(encoding="utf-8")
    if "flex_direction_tablet" not in sb_txt or "_inline_size_tablet" not in sb_txt:
        errors.append("Storefront_Builder::wrap_shop_archive_layout missing tablet column stacking settings")
    if "syncTabletResponsiveLayout" not in as_js_txt or ".as-tablet-shop-row" not in as_css or "@media (max-width: 820px)" not in as_css:
        errors.append("AuraShop frontend missing smart tablet sidebar-collapse & 2-col responsive rules")
    if "AuraShop_I18n::t( 'show_label' ) . ':'" not in as_cr_txt:
        errors.append("AuraShop_Card_Renderer toolbar missing colon attachment & nowrap fix on show_label")

    rev_txt = (ROOT / "includes/class-revenue-attribution.php").read_text(encoding="utf-8")
    hub_txt = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    for roi_tok in (
        "wsp_ad_spend_ledger",
        "resolve_product_cogs",
        "calculate_order_financials",
        "compute_period_analytics",
        "get_inventory_valuation",
        "wsp_roi_save_product_cogs",
        "wsp_roi_add_ad_spend",
        "wsp_roi_export_csv",
        "wsp_roi_import_cogs_csv",
        "woocommerce_shop_order_list_table_columns",
        "render_order_profit_metabox",
    ):
        if roi_tok not in rev_txt:
            errors.append(f"Revenue_Attribution missing Enterprise Profit/COGS token: {roi_tok}")
    if "echo Revenue_Attribution::render_dashboard_roi_banner()" not in hub_txt:
        errors.append("Admin_Hub missing `echo` on Revenue_Attribution::render_dashboard_roi_banner()")

    # Hotfix #2: Double ATC capture guard + server idempotency + WoodMart suppression + FBT bundle integrity
    for js_tok in ("__wspAtcCaptureBound", "wsp_atc_token", "wspLastSubmitTs", ".off( '.wspAtc' )"):
        if js_tok not in fe_js:
            errors.append(f"wsp-frontend.js missing double-ATC guard token: {js_tok}")
    if "wsp_atc_tok_" not in aj_txt:
        errors.append("Ajax_Handler missing server-side wsp_atc_token idempotency shield")
    if "single_ajax_add_to_cart" not in wm_txt:
        errors.append("Woodmart_Compat missing single_ajax_add_to_cart double-ATC suppression")
    for fbt_tok in ("allowed_companion_ids", "main_variation_id", "format_discounted_cart_item_price", "upgraded_main", "wsp_fbt_token"):
        if fbt_tok not in db_txt:
            errors.append(f"Dynamic_Bundles missing FBT hardening token: {fbt_tok}")
    if ".wsp-fbt-btn:disabled" not in wsp_css:
        errors.append("wsp-frontend.css missing disabled state styling for .wsp-fbt-btn")

    # Hotfix #3: Strict review pre-approval enforcement
    for rev_tok in ("OPTION_REQUIRE_REVIEW_APPROVAL", "is_review_moderation_required", "enforce_product_review_moderation", "filter_frontend_comment_queries", "filter_frontend_product_review_query_args"):
        if rev_tok not in plg_txt:
            errors.append(f"Plugin missing strict review moderation guard: {rev_tok}")
    if "'always_moderate'" not in fp_txt:
        errors.append("Full_Product_Widget missing 'always_moderate' default for review_moderation_mode")
    if "wsp_toggle_review_approval" not in ar_txt or "wc_delete_product_transients" not in ar_txt:
        errors.append("Admin_Reviews_Dashboard missing strict moderation toggle or wc_delete_product_transients()")

    # v7.5.2: Shop simple/loop stepper quantity accuracy, ATC idempotency & card style switching fixes
    for q_tok in ("parseStepQty", "__wspAuraShopBound", "as-simple-stepper", "wsp_atc_token", "isFinalValidation", "dataset.asPending"):
        if q_tok not in as_js_txt:
            errors.append(f"aurashop-frontend.js missing quantity/idempotency token: {q_tok}")
    as_ajax_txt = (ROOT / "includes/suites/aurashop/includes/class-aurashop-ajax-handler.php").read_text(encoding="utf-8")
    for ax_tok in ("wsp_atc_token", "as_atc_tok_", "'final' => true", "ob_start()"):
        if ax_tok not in as_ajax_txt:
            errors.append(f"AuraShop_AJAX_Handler missing idempotency/stdout-isolation token: {ax_tok}")
    if "data-as-simple-stepper data-max=" not in as_cr_txt:
        errors.append("AuraShop_Card_Renderer missing stock-capped simple stepper data-max")
    for css_tok in (
        "html body .as-archive-widget .as-product-card .as-card-atc-btn",
        "html body .as-archive-widget .as-product-card .as-card-atc-btn .as-cta-text",
        "html body .as-archive-widget .as-ajax-atc.is-loading .as-atc-spinner svg",
        ".as-ajax-atc.is-loading",
        ".as-card-obsidian_atelier .as-simple-stepper",
        "direction: ltr !important;",
    ):
        if css_tok not in as_css:
            errors.append(f"aurashop-frontend.css missing card style/stepper collision fix: {css_tok}")
    if ".as-cta-style-outline_hairline" not in ip_txt:
        errors.append("Industry_Presets missing outline_hairline contrast exemption")
    if "data-wsp-loop-ss-val" not in fe_js or "wspPending" not in fe_js:
        errors.append("wsp-frontend.js missing loop stepper live read & double-ATC guard")

    # Shop Elementor Editor & Preview Guard Regression Checks
    el_shell_txt = (ROOT / "templates/elementor-editor-shell.php").read_text(encoding="utf-8")
    wf_txt       = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-smart-filter.php").read_text(encoding="utf-8")
    qe_txt       = (ROOT / "includes/suites/aurashop/includes/class-aurashop-query-engine.php").read_text(encoding="utf-8")
    if "add_action( 'template_redirect', array( __CLASS__, 'protect_elementor_editor_preview' ), -999 );" not in tm_txt:
        errors.append("Template_Manager::protect_elementor_editor_preview must hook before Elementor\\Preview::init() (priority -999)")
    for tm_tok in ("redirect_canonical", "pll_check_canonical_url", "is_404               = false", "$GLOBALS['wp_the_query']        = $wp_query", "status_header( 200 )"):
        if tm_tok not in tm_txt:
            errors.append(f"Template_Manager missing Shop Elementor preview protection token: {tm_tok}")
    if "$wsp_restore_preview_loop" not in el_shell_txt:
        errors.append("templates/elementor-editor-shell.php missing post-header $wsp_restore_preview_loop guard")
    if "elementor/preview/enqueue_scripts" not in asm_txt:
        errors.append("AuraShop_Module missing elementor/preview/enqueue_scripts hook")
    if "registerElementorWidgetHooks" not in as_js_txt:
        errors.append("aurashop-frontend.js missing immediate + deferred registerElementorWidgetHooks")
    if "is_elementor_editor()" not in qe_txt:
        errors.append("AuraShop_Query_Engine missing Plugin::is_elementor_editor() guard in hook_woocommerce_product_query")
    for w_lbl, w_txt in (("Smart_Filter", wf_txt), ("Product_Archive", wa_txt), ("Product_Showcase", ws_txt)):
        if "record_diagnostic_error" not in w_txt or "catch ( \\Throwable $e )" not in w_txt:
            errors.append(f"AuraShop widget {w_lbl} missing Throwable render guard")

    # Follow-up hotfix checks: Spinner rotation freedom, Full Shop Elementor request/404/WC_Template_Loader protection, & Gift Drawer default-collapsed guard
    if "transform: scale(1) !important;" in as_css.split(".as-atc-spinner svg")[0].splitlines()[-1] if ".as-atc-spinner svg" in as_css else False:
        pass
    for bad_spin_rule in (
        ".as-ajax-atc.is-loading .as-atc-spinner svg {\n\topacity: 1 !important;\n\ttransform: scale(1) !important;",
        ".as-ajax-atc.is-loading .as-atc-spinner svg,\nhtml body .as-showcase-widget .as-product-card[class*=\"as-card-\"] .as-ajax-atc.is-loading .as-atc-spinner,\nhtml body .as-showcase-widget .as-product-card[class*=\"as-card-\"] .as-ajax-atc.is-loading .as-atc-spinner svg {\n\topacity: 1 !important;\n\ttransform: scale(1) !important;",
    ):
        if bad_spin_rule in as_css:
            errors.append("aurashop-frontend.css must NOT lock .as-atc-spinner svg with transform: scale(1) !important (freezes spin keyframes)")
    if "animation: asSpin 0.68s linear infinite !important;" not in as_css or "prefers-reduced-motion: reduce" not in as_css:
        errors.append("aurashop-frontend.css missing !important spin animation or reduced-motion spinner exemption")
    if ":not(.as-spin-svg):not(.as-luxury-spinner)" not in sc_css:
        errors.append("aurashop-showcase.css missing spinner exemption from prefers-reduced-motion duration freeze")
    loop_atc_txt = (ROOT / "includes/widgets/loop/class-loop-atc-widget.php").read_text(encoding="utf-8")
    if "wsp-btn-spinner" not in loop_atc_txt or ".wsp-loop-atc-btn.is-loading .wsp-btn-spinner" not in wsp_css:
        errors.append("Loop_Atc_Widget / wsp-frontend.css missing spinning .wsp-btn-spinner loading indicator")
    if "animation: lk-spin .68s linear infinite !important;" not in ls_txt:
        errors.append("Luxury_Showcase missing !important lk-spin rotation rule")

    for req_tok in ("filter_elementor_preview_request", "prevent_elementor_preview_404", "WC_Template_Loader", "filter_woodmart_opt_for_elementor_preview", "woodmart_is_shop_archive", "single_page"):
        if req_tok not in tm_txt:
            errors.append(f"Template_Manager missing early Shop Elementor request/404/WC_Template_Loader/WoodMart guard token: {req_tok}")
    if "isElementorPreviewEnv" not in as_js_txt:
        errors.append("aurashop-frontend.js missing isElementorPreviewEnv() guard for pushState/replaceState/popstate")
    if "'ajax_shop'" not in wm_txt:
        errors.append("Woodmart_Compat missing Shop PJAX ajax_shop suppression")

    gw_txt = (ROOT / "includes/class-gift-wrapping.php").read_text(encoding="utf-8")
    if ".wsp-gift-wrap-box .wsp-gift-drawer[hidden]" not in wsp_css or ".wsp-gift-wrap-box:not(.is-active) .wsp-gift-drawer" not in wsp_css:
        errors.append("wsp-frontend.css missing strict display:none !important guard on collapsed/hidden .wsp-gift-drawer")
    if 'autocomplete="off"' not in gw_txt or "data-default-expanded=" not in gw_txt:
        errors.append("Gift_Wrapping missing autocomplete='off' or data-default-expanded attribute")
    if "initGiftWrapping( $container );" not in fe_js or "wspUserToggled" not in fe_js:
        errors.append("wsp-frontend.js missing DOM-ready initGiftWrapping($container) or wspUserToggled safeguard")

    # v7.5.3: Cohesive 1-page default cart flow, DB/Elementor migration, and unified top status strip
    lc_txt     = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    lc_w_txt   = (ROOT / "includes/widgets/class-luxury-cart-widget.php").read_text(encoding="utf-8")
    wiz_txt    = (ROOT / "includes/class-setup-wizard.php").read_text(encoding="utf-8")
    sb_txt     = (ROOT / "includes/class-storefront-builder.php").read_text(encoding="utf-8")
    m_defs     = re.search(r"function get_admin_defaults[\s\S]*?\n\t\}", lc_txt)
    if not m_defs or "'cart_layout_mode'         => 'single_page'" not in m_defs.group(0):
        errors.append("Luxury_Cart::get_admin_defaults() must default cart_layout_mode to 'single_page'")
    for cart_tok in ("maybe_upgrade_to_single_page", "wsp_cart_v753_single_page_sync", "migrate_elementor_cart_nodes", "wsp-cart-unified-bar", "wsp-unified-ship", "wsp-unified-loyalty"):
        if cart_tok not in lc_txt:
            errors.append(f"Luxury_Cart missing cohesive 1-page / unified bar token: {cart_tok}")
    if "'default' => 'inherit'" not in lc_w_txt.split("'cart_layout_mode'", 1)[1].split(");", 1)[0]:
        errors.append("Luxury_Cart_Widget cart_layout_mode must default to 'inherit'")
    if "value=\"single_page\" selected" not in wiz_txt:
        errors.append("Setup_Wizard wiz_cart_layout select must default to single_page")
    if "'cart_layout'    => 'fast_2step'" in ip_txt:
        errors.append("Industry_Presets cart blueprints must not default cart_layout to fast_2step")
    m_sb_cart = re.search(r"if\s*\(\s*'cart'\s*===\s*\$surface\s*\)[\s\S]*?return \$nodes;", sb_txt)
    if not m_sb_cart or "build_editorial_hero_node" in m_sb_cart.group(0):
        errors.append("Storefront_Builder cart surface must not prepend redundant editorial hero banner above Cart widget")

    return errors


def check_v754_elementor_first_and_visual_overhaul() -> list[str]:
    errors: list[str] = []

    ip_txt    = (ROOT / "includes/class-industry-presets.php").read_text(encoding="utf-8")
    plg_txt   = (ROOT / "includes/class-plugin.php").read_text(encoding="utf-8")
    asm_txt   = (ROOT / "includes/suites/aurashop/class-aurashop-module.php").read_text(encoding="utf-8")
    ax_txt    = (ROOT / "includes/suites/aurashop/includes/class-aurashop-ajax-handler.php").read_text(encoding="utf-8")
    wa_txt    = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-product-archive.php").read_text(encoding="utf-8")
    wf_txt    = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-smart-filter.php").read_text(encoding="utf-8")
    ws_txt    = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-product-showcase.php").read_text(encoding="utf-8")
    lh_txt    = (ROOT / "includes/class-loop-card-helper.php").read_text(encoding="utf-8")
    cr_txt    = (ROOT / "includes/suites/aurashop/includes/class-aurashop-card-renderer.php").read_text(encoding="utf-8")
    sr_txt    = (ROOT / "includes/suites/aurashop/includes/class-aurashop-showcase-renderer.php").read_text(encoding="utf-8")
    as_js     = (ROOT / "includes/suites/aurashop/assets/js/aurashop-frontend.js").read_text(encoding="utf-8")
    as_css    = (ROOT / "includes/suites/aurashop/assets/css/aurashop-frontend.css").read_text(encoding="utf-8")
    ah_txt    = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    sw_txt    = (ROOT / "includes/class-setup-wizard.php").read_text(encoding="utf-8")
    lc_txt    = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    ls_txt    = (ROOT / "includes/class-luxury-showcase.php").read_text(encoding="utf-8")
    lsw_txt   = (ROOT / "includes/widgets/class-luxury-showcase-widget.php").read_text(encoding="utf-8")
    acc_txt   = (ROOT / "includes/class-account-dashboard.php").read_text(encoding="utf-8")
    bpw_txt   = (ROOT / "includes/widgets/class-base-product-widget.php").read_text(encoding="utf-8")
    fp_tpl    = (ROOT / "templates/single-product/full-product.php").read_text(encoding="utf-8")
    rec_txt   = (ROOT / "includes/class-smart-recommendations.php").read_text(encoding="utf-8")
    auth_txt  = (ROOT / "includes/class-auth-studio.php").read_text(encoding="utf-8")
    cbw_txt   = (ROOT / "includes/widgets/class-checkout-builder-widget.php").read_text(encoding="utf-8")
    sb_txt    = (ROOT / "includes/class-storefront-builder.php").read_text(encoding="utf-8")

    # 1. enforce_global defaults must be 'no' everywhere (Elementor-first) & Setup Wizard must not lock widgets
    for lbl, txt in (
        ("Admin_Hub", ah_txt),
        ("AuraShop_Module", asm_txt),
        ("Luxury_Cart", lc_txt),
        ("Luxury_Showcase", ls_txt),
        ("Account_Dashboard", acc_txt),
        ("Auth_Studio", auth_txt),
    ):
        if "'enforce_global' => 'yes'" in re.sub(r"\s+", " ", txt):
            errors.append(f"{lbl} still defaults enforce_global to 'yes'")
    if "['enforce_global'] = 'yes'" in sw_txt or "'enforce_global'     => 'yes'" in sw_txt:
        errors.append("Setup_Wizard must write enforce_global => 'no' (never lock Elementor widgets)")

    # 2. One-time DB migration for existing sites upgrading to v7.5.4
    for tok in ("maybe_migrate_elementor_first_mode", "wsp_migrated_elementor_first_754", "wsp_global_product_defaults", "wsp_aurashop_settings", "wsp_luxury_cart_config"):
        if tok not in plg_txt:
            errors.append(f"Plugin missing v7.5.4 Elementor-first migration token: {tok}")

    # 3. Zero-specificity :where(...) CSS variable scopes & no inline style="" on root widget containers
    if ":where(" not in ip_txt or ":where(.wsp-product-page,.wsp-modular-widget)" not in plg_txt:
        errors.append("Industry_Presets / Plugin global CSS overrides must use zero-specificity :where(...) selectors")
    if "get_scoped_fallback_style_tag" not in asm_txt or ":where(" not in asm_txt:
        errors.append("AuraShop_Module missing get_scoped_fallback_style_tag(:where(...))")
    if 'style="<?php echo esc_attr( $global_inline_style ); ?>"' in fp_tpl:
        errors.append("templates/single-product/full-product.php must emit :where(#id) <style> instead of inline style attribute")
    for lbl, txt, forbidden in (
        ("Luxury_Cart", lc_txt, 'style="<?php echo esc_attr( $cart_style_attr ); ?>"'),
        ("Luxury_Showcase_Widget", lsw_txt, 'style="<?php echo esc_attr( $inline_style ); ?>"'),
        ("Account_Dashboard", acc_txt, 'style="<?php echo esc_attr( $style_vars ); ?>"'),
        ("Smart_Recommendations", rec_txt, 'style="<?php echo esc_attr( $style_vars ); ?>"'),
        ("Auth_Studio", auth_txt, 'style="<?php echo esc_attr( $inline_vars ); ?>"'),
    ):
        if forbidden in txt or ":where(#" not in txt:
            errors.append(f"{lbl} must emit :where(#uid) <style> block instead of root inline {forbidden}")
    if "style=\"$global_inline_style\"" in bpw_txt or ":where(#" not in bpw_txt:
        errors.append("Base_Product_Widget must emit :where(#instance_id) <style> instead of attribute style=")
    if "style=\"<?php echo $style_vars;" in cbw_txt or ":where(#" not in cbw_txt:
        errors.append("Checkout_Builder_Widget editor preview must use :where(#uid) <style>")

    # 4. AuraShop Elementor-first defaults, $explicit_raw AJAX preservation, & Loop CSS compilation
    if "'default' => 'inherit'" not in wa_txt or "'default' => 'inherit'" not in wf_txt or "'default' => 'inherit'" not in ws_txt:
        errors.append("AuraShop Elementor widgets (Archive / Smart Filter / Showcase) must default style presets to 'inherit'")
    if "apply_dashboard_overrides(" not in ax_txt or "$archive_in" not in ax_txt:
        errors.append("AuraShop_Ajax_Handler::process_filter_payload() must pass $archive_in as $explicit_raw to preserve Elementor widget overrides")
    if "get_builder_content_for_display( $template_id, true )" not in lh_txt:
        errors.append("Loop_Card_Helper must pass $with_css = true to get_builder_content_for_display()")

    # 5. Standardized English __() labels across Product_Showcase controls (no Persian in register_*_controls)
    ctrl_start = ws_txt.find("protected function register_controls()")
    ctrl_end   = ws_txt.find("private static function label(")
    ctrl_slice = ws_txt[ctrl_start:ctrl_end] if (ctrl_start > 0 and ctrl_end > ctrl_start) else ws_txt
    fa_ctrl_lines = [i + 1 for i, l in enumerate(ctrl_slice.splitlines()) if re.search(r"[\u0600-\u06FF]", l) and "'fa' => 'فارسی'" not in l]
    if fa_ctrl_lines:
        errors.append(f"Product_Showcase still has untranslated Persian strings in controls/header lines: {fa_ctrl_lines[:8]}")

    # 6. Luxury Jewelry Palette (#181715 + #C5A059 + #FFFFFF stage), pure_white backdrop, & bottom-of-photo Liquid Glass .as-var-atc-dock
    for tok in ("#181715", "#C5A059", "'pure_white'"):
        if tok not in ip_txt:
            errors.append(f"Industry_Presets missing luxury jewelry palette/stage refinement token: {tok}")
    if "'pure_white'" not in cr_txt or "as-var-atc-dock" not in cr_txt or "as-var-atc-inline" in cr_txt:
        errors.append("AuraShop_Card_Renderer must enforce pure_white default and bottom-of-photo .as-var-atc-dock without .as-var-atc-inline")
    if "'pure_white'" not in sr_txt or "'pure_white'" not in sb_txt:
        errors.append("AuraShop_Showcase_Renderer / Storefront_Builder missing 'pure_white' default stage_tone")
    if "as-var-atc-inline" in as_js or "as-var-atc-inline" in as_css or "--as-stage-bg: #ffffff" not in as_css or ".as-card-var-atc" not in as_css:
        errors.append("aurashop-frontend.js/css must restore photo-bottom .as-card-var-atc without .as-var-atc-inline and keep --as-stage-bg: #ffffff")

    return errors


def check_v76_home_merchandising_widget() -> list[str]:
    errors: list[str] = []
    hc_path = ROOT / "includes/suites/aurashop/includes/widgets/class-widget-home-collections.php"
    if not hc_path.exists():
        return ["Missing AuraShop_Widget_Home_Collections file: class-widget-home-collections.php"]

    hc_txt  = hc_path.read_text(encoding="utf-8")
    ws_txt  = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-product-showcase.php").read_text(encoding="utf-8")
    asm_txt = (ROOT / "includes/suites/aurashop/class-aurashop-module.php").read_text(encoding="utf-8")
    ah_txt  = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    sq_txt  = (ROOT / "includes/suites/aurashop/includes/class-aurashop-showcase-query.php").read_text(encoding="utf-8")
    sr_txt  = (ROOT / "includes/suites/aurashop/includes/class-aurashop-showcase-renderer.php").read_text(encoding="utf-8")
    sc_css  = (ROOT / "includes/suites/aurashop/assets/css/aurashop-showcase.css").read_text(encoding="utf-8")
    fe_css  = (ROOT / "includes/suites/aurashop/assets/css/aurashop-frontend.css").read_text(encoding="utf-8")
    sc_js   = (ROOT / "includes/suites/aurashop/assets/js/aurashop-showcase.js").read_text(encoding="utf-8")
    fe_js   = (ROOT / "includes/suites/aurashop/assets/js/aurashop-frontend.js").read_text(encoding="utf-8")

    # 1. Core widget structure, 3 default homepage sections, LIKADEO palette tokens, and card-preservation defaults
    for tok in (
        "class AuraShop_Widget_Home_Collections",
        "return 'aurashop_home_collections';",
        "'curated_categories'",
        "'bestsellers'",
        "'new_arrivals'",
        "'UNSERE BESTSELLER'",
        "'NEU EINGETROFFEN'",
        "get_site_active_languages",
        "resolve_section_copy",
        "resolve_section_link",
        "resolve_card_style_settings",
        "'default'     => 'inherit'",
        ":where(#",
        "#171717",
        "#8A9298",
        "#F5F0E8",
        "#FFFFFF",
        "#252525",
        "#D5D0C7",
        "--as-hm-accent",
        "--as-hm-ivory",
        "aurashop_home_collections",
        "AuraShop_Module::apply_dashboard_overrides",
    ):
        if tok not in hc_txt:
            errors.append(f"AuraShop_Widget_Home_Collections missing required token: {tok}")

    # 2. Module & Admin Hub registration + Elementor live editor JS hooks
    for lbl, txt in (("AuraShop_Module", asm_txt), ("Admin_Hub", ah_txt), ("aurashop-showcase.js", sc_js), ("aurashop-frontend.js", fe_js)):
        if "aurashop_home_collections" not in txt:
            errors.append(f"{lbl} missing aurashop_home_collections registration/hook")
    if "class-widget-home-collections.php" not in asm_txt or "AuraShop_Widget_Home_Collections" not in asm_txt:
        errors.append("AuraShop_Module missing class-widget-home-collections.php widget map entry")

    # 3. Scoped stylesheet tokens for Home Sections (must target .as-home-sections-widget without altering native .as-product-card)
    for css_tok in (".as-home-sections-widget", ".as-home-section--ivory", ".as-home-section--white", ".as-home-section-head", ".as-home-viewall", ".as-home-eyebrow"):
        if css_tok not in sc_css:
            errors.append(f"aurashop-showcase.css missing Home Sections class: {css_tok}")

    # 4. Multilingual category detection, uncategorized exclusion, bestseller fallback, and category thumbnail fallback
    for q_tok in (
        "'bestseller_fallback'",
        "'category_nav_orderby'",
        "'enforce_active_lang'",
        "pll_get_term_language",
        "default_product_cat",
        "popular_first",
        "featured_then_latest",
        "'best_subcategories'",
        "'smart_user_pick'",
        "'category_nav_inject_sale'",
        "'onsale'",
        "as_cat_pop_",
        "as_sc_ax_",
    ):
        if q_tok not in sq_txt:
            errors.append(f"AuraShop_Showcase_Query missing smart language/bestseller/sale-first/cache enhancement: {q_tok}")
    if "category_fallback_product_img" not in sr_txt or "as-showcase-category-monogram" not in sr_txt or "is-sale-tab" not in sr_txt or "as_cat_thumbs_" not in sr_txt:
        errors.append("AuraShop_Showcase_Renderer missing category thumbnail product fallback, monogram, sale tab, or transient cache")

    # 5. v7.6.1 – v7.6.4 Refinements: No inline/morph variable stepper, flush 1.5 peek, smart responsive arrows, crisp iOS SVGs, smooth glide scroll, slow zero-jitter tab hover, arrow jewel shadows, seamless ivory pagination & mobile whitespace fix
    if "as-var-atc-inline" in sc_css or "as-atc-morph" in sc_css:
        errors.append("aurashop-showcase.css must not contain legacy .as-var-atc-inline or .as-atc-morph rules")
    for hc_tok in ("as-showcase-has-peek", "data-as-showcase-pagination", "'smart_hover'", "'smooth'", "'proximity'", "'bottom_split'", "'header'", "slides_mobile", "'best_subcategories'", "'smart_user_pick'", "as-home-nav-mobile-only", "as-showcase-arrow-desktop", "as-home-controls-ivory-dock", "min-width:11px;min-height:11px"):
        if hc_tok not in hc_txt:
            errors.append(f"AuraShop_Widget_Home_Collections missing v7.6.1-v7.6.4 enhancement: {hc_tok}")
    if "data-as-showcase-dots" in hc_txt:
        errors.append("AuraShop_Widget_Home_Collections still uses invalid data-as-showcase-dots instead of data-as-showcase-pagination")
    if "'show_category', __( 'Show Category Eyebrow', 'wsp-elementor-product' ), ''" not in hc_txt or "'show_rating', __( 'Show Star Rating', 'wsp-elementor-product' ), ''" not in hc_txt:
        errors.append("AuraShop_Widget_Home_Collections must default show_category and show_rating to OFF ('')")
    for css_tok in (".as-showcase-has-peek", ".as-home-controls-split", ".as-home-nav-cluster", ".as-showcase-loader-overlay", ".as-sc-skel-card", ".is-tab-loading", ".is-sale-tab", ".as-home-controls-ivory-dock", ".as-showcase-arrow-desktop", ".as-home-nav-mobile-only", ".as-showcase-sr-only", "container-type: normal !important", ".as-showcase-track.is-animating", ".as-home-section--white + .as-home-section--white", "cubic-bezier(0.16, 1, 0.3, 1)", "translateZ(0)", "overflow-y: hidden;", "inset 0 1px 0 rgba(255, 255, 255"):
        if css_tok not in sc_css:
            errors.append(f"aurashop-showcase.css missing v7.6.1-v7.6.4 UI/layout class: {css_tok}")
    if ":where(:not(.as-showcase-category):not(.as-showcase-arrow):not(.as-showcase-dot):not(.as-showcase-cat-scroll))" not in fe_css:
        errors.append("aurashop-frontend.css must exclude showcase tabs, arrows, dots, and cat scroll buttons from button.as-btn-reset override")
    if ".as-home-div-hairline .as-home-section + .as-home-section--white" in sc_css:
        errors.append("aurashop-showcase.css must not apply hairline border directly below .as-home-section--ivory")
    if "as-sc-loader-badge" in sc_css or "as-sc-loader-badge" in sc_js:
        errors.append("Legacy intrusive .as-sc-loader-badge must be removed in favor of clean editorial skeleton/progress loader")
    for js_tok in ("categoryCache", "prefetchCategory", "ensureSkeletonOverlay", "as-showcase-has-peek", "is-tab-loading", "is-revealing", "--as-sc-skel-slide", "is-animating", "restoreSnapType", "target.matches('[data-as-showcase-category]')", "bindCategoryNav", "updateCategoryNavEdges", "catDrag", "--as-cat-fl", ":not(.is-active):not([data-as-showcase-category=\"0\"])"):
        if js_tok not in sc_js:
            errors.append(f"aurashop-showcase.js missing v7.6.1-v7.6.6 enhancement: {js_tok}")

    # 6. v7.6.6 Desktop mouse-draggable/scrollable category tabs, no default "All Categories" tab & Watches-first sorting
    for q6_tok in ("get_watch_category_priority", "'category_nav_watches_first'", "'uhren'", "'montres'", "'watches'", "'ساعت'", "array_splice"):
        if q6_tok not in sq_txt:
            errors.append(f"AuraShop_Showcase_Query missing v7.6.6 watches-first ordering token: {q6_tok}")
    for r6_tok in ("resolve_initial_category_override", "as-showcase-categories-wrap", "as-showcase-cat-scroll", "data-as-cat-prev", "data-as-cat-next", "$flag( 'category_nav_show_all', false )"):
        if r6_tok not in sr_txt:
            errors.append(f"AuraShop_Showcase_Renderer missing v7.6.6 desktop tab scroll / active-first enhancement: {r6_tok}")
    if "category_nav_include_all" not in hc_txt or "category_nav_watches_first" not in hc_txt or "resolve_initial_category_override" not in hc_txt:
        errors.append("AuraShop_Widget_Home_Collections missing v7.6.6 controls or initial active tab override")
    if "category_nav_watches_first" not in ws_txt or "resolve_initial_category_override" not in ws_txt:
        errors.append("AuraShop_Widget_Product_Showcase missing v7.6.6 watches-first control or initial active tab override")
    for css6_tok in (".as-showcase-categories-wrap", ".as-showcase-categories.is-scrollable", ".as-showcase-categories.is-dragging", ".as-showcase-cat-scroll", ".as-showcase-categories.has-fade"):
        if css6_tok not in sc_css:
            errors.append(f"aurashop-showcase.css missing v7.6.6 desktop category scroll rule: {css6_tok}")

    # 7. v7.6.7 External borderless category arrows, Cart Quick-View removal & typography uplift, Checkout row delete, & zero storefront emojis
    if "border-radius: 0 !important;" not in sc_css or "opacity: 0.22;" not in sc_css or "viewBox=\"0 0 24 24\"" not in sr_txt or "<nav class=\"as-showcase-categories" not in sr_txt:
        errors.append("AuraShop showcase missing v7.6.7 borderless external stem-arrow buttons")
    lc_txt = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    if not re.search(r"'enable_quick_view'\s*=>\s*'no'", lc_txt) or not re.search(r"\$enable_qv\s*=\s*false;", lc_txt) or not re.search(r"\$can_qv\s*=\s*false;", lc_txt):
        errors.append("Luxury_Cart missing v7.6.7 Quick View removal / default-off guards")
    ro_txt = (ROOT / "templates/checkout/review-order.php").read_text(encoding="utf-8")
    co_txt = (ROOT / "includes/class-checkout-conversion.php").read_text(encoding="utf-8")
    if "wsp-co-remove-btn" not in ro_txt or "wsp-co-remove-btn" not in co_txt or "'remove_item'" not in co_txt:
        errors.append("Checkout review-order / Checkout_Conversion missing v7.6.7 per-product delete button")
    storefront_emoji_re = re.compile(r"[\U0001F300-\U0001FAFF\u2300-\u23FF]")
    for rel_sf in (
        "includes/class-luxury-cart.php",
        "includes/class-cart-smart-engine.php",
        "includes/class-gift-wrapping.php",
        "includes/class-account-dashboard.php",
        "includes/class-loyalty-points.php",
        "includes/suites/aurashop/includes/class-aurashop-smart-extractor.php",
        "assets/js/wsp-growth-engine.js",
        "templates/checkout/form-checkout.php",
        "templates/checkout/form-pay.php",
        "templates/checkout/review-order.php",
    ):
        sf_txt = (ROOT / rel_sf).read_text(encoding="utf-8")
        if storefront_emoji_re.search(sf_txt):
            errors.append(f"Storefront file {rel_sf} still contains iOS-risky emoji pictograph characters")

    return errors


def check_v765_store_benefits_widget() -> list[str]:
    errors: list[str] = []
    sb_php  = ROOT / "includes/class-store-benefits.php"
    sbw_php = ROOT / "includes/widgets/class-store-benefits-widget.php"
    sb_css  = ROOT / "assets/css/wsp-benefits.css"
    for p in (sb_php, sbw_php, sb_css):
        if not p.is_file():
            errors.append(f"Missing v7.6.5 store benefits file: {p.relative_to(ROOT)}")
    if errors:
        return errors

    sb_txt  = sb_php.read_text(encoding="utf-8")
    sbw_txt = sbw_php.read_text(encoding="utf-8")
    css_txt = sb_css.read_text(encoding="utf-8")
    pl_txt  = (ROOT / "includes/class-plugin.php").read_text(encoding="utf-8")
    ah_txt  = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    v_txt   = (ROOT / "veltron-commerce.php").read_text(encoding="utf-8")

    for tok in (
        "final class Store_Benefits",
        "'veltron_benefits'",
        "'lkd_benefits'",
        "'exklusive-vorteile'",
        "'avantages-exclusifs'",
        "'zahlung-und-versand'",
        "'paiement-et-envoi'",
        "#lkpd-treueprogramm",
        "#lkpd-willkommen",
        "#lkpd-freunde",
        "#lkpd-versand",
        "FIRST10",
        "lkd-benefits__header",
        "lkd-benefits__grid",
        "lkd-benefit--discount",
        "lkd-benefit__code",
        "lkd-benefits__footer",
        "lkd-benefits__button",
        "pll_get_post_language",
    ):
        if tok not in sb_txt:
            errors.append(f"Store_Benefits missing required token: {tok}")

    for wtok in (
        "class Store_Benefits_Widget",
        "return 'wsp_store_benefits';",
        "get_style_depends",
        "'de_eyebrow'",
        "'fr_eyebrow'",
        "'custom_eyebrow'",
        "'link_mode'",
        "'language_mode'",
        "'palette_preset'",
        "'site_charcoal_ivory'",
        "'frame_style'",
        "Store_Benefits::render_markup",
    ):
        if wtok not in sbw_txt:
            errors.append(f"Store_Benefits_Widget missing required token: {wtok}")

    for ctok in (
        ".wsp-benefits-widget.lkd-benefits",
        "#171717",
        "#8a9298",
        "#f5f0e8",
        "#d5d0c7",
        ".lkd-palette-obsidian_atelier",
        ".lkd-frame-band",
        ".lkd-benefits__eyebrow",
        ".lkd-benefits__grid",
        ".lkd-benefit--discount",
        ".lkd-benefit__soon",
        ".lkd-benefit__code",
        ".lkd-benefits__button",
        "--lkd-btn-bg",
    ):
        if ctok not in css_txt:
            errors.append(f"wsp-benefits.css missing required selector/token: {ctok}")

    for host_name, host_txt in (("Plugin", pl_txt), ("Admin_Hub", ah_txt), ("veltron-commerce.php", v_txt)):
        if "wsp_store_benefits" not in host_txt and "Store_Benefits" not in host_txt:
            errors.append(f"{host_name} missing Store_Benefits / wsp_store_benefits wiring")

    return errors


def check_v770_portability_and_verticals() -> list[str]:
    errors: list[str] = []

    main_txt = (ROOT / "veltron-commerce.php").read_text(encoding="utf-8")
    for hk in ("sync_site_theme_palette_option", "'switch_theme'", "'customize_save_after'", "'elementor/core/files/clear_cache'"):
        if hk not in main_txt:
            errors.append(f"veltron-commerce.php missing theme-palette sync hook token: {hk}")

    ed_txt = (ROOT / "includes/class-environment-detector.php").read_text(encoding="utf-8")
    for tok in (
        "OPTION_DETECTED_PALETTE",
        "normalize_css_color",
        "detect_site_theme_palette",
        "sync_site_theme_palette_option",
        "get_free_shipping_min_amount",
        "has_translatepress",
        "has_weglot",
        "wp_get_global_styles",
        "astra-settings",
        "global_palette",
    ):
        if tok not in ed_txt:
            errors.append(f"Environment_Detector missing v7.7.0 portability token: {tok}")

    plc_txt = (ROOT / "includes/class-polylang-compat.php").read_text(encoding="utf-8")
    for tok in ("TRP_LANGUAGE", "weglot_get_current_language", "weglot_get_destination_languages", "trp_settings"):
        if tok not in plc_txt:
            errors.append(f"Polylang_Compat missing TranslatePress/Weglot token: {tok}")

    ip_txt = (ROOT / "includes/class-industry-presets.php").read_text(encoding="utf-8")
    for tok in (
        "'lighter_vape'",
        "'vape_pod_studio'",
        "'lighter_collector_vault'",
        "detect_site_theme_palette",
        "wsp_auto_theme_palette",
        ":where(.likadeo-cart-root,.wsp-co-shell,.wsp-ty-shell,.wsp-pay-shell,.wsp-acc-shell,.wsp-auth-wrap,.wsp-benefits-widget,.wsp-lp-portal,.wsp-ge-nudge,.wsp-ge-carousel-wrap)",
    ):
        if tok not in ip_txt:
            errors.append(f"Industry_Presets missing v7.7.0 token: {tok}")

    wiz_txt = (ROOT / "includes/class-setup-wizard.php").read_text(encoding="utf-8")
    for tok in ("'lighter_vape'", "detect_site_theme_palette", "wsp_auto_theme_palette", "Adopt Website Colors"):
        if tok not in wiz_txt:
            errors.append(f"Setup_Wizard missing v7.7.0 token: {tok}")

    ex_txt   = (ROOT / "includes/suites/aurashop/includes/class-aurashop-smart-extractor.php").read_text(encoding="utf-8")
    i18n_txt = (ROOT / "includes/suites/aurashop/includes/class-aurashop-i18n.php").read_text(encoding="utf-8")
    cr_txt   = (ROOT / "includes/suites/aurashop/includes/class-aurashop-card-renderer.php").read_text(encoding="utf-8")
    mod_txt  = (ROOT / "includes/suites/aurashop/class-aurashop-module.php").read_text(encoding="utf-8")
    hc_txt   = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-home-collections.php").read_text(encoding="utf-8")
    as_js    = (ROOT / "includes/suites/aurashop/assets/js/aurashop-frontend.js").read_text(encoding="utf-8")

    for tok in ("'nicotine'", "'battery_mah'", "'resistance'", "'puff_count'", "'flame_type'", "'eliquid_ratio'", "'lighter_vape' === $vertical"):
        if tok not in ex_txt:
            errors.append(f"AuraShop_Smart_Extractor missing lighter_vape token: {tok}")
    if "Rechercher un bijou" in i18n_txt:
        errors.append("AuraShop_I18n still contains jewelry-only French search placeholder")
    for tok in ("'nicotine'", "'battery_mah'", "'jet_torch'", "'plasma_arc'", "'nic_salt'"):
        if tok not in i18n_txt:
            errors.append(f"AuraShop_I18n missing lighter_vape label token: {tok}")
    if "'bolt'" not in cr_txt or "'droplet'" not in cr_txt:
        errors.append("AuraShop_Card_Renderer missing bolt/droplet SVGs for lighter_vape pills")
    if "'lighter_vape'" not in mod_txt:
        errors.append("AuraShop_Module missing lighter_vape in valid_verticals")
    if "Schmuckstücke" in hc_txt or "Schmuckexperten" in hc_txt:
        errors.append("Home_Collections still contains jewelry-only German fallback strings")
    if "hasAuraShopQuery" not in as_js or "auraShopUsedHistory" not in as_js:
        errors.append("aurashop-frontend.js popstate handler missing strict AuraShop query/state guard")

    sb_txt  = (ROOT / "includes/class-store-benefits.php").read_text(encoding="utf-8")
    sbw_txt = (ROOT / "includes/widgets/class-store-benefits-widget.php").read_text(encoding="utf-8")
    if "get_free_shipping_min_amount" not in sb_txt or "get_bloginfo( 'name' )" not in sb_txt or "return $packs[ $short ] ?? $packs['en'];" not in sb_txt:
        errors.append("Store_Benefits missing dynamic brand / live WC free-shipping / neutral 'en' fallback")
    if "https://likadeo.com/" in sbw_txt or "'default'     => 'Likadeo'" in sbw_txt:
        errors.append("Store_Benefits_Widget still contains hardcoded Likadeo default brand or URLs")

    co_txt = (ROOT / "includes/class-checkout-conversion.php").read_text(encoding="utf-8")
    if "has_block( 'woocommerce/checkout'" not in co_txt or "detect_site_theme_palette" not in co_txt:
        errors.append("Checkout_Conversion missing Gutenberg WC Checkout Block guard or active theme palette inheritance")

    auth_txt = (ROOT / "includes/class-auth-studio.php").read_text(encoding="utf-8")
    if "return '+1';" not in auth_txt:
        errors.append("Auth_Studio::get_smart_default_country_code must default global fallback to neutral '+1'")

    pl_txt = (ROOT / "includes/class-plugin.php").read_text(encoding="utf-8")
    if "is_cart()" not in pl_txt or "is_checkout()" not in pl_txt or "'[veltron_'" not in pl_txt:
        errors.append("Plugin::maybe_print_global_palette_css missing Cart/Checkout/Account/shortcode coverage")

    return errors


def check_v780_filter_reliability_and_popup_studio() -> list[str]:
    errors: list[str] = []

    # 1. Phase 1: Smart Filter & Showcase Reliability
    sf_php = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-smart-filter.php").read_text(encoding="utf-8")
    for tok in ("quick_tabs_mode", "sticky_sidebar", "zero_count_behavior", "show_quick_sort", "as-horiz-bar", "as-filter-progress-bar", "data-as-filter-error", "data-as-clear-search", "as-fp-footer-row"):
        if tok not in sf_php:
            errors.append(f"Smart_Filter missing v7.8.0 token: {tok}")

    pa_php = (ROOT / "includes/suites/aurashop/includes/widgets/class-widget-product-archive.php").read_text(encoding="utf-8")
    for tok in ("data-as-endpoint", "data-as-rest", "data-as-nonce", "as-filter-progress-bar", "data-as-archive-error"):
        if tok not in pa_php:
            errors.append(f"Product_Archive missing v7.8.0 token: {tok}")

    as_mod = (ROOT / "includes/suites/aurashop/class-aurashop-module.php").read_text(encoding="utf-8")
    for tok in ("ensure_localized_if_enqueued", "localize_frontend_config", "localize_showcase_config"):
        if tok not in as_mod:
            errors.append(f"AuraShop_Module missing early/late localization token: {tok}")

    as_ax = (ROOT / "includes/suites/aurashop/includes/class-aurashop-ajax-handler.php").read_text(encoding="utf-8")
    for tok in ("ob_start", "ob_end_clean", "status:featured", "custom_groups"):
        if tok not in as_ax:
            errors.append(f"AuraShop_AJAX_Handler missing v7.8.0 guard/count token: {tok}")

    as_qe = (ROOT / "includes/suites/aurashop/includes/class-aurashop-query-engine.php").read_text(encoding="utf-8")
    for tok in ("apply_request_filters_to_args", "count_featured_products", "want_quick_tabs", "woocommerce_shortcode_products_query", "filter_shortcode_products_query", "pm.meta_key = '_price'"):
        if tok not in as_qe:
            errors.append(f"AuraShop_Query_Engine missing v7.8.x token: {tok}")

    as_js = (ROOT / "includes/suites/aurashop/assets/js/aurashop-frontend.js").read_text(encoding="utf-8")
    for tok in ("getRuntimeConfig", "isElementVisible", "getPrimaryFilterWidget", "initHorizQuickPillsDrag", "syncDomFromSearch", "as-pjax-loader-overlay", "data-as-retry-filter", "parseLocalizedNumber", "syncMirrorPriceWraps", "applyPriceTextInputsToSlider"):
        if tok not in as_js:
            errors.append(f"aurashop-frontend.js missing v7.8.x reliability token: {tok}")

    # Regression guard: strict-mode scope check ensuring shared history vars are declared BEFORE executeFilter().
    exec_idx = as_js.find("function executeFilter(")
    used_hist_decl = re.search(r"^\tvar\s+auraShopUsedHistory\s*=", as_js, re.MULTILINE)
    last_search_decl = re.search(r"^\tvar\s+lastSearch\s*=", as_js, re.MULTILINE)
    if not used_hist_decl or not last_search_decl or exec_idx == -1 or used_hist_decl.start() > exec_idx or last_search_decl.start() > exec_idx:
        errors.append("aurashop-frontend.js strict-mode scope regression: auraShopUsedHistory/lastSearch must be declared in top IIFE scope before executeFilter()")

    as_css = (ROOT / "includes/suites/aurashop/assets/css/aurashop-frontend.css").read_text(encoding="utf-8")
    for tok in (".as-filter-progress-bar", ".as-pjax-loader-overlay", ".as-filter-error-banner", ".has-sticky-panel", ".is-zero-hidden", "::-webkit-slider-runnable-track"):
        if tok not in as_css:
            errors.append(f"aurashop-frontend.css missing v7.8.x rule: {tok}")

    # 2. Phase 2: Occasion, Announcement, Poster & Product Popup Studio
    ps_file = ROOT / "includes/class-popup-studio.php"
    if not ps_file.is_file():
        errors.append("Missing includes/class-popup-studio.php")
        return errors

    ps_php = ps_file.read_text(encoding="utf-8")
    for tok in (
        "final class Popup_Studio",
        "OPTION_CAMPAIGNS",
        "ajax_get_active_popups",
        "ajax_track_popup_event",
        "ajax_apply_coupon",
        "maybe_apply_pending_coupon_on_atc",
        "poster_image",
        "image_desktop_url",
        "image_mobile_url",
        "custom_elementor",
        "floating_teaser",
        "sticky_bar",
        "purge_store_caches",
        "litespeed_purge_all",
        "get_campaign_status",
        "get_store_timezone_label",
        "should_load_storefront_runtime",
        "is_matching_home_url",
        "wsp-ps-clear-start",
        "wsp_preview_popup",
        "updatedAt",
        "get_frontend_i18n",
        "get_all_frontend_i18n_bundles",
        "smart_localize_preset_text",
        "resolve_storefront_lang",
        "wsp-ps-lang",
        "syncTestLiveHref",
        "'uiLang'",
        "'isRtl'",
        "'detectedLang'",
        "'popupI18n'",
        "adminHubLang",
        "mode === 'announcement_bar'",
    ):
        if tok not in ps_php:
            errors.append(f"Popup_Studio missing token: {tok}")

    if re.search(r"\b(?:str_contains|str_starts_with|str_ends_with)\s*\(", ps_php):
        errors.append("Popup_Studio must remain PHP 7.4 compatible (no str_contains/starts_with/ends_with)")

    pll_php = (ROOT / "includes/class-polylang-compat.php").read_text(encoding="utf-8")
    if "home_url_for_lang" not in pll_php:
        errors.append("Polylang_Compat missing home_url_for_lang() helper")

    cse_php = (ROOT / "includes/class-cart-smart-engine.php").read_text(encoding="utf-8")
    for tok in ("'reserved_msg'", "'ar' =>", "'es' =>", "'tr' =>", "'ru' =>"):
        if tok not in cse_php:
            errors.append(f"Cart_Smart_Engine missing multi-language reservation token: {tok}")

    lc_php = (ROOT / "includes/class-luxury-cart.php").read_text(encoding="utf-8")
    if "$reserve_lang" not in lc_php:
        errors.append("Luxury_Cart missing $reserve_lang multilingual reservation resolution")

    rec_php = (ROOT / "includes/class-smart-recommendations.php").read_text(encoding="utf-8")
    for tok in ("class-popup-studio.php", "Popup_Studio::init()", "Popup_Studio::has_active_campaigns()", "Popup_Studio::should_load_storefront_runtime()", "is_front_page_context", "Popup_Studio::render_studio_view()", "Popup_Studio::get_frontend_i18n"):
        if tok not in rec_php:
            errors.append(f"Smart_Recommendations missing Popup_Studio integration token: {tok}")

    hub_php = (ROOT / "includes/class-admin-hub.php").read_text(encoding="utf-8")
    if "'wsp-recommendations'" not in hub_php or "wp_enqueue_media()" not in hub_php:
        errors.append("Admin_Hub missing wp_enqueue_media() integration for Popup Studio")

    ge_js = (ROOT / "assets/js/wsp-growth-engine.js").read_text(encoding="utf-8")
    for tok in ("wsp_get_active_popups", "wsp_popup_apply_coupon", "wsp_track_popup_event", "popupSuppressesNudge", "pickPosterSrc", "startCountdownLoop", "refreshRuntimeCfg", "parseJsonTextSafe", "wsp-pop-poster-btn", "wsp-pop-poster-stage", "wsp-pop-poster-wrap", "wsp-pop-close-bar", "wsp-pop-card-surface", "CLOSE_SVG", "wsp-pop-cd-sep", "getPreviewPopupId", "detectPageLang", "CD_FALLBACK_I18N", "normLang2", "readLangCookie", "AJAX_DETECTED_LANG", "page_lang", "cfg_lang", "pageshow", "c.i18n", "c.isRtl"):
        if tok not in ge_js:
            errors.append(f"wsp-growth-engine.js missing Popup Studio token: {tok}")

    ge_css = (ROOT / "assets/css/wsp-growth-engine.css").read_text(encoding="utf-8")
    for tok in (".wsp-pop-backdrop", ".wsp-pop-modal", ".wsp-pop-slide", ".wsp-pop-bar", ".wsp-pop-teaser", ".wsp-pop-close-bar", ".wsp-pop-card-surface", ".wsp-pop-poster-wrap", ".wsp-pop-poster-stage", ".wsp-pop-poster-img", ".wsp-pop-poster-btn", ".wsp-pop-poster-cd", ".wsp-pop-cd-sep", ".wsp-pop-toast.is-poster-toast", ".wsp-pop-coupon-box", ".wsp-pop-prod-card", '[dir="rtl"] .wsp-pop-poster-cd-meta', "white-space: nowrap", "text-transform: none"):
        if tok not in ge_css:
            errors.append(f"wsp-growth-engine.css missing Popup Studio rule: {tok}")

    hub_css = (ROOT / "assets/css/wsp-admin-hub.css").read_text(encoding="utf-8")
    if ".wsp-hub-wrap.is-hub-ltr .wsp-hub-field select:not([multiple])" not in hub_css:
        errors.append("wsp-admin-hub.css missing RTL/LTR Hub <select> arrow overlap guard")

    return errors


def main() -> int:
    suites = [
        ("JS Syntax", check_js),
        ("PHP Structure & Lexical Delimiters", check_php_structural),
        ("Security & Endpoint Hardening Audit", check_security),
        ("Open-Source Unlocked & Global Dashboard Sync", check_open_source_unlocked_and_global_sync),
        ("Admin Hub Navigation & Quarantine", check_admin_hub_coverage),
        ("CSS Brace Balance", check_css_balance),
        ("Smart Cart Pairing & Conversion Suite", check_smart_cart_conversion),
        ("Magic Wizard, Loop Builder & Multi-Verticals", check_wizard_loop_and_verticals),
        ("3-Pillar Growth Intelligence, Price Alerts & Second Purchase", check_growth_intelligence_suite),
        ("Veltron Commerce Branding, Shortcodes & Repo Audit", check_branding_shortcodes_and_repo_audit),
        ("v7.1.0 Commercial Expansions (ROI, Recovery, Waitlist, Bundles, Checkout, Search & Compare)", check_v71_commercial_expansions),
        ("v7.5.0 Multi-Section Elementor Storefront, Luxury Jewelry Cards & WCAG Palette Sync", check_v75_luxury_storefront_upgrade),
        ("v7.5.4 Elementor-First Specificity, Luxury Jewelry Palettes & Visual Polish", check_v754_elementor_first_and_visual_overhaul),
        ("v7.6.0 Home Merchandising Widget (Collections, Bestsellers & New Arrivals)", check_v76_home_merchandising_widget),
        ("v7.6.5 Store Benefits Showcase Widget (lkd-benefits DE/FR/Multilingual)", check_v765_store_benefits_widget),
        ("v7.7.0 Any-Theme Palette Sync, Lighters/Vape Vertical, Block Checkout & Multilingual Portability", check_v770_portability_and_verticals),
        ("v7.8.0 Unified Smart Filter Reliability & Occasion/Poster/Product Popup Studio", check_v780_filter_reliability_and_popup_studio),
        ("i18n Catalogs (.pot/.po/.mo)", check_i18n_catalogs),
    ]
    all_errors: list[str] = []
    for title, fn in suites:
        errs = fn()
        status = "PASS" if not errs else f"FAIL ({len(errs)})"
        print(f"[{status}] {title}")
        for e in errs:
            print(f"   - {e}")
        all_errors.extend(errs)

    print("-------------------------------------------")
    if all_errors:
        print(f"Verification FAILED with {len(all_errors)} issue(s).")
        return 1
    print("All static, security, open-source, JS/CSS, branding & i18n checks PASSED!")
    return 0


if __name__ == "__main__":
    sys.exit(main())
