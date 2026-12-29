<?php
/**
 * Field definitions: sanitising, defaults and value resolution.
 *
 * @package Quotmira
 */

defined( 'ABSPATH' ) || exit;

/**
 * Field handling.
 */
class Quotmira_QC_Fields {

	/** Most fields one calculator may hold. */
	const MAX_FIELDS = 12;

	/**
	 * Field types the free version offers.
	 *
	 * An add-on adds types (a size and price matrix, for example) with the
	 * `quotmira_qc_field_types` filter and renders them with
	 * `quotmira_qc_field_markup`.
	 *
	 * @return string[]
	 */
	public static function types() {
		/**
		 * Filter the field types a calculator may use.
		 *
		 * @param string[] $types Type slugs.
		 */
		return (array) apply_filters( 'quotmira_qc_field_types', array( 'number', 'quantity', 'select', 'checkbox', 'slider' ) );
	}

	/**
	 * Field names a formula may reference: the field ids plus the built-ins.
	 *
	 * @param array $fields Sanitised fields.
	 * @return string[]
	 */
	public static function names( $fields ) {
		$names = array();
		foreach ( (array) $fields as $field ) {
			$names[] = $field['id'];
		}
		/**
		 * Filter the names a formula can read. Add-on plugins can add computed
		 * values here and supply them through `quotmira_qc_formula_vars`.
		 *
		 * @param string[] $names  Field names.
		 * @param array    $fields Sanitised fields.
		 */
		return (array) apply_filters( 'quotmira_qc_field_names', $names, $fields );
	}

	/**
	 * Turn a stored field list into safe, complete field definitions.
	 *
	 * @param mixed $raw Field list from the block attributes.
	 * @return array
	 */
	public static function sanitize_all( $raw ) {
		$clean = array();
		$seen  = array();

		if ( ! is_array( $raw ) ) {
			return self::starter_fields();
		}

		foreach ( $raw as $field ) {
			if ( ! is_array( $field ) || count( $clean ) >= self::MAX_FIELDS ) {
				continue;
			}

			$clean_field = self::sanitize_one( $field );
			if ( ! $clean_field || isset( $seen[ $clean_field['id'] ] ) ) {
				continue;
			}

			$seen[ $clean_field['id'] ] = true;
			$clean[]                    = $clean_field;
		}

		return $clean ? $clean : self::starter_fields();
	}

	/**
	 * Sanitise one field.
	 *
	 * @param array $field Raw field.
	 * @return array|null Null when the field is unusable.
	 */
	public static function sanitize_one( $field ) {
		$id = isset( $field['id'] ) ? strtolower( (string) $field['id'] ) : '';
		$id = preg_replace( '/[^a-z0-9_]/', '', $id );

		if ( '' === $id || ! preg_match( '/^[a-z][a-z0-9_]*$/', $id ) ) {
			return null;
		}

		$type = isset( $field['type'] ) ? (string) $field['type'] : 'number';
		if ( ! in_array( $type, self::types(), true ) ) {
			$type = 'number';
		}

		$clean = array(
			'id'      => $id,
			'type'    => $type,
			'label'   => isset( $field['label'] ) ? sanitize_text_field( (string) $field['label'] ) : $id,
			'help'    => isset( $field['help'] ) ? sanitize_text_field( (string) $field['help'] ) : '',
			'unit'    => isset( $field['unit'] ) ? sanitize_text_field( (string) $field['unit'] ) : '',
			'min'     => isset( $field['min'] ) && is_numeric( $field['min'] ) ? (float) $field['min'] : 0.0,
			'max'     => isset( $field['max'] ) && is_numeric( $field['max'] ) ? (float) $field['max'] : 1000.0,
			'step'    => isset( $field['step'] ) && is_numeric( $field['step'] ) && (float) $field['step'] > 0 ? (float) $field['step'] : 1.0,
			'default' => 0.0,
			'options' => array(),
		);

		if ( $clean['max'] < $clean['min'] ) {
			$clean['max'] = $clean['min'];
		}

		if ( 'select' === $type ) {
			$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
			foreach ( array_slice( $options, 0, 12 ) as $option ) {
				if ( ! is_array( $option ) ) {
					continue;
				}
				$label = isset( $option['label'] ) ? sanitize_text_field( (string) $option['label'] ) : '';
				$value = isset( $option['value'] ) && is_numeric( $option['value'] ) ? (float) $option['value'] : 0.0;
				if ( '' === $label ) {
					continue;
				}
				$clean['options'][] = array(
					'label' => $label,
					'value' => $value,
				);
			}
			if ( ! $clean['options'] ) {
				$clean['options'][] = array(
					'label' => __( 'Standard', 'quotmira' ),
					'value' => 0.0,
				);
			}
			$clean['default'] = isset( $field['default'] ) && is_numeric( $field['default'] ) ? (float) $field['default'] : $clean['options'][0]['value'];
		} elseif ( 'checkbox' === $type ) {
			$clean['default'] = ! empty( $field['default'] ) ? 1.0 : 0.0;
		} else {
			$default = isset( $field['default'] ) && is_numeric( $field['default'] ) ? (float) $field['default'] : $clean['min'];
			$clean['default'] = min( $clean['max'], max( $clean['min'], $default ) );
		}

		/**
		 * Filter one sanitised field. Add-on plugins can add types here.
		 *
		 * @param array $clean Sanitised field.
		 * @param array $field Raw field.
		 */
		return apply_filters( 'quotmira_qc_sanitize_field', $clean, $field );
	}

	/**
	 * The values a visitor starts with, keyed by field name.
	 *
	 * @param array $fields Sanitised fields.
	 * @return array
	 */
	public static function defaults( $fields = array() ) {
		$values = array();
		foreach ( (array) $fields as $field ) {
			$values[ $field['id'] ] = $field['default'];
		}
		return $values;
	}

	/**
	 * The fields a fresh block starts with.
	 *
	 * @return array
	 */
	public static function starter_fields() {
		return self::sanitize_all(
			array(
				array(
					'id'      => 'width',
					'type'    => 'number',
					'label'   => __( 'Width', 'quotmira' ),
					'unit'    => 'cm',
					'min'     => 10,
					'max'     => 400,
					'step'    => 1,
					'default' => 100,
				),
				array(
					'id'      => 'height',
					'type'    => 'number',
					'label'   => __( 'Height', 'quotmira' ),
					'unit'    => 'cm',
					'min'     => 10,
					'max'     => 300,
					'step'    => 1,
					'default' => 80,
				),
				array(
					'id'      => 'quantity',
					'type'    => 'quantity',
					'label'   => __( 'Quantity', 'quotmira' ),
					'min'     => 1,
					'max'     => 50,
					'step'    => 1,
					'default' => 1,
				),
				array(
					'id'      => 'finish',
					'type'    => 'select',
					'label'   => __( 'Finish', 'quotmira' ),
					'default' => 0,
					'options' => array(
						array(
							'label' => __( 'Standard', 'quotmira' ),
							'value' => 0,
						),
						array(
							'label' => __( 'Matte', 'quotmira' ),
							'value' => 18,
						),
						array(
							'label' => __( 'Gloss', 'quotmira' ),
							'value' => 26,
						),
					),
				),
				array(
					'id'      => 'install',
					'type'    => 'checkbox',
					'label'   => __( 'Add installation', 'quotmira' ),
					'help'    => __( 'Adds 250 to the total.', 'quotmira' ),
					'default' => 0,
				),
			)
		);
	}
}
