<?php
/**
 * Plugin bootstrap: block, assets and the shared calculation.
 *
 * @package Quotmira
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class Quotmira_QC_Plugin {

	/**
	 * Block name.
	 */
	const BLOCK = 'quotmira/quote-calculator';

	/**
	 * Hook everything up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'init', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'init', array( __CLASS__, 'localize_assets' ), 20 );

		/**
		 * Fires once the free plugin is loaded.
		 *
		 * This is the seam for an add-on plugin: register fields,
		 * formula functions and render hooks here, then call
		 * Quotmira_QC_Plugin::calculate() for the same maths the free plugin uses.
		 *
		 * @param string $version Free plugin version.
		 */
		do_action( 'quotmira_qc_loaded', QUOTMIRA_QC_VERSION );
	}

	/**
	 * Register scripts and styles. The block references these handles.
	 *
	 * @return void
	 */
	public static function register_assets() {
		$version = QUOTMIRA_QC_VERSION;

		wp_register_script(
			'quotmira-qc-formula',
			QUOTMIRA_QC_URL . 'assets/js/formula.js',
			array(),
			$version,
			true
		);

		wp_register_script(
			'quotmira-qc-view',
			QUOTMIRA_QC_URL . 'assets/js/view.js',
			array( 'quotmira-qc-formula' ),
			$version,
			true
		);

		wp_register_script(
			'quotmira-qc-editor',
			QUOTMIRA_QC_URL . 'assets/js/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render', 'quotmira-qc-formula' ),
			$version,
			true
		);

		wp_register_style(
			'quotmira-qc-style',
			QUOTMIRA_QC_URL . 'assets/css/style.css',
			array(),
			$version
		);

		wp_register_style(
			'quotmira-qc-editor-style',
			QUOTMIRA_QC_URL . 'assets/css/editor.css',
			array( 'wp-edit-blocks' ),
			$version
		);
	}


	/**
	 * Hand the browser the same formatting rules and starter fields the PHP
	 * side uses, so the first paint and every recalculation print the same
	 * characters and the editor starts from one source of truth.
	 *
	 * @return void
	 */
	public static function localize_assets() {
		global $wp_locale;

		$number_format = is_object( $wp_locale ) && isset( $wp_locale->number_format )
			? $wp_locale->number_format
			: array(
				'decimal_point' => '.',
				'thousands_sep' => ',',
			);

		$data = array(
			'numberFormat'  => array(
				'decimalPoint' => (string) $number_format['decimal_point'],
				'thousandSep'  => (string) $number_format['thousands_sep'],
			),
			'symbols'       => Quotmira_QC_Format::currencies(),
			'isRtl'         => is_rtl(),
			'yes'           => __( 'Yes', 'quotmira' ),
			'no'            => __( 'No', 'quotmira' ),
			'starterFields' => Quotmira_QC_Fields::starter_fields(),
			'maxCalculators' => self::max_calculators(),
			'fieldTypes'    => self::field_type_choices(),
		);

		/**
		 * Filter the data handed to the block scripts.
		 *
		 * @param array $data Localised data.
		 */
		$data = (array) apply_filters( 'quotmira_qc_script_data', $data );

		wp_localize_script( 'quotmira-qc-formula', 'QuotmiraQC', $data );
	}

	/**
	 * How many calculators this site may run. 0 means no limit, which is the
	 * default: the plugin is meant to be usable as it ships.
	 *
	 * @return int
	 */
	public static function max_calculators() {
		/**
		 * Filter the number of calculators the site may run.
		 *
		 * @param int $limit Limit.
		 */
		return max( 0, (int) apply_filters( 'quotmira_qc_max_calculators', 0 ) );
	}

	/**
	 * The field types offered in the editor, with labels.
	 *
	 * @return array[]
	 */
	public static function field_type_choices() {
		$labels = array(
			'number'   => __( 'Number', 'quotmira' ),
			'quantity' => __( 'Quantity', 'quotmira' ),
			'select'   => __( 'Select', 'quotmira' ),
			'checkbox' => __( 'Checkbox', 'quotmira' ),
			'slider'   => __( 'Slider', 'quotmira' ),
			'matrix'   => __( 'Size and price matrix', 'quotmira' ),
		);

		$choices = array();
		foreach ( Quotmira_QC_Fields::types() as $type ) {
			$choices[] = array(
				'value' => $type,
				'label' => isset( $labels[ $type ] ) ? $labels[ $type ] : $type,
			);
		}

		return $choices;
	}

	/**
	 * Register the block from its block.json.
	 *
	 * @return void
	 */
	public static function register_block() {
		register_block_type( QUOTMIRA_QC_DIR . 'blocks/quote-calculator' );
	}

	/**
	 * Work out the field values, the total and the summary for a calculator.
	 *
	 * Both the server-rendered first paint and the browser use the same
	 * formula language; this is the server side of that pair.
	 *
	 * @param array $attributes Block attributes.
	 * @return array {
	 *     @type array      $fields   Sanitised fields.
	 *     @type array      $values   Values keyed by field name.
	 *     @type float|null $total    Total, or null when the formula failed.
	 *     @type string     $error    Error message when the formula failed.
	 *     @type array      $summary  Human-readable selections.
	 * }
	 */
	public static function calculate( $attributes ) {
		$fields = Quotmira_QC_Fields::sanitize_all( isset( $attributes['fields'] ) ? $attributes['fields'] : array() );
		$values = Quotmira_QC_Fields::defaults( $fields );

		/**
		 * Filter the starting field values, so an add-on can prefill them.
		 *
		 * @param array $values     Values keyed by field name.
		 * @param array $fields     Sanitised fields.
		 * @param array $attributes Block attributes.
		 */
		$values = (array) apply_filters( 'quotmira_qc_formula_vars', $values, $fields, $attributes );

		$formula = isset( $attributes['formula'] ) ? (string) $attributes['formula'] : '';
		$total   = null;
		$error   = '';

		try {
			$total = Quotmira_QC_Formula::evaluate( $formula, $values );
		} catch ( Quotmira_QC_Formula_Exception $e ) {
			$error = $e->getMessage();
		}

		if ( null !== $total && ! is_finite( $total ) ) {
			$total = null;
			$error = __( 'The formula produced a total that is not a number.', 'quotmira' );
		}

		/**
		 * Filter the total after the formula runs. Add-on plugins apply
		 * conditional rules, percentages or rounding here.
		 *
		 * @param float|null $total      Total.
		 * @param array      $values     Field values.
		 * @param array      $fields     Sanitised fields.
		 * @param array      $attributes Block attributes.
		 */
		$total = apply_filters( 'quotmira_qc_total', $total, $values, $fields, $attributes );

		return array(
			'fields'  => $fields,
			'values'  => $values,
			'total'   => $total,
			'error'   => $error,
			'summary' => self::summary( $fields, $values ),
		);
	}

	/**
	 * A readable list of the current selections.
	 *
	 * @param array $fields Sanitised fields.
	 * @param array $values Values.
	 * @return array[] Each item has label and value.
	 */
	public static function summary( $fields, $values ) {
		$summary = array();

		foreach ( (array) $fields as $field ) {
			$value = isset( $values[ $field['id'] ] ) ? $values[ $field['id'] ] : $field['default'];

			if ( 'checkbox' === $field['type'] ) {
				$text = $value ? __( 'Yes', 'quotmira' ) : __( 'No', 'quotmira' );
			} elseif ( 'select' === $field['type'] ) {
				$text = '';
				foreach ( $field['options'] as $option ) {
					if ( abs( (float) $option['value'] - (float) $value ) < 1e-9 ) {
						$text = $option['label'];
						break;
					}
				}
			} else {
				$decimals = ( floor( (float) $value ) === (float) $value ) ? 0 : 2;
				$text     = Quotmira_QC_Format::number( $value, $decimals );
				if ( '' !== $field['unit'] ) {
					$text .= ' ' . $field['unit'];
				}
			}

			$summary[] = array(
				'name'  => $field['id'],
				'label' => $field['label'],
				'value' => $text,
			);
		}

		/**
		 * Filter the selections summary.
		 *
		 * @param array $summary Summary rows.
		 * @param array $fields  Sanitised fields.
		 * @param array $values  Values.
		 */
		return (array) apply_filters( 'quotmira_qc_summary', $summary, $fields, $values );
	}
}
