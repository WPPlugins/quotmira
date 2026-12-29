<?php
/**
 * Money and number formatting.
 *
 * @package Quotmira
 */

defined( 'ABSPATH' ) || exit;

/**
 * Formatting helpers.
 */
class Quotmira_QC_Format {

	/**
	 * Currency symbols for the codes offered in the editor.
	 *
	 * @return array
	 */
	public static function currencies() {
		return array(
			'USD' => '$',
			'EUR' => '€',
			'GBP' => '£',
			'EGP' => 'E£',
			'SAR' => 'SR',
			'AED' => 'AED',
			'KWD' => 'KWD',
			'QAR' => 'QR',
			'MAD' => 'MAD',
			'JOD' => 'JD',
			'TRY' => '₺',
			'INR' => '₹',
			'PKR' => 'Rs',
			'CAD' => 'CA$',
			'AUD' => 'A$',
		);
	}

	/**
	 * Currency symbol for a code.
	 *
	 * @param string $code ISO code.
	 * @return string
	 */
	public static function symbol( $code ) {
		$currencies = self::currencies();
		$code       = strtoupper( (string) $code );

		/**
		 * Filter the currency symbol, so a site can show a local one.
		 *
		 * @param string $symbol Symbol.
		 * @param string $code   ISO code.
		 */
		return (string) apply_filters( 'quotmira_qc_currency_symbol', isset( $currencies[ $code ] ) ? $currencies[ $code ] : $code, $code );
	}

	/**
	 * Format an amount as money, with the symbol where the locale wants it.
	 *
	 * @param float $amount     Amount.
	 * @param array $attributes Block attributes: currency, decimals, symbolPosition.
	 * @return string
	 */
	public static function money( $amount, $attributes = array() ) {
		$decimals = isset( $attributes['decimals'] ) ? max( 0, min( 3, (int) $attributes['decimals'] ) ) : 2;
		$code     = isset( $attributes['currency'] ) ? strtoupper( (string) $attributes['currency'] ) : 'USD';
		$position = isset( $attributes['symbolPosition'] ) && 'after' === $attributes['symbolPosition'] ? 'after' : 'before';

		$number = number_format_i18n( (float) $amount, $decimals );
		$symbol = self::symbol( $code );

		// Arabic and other RTL locales put the symbol after the number by default.
		if ( ! isset( $attributes['symbolPosition'] ) && self::is_rtl_locale() ) {
			$position = 'after';
		}

		$space = self::is_rtl_locale() || strlen( $symbol ) > 1 ? "\u{00A0}" : '';

		// In an RTL paragraph a Latin abbreviation such as E£ or AED is
		// reordered into £E. Isolating it keeps the letters in reading order.
		if ( strlen( $symbol ) > 1 && preg_match( '/[A-Za-z]/', $symbol ) ) {
			$symbol = "\u{2066}" . $symbol . "\u{2069}";
		}

		$text = 'before' === $position
			? $symbol . $space . $number
			: $number . $space . $symbol;

		/**
		 * Filter the formatted money string.
		 *
		 * @param string $text       Formatted amount.
		 * @param float  $amount     Amount.
		 * @param array  $attributes Block attributes.
		 */
		return (string) apply_filters( 'quotmira_qc_format_money', $text, $amount, $attributes );
	}

	/**
	 * Whether the site locale reads right to left.
	 *
	 * @return bool
	 */
	public static function is_rtl_locale() {
		return (bool) is_rtl();
	}

	/**
	 * Format a plain number for display next to a field.
	 *
	 * @param float $value Value.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	public static function number( $value, $decimals = 0 ) {
		return number_format_i18n( (float) $value, (int) $decimals );
	}
}
