<?php
/**
 * Shared micro-helpers for Veltron Commerce.
 *
 * Loaded before every module so both legacy classes and the new AI / Automation
 * suites can depend on a single, audited set of small utilities:
 *  - CSV formula-injection neutralisation (`wsp_csv_safe`)
 *  - PHP 7.4 polyfills for PHP 8 string helpers (`wsp_starts_with`, `wsp_contains`, `wsp_ends_with`)
 *  - Multibyte-safe slug / token normalisation (`wsp_ascii_fold`)
 *  - Localised number parsing used by price sliders, quizzes and calculators (`wsp_parse_localized_number`)
 *
 * @package WSP_Elementor_Product
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wsp_starts_with' ) ) {
	/**
	 * PHP 7.4-safe `str_starts_with()`.
	 *
	 * @param string $haystack Full string.
	 * @param string $needle   Prefix to look for.
	 */
	function wsp_starts_with( string $haystack, string $needle ): bool {
		if ( '' === $needle ) {
			return true;
		}
		return 0 === strncmp( $haystack, $needle, strlen( $needle ) );
	}
}

if ( ! function_exists( 'wsp_ends_with' ) ) {
	/**
	 * PHP 7.4-safe `str_ends_with()`.
	 *
	 * @param string $haystack Full string.
	 * @param string $needle   Suffix to look for.
	 */
	function wsp_ends_with( string $haystack, string $needle ): bool {
		if ( '' === $needle ) {
			return true;
		}
		$len = strlen( $needle );
		if ( strlen( $haystack ) < $len ) {
			return false;
		}
		return 0 === substr_compare( $haystack, $needle, -$len, $len );
	}
}

if ( ! function_exists( 'wsp_contains' ) ) {
	/**
	 * PHP 7.4-safe `str_contains()`.
	 *
	 * @param string $haystack Full string.
	 * @param string $needle   Substring to look for.
	 */
	function wsp_contains( string $haystack, string $needle ): bool {
		if ( '' === $needle ) {
			return true;
		}
		return false !== strpos( $haystack, $needle );
	}
}

if ( ! function_exists( 'wsp_csv_safe' ) ) {
	/**
	 * Neutralise CSV / spreadsheet formula injection (OWASP CSV Injection).
	 *
	 * Values beginning with `=`, `+`, `-`, `@`, TAB or CR are prefixed with a
	 * single quote so Excel, Numbers and LibreOffice treat them as text.
	 *
	 * @param mixed $value Raw cell value.
	 */
	function wsp_csv_safe( $value ): string {
		$str = (string) $value;
		if ( '' === $str ) {
			return '';
		}
		if ( in_array( $str[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $str;
		}
		return $str;
	}
}

if ( ! function_exists( 'wsp_ascii_fold' ) ) {
	/**
	 * Lower-case and fold common accents to ASCII so "café" matches "cafe",
	 * while Persian/Arabic/Cyrillic characters pass through untouched.
	 *
	 * @param string $text Raw text.
	 */
	function wsp_ascii_fold( string $text ): string {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$map  = array(
			'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a',
			'ç' => 'c', 'ć' => 'c', 'č' => 'c',
			'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e',
			'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i',
			'ñ' => 'n', 'ń' => 'n',
			'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ō' => 'o',
			'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u',
			'ý' => 'y', 'ÿ' => 'y',
			'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe',
			'گ' => 'گ', 'ک' => 'ک', 'ی' => 'ی', 'ك' => 'ک', 'ي' => 'ی', 'ة' => 'ه', 'ۀ' => 'ه',
			'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
		);
		return strtr( $text, $map );
	}
}

if ( ! function_exists( 'wsp_parse_localized_number' ) ) {
	/**
	 * Parse "1.234,56", "1,234.56", "۱٬۲۳۴" and plain "1234.5" into a float.
	 *
	 * @param mixed $raw Raw user input.
	 */
	function wsp_parse_localized_number( $raw ): float {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			return (float) $raw;
		}
		$str = trim( (string) $raw );
		if ( '' === $str ) {
			return 0.0;
		}
		$str = wsp_ascii_fold( $str );
		$str = str_replace( array( '٬', '٫', ' ', "\xc2\xa0", "'" ), '', $str );
		$has_comma = false !== strpos( $str, ',' );
		$has_dot   = false !== strpos( $str, '.' );
		if ( $has_comma && $has_dot ) {
			// Whichever separator appears last is the decimal separator.
			if ( strrpos( $str, ',' ) > strrpos( $str, '.' ) ) {
				$str = str_replace( '.', '', $str );
				$str = str_replace( ',', '.', $str );
			} else {
				$str = str_replace( ',', '', $str );
			}
		} elseif ( $has_comma ) {
			$parts = explode( ',', $str );
			$last  = end( $parts );
			// "1,234" (3 trailing digits) = thousands grouping, otherwise decimal comma.
			$str = ( 3 === strlen( (string) $last ) && count( $parts ) > 1 ) ? str_replace( ',', '', $str ) : str_replace( ',', '.', $str );
		}
		$str = preg_replace( '/[^0-9.\-]/', '', $str );
		return (float) $str;
	}
}

if ( ! function_exists( 'wsp_detect_lang' ) ) {
	/**
	 * Detect the active storefront language short code (Polylang / WPML / locale).
	 *
	 * @return string Two-letter language code, always lower-case.
	 */
	function wsp_detect_lang(): string {
		if ( function_exists( 'pll_current_language' ) ) {
			$pll = pll_current_language( 'slug' );
			if ( is_string( $pll ) && '' !== $pll ) {
				return strtolower( substr( $pll, 0, 2 ) );
			}
		}
		if ( defined( 'ICL_LANGUAGE_CODE' ) && ICL_LANGUAGE_CODE ) {
			return strtolower( substr( (string) ICL_LANGUAGE_CODE, 0, 2 ) );
		}
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$short  = strtolower( substr( (string) $locale, 0, 2 ) );
		return '' !== $short ? $short : 'en';
	}
}

if ( ! function_exists( 'wsp_lang_is_rtl' ) ) {
	/**
	 * Whether a language short code is right-to-left.
	 *
	 * @param string $lang Language code.
	 */
	function wsp_lang_is_rtl( string $lang ): bool {
		return in_array( strtolower( substr( $lang, 0, 2 ) ), array( 'fa', 'ar', 'he', 'ur', 'ps', 'ckb', 'dv' ), true );
	}
}
