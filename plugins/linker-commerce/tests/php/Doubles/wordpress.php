<?php
/**
 * Minimal WordPress classes for the unit tests: the members this plugin uses,
 * with WordPress's signatures (WP_Mock mocks functions, not classes).
 *
 * @package Linker\Commerce
 */

// phpcs:disable -- test doubles mirror WordPress's own class names and signatures.

// WordPress's time constants (wp-includes/default-constants.php).
defined( 'MINUTE_IN_SECONDS' ) || define( 'MINUTE_IN_SECONDS', 60 );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 60 * MINUTE_IN_SECONDS );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 24 * HOUR_IN_SECONDS );

	if ( ! class_exists( 'wpdb' ) ) {
		class wpdb {
			public $prefix = 'wp_';
			public function prepare( $query, ...$args ) {
				return $query;
			}
			public function get_col( $query = null, $x = 0 ) {
				return array();
			}
			public function get_results( $query = null, $output = OBJECT ) {
				return array();
			}
		}
	}

	if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		/** @var array<string, list<string>> */
		public $errors = array();
		/** @var array<string, mixed> */
		public $error_data = array();
		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( '' !== $code ) {
				$this->add( $code, $message, $data );
			}
		}
		public function add( $code, $message, $data = '' ) {
			$this->errors[ $code ][] = $message;
			if ( '' !== $data ) {
				$this->error_data[ $code ] = $data;
			}
		}
		public function get_error_code() {
			return array_key_first( $this->errors ) ?? '';
		}
		public function get_error_data( $code = '' ) {
			return $this->error_data[ '' === $code ? $this->get_error_code() : $code ] ?? null;
		}
		public function has_errors() {
			return array() !== $this->errors;
		}
		public function get_error_message( $code = '' ) {
			$all = $this->get_error_messages();
			return $all[0] ?? '';
		}
		public function get_error_messages( $code = '' ) {
			return array_merge( ...array_values( $this->errors ?: array( array() ) ) );
		}
		public function get_error_codes() {
			return array_keys( $this->errors );
		}
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public $ID            = 0;
		public $user_email    = '';
		public $display_name  = '';
		public $user_login    = '';
		public $user_nicename = '';
		/** WordPress's signature: "Y-m-d H:i:s" in the site's own time. */
		public $user_registered = '';
		/** @var list<string> */
		public $roles = array();
	}
}

if ( ! class_exists( 'WP_Session_Tokens' ) ) {
	/**
	 * The API WordPress signs sessions out with; the double records the
	 * destroyed users so a test can assert the sign-out.
	 */
	class WP_Session_Tokens {
		/** @var list<int> */
		public static array $destroyed_all = array();

		public static function get_instance( $user_id ): self {
			return new self( (int) $user_id );
		}

		public function __construct( public readonly int $user_id ) {}

		/** @var array<int, array<string, array<string, mixed>>> */
		private static array $sessions = array();

		public function get( $token ): ?array {
			return self::$sessions[ $this->user_id ][ $token ] ?? null;
		}

		public function update( $token, $session ): void {
			if ( null === $session ) {
				unset( self::$sessions[ $this->user_id ][ $token ] );
			} else {
				self::$sessions[ $this->user_id ][ $token ] = $session;
			}
		}

		public function destroy( $token ): void {
			unset( self::$sessions[ $this->user_id ][ $token ] );
		}

		public function destroy_all(): void {
			self::$destroyed_all[] = $this->user_id;
		}
	}
}

	if ( ! class_exists( 'WP_Term' ) ) {
		class WP_Term {

			public $description = '';
			public $term_id  = 0;
			public $name     = '';
			public $slug     = '';
			public $taxonomy = '';
			public $parent   = 0;

			/**
			 * WordPress's own constructor: the term row, as an object.
			 *
			 * @param object|null $term The row.
			 */
			public function __construct( $term = null ) {
				if ( is_object( $term ) ) {
					foreach ( get_object_vars( $term ) as $key => $value ) {
						$this->$key = $value;
					}
				}
			}
		}
	}

	if ( ! class_exists( 'WP_Post' ) ) {
		class WP_Post {
		public $post_mime_type = '';
		public $ID          = 0;
		public $post_type   = 'post';
		public $post_author = '0';
		public $post_title  = '';
		public $post_status  = 'publish';
		public $post_password = '';
		public $post_parent   = 0;
		public $post_content = '';
		public $post_excerpt = '';
		public $post_name    = '';
		public $post_date         = '';
		public $post_date_gmt     = '';
		public $post_modified     = '';
		public $post_modified_gmt = '';
		public function __construct( $post ) {
			foreach ( get_object_vars( $post ) as $key => $value ) {
				$this->$key = $value;
			}
		}
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		private $headers = array();
		public function set_header( $key, $value ) {
			$this->headers[ strtolower( $key ) ] = $value;
		}
		public function get_header( $key ) {
			return $this->headers[ strtolower( $key ) ] ?? null;
		}
		private $route;
		private $params = array();
		public function __construct( $method = '', $route = '' ) {
			$this->route = $route;
		}
		public function get_route() {
			return $this->route;
		}
		public function set_param( $key, $value ) {
			$this->params[ $key ] = $value;
		}
		public function get_param( $key ) {
			return $this->params[ $key ] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
	/**
	 * Enough of WordPress's tag processor for the consent barrier tests.
	 */
	class WP_HTML_Tag_Processor {
		private string $html;
		private int $cursor = 0;
		private ?string $tag_name = null;
		private ?DOMElement $matched_element = null;
		/** @var list<array{start:int,end:int,name:string,self_closing:bool,attributes:list<array{name:string,value:string}>,updates:array<string,string>}> */
		private array $tags = array();
		private ?int $current_tag = null;

		public function __construct( string $html ) {
			$this->html = $html;
		}

		/** @param array<string, string>|string|null $query */
		public function next_tag( $query = null ): bool {
			$name = is_array( $query ) ? (string) ( $query['tag_name'] ?? '' ) : '';
			if ( '' === $name ) {
				return false;
			}
			if ( isset( $query['class_name'] ) ) {
				$document = new DOMDocument();
				$document->loadHTML( $this->html, LIBXML_NOERROR | LIBXML_NOWARNING );
				foreach ( $document->getElementsByTagName( strtolower( $name ) ) as $element ) {
					if ( in_array( $query['class_name'], explode( ' ', $element->getAttribute( 'class' ) ), true ) ) {
						$this->matched_element = $element;
						return true;
					}
				}
				return false;
			}
			$pattern = '/<' . preg_quote( $name, '/' ) . '\b[^>]*>/i';
			if ( 1 !== preg_match( $pattern, $this->html, $match, PREG_OFFSET_CAPTURE, $this->cursor ) ) {
				return false;
			}
			$raw             = (string) $match[0][0];
			$start           = (int) $match[0][1];
			$end             = $start + strlen( $raw );
			$this->cursor    = $end;
			$this->tag_name  = $name;
			$this->matched_element = null;
			$this->tags[]    = array(
				'start'        => $start,
				'end'          => $end,
				'name'         => substr( $raw, 1, strlen( $name ) ),
				'self_closing' => 1 === preg_match( '~/\s*>$~', $raw ),
				'attributes'   => $this->parse_attributes( $raw, strlen( $name ) + 1 ),
				'updates'      => array(),
			);
			$this->current_tag = count( $this->tags ) - 1;
			return true;
		}

		/**
		 * Parse the attributes of one opening tag.
		 *
		 * @param string $raw    Opening tag text.
		 * @param int    $offset Offset after the tag name.
		 * @return list<array{name:string,value:string}>
		 */
		private function parse_attributes( string $raw, int $offset ): array {
			$attributes = array();
			$length     = strlen( $raw );
			while ( $offset < $length ) {
				if ( 1 !== preg_match( '/\G\s+([^\s=\/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/', $raw, $match, PREG_UNMATCHED_AS_NULL, $offset ) ) {
					break;
				}
				$attributes[] = array(
					'name'  => strtolower( $match[1] ),
					'value' => html_entity_decode( (string) ( $match[2] ?? $match[3] ?? $match[4] ), ENT_QUOTES | ENT_HTML5 ),
				);
				$offset      += strlen( $match[0] );
			}
			return $attributes;
		}

		public function get_attribute( string $name ): ?string {
			$name = strtolower( $name );
			if ( $this->matched_element ) {
				return $this->matched_element->hasAttribute( $name ) ? $this->matched_element->getAttribute( $name ) : null;
			}
			if ( null === $this->current_tag ) {
				return null;
			}
			if ( array_key_exists( $name, $this->tags[ $this->current_tag ]['updates'] ) ) {
				return $this->tags[ $this->current_tag ]['updates'][ $name ];
			}
			foreach ( $this->tags[ $this->current_tag ]['attributes'] as $attribute ) {
				if ( $attribute['name'] === $name ) {
					return $attribute['value'];
				}
			}
			return null;
		}

		public function set_attribute( string $name, $value ): bool {
			$name = strtolower( $name );
			if ( null === $this->current_tag ) {
				return false;
			}
			$this->tags[ $this->current_tag ]['updates'][ $name ] = (string) $value;
			return true;
		}

		public function get_updated_html(): string {
			if ( null === $this->tag_name ) {
				return $this->html;
			}
			$updated = $this->html;
			foreach ( array_reverse( $this->tags ) as $tag ) {
				if ( array() === $tag['updates'] ) {
					continue;
				}
				$attributes = $tag['attributes'];
				foreach ( $tag['updates'] as $name => $value ) {
					$found = false;
					foreach ( $attributes as $index => $attribute ) {
						if ( $attribute['name'] === $name ) {
							$attributes[ $index ]['value'] = $value;
							$found = true;
							break;
						}
					}
					if ( ! $found ) {
						$attributes[] = array(
							'name'  => $name,
							'value' => $value,
						);
					}
				}
				$serialized = '<' . $tag['name'];
				foreach ( $attributes as $attribute ) {
					$serialized .= ' ' . $attribute['name'] . '="' . htmlspecialchars( $attribute['value'], ENT_QUOTES ) . '"';
				}
				$serialized .= $tag['self_closing'] ? ' />' : '>';
				$updated     = substr_replace( $updated, $serialized, $tag['start'], $tag['end'] - $tag['start'] );
			}
			return $updated;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		public $data;
		public $status;
		public $headers = array();
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
		public function get_status() {
			return $this->status;
		}
		public function get_data() {
			return $this->data;
		}
		public function set_data( $data ) {
			$this->data = $data;
		}
		public function header( $key, $value, $replace = true ) {
			$this->headers[ $key ] = ! $replace && isset( $this->headers[ $key ] ) ? $this->headers[ $key ] . ', ' . $value : $value;
		}
		public function get_headers() {
			return $this->headers;
		}
	}
}

// LocaleSwitch reloads the plugin's text domain (tests use the doubles, never WordPress's own).
	if ( ! function_exists( 'unload_textdomain' ) ) {
		function unload_textdomain( $domain ) {
			return true;
		}
	}

	if ( ! class_exists( 'WP_CLI' ) ) {
		class WP_CLI {
			/** @var array<string, callable> The commands add_command registered. */
			public static array $registered_commands = array();
			public static function error( $message ) {
				throw new \WP_CLI\ExitException( (string) $message );
			}
			public static function log( $message ) {
				echo 'wp-cli log: ' . $message . "\n";
			}
			public static function success( $message ) {
				echo 'wp-cli success: ' . $message . "\n";
			}
			public static function warning( $message ) {
				echo 'wp-cli warning: ' . $message . "\n";
			}
			public static function add_command( $name, $callable ) {
				self::$registered_commands[ (string) $name ] = $callable;
			}
		}
	}
	if ( ! class_exists( 'WP_CLI\ExitException' ) ) {
		class WP_CLI_ExitException extends \Exception {}
		class_alias( WP_CLI_ExitException::class, 'WP_CLI\\ExitException' );
	}
