/**
 * Quotmira - formula engine and formatting for the browser.
 *
 * This is a line-for-line port of includes/class-quotmira-qc-formula.php, and the
 * two are held together by tests/formula-cases.json, which both runtimes must
 * pass with identical results. There is no eval() here: the formula is parsed
 * into a tree of plain objects and walked with a fixed set of operations.
 *
 * @package Quotmira
 */
( function ( window ) {
	'use strict';

	var MAX_LENGTH = 600;
	var MAX_DEPTH = 32;

	var FUNCTIONS = {
		min: [ 1, 8 ],
		max: [ 1, 8 ],
		round: [ 1, 2 ],
		ceil: [ 1, 1 ],
		floor: [ 1, 1 ],
		abs: [ 1, 1 ],
		pow: [ 2, 2 ],
		sqrt: [ 1, 1 ],
		if: [ 3, 3 ]
	};

	function FormulaError( message ) {
		this.name = 'FormulaError';
		this.message = message;
	}
	FormulaError.prototype = Object.create( Error.prototype );
	FormulaError.prototype.constructor = FormulaError;

	/**
	 * Split a formula into tokens.
	 *
	 * @param {string} expression Formula text.
	 * @return {Array} Tokens.
	 */
	function tokenize( expression ) {
		var tokens = [];
		var index = 0;
		var length = expression.length;
		var number = /[0-9]+(?:\.[0-9]+)?/y;
		var name = /[A-Za-z_][A-Za-z0-9_]*/y;
		var operator = /\*\*|&&|\|\||==|!=|<=|>=|[+\-*/%^<>!(),]/y;

		while ( index < length ) {
			var ch = expression.charAt( index );

			if ( /\s/.test( ch ) ) {
				index += 1;
				continue;
			}

			number.lastIndex = index;
			var numberMatch = number.exec( expression );
			if ( numberMatch ) {
				tokens.push( { t: 'num', v: parseFloat( numberMatch[ 0 ] ) } );
				index = number.lastIndex;
				continue;
			}

			name.lastIndex = index;
			var nameMatch = name.exec( expression );
			if ( nameMatch ) {
				tokens.push( { t: 'id', v: nameMatch[ 0 ] } );
				index = name.lastIndex;
				continue;
			}

			operator.lastIndex = index;
			var operatorMatch = operator.exec( expression );
			if ( operatorMatch ) {
				tokens.push( { t: 'op', v: operatorMatch[ 0 ] === '**' ? '^' : operatorMatch[ 0 ] } );
				index = operator.lastIndex;
				continue;
			}

			throw new FormulaError( 'Unexpected text "' + expression.slice( index, index + 12 ).trim() + '" in the formula.' );
		}

		tokens.push( { t: 'end', v: '' } );
		return tokens;
	}

	/**
	 * Recursive-descent parser. Returns an expression tree.
	 *
	 * @param {string} expression Formula text.
	 * @return {Object} Tree.
	 */
	function parse( expression ) {
		if ( typeof expression !== 'string' ) {
			throw new FormulaError( 'The formula must be text.' );
		}
		if ( expression.length > MAX_LENGTH ) {
			throw new FormulaError( 'The formula is too long.' );
		}

		var tokens = tokenize( expression );
		var pos = 0;
		var depth = 0;

		function peek() {
			return tokens[ pos ];
		}

		function take() {
			return tokens[ pos++ ];
		}

		function isOp( value ) {
			return peek().t === 'op' && peek().v === value;
		}

		function accept( value ) {
			if ( isOp( value ) ) {
				pos += 1;
				return true;
			}
			return false;
		}

		function expect( value ) {
			if ( ! accept( value ) ) {
				throw new FormulaError( 'Expected "' + value + '" in the formula.' );
			}
		}

		function deeper() {
			depth += 1;
			if ( depth > MAX_DEPTH ) {
				throw new FormulaError( 'The formula nests too deeply.' );
			}
		}

		function parseOr() {
			var node = parseAnd();
			while ( accept( '||' ) ) {
				node = { k: 'logic', op: '||', a: node, b: parseAnd() };
			}
			return node;
		}

		function parseAnd() {
			var node = parseEquality();
			while ( accept( '&&' ) ) {
				node = { k: 'logic', op: '&&', a: node, b: parseEquality() };
			}
			return node;
		}

		function parseEquality() {
			var node = parseComparison();
			while ( isOp( '==' ) || isOp( '!=' ) ) {
				node = { k: 'cmp', op: take().v, a: node, b: parseComparison() };
			}
			return node;
		}

		function parseComparison() {
			var node = parseAdditive();
			while ( isOp( '<' ) || isOp( '<=' ) || isOp( '>' ) || isOp( '>=' ) ) {
				node = { k: 'cmp', op: take().v, a: node, b: parseAdditive() };
			}
			return node;
		}

		function parseAdditive() {
			var node = parseMultiplicative();
			while ( isOp( '+' ) || isOp( '-' ) ) {
				node = { k: 'math', op: take().v, a: node, b: parseMultiplicative() };
			}
			return node;
		}

		function parseMultiplicative() {
			var node = parseUnary();
			while ( isOp( '*' ) || isOp( '/' ) || isOp( '%' ) ) {
				node = { k: 'math', op: take().v, a: node, b: parseUnary() };
			}
			return node;
		}

		function parseUnary() {
			if ( isOp( '-' ) || isOp( '+' ) || isOp( '!' ) ) {
				return { k: 'unary', op: take().v, a: parseUnary() };
			}
			return parsePower();
		}

		function parsePower() {
			var base = parsePrimary();
			if ( accept( '^' ) ) {
				return { k: 'math', op: '^', a: base, b: parseUnary() };
			}
			return base;
		}

		function parsePrimary() {
			var token = peek();

			if ( token.t === 'num' ) {
				take();
				return { k: 'num', v: token.v };
			}

			if ( token.t === 'id' ) {
				take();
				var lower = token.v.toLowerCase();

				if ( accept( '(' ) ) {
					if ( ! Object.prototype.hasOwnProperty.call( FUNCTIONS, lower ) ) {
						throw new FormulaError( 'Unknown function "' + token.v + '".' );
					}

					var args = [];
					deeper();
					if ( ! accept( ')' ) ) {
						do {
							args.push( parseOr() );
						} while ( accept( ',' ) );
						expect( ')' );
					}
					depth -= 1;

					var bounds = FUNCTIONS[ lower ];
					if ( args.length < bounds[ 0 ] || args.length > bounds[ 1 ] ) {
						throw new FormulaError( '"' + token.v + '" was given ' + args.length + ' values, which is the wrong number.' );
					}

					return { k: 'call', name: lower, args: args };
				}

				return { k: 'var', name: token.v };
			}

			if ( accept( '(' ) ) {
				deeper();
				var group = parseOr();
				expect( ')' );
				depth -= 1;
				return group;
			}

			throw new FormulaError( 'Unexpected "' + ( token.t === 'end' ? 'end' : token.v ) + '" in the formula.' );
		}

		if ( peek().t === 'end' ) {
			throw new FormulaError( 'The formula is empty.' );
		}

		var tree = parseOr();

		if ( peek().t !== 'end' ) {
			throw new FormulaError( 'Unexpected "' + peek().v + '" in the formula.' );
		}

		return tree;
	}

	/**
	 * Evaluate one node.
	 *
	 * @param {Object} node Tree node.
	 * @param {Object} vars Field values.
	 * @return {number} Result.
	 */
	function walk( node, vars ) {
		var left;
		var right;

		switch ( node.k ) {
			case 'num':
				return node.v;

			case 'var':
				if ( ! Object.prototype.hasOwnProperty.call( vars, node.name ) ) {
					throw new FormulaError( 'The formula uses "' + node.name + '", which is not a field in this calculator.' );
				}
				var raw = vars[ node.name ];
				if ( typeof raw === 'boolean' ) {
					return raw ? 1 : 0;
				}
				if ( raw === '' || raw === null || typeof raw === 'undefined' ) {
					return 0;
				}
				var asNumber = Number( raw );
				if ( ! isFinite( asNumber ) ) {
					throw new FormulaError( 'The value of "' + node.name + '" is not a number.' );
				}
				return asNumber;

			case 'unary':
				left = walk( node.a, vars );
				if ( node.op === '-' ) {
					return -left;
				}
				if ( node.op === '!' ) {
					return left === 0 ? 1 : 0;
				}
				return left;

			case 'math':
				left = walk( node.a, vars );
				right = walk( node.b, vars );
				switch ( node.op ) {
					case '+':
						return left + right;
					case '-':
						return left - right;
					case '*':
						return left * right;
					case '/':
						if ( right === 0 ) {
							throw new FormulaError( 'The formula divides by zero.' );
						}
						return left / right;
					case '%':
						if ( right === 0 ) {
							throw new FormulaError( 'The formula divides by zero.' );
						}
						return left % right;
					case '^':
						return Math.pow( left, right );
				}
				return 0;

			case 'cmp':
				left = walk( node.a, vars );
				right = walk( node.b, vars );
				switch ( node.op ) {
					case '<':
						return left < right ? 1 : 0;
					case '<=':
						return left <= right ? 1 : 0;
					case '>':
						return left > right ? 1 : 0;
					case '>=':
						return left >= right ? 1 : 0;
					case '==':
						return Math.abs( left - right ) < 1e-9 ? 1 : 0;
					default:
						return Math.abs( left - right ) >= 1e-9 ? 1 : 0;
				}

			case 'logic':
				left = walk( node.a, vars );
				if ( node.op === '&&' && left === 0 ) {
					return 0;
				}
				if ( node.op === '||' && left !== 0 ) {
					return 1;
				}
				right = walk( node.b, vars );
				return right !== 0 ? 1 : 0;

			case 'call':
				return callFunction( node.name, node.args, vars );
		}

		throw new FormulaError( 'The formula could not be read.' );
	}


	/**
	 * Round half away from zero, the way PHP's round() does.
	 *
	 * Shifting through the decimal string instead of multiplying by a power of
	 * ten avoids the classic 1.005 * 100 = 100.49999999999999 drift, so the
	 * browser and the server agree on half values.
	 *
	 * @param {number} value  Value.
	 * @param {number} places Decimal places.
	 * @return {number} Rounded value.
	 */
	function roundHalfAwayFromZero( value, places ) {
		if ( ! isFinite( value ) ) {
			return value;
		}

		var shift = Math.max( 0, Math.min( 12, places ) );
		var shifted = Number( Math.abs( value ) + 'e' + shift );

		if ( ! isFinite( shifted ) ) {
			return value;
		}

		var rounded = Math.round( shifted );
		var back = Number( rounded + 'e-' + shift );

		return value < 0 ? -back : back;
	}

	/**
	 * Run one allowed function.
	 *
	 * @param {string} name Function name.
	 * @param {Array}  args Argument nodes.
	 * @param {Object} vars Field values.
	 * @return {number} Result.
	 */
	function callFunction( name, args, vars ) {
		if ( name === 'if' ) {
			return walk( args[ 0 ], vars ) !== 0 ? walk( args[ 1 ], vars ) : walk( args[ 2 ], vars );
		}

		var values = args.map( function ( arg ) {
			return walk( arg, vars );
		} );

		switch ( name ) {
			case 'min':
				return Math.min.apply( null, values );
			case 'max':
				return Math.max.apply( null, values );
			case 'round':
				return roundHalfAwayFromZero( values[ 0 ], values.length > 1 ? Math.trunc( values[ 1 ] ) : 0 );
			case 'ceil':
				return Math.ceil( values[ 0 ] );
			case 'floor':
				return Math.floor( values[ 0 ] );
			case 'abs':
				return Math.abs( values[ 0 ] );
			case 'pow':
				return Math.pow( values[ 0 ], values[ 1 ] );
			case 'sqrt':
				if ( values[ 0 ] < 0 ) {
					throw new FormulaError( 'The formula takes the square root of a negative number.' );
				}
				return Math.sqrt( values[ 0 ] );
		}

		throw new FormulaError( 'Unknown function.' );
	}

	/**
	 * Evaluate a tree.
	 *
	 * @param {Object} tree Tree.
	 * @param {Object} vars Field values.
	 * @return {number} Result.
	 */
	function evaluateTree( tree, vars ) {
		var result = walk( tree, vars || {} );
		if ( ! isFinite( result ) ) {
			throw new FormulaError( 'The formula produced a total that is not a number.' );
		}
		return result;
	}

	/**
	 * Parse and evaluate.
	 *
	 * @param {string} expression Formula.
	 * @param {Object} vars Field values.
	 * @return {number} Result.
	 */
	function evaluate( expression, vars ) {
		return evaluateTree( parse( expression ), vars );
	}

	/**
	 * Field names a formula reads.
	 *
	 * @param {Object} tree Tree.
	 * @return {string[]} Names.
	 */
	function variables( tree ) {
		var names = {};

		( function visit( node ) {
			if ( ! node || typeof node !== 'object' ) {
				return;
			}
			if ( node.k === 'var' ) {
				names[ node.name ] = true;
				return;
			}
			if ( node.k === 'call' ) {
				node.args.forEach( visit );
				return;
			}
			if ( node.a ) {
				visit( node.a );
			}
			if ( node.b ) {
				visit( node.b );
			}
		} )( tree );

		return Object.keys( names );
	}

	/**
	 * Check a formula against the fields on offer.
	 *
	 * @param {string}   expression Formula.
	 * @param {string[]} fields Field names.
	 * @return {true|string} True, or a message.
	 */
	function validate( expression, fields ) {
		var tree;
		try {
			tree = parse( expression );
		} catch ( error ) {
			return error.message;
		}

		var known = {};
		( fields || [] ).forEach( function ( name ) {
			known[ name ] = true;
		} );

		var missing = variables( tree ).filter( function ( name ) {
			return ! known[ name ];
		} );

		if ( missing.length ) {
			return 'The formula uses "' + missing[ 0 ] + '", which is not a field in this calculator.';
		}

		return true;
	}

	/**
	 * Format a number the way WordPress does, so the first paint (PHP) and
	 * every recalculation (JS) print the same string.
	 *
	 * @param {number} value Value.
	 * @param {number} decimals Decimal places.
	 * @return {string} Formatted number.
	 */
	function formatNumber( value, decimals ) {
		var settings = ( window.QuotmiraQC && window.QuotmiraQC.numberFormat ) || {};
		var decimalPoint = typeof settings.decimalPoint === 'string' ? settings.decimalPoint : '.';
		var thousandSep = typeof settings.thousandSep === 'string' ? settings.thousandSep : ',';

		var places = Math.max( 0, Math.min( 3, parseInt( decimals, 10 ) || 0 ) );
		var negative = value < 0;
		var fixed = Math.abs( value ).toFixed( places );
		var parts = fixed.split( '.' );
		var whole = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, '\u0000' );
		var text = whole.split( '\u0000' ).join( thousandSep );

		if ( parts.length > 1 ) {
			text += decimalPoint + parts[ 1 ];
		}

		return ( negative ? '-' : '' ) + text;
	}

	/**
	 * Format money.
	 *
	 * @param {number} amount Amount.
	 * @param {Object} settings currency, decimals, symbolPosition, symbols, isRtl.
	 * @return {string} Formatted amount.
	 */
	function money( amount, settings ) {
		settings = settings || {};
		var code = String( settings.currency || 'USD' ).toUpperCase();
		var symbols = ( window.QuotmiraQC && window.QuotmiraQC.symbols ) || {};
		var symbol = symbols[ code ] || code;
		var position = settings.symbolPosition;
		var isRtl = !!( window.QuotmiraQC && window.QuotmiraQC.isRtl );

		if ( position !== 'before' && position !== 'after' ) {
			position = isRtl ? 'after' : 'before';
		}

		var number = formatNumber( amount, settings.decimals );
		var space = isRtl || symbol.length > 1 ? '\u00A0' : '';

		// Same rule as the PHP side: a Latin abbreviation keeps its order in RTL.
		if ( symbol.length > 1 && /[A-Za-z]/.test( symbol ) ) {
			symbol = '\u2066' + symbol + '\u2069';
		}

		return position === 'before' ? symbol + space + number : number + space + symbol;
	}

	window.QuotmiraQC = window.QuotmiraQC || {};
	window.QuotmiraQC.Formula = {
		parse: parse,
		evaluate: evaluate,
		evaluateTree: evaluateTree,
		validate: validate,
		variables: variables,
		FormulaError: FormulaError
	};
	window.QuotmiraQC.Format = {
		number: formatNumber,
		money: money
	};
} )( window );
