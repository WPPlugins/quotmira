/**
 * Quotmira - live total in the browser.
 *
 * Every calculator on the page is wired up on its own, so a page can hold
 * several with different formulas. Values are read from the DOM, run through
 * the shared formula engine and written back to the total and the summary.
 * There is no page reload, no submit and no AJAX round trip.
 *
 * @package Quotmira
 */
( function ( window, document ) {
	'use strict';

	var engine = window.QuotmiraQC && window.QuotmiraQC.Formula;
	var formatter = window.QuotmiraQC && window.QuotmiraQC.Format;

	/**
	 * A translated word handed over by the server, with an English fallback.
	 *
	 * @param {string} key      Key in the localised data.
	 * @param {string} fallback Word to use when the server sent nothing.
	 * @return {string} Word.
	 */
	function word( key, fallback ) {
		var data = window.QuotmiraQC || {};
		return data[ key ] ? String( data[ key ] ) : fallback;
	}

	if ( ! engine || ! formatter ) {
		return;
	}

	/**
	 * Read one input's value as a number.
	 *
	 * @param {Element} input The input.
	 * @param {Object}  field Field definition.
	 * @return {number} Value.
	 */
	function readValue( input, field ) {
		if ( field.type === 'checkbox' ) {
			return input.checked ? 1 : 0;
		}

		if ( input.type === 'radio' ) {
			return input.checked ? parseFloat( input.value ) : null;
		}

		var raw = input.value;

		if ( raw === '' || raw === null ) {
			return field.type === 'select' ? field.default : field.min;
		}

		var value = parseFloat( raw );

		if ( ! isFinite( value ) ) {
			return field.default;
		}

		if ( field.type === 'select' ) {
			return value;
		}

		if ( typeof field.min === 'number' && value < field.min ) {
			return field.min;
		}

		if ( typeof field.max === 'number' && value > field.max ) {
			return field.max;
		}

		return value;
	}

	/**
	 * The text shown in the summary for one field.
	 *
	 * @param {number} value Value.
	 * @param {Object} field Field definition.
	 * @return {string} Text.
	 */
	function summaryText( value, field ) {
		if ( field.type === 'checkbox' ) {
			return value ? word( 'yes', 'Yes' ) : word( 'no', 'No' );
		}

		if ( field.type === 'select' ) {
			var match = ( field.options || [] ).filter( function ( option ) {
				return Math.abs( parseFloat( option.value ) - value ) < 1e-9;
			} );
			return match.length ? match[ 0 ].label : '';
		}

		var text = formatter.number( value, Math.floor( value ) === value ? 0 : 2 );
		return field.unit ? text + ' ' + field.unit : text;
	}

	/**
	 * Wire up one calculator.
	 *
	 * @param {Element} root Calculator wrapper.
	 * @return {void}
	 */
	function mount( root ) {
		var config;

		try {
			config = JSON.parse( root.getAttribute( 'data-quotmira-qc' ) || '{}' );
		} catch ( error ) {
			return;
		}

		var fields = config.fields || [];
		var byId = {};
		fields.forEach( function ( field ) {
			byId[ field.id ] = field;
		} );

		var totalNode = root.querySelector( '[data-quotmira-total]' );
		var summaryNode = root.querySelector( '[data-quotmira-summary]' );
		var inputs = root.querySelectorAll( '[data-quotmira-field]' );
		var pending = false;

		/**
		 * Collect every field value from the DOM.
		 *
		 * @return {Object} Values keyed by field name.
		 */
		function values() {
			var out = {};
			Array.prototype.forEach.call( inputs, function ( input ) {
				var name = input.getAttribute( 'data-quotmira-field' );
				var field = byId[ name ];
				if ( ! field ) {
					return;
				}
				var value = readValue( input, field );
				if ( value !== null ) {
					out[ name ] = value;
				}
			} );
			return out;
		}

		/**
		 * Recalculate and paint.
		 *
		 * @return {void}
		 */
		function update() {
			pending = false;

			var current = values();
			var total;

			try {
				total = engine.evaluate( config.formula, current );
			} catch ( error ) {
				root.setAttribute( 'data-quotmira-invalid', 'true' );
				return;
			}

			root.removeAttribute( 'data-quotmira-invalid' );

			if ( totalNode ) {
				totalNode.textContent = formatter.money( total, config );
			}

			Array.prototype.forEach.call( inputs, function ( input ) {
				if ( input.type !== 'range' ) {
					return;
				}
				var name = input.getAttribute( 'data-quotmira-field' );
				var display = root.querySelector( '[data-quotmira-display="' + name + '"]' );
				if ( display ) {
					display.textContent = formatter.number( parseFloat( input.value ), 0 );
				}
			} );

			if ( summaryNode ) {
				Object.keys( current ).forEach( function ( name ) {
					var row = summaryNode.querySelector( '[data-quotmira-summary-value="' + name + '"]' );
					if ( row && byId[ name ] ) {
						row.textContent = summaryText( current[ name ], byId[ name ] );
					}
				} );
			}

			/**
			 * Lets an add-on read the new total without re-parsing.
			 *
			 * @param {number} newTotal  Total.
			 * @param {Object} newValues Field values.
			 * @param {Element} element  Calculator root.
			 */
			document.dispatchEvent( new CustomEvent( 'quotmira-qc:change', {
				detail: { total: total, values: current, root: root }
			} ) );
		}

		/**
		 * Batch recalculation to one frame.
		 *
		 * @return {void}
		 */
		function schedule() {
			if ( pending ) {
				return;
			}
			pending = true;
			window.requestAnimationFrame( update );
		}

		root.addEventListener( 'input', schedule );
		root.addEventListener( 'change', schedule );

		update();
	}

	/**
	 * Start.
	 *
	 * @return {void}
	 */
	function start() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-quotmira-qc]' ), mount );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}

	window.QuotmiraQC = window.QuotmiraQC || {};
	window.QuotmiraQC.mount = mount;
} )( window, document );
