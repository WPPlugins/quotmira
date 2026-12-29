<?php
/**
 * Formula engine.
 *
 * A recursive-descent parser plus an evaluator for price formulas. It never
 * calls eval() and never runs anything except the arithmetic below and the
 * function table, so a formula stored in post content cannot execute code.
 *
 * Grammar:
 *   expr        := or
 *   or          := and ( '||' and )*
 *   and         := equality ( '&&' equality )*
 *   equality    := comparison ( ( '==' | '!=' ) comparison )*
 *   comparison  := additive ( ( '<' | '<=' | '>' | '>=' ) additive )*
 *   additive    := multiplicative ( ( '+' | '-' ) multiplicative )*
 *   multiplicative := unary ( ( '*' | '/' | '%' ) unary )*
 *   unary       := ( '-' | '+' | '!' ) unary | power
 *   power       := primary ( '^' unary )?
 *   primary     := number | identifier ( '(' args ')' )? | '(' expr ')'
 *
 * Comparisons and logical operators return 1 or 0. `&&`, `||` and if() are
 * short-circuiting, so an unused branch is never evaluated.
 *
 * @package Quotmira
 */

defined( 'ABSPATH' ) || exit;

/**
 * Raised when a formula cannot be parsed or evaluated.
 *
 * The message is built here from a key and its arguments rather than at the
 * throw site, so the thrown value is plain text: the caller escapes it once,
 * where it is printed. That is why no throw statement builds a string.
 */
class Quotmira_QC_Formula_Exception extends Exception {

	/** @var string Message key. */
	private $key;

	/** @var array Message arguments. */
	private $args;

	/**
	 * Constructor.
	 *
	 * @param string $key  Message key, see templates().
	 * @param array  $args Values for the placeholders in that message.
	 */
	public function __construct( $key, array $args = array() ) {
		$this->key  = (string) $key;
		$this->args = $args;

		$templates = self::templates();
		$template  = isset( $templates[ $this->key ] ) ? $templates[ $this->key ] : $templates['could_not_read'];

		parent::__construct( $args ? vsprintf( $template, $args ) : $template );
	}

	/**
	 * The message key, for callers that want to branch on it.
	 *
	 * @return string
	 */
	public function key() {
		return $this->key;
	}

	/**
	 * Message templates. Every string is a literal so it can be translated.
	 *
	 * @return array
	 */
	private static function templates() {
		return array(
			'could_not_read'       => __( 'The formula could not be read.', 'quotmira' ),
			'must_be_text'         => __( 'The formula must be text.', 'quotmira' ),
			'too_long'             => __( 'The formula is too long.', 'quotmira' ),
			'empty'                => __( 'The formula is empty.', 'quotmira' ),
			'nests_too_deeply'     => __( 'The formula nests too deeply.', 'quotmira' ),
			/* translators: %s: the text the formula could not use. */
			'unexpected_text'      => __( 'Unexpected text "%s" in the formula.', 'quotmira' ),
			/* translators: %s: the operator or token the formula needed. */
			'expected_operator'    => __( 'Expected "%s" in the formula.', 'quotmira' ),
			/* translators: %s: the token that was not expected. */
			'unexpected_token'     => __( 'Unexpected "%s" in the formula.', 'quotmira' ),
			'unknown_function'     => __( 'Unknown function.', 'quotmira' ),
			/* translators: %s: the name of the unknown function. */
			'unknown_function_named' => __( 'Unknown function "%s".', 'quotmira' ),
			/* translators: %1$s: the function name, %2$d: the number of values it was given. */
			'wrong_arg_count'      => __( '"%1$s" was given %2$d values, which is the wrong number.', 'quotmira' ),
			/* translators: %s: the field name the formula refers to. */
			'unknown_field'        => __( 'The formula uses "%s", which is not a field in this calculator.', 'quotmira' ),
			/* translators: %s: the field whose value is not a number. */
			'not_a_number'         => __( 'The value of "%s" is not a number.', 'quotmira' ),
			'divides_by_zero'      => __( 'The formula divides by zero.', 'quotmira' ),
			'sqrt_negative'        => __( 'The formula takes the square root of a negative number.', 'quotmira' ),
		);
	}
}

/**
 * Safe formula parser and evaluator.
 */
class Quotmira_QC_Formula {

	/** Longest formula accepted, in bytes. */
	const MAX_LENGTH = 600;

	/** Deepest nesting accepted. */
	const MAX_DEPTH = 32;

	/**
	 * Allowed functions: name => array( minimum args, maximum args ).
	 *
	 * @var array
	 */
	private static $functions = array(
		'min'   => array( 1, 8 ),
		'max'   => array( 1, 8 ),
		'round' => array( 1, 2 ),
		'ceil'  => array( 1, 1 ),
		'floor' => array( 1, 1 ),
		'abs'   => array( 1, 1 ),
		'pow'   => array( 2, 2 ),
		'sqrt'  => array( 1, 1 ),
		'if'    => array( 3, 3 ),
	);

	/** @var array Token list. */
	private $tokens = array();

	/** @var int Current token index. */
	private $pos = 0;

	/** @var int Nesting depth. */
	private $depth = 0;

	/**
	 * Functions that may be called. Add-on plugins can add pure numeric ones.
	 *
	 * @return array
	 */
	public static function functions() {
		return (array) apply_filters( 'quotmira_qc_formula_functions', self::$functions );
	}

	/**
	 * Split a formula into tokens.
	 *
	 * @param string $expression Formula.
	 * @return array
	 * @throws Quotmira_QC_Formula_Exception On a character outside the language.
	 */
	private static function tokenize( $expression ) {
		$pattern = '/\G\s*(?:(\d+(?:\.\d+)?)|([A-Za-z_][A-Za-z0-9_]*)|(\*\*|&&|\|\||==|!=|<=|>=|[+\-*\/%^<>!(),]))/';
		$tokens  = array();
		$offset  = 0;
		$length  = strlen( $expression );

		while ( $offset < $length ) {
			if ( ! preg_match( $pattern, $expression, $m, 0, $offset ) ) {
				throw new Quotmira_QC_Formula_Exception( 'unexpected_text', array( trim( substr( $expression, $offset, 12 ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
			}
			$offset += strlen( $m[0] );
			if ( '' !== $m[1] ) {
				$tokens[] = array( 'num', (float) $m[1] );
			} elseif ( '' !== $m[2] ) {
				$tokens[] = array( 'id', $m[2] );
			} else {
				$tokens[] = array( 'op', '**' === $m[3] ? '^' : $m[3] );
			}
		}

		$tokens[] = array( 'end', '' );
		return $tokens;
	}

	/**
	 * Current token.
	 *
	 * @return array
	 */
	private function peek() {
		return $this->tokens[ $this->pos ];
	}

	/**
	 * The type of the current token: num, id, op or end.
	 *
	 * @return string
	 */
	private function peek_type() {
		return (string) $this->tokens[ $this->pos ][0];
	}

	/**
	 * The value of the current token.
	 *
	 * @return mixed
	 */
	private function peek_value() {
		return $this->tokens[ $this->pos ][1];
	}

	/**
	 * Consume and return the current token.
	 *
	 * @return array
	 */
	private function take() {
		$token = $this->tokens[ $this->pos ];
		++$this->pos;
		return $token;
	}

	/**
	 * Whether the current token is the given operator.
	 *
	 * @param string $value Operator.
	 * @return bool
	 */
	private function is_op( $value ) {
		$token = $this->peek();
		return 'op' === $token[0] && $value === $token[1];
	}

	/**
	 * Consume the given operator when present.
	 *
	 * @param string $value Operator.
	 * @return bool
	 */
	private function accept( $value ) {
		if ( $this->is_op( $value ) ) {
			$this->take();
			return true;
		}
		return false;
	}

	/**
	 * Consume the given operator or fail.
	 *
	 * @param string $value Operator.
	 * @return void
	 * @throws Quotmira_QC_Formula_Exception When the operator is missing.
	 */
	private function expect( $value ) {
		if ( ! $this->accept( $value ) ) {
			throw new Quotmira_QC_Formula_Exception( 'expected_operator', array( $value ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
		}
	}

	/**
	 * Enter a nesting level.
	 *
	 * @return void
	 * @throws Quotmira_QC_Formula_Exception When the formula nests too deeply.
	 */
	private function deeper() {
		++$this->depth;
		if ( $this->depth > self::MAX_DEPTH ) {
			throw new Quotmira_QC_Formula_Exception( 'nests_too_deeply' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
		}
	}

	/**
	 * Parse a formula into an expression tree.
	 *
	 * @param mixed $expression Formula text; anything else is rejected.
	 * @return array
	 * @throws Quotmira_QC_Formula_Exception When the formula is invalid.
	 */
	public static function parse( $expression ) {
		$parser = new self();

		if ( ! is_string( $expression ) ) {
			throw new Quotmira_QC_Formula_Exception( 'must_be_text' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
		}
		if ( strlen( $expression ) > self::MAX_LENGTH ) {
			throw new Quotmira_QC_Formula_Exception( 'too_long' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
		}

		$expression     = trim( $expression );
		$parser->tokens = self::tokenize( $expression );

		if ( 'end' === $parser->peek_type() ) {
			throw new Quotmira_QC_Formula_Exception( 'empty' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
		}

		$tree = $parser->parse_or();

		if ( 'end' !== $parser->peek_type() ) {
			throw new Quotmira_QC_Formula_Exception( 'unexpected_token', array( (string) $parser->peek_value() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
		}

		return $tree;
	}

	/**
	 * Parse a full expression.
	 *
	 * @return array
	 */
	private function parse_or() {
		$node = $this->parse_and();
		while ( $this->accept( '||' ) ) {
			$node = array( 'logic', '||', $node, $this->parse_and() );
		}
		return $node;
	}

	/**
	 * Parse a logical-and chain.
	 *
	 * @return array
	 */
	private function parse_and() {
		$node = $this->parse_equality();
		while ( $this->accept( '&&' ) ) {
			$node = array( 'logic', '&&', $node, $this->parse_equality() );
		}
		return $node;
	}

	/**
	 * Parse an equality chain.
	 *
	 * @return array
	 */
	private function parse_equality() {
		$node = $this->parse_comparison();
		while ( $this->is_op( '==' ) || $this->is_op( '!=' ) ) {
			$op   = $this->take()[1];
			$node = array( 'cmp', $op, $node, $this->parse_comparison() );
		}
		return $node;
	}

	/**
	 * Parse a comparison chain.
	 *
	 * @return array
	 */
	private function parse_comparison() {
		$node = $this->parse_additive();
		while ( $this->is_op( '<' ) || $this->is_op( '<=' ) || $this->is_op( '>' ) || $this->is_op( '>=' ) ) {
			$op   = $this->take()[1];
			$node = array( 'cmp', $op, $node, $this->parse_additive() );
		}
		return $node;
	}

	/**
	 * Parse an addition chain.
	 *
	 * @return array
	 */
	private function parse_additive() {
		$node = $this->parse_multiplicative();
		while ( $this->is_op( '+' ) || $this->is_op( '-' ) ) {
			$op   = $this->take()[1];
			$node = array( 'math', $op, $node, $this->parse_multiplicative() );
		}
		return $node;
	}

	/**
	 * Parse a multiplication chain.
	 *
	 * @return array
	 */
	private function parse_multiplicative() {
		$node = $this->parse_unary();
		while ( $this->is_op( '*' ) || $this->is_op( '/' ) || $this->is_op( '%' ) ) {
			$op   = $this->take()[1];
			$node = array( 'math', $op, $node, $this->parse_unary() );
		}
		return $node;
	}

	/**
	 * Parse a unary operator.
	 *
	 * @return array
	 */
	private function parse_unary() {
		if ( $this->is_op( '-' ) || $this->is_op( '+' ) || $this->is_op( '!' ) ) {
			$op = $this->take()[1];
			return array( 'unary', $op, $this->parse_unary() );
		}
		return $this->parse_power();
	}

	/**
	 * Parse an exponent, which binds tighter than a sign and groups to the right.
	 *
	 * @return array
	 */
	private function parse_power() {
		$base = $this->parse_primary();
		if ( $this->accept( '^' ) ) {
			return array( 'math', '^', $base, $this->parse_unary() );
		}
		return $base;
	}

	/**
	 * Parse a number, a field reference, a function call or a group.
	 *
	 * @return array
	 * @throws Quotmira_QC_Formula_Exception When the token cannot start a value.
	 */
	private function parse_primary() {
		$token = $this->peek();

		if ( 'num' === $token[0] ) {
			$this->take();
			return array( 'num', $token[1] );
		}

		if ( 'id' === $token[0] ) {
			$this->take();
			$name = $token[1];

			if ( $this->accept( '(' ) ) {
				$functions = self::functions();
				$key       = strtolower( $name );

				if ( ! isset( $functions[ $key ] ) ) {
					throw new Quotmira_QC_Formula_Exception( 'unknown_function_named', array( $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
				}

				$args = array();
				$this->deeper();

				if ( ! $this->accept( ')' ) ) {
					do {
						$args[] = $this->parse_or();
					} while ( $this->accept( ',' ) );
					$this->expect( ')' );
				}

				--$this->depth;

				$bounds = $functions[ $key ];
				$count  = count( $args );

				if ( $count < $bounds[0] || $count > $bounds[1] ) {
					throw new Quotmira_QC_Formula_Exception( 'wrong_arg_count', array( $name, $count ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
				}

				return array( 'call', $key, $args );
			}

			return array( 'var', $name );
		}

		if ( $this->accept( '(' ) ) {
			$this->deeper();
			$node = $this->parse_or();
			$this->expect( ')' );
			--$this->depth;
			return $node;
		}

		throw new Quotmira_QC_Formula_Exception( 'unexpected_token', array( 'end' === $token[0] ? 'end' : $token[1] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
	}

	/**
	 * Field names a formula reads.
	 *
	 * @param array $tree Expression tree from parse().
	 * @return string[]
	 */
	public static function variables( $tree ) {
		$names = array();

		$walk = function ( $node ) use ( &$walk, &$names ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( 'var' === $node[0] ) {
				$names[ $node[1] ] = true;
				return;
			}
			if ( 'call' === $node[0] ) {
				foreach ( $node[2] as $arg ) {
					$walk( $arg );
				}
				return;
			}
			if ( isset( $node[2] ) ) {
				$walk( $node[2] );
			}
			if ( isset( $node[3] ) ) {
				$walk( $node[3] );
			}
		};

		$walk( $tree );
		return array_keys( $names );
	}

	/**
	 * Evaluate an expression tree.
	 *
	 * @param array $tree Expression tree from parse().
	 * @param array $vars Field values keyed by field name.
	 * @return float
	 * @throws Quotmira_QC_Formula_Exception On an unknown field or a value that is not a number.
	 */
	public static function evaluate_tree( $tree, $vars ) {
		return (float) self::walk_tree( $tree, (array) $vars );
	}

	/**
	 * Evaluate one node.
	 *
	 * @param array $node Expression node.
	 * @param array $vars Field values.
	 * @return float|bool
	 * @throws Quotmira_QC_Formula_Exception On bad input.
	 */
	private static function walk_tree( $node, $vars ) {
		switch ( $node[0] ) {
			case 'num':
				return $node[1];

			case 'var':
				$name = $node[1];
				if ( ! array_key_exists( $name, $vars ) ) {
					throw new Quotmira_QC_Formula_Exception( 'unknown_field', array( $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
				}
				$value = $vars[ $name ];
				if ( is_bool( $value ) ) {
					return $value ? 1.0 : 0.0;
				}
				if ( is_array( $value ) || ! is_numeric( $value ) ) {
					throw new Quotmira_QC_Formula_Exception( 'not_a_number', array( $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
				}
				return (float) $value;

			case 'unary':
				$value = (float) self::walk_tree( $node[2], $vars );
				if ( '-' === $node[1] ) {
					return -$value;
				}
				if ( '!' === $node[1] ) {
					return 0.0 === $value ? 1.0 : 0.0;
				}
				return $value;

			case 'math':
				$left  = (float) self::walk_tree( $node[2], $vars );
				$right = (float) self::walk_tree( $node[3], $vars );
				switch ( $node[1] ) {
					case '+':
						return $left + $right;
					case '-':
						return $left - $right;
					case '*':
						return $left * $right;
					case '/':
						if ( 0.0 === $right ) {
							throw new Quotmira_QC_Formula_Exception( 'divides_by_zero' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
						}
						return $left / $right;
					case '%':
						if ( 0.0 === $right ) {
							throw new Quotmira_QC_Formula_Exception( 'divides_by_zero' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
						}
						return fmod( $left, $right );
					case '^':
						return pow( $left, $right );
				}
				return 0.0;

			case 'cmp':
				$left  = (float) self::walk_tree( $node[2], $vars );
				$right = (float) self::walk_tree( $node[3], $vars );
				switch ( $node[1] ) {
					case '<':
						$ok = $left < $right;
						break;
					case '<=':
						$ok = $left <= $right;
						break;
					case '>':
						$ok = $left > $right;
						break;
					case '>=':
						$ok = $left >= $right;
						break;
					case '==':
						$ok = abs( $left - $right ) < 1e-9;
						break;
					default:
						$ok = abs( $left - $right ) >= 1e-9;
						break;
				}
				return $ok ? 1.0 : 0.0;

			case 'logic':
				$left = (float) self::walk_tree( $node[2], $vars );
				if ( '&&' === $node[1] && 0.0 === $left ) {
					return 0.0;
				}
				if ( '||' === $node[1] && 0.0 !== $left ) {
					return 1.0;
				}
				$right = (float) self::walk_tree( $node[3], $vars );
				return 0.0 !== $right ? 1.0 : 0.0;

			case 'call':
				return self::call( $node[1], $node[2], $vars );
		}

		throw new Quotmira_QC_Formula_Exception( 'could_not_read' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
	}

	/**
	 * Run one allowed function, short-circuiting if().
	 *
	 * @param string $name Function name, already lowercased and checked.
	 * @param array  $args Argument nodes.
	 * @param array  $vars Field values.
	 * @return float
	 * @throws Quotmira_QC_Formula_Exception On a bad argument.
	 */
	private static function call( $name, $args, $vars ) {
		if ( 'if' === $name ) {
			$test = (float) self::walk_tree( $args[0], $vars );
			return (float) self::walk_tree( 0.0 !== $test ? $args[1] : $args[2], $vars );
		}

		$values = array();
		foreach ( $args as $arg ) {
			$values[] = (float) self::walk_tree( $arg, $vars );
		}

		switch ( $name ) {
			case 'min':
				return min( $values );
			case 'max':
				return max( $values );
			case 'round':
				$places = isset( $values[1] ) ? (int) $values[1] : 0;
				return round( $values[0], $places );
			case 'ceil':
				return ceil( $values[0] );
			case 'floor':
				return floor( $values[0] );
			case 'abs':
				return abs( $values[0] );
			case 'pow':
				return pow( $values[0], $values[1] );
			case 'sqrt':
				if ( $values[0] < 0 ) {
					throw new Quotmira_QC_Formula_Exception( 'sqrt_negative' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
				}
				return sqrt( $values[0] );
		}

		throw new Quotmira_QC_Formula_Exception( 'unknown_function' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped when it is printed in blocks/quote-calculator/render.php.
	}

	/**
	 * Parse and evaluate in one step.
	 *
	 * @param string $expression Formula.
	 * @param array  $vars Field values.
	 * @return float
	 * @throws Quotmira_QC_Formula_Exception On any problem.
	 */
	public static function evaluate( $expression, $vars ) {
		return self::evaluate_tree( self::parse( $expression ), $vars );
	}

	/**
	 * Check a formula without evaluating it.
	 *
	 * @param string   $expression Formula.
	 * @param string[] $fields Field names the calculator offers.
	 * @return true|string True, or a message explaining the problem.
	 */
	public static function validate( $expression, $fields ) {
		try {
			$tree = self::parse( $expression );
		} catch ( Quotmira_QC_Formula_Exception $e ) {
			return $e->getMessage();
		}

		$known = array_flip( (array) $fields );
		foreach ( self::variables( $tree ) as $name ) {
			if ( ! isset( $known[ $name ] ) ) {
				return sprintf(
					/* translators: %s: field name. */
					__( 'The formula uses "%s", which is not a field in this calculator.', 'quotmira' ),
					$name
				);
			}
		}

		return true;
	}
}
