<?php
/**
 * Front-end and editor render for quotmira/quote-calculator.
 *
 * @package Quotmira
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner blocks, unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

$quotmira_qc_result = Quotmira_QC_Plugin::calculate( $attributes );
$quotmira_qc_fields = $quotmira_qc_result['fields'];
$quotmira_qc_values = $quotmira_qc_result['values'];
$quotmira_qc_id     = 'quotmira-qc-' . wp_unique_id();

$quotmira_qc_config = array(
	'formula'        => isset( $attributes['formula'] ) ? (string) $attributes['formula'] : '',
	'currency'       => isset( $attributes['currency'] ) ? (string) $attributes['currency'] : 'USD',
	'decimals'       => isset( $attributes['decimals'] ) ? (int) $attributes['decimals'] : 2,
	'symbolPosition' => isset( $attributes['symbolPosition'] ) ? (string) $attributes['symbolPosition'] : 'auto',
	'totalLabel'     => isset( $attributes['totalLabel'] ) ? (string) $attributes['totalLabel'] : '',
	'showBreakdown'  => ! empty( $attributes['showBreakdown'] ),
	'fields'         => array(),
);

foreach ( $quotmira_qc_fields as $quotmira_qc_field ) {
	$quotmira_qc_config['fields'][] = array(
		'id'      => $quotmira_qc_field['id'],
		'type'    => $quotmira_qc_field['type'],
		'label'   => $quotmira_qc_field['label'],
		'unit'    => $quotmira_qc_field['unit'],
		'min'     => $quotmira_qc_field['min'],
		'max'     => $quotmira_qc_field['max'],
		'step'    => $quotmira_qc_field['step'],
		'default' => $quotmira_qc_field['default'],
		'options' => $quotmira_qc_field['options'],
	);
}

/**
 * Filter the data the browser gets, so an add-on can hand its own settings to
 * the front-end script (rules, quote details) without a second request.
 *
 * @param array $quotmira_qc_config Config for the browser.
 * @param array $attributes     Block attributes.
 */
$quotmira_qc_config = apply_filters( 'quotmira_qc_config', $quotmira_qc_config, $attributes );

$quotmira_qc_total = null === $quotmira_qc_result['total']
	? ''
	: Quotmira_QC_Format::money( $quotmira_qc_result['total'], $attributes );

$quotmira_qc_wrapper = get_block_wrapper_attributes(
	array(
		'class'         => 'quotmira-qc',
		'data-quotmira-qc' => wp_json_encode( $quotmira_qc_config ),
	)
);

/**
 * Fires before the calculator markup. An add-on uses this to add assets or
 * a wrapper it needs.
 *
 * @param array $attributes Block attributes.
 */
do_action( 'quotmira_qc_before_form', $attributes );
?>
<div <?php echo $quotmira_qc_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( '' !== $quotmira_qc_result['error'] ) : ?>
		<p class="quotmira-qc__error" role="alert">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: the reason the formula could not be calculated. */
					__( 'This calculator is not set up correctly: %s', 'quotmira' ),
					$quotmira_qc_result['error']
				)
			);
			?>
		</p>
	<?php endif; ?>

	<div class="quotmira-qc__fields">
		<?php foreach ( $quotmira_qc_fields as $quotmira_qc_index => $quotmira_qc_field ) : ?>
			<?php
			$quotmira_qc_name  = $quotmira_qc_field['id'];
			$quotmira_qc_input = $quotmira_qc_id . '-' . $quotmira_qc_name;
			$quotmira_qc_value = isset( $quotmira_qc_values[ $quotmira_qc_name ] ) ? $quotmira_qc_values[ $quotmira_qc_name ] : $quotmira_qc_field['default'];
			$quotmira_qc_label = '' !== $quotmira_qc_field['label'] ? $quotmira_qc_field['label'] : $quotmira_qc_name;

			// Asked once per field: an add-on can supply the markup for a type
			// it owns, and the answer is reused below.
			$quotmira_qc_custom_markup = (string) apply_filters( 'quotmira_qc_field_markup', '', $quotmira_qc_field, $quotmira_qc_value, $quotmira_qc_input );
			?>
			<div class="quotmira-qc__field quotmira-qc__field--<?php echo esc_attr( $quotmira_qc_field['type'] ); ?>" data-field="<?php echo esc_attr( $quotmira_qc_name ); ?>">
				<label class="quotmira-qc__label" for="<?php echo esc_attr( $quotmira_qc_input ); ?>">
					<?php echo esc_html( $quotmira_qc_label ); ?>
					<?php if ( '' !== $quotmira_qc_field['unit'] && 'select' !== $quotmira_qc_field['type'] && 'checkbox' !== $quotmira_qc_field['type'] ) : ?>
						<span class="quotmira-qc__unit"><?php echo esc_html( $quotmira_qc_field['unit'] ); ?></span>
					<?php endif; ?>
				</label>

				<?php if ( 'select' === $quotmira_qc_field['type'] ) : ?>
					<select class="quotmira-qc__input" id="<?php echo esc_attr( $quotmira_qc_input ); ?>" name="<?php echo esc_attr( $quotmira_qc_name ); ?>" data-quotmira-field="<?php echo esc_attr( $quotmira_qc_name ); ?>">
						<?php foreach ( $quotmira_qc_field['options'] as $quotmira_qc_option ) : ?>
							<option value="<?php echo esc_attr( (string) $quotmira_qc_option['value'] ); ?>" <?php selected( (float) $quotmira_qc_value, (float) $quotmira_qc_option['value'] ); ?>>
								<?php echo esc_html( $quotmira_qc_option['label'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>

				<?php elseif ( 'checkbox' === $quotmira_qc_field['type'] ) : ?>
					<span class="quotmira-qc__check">
						<input
							class="quotmira-qc__input"
							type="checkbox"
							id="<?php echo esc_attr( $quotmira_qc_input ); ?>"
							name="<?php echo esc_attr( $quotmira_qc_name ); ?>"
							value="1"
							data-quotmira-field="<?php echo esc_attr( $quotmira_qc_name ); ?>"
							<?php checked( 1.0, (float) $quotmira_qc_value ); ?>
						/>
						<span class="quotmira-qc__check-box" aria-hidden="true"></span>
					</span>

				<?php elseif ( 'slider' === $quotmira_qc_field['type'] ) : ?>
					<span class="quotmira-qc__slider">
						<input
							class="quotmira-qc__input quotmira-qc__input--range"
							type="range"
							id="<?php echo esc_attr( $quotmira_qc_input ); ?>"
							name="<?php echo esc_attr( $quotmira_qc_name ); ?>"
							min="<?php echo esc_attr( (string) $quotmira_qc_field['min'] ); ?>"
							max="<?php echo esc_attr( (string) $quotmira_qc_field['max'] ); ?>"
							step="<?php echo esc_attr( (string) $quotmira_qc_field['step'] ); ?>"
							value="<?php echo esc_attr( (string) $quotmira_qc_value ); ?>"
							data-quotmira-field="<?php echo esc_attr( $quotmira_qc_name ); ?>"
						/>
						<output class="quotmira-qc__slider-value" data-quotmira-display="<?php echo esc_attr( $quotmira_qc_name ); ?>"><?php echo esc_html( Quotmira_QC_Format::number( $quotmira_qc_value, 0 ) ); ?></output>
					</span>

				<?php elseif ( '' !== $quotmira_qc_custom_markup ) : ?>
					<?php
					// An add-on owns this field type and printed the markup.
					echo $quotmira_qc_custom_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>

				<?php else : ?>
					<input
						class="quotmira-qc__input"
						type="number"
						id="<?php echo esc_attr( $quotmira_qc_input ); ?>"
						name="<?php echo esc_attr( $quotmira_qc_name ); ?>"
						inputmode="decimal"
						min="<?php echo esc_attr( (string) $quotmira_qc_field['min'] ); ?>"
						max="<?php echo esc_attr( (string) $quotmira_qc_field['max'] ); ?>"
						step="<?php echo esc_attr( (string) $quotmira_qc_field['step'] ); ?>"
						value="<?php echo esc_attr( (string) $quotmira_qc_value ); ?>"
						data-quotmira-field="<?php echo esc_attr( $quotmira_qc_name ); ?>"
					/>
				<?php endif; ?>

				<?php if ( '' !== $quotmira_qc_field['help'] ) : ?>
					<p class="quotmira-qc__help"><?php echo esc_html( $quotmira_qc_field['help'] ); ?></p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<?php
		/**
		 * Fires after the fields, inside the fields wrapper. Add-on plugins add
		 * extra inputs here.
		 *
		 * @param array $attributes Block attributes.
		 * @param array $fields     Sanitised fields.
		 */
		do_action( 'quotmira_qc_after_fields', $attributes, $quotmira_qc_fields );
		?>
	</div>

	<div class="quotmira-qc__total" data-quotmira-total-wrap>
		<span class="quotmira-qc__total-label"><?php echo esc_html( isset( $attributes['totalLabel'] ) && '' !== $attributes['totalLabel'] ? $attributes['totalLabel'] : __( 'Total', 'quotmira' ) ); ?></span>
		<output class="quotmira-qc__total-value" data-quotmira-total aria-live="polite" aria-atomic="true"><?php echo esc_html( $quotmira_qc_total ); ?></output>
	</div>

	<?php if ( ! empty( $attributes['showBreakdown'] ) ) : ?>
		<dl class="quotmira-qc__summary" data-quotmira-summary>
			<?php foreach ( $quotmira_qc_result['summary'] as $quotmira_qc_row ) : ?>
				<div class="quotmira-qc__summary-row">
					<dt><?php echo esc_html( $quotmira_qc_row['label'] ); ?></dt>
					<dd data-quotmira-summary-value="<?php echo esc_attr( $quotmira_qc_row['name'] ); ?>"><?php echo esc_html( $quotmira_qc_row['value'] ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	<?php endif; ?>

	<?php if ( ! empty( $attributes['note'] ) ) : ?>
		<p class="quotmira-qc__note"><?php echo esc_html( $attributes['note'] ); ?></p>
	<?php endif; ?>

	<?php
	/**
	 * Fires after the total and summary. An add-on uses this for a request-quote
	 * button, a PDF export or an email hand-off.
	 *
	 * @param array      $attributes Block attributes.
	 * @param array      $fields     Sanitised fields.
	 * @param array      $values     Current values.
	 * @param float|null $total      Total.
	 */
	do_action( 'quotmira_qc_after_total', $attributes, $quotmira_qc_fields, $quotmira_qc_values, $quotmira_qc_result['total'] );
	?>
</div>
