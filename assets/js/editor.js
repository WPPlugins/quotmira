/**
 * Quotmira - editor UI.
 *
 * Written against the global `wp` packages, so the plugin ships without a
 * build step: what is in this file is what runs in the editor.
 *
 * @package Quotmira
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var blockEditor = wp.blockEditor;
	var components = wp.components;
	var ServerSideRender = wp.serverSideRender;

	var data = window.QuotmiraQC || {};
	var starterFields = data.starterFields || [];
	var fieldTypes = data.fieldTypes || [];
	var symbols = data.symbols || {};
	var engine = data.Formula;

	var TextControl = components.TextControl;
	var SelectControl = components.SelectControl;
	var ToggleControl = components.ToggleControl;
	var TextareaControl = components.TextareaControl;
	var PanelBody = components.PanelBody;
	var Button = components.Button;
	var Notice = components.Notice;
	var RangeControl = components.RangeControl;

	/**
	 * Field names a formula may use.
	 *
	 * @param {Array} fields Fields.
	 * @return {string[]} Names.
	 */
	function fieldNames( fields ) {
		return ( fields || [] ).map( function ( field ) {
			return field.id;
		} );
	}

	/**
	 * A unique field id derived from a label.
	 *
	 * @param {string} label Label.
	 * @param {Array}  fields Existing fields.
	 * @return {string} Id.
	 */
	function makeId( label, fields ) {
		var base = String( label || 'field' )
			.toLowerCase()
			.replace( /[^a-z0-9_]+/g, '_' )
			.replace( /^_+|_+$/g, '' )
			.replace( /^[0-9]/, 'f$&' ) || 'field';

		var taken = {};
		( fields || [] ).forEach( function ( field ) {
			taken[ field.id ] = true;
		} );

		if ( ! taken[ base ] ) {
			return base;
		}

		var index = 2;
		while ( taken[ base + '_' + index ] ) {
			index += 1;
		}
		return base + '_' + index;
	}

	/**
	 * One field's settings.
	 *
	 * @param {Object} props Props.
	 * @return {Object} Element.
	 */
	function FieldRow( props ) {
		var field = props.field;
		var index = props.index;
		var total = props.total;

		function change( key, value ) {
			var next = Object.assign( {}, field );
			next[ key ] = value;
			props.onChange( index, next );
		}

		var rows = [
			el( TextControl, {
				key: 'label',
				label: __( 'Label', 'quotmira' ),
				value: field.label || '',
				onChange: function ( value ) {
					change( 'label', value );
				},
				__nextHasNoMarginBottom: true
			} ),
			el( SelectControl, {
				key: 'type',
				label: __( 'Type', 'quotmira' ),
				value: field.type || 'number',
				options: fieldTypes,
				onChange: function ( value ) {
					change( 'type', value );
				},
				__nextHasNoMarginBottom: true
			} ),
			el( TextControl, {
				key: 'id',
				label: __( 'Name used in the formula', 'quotmira' ),
				help: __( 'Letters, numbers and underscores. No spaces.', 'quotmira' ),
				value: field.id || '',
				onChange: function ( value ) {
					change( 'id', String( value ).toLowerCase().replace( /[^a-z0-9_]/g, '' ) );
				},
				__nextHasNoMarginBottom: true
			} )
		];

		if ( field.type === 'select' ) {
			var options = field.options || [];

			rows.push( el( 'div', { key: 'options', className: 'quotmira-qc-editor__options' },
				el( 'p', { className: 'quotmira-qc-editor__legend' }, __( 'Options, with the value the formula reads', 'quotmira' ) ),
				options.map( function ( option, optionIndex ) {
					return el( 'div', { key: optionIndex, className: 'quotmira-qc-editor__option' },
						el( TextControl, {
							label: __( 'Label', 'quotmira' ),
							value: option.label || '',
							onChange: function ( value ) {
								var next = options.slice();
								next[ optionIndex ] = Object.assign( {}, option, { label: value } );
								change( 'options', next );
							},
							__nextHasNoMarginBottom: true
						} ),
						el( TextControl, {
							label: __( 'Value', 'quotmira' ),
							type: 'number',
							value: option.value,
							onChange: function ( value ) {
								var next = options.slice();
								next[ optionIndex ] = Object.assign( {}, option, { value: parseFloat( value ) || 0 } );
								change( 'options', next );
							},
							__nextHasNoMarginBottom: true
						} ),
						el( Button, {
							isDestructive: true,
							variant: 'tertiary',
							onClick: function () {
								change( 'options', options.filter( function ( item, i ) {
									return i !== optionIndex;
								} ) );
							}
						}, __( 'Remove', 'quotmira' ) )
					);
				} ),
				el( Button, {
					variant: 'secondary',
					onClick: function () {
						change( 'options', options.concat( [ { label: __( 'New option', 'quotmira' ), value: 0 } ] ) );
					}
				}, __( 'Add option', 'quotmira' ) )
			) );
		}

		if ( field.type !== 'select' && field.type !== 'checkbox' ) {
			rows.push( el( 'div', { key: 'range', className: 'quotmira-qc-editor__range' },
				el( TextControl, {
					label: __( 'Minimum', 'quotmira' ),
					type: 'number',
					value: field.min,
					onChange: function ( value ) {
						change( 'min', parseFloat( value ) || 0 );
					},
					__nextHasNoMarginBottom: true
				} ),
				el( TextControl, {
					label: __( 'Maximum', 'quotmira' ),
					type: 'number',
					value: field.max,
					onChange: function ( value ) {
						change( 'max', parseFloat( value ) || 0 );
					},
					__nextHasNoMarginBottom: true
				} ),
				el( TextControl, {
					label: __( 'Step', 'quotmira' ),
					type: 'number',
					value: field.step,
					onChange: function ( value ) {
						change( 'step', parseFloat( value ) || 1 );
					},
					__nextHasNoMarginBottom: true
				} ),
				el( TextControl, {
					label: __( 'Unit', 'quotmira' ),
					value: field.unit || '',
					onChange: function ( value ) {
						change( 'unit', value );
					},
					__nextHasNoMarginBottom: true
				} )
			) );
		}

		rows.push( el( TextControl, {
			key: 'default',
			label: __( 'Starting value', 'quotmira' ),
			type: field.type === 'checkbox' ? 'text' : 'number',
			value: field.default,
			onChange: function ( value ) {
				change( 'default', field.type === 'checkbox' ? ( value ? 1 : 0 ) : ( parseFloat( value ) || 0 ) );
			},
			__nextHasNoMarginBottom: true
		} ) );

		return el( 'div', { className: 'quotmira-qc-editor__field' },
			el( 'div', { className: 'quotmira-qc-editor__field-head' },
				el( 'strong', null, field.label || field.id || __( 'Field', 'quotmira' ) ),
				el( 'div', { className: 'quotmira-qc-editor__field-actions' },
					el( Button, {
						variant: 'tertiary',
						disabled: index === 0,
						onClick: function () {
							props.onMove( index, -1 );
						},
						label: __( 'Move up', 'quotmira' )
					}, '↑' ),
					el( Button, {
						variant: 'tertiary',
						disabled: index === total - 1,
						onClick: function () {
							props.onMove( index, 1 );
						},
						label: __( 'Move down', 'quotmira' )
					}, '↓' ),
					el( Button, {
						isDestructive: true,
						variant: 'tertiary',
						disabled: total <= 1,
						onClick: function () {
							props.onRemove( index );
						}
					}, __( 'Delete', 'quotmira' ) )
				)
			),
			rows
		);
	}

	/**
	 * The block.
	 */
	registerBlockType( 'quotmira/quote-calculator', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var fields = attributes.fields && attributes.fields.length ? attributes.fields : starterFields;
			var blockProps = blockEditor.useBlockProps( { className: 'quotmira-qc-editor' } );

			useEffect( function () {
				if ( ! attributes.fields || ! attributes.fields.length ) {
					setAttributes( { fields: starterFields } );
				}
			}, [] );

			var check = engine ? engine.validate( attributes.formula || '', fieldNames( fields ) ) : true;


			function updateField( index, next ) {
				var copy = fields.slice();
				copy[ index ] = next;
				setAttributes( { fields: copy } );
			}

			function moveField( index, direction ) {
				var copy = fields.slice();
				var target = index + direction;
				if ( target < 0 || target >= copy.length ) {
					return;
				}
				var moved = copy.splice( index, 1 )[ 0 ];
				copy.splice( target, 0, moved );
				setAttributes( { fields: copy } );
			}

			function removeField( index ) {
				setAttributes( {
					fields: fields.filter( function ( field, i ) {
						return i !== index;
					} )
				} );
			}

			function addField() {
				var label = __( 'New field', 'quotmira' );
				setAttributes( {
					fields: fields.concat( [ {
						id: makeId( label, fields ),
						type: 'number',
						label: label,
						help: '',
						unit: '',
						min: 0,
						max: 100,
						step: 1,
						default: 0,
						options: []
					} ] )
				} );
			}

			var currencyOptions = Object.keys( symbols ).map( function ( code ) {
				return { value: code, label: code + ' (' + symbols[ code ] + ')' };
			} );

			return el( Fragment, null,
				el( blockEditor.InspectorControls, null,
					el( PanelBody, { title: __( 'Total', 'quotmira' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Total label', 'quotmira' ),
							value: attributes.totalLabel,
							onChange: function ( value ) {
								setAttributes( { totalLabel: value } );
							},
							__nextHasNoMarginBottom: true
						} ),
						el( SelectControl, {
							label: __( 'Currency', 'quotmira' ),
							value: attributes.currency,
							options: currencyOptions,
							onChange: function ( value ) {
								setAttributes( { currency: value } );
							},
							__nextHasNoMarginBottom: true
						} ),
						el( SelectControl, {
							label: __( 'Symbol position', 'quotmira' ),
							value: attributes.symbolPosition,
							options: [
								{ value: 'auto', label: __( 'Follow the site language', 'quotmira' ) },
								{ value: 'before', label: __( 'Before the number', 'quotmira' ) },
								{ value: 'after', label: __( 'After the number', 'quotmira' ) }
							],
							onChange: function ( value ) {
								setAttributes( { symbolPosition: value } );
							},
							__nextHasNoMarginBottom: true
						} ),
						el( RangeControl, {
							label: __( 'Decimal places', 'quotmira' ),
							value: attributes.decimals,
							min: 0,
							max: 3,
							onChange: function ( value ) {
								setAttributes( { decimals: value } );
							},
							__nextHasNoMarginBottom: true
						} ),
						el( ToggleControl, {
							label: __( 'Show the selections under the total', 'quotmira' ),
							checked: !! attributes.showBreakdown,
							onChange: function ( value ) {
								setAttributes( { showBreakdown: value } );
							},
							__nextHasNoMarginBottom: true
						} ),
						el( TextareaControl, {
							label: __( 'Note under the calculator', 'quotmira' ),
							value: attributes.note,
							onChange: function ( value ) {
								setAttributes( { note: value } );
							},
							__nextHasNoMarginBottom: true
						} )
					),
					el( PanelBody, { title: __( 'Formula', 'quotmira' ), initialOpen: true },
						check === true
							? el( Notice, { status: 'success', isDismissible: false }, __( 'The formula reads correctly.', 'quotmira' ) )
							: el( Notice, { status: 'error', isDismissible: false }, check ),
						el( TextareaControl, {
							label: __( 'Total =', 'quotmira' ),
							help: __( 'Use field names, + - * / % ^, brackets, comparisons and min, max, round, ceil, floor, abs, pow, sqrt, if. Example: width * height / 10000 * 900 * quantity + install * 250', 'quotmira' ),
							value: attributes.formula,
							onChange: function ( value ) {
								setAttributes( { formula: value } );
							},
							__nextHasNoMarginBottom: true
						} ),
						el( 'p', { className: 'quotmira-qc-editor__legend' },
							__( 'Available names: ', 'quotmira' ) + fieldNames( fields ).join( ', ' )
						)
					)
				),
				el( 'div', blockProps,
					el( 'div', { className: 'quotmira-qc-editor__fields' },
						fields.map( function ( field, index ) {
							return el( FieldRow, {
								key: field.id + '-' + index,
								field: field,
								index: index,
								total: fields.length,
								onChange: updateField,
								onMove: moveField,
								onRemove: removeField
							} );
						} ),
						el( Button, { variant: 'primary', onClick: addField }, __( 'Add field', 'quotmira' ) )
					),
					el( 'div', { className: 'quotmira-qc-editor__preview' },
						el( ServerSideRender, {
							block: 'quotmira/quote-calculator',
							attributes: attributes
						} )
					)
				)
			);
		},

		save: function () {
			return null;
		}
	} );
} )( window.wp );
