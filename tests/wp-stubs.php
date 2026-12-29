<?php
/**
 * Minimal WordPress function stubs used to unit test plugin classes in
 * isolation. These are intentionally simplified re-implementations of the
 * WordPress behaviors the plugin depends on, not full ports.
 */

$GLOBALS['dmbc_test_state'] = array(
	'options'                   => array(),
	'current_user_can'          => true,
	'wp_roles'                  => array(),
	'nonce_valid'               => true,
	'registered_settings'       => array(),
	'settings_sections'         => array(),
	'settings_fields'           => array(),
	'actions'                   => array(),
	'shortcodes'                => array(),
	'post_meta'                 => array(),
	'posts'                     => array(),
	'logged_in'                 => true,
	'last_get_posts_args'       => array(),
	'mail_calls'                => array(),
	'users'                     => array(),
	'get_users_calls'           => array(),
	'cron_events'               => array(),
	'next_post_id'              => 1,
	'roles'                     => array(),
	'registered_post_types'     => array(),
	'existing_post_types'       => array(),
	'menu_pages'                => array(),
	'submenu_pages'             => array(),
	'wp_verify_nonce_result'    => true,
	'flush_rewrite_rules_calls' => 0,
	'rewrite_tags'              => array(),
	'rewrite_rules'             => array(),
	'query_vars'                => array(),
	'rest_routes'               => array(),
	'current_post_type'         => 'post',
	'is_singular'               => false,
	'is_post_type_archive'      => false,
);

/** Simple stand-in for a WP_Role object, backed by the shared test state. */
class Dmbc_Test_Wp_Role {
	public function __construct( private string $role_name ) {}

	public function has_cap( string $cap ): bool {
		return ! empty( $GLOBALS['dmbc_test_state']['roles'][ $this->role_name ][ $cap ] );
	}

	public function add_cap( string $cap ): void {
		$GLOBALS['dmbc_test_state']['roles'][ $this->role_name ][ $cap ] = true;
	}

	public function remove_cap( string $cap ): void {
		unset( $GLOBALS['dmbc_test_state']['roles'][ $this->role_name ][ $cap ] );
	}
}

if ( ! class_exists( 'WP_Post' ) ) {
	/** Minimal stand-in for WP_Post, enough to satisfy the type hints used by the plugin. */
	class WP_Post {
		public int $ID;
		public string $post_title                    = '';
		public string $post_type                     = '';
		public string $post_content                  = '';
		public string $post_modified_gmt             = '';
		public string $post_excerpt                  = '';
		public string $dmbc_song_list_rehearsal_date = '';
		public string $post_status                   = '';
		public string $post_date                     = '';

		public function __construct( int $id ) {
			$this->ID = $id;
		}
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	#[AllowDynamicProperties]
	class WP_User {
		public int $ID            = 0;
		public string $user_email = '';
		public array $roles       = array();
		public array $caps        = array();
		public string $user_login = '';

		public function __construct( int $id = 0, array|string|object $data = array(), int $site_id = 0 ) {
			$this->ID = $id;
			if ( is_array( $data ) ) {
				foreach ( $data as $key => $value ) {
					if ( property_exists( $this, $key ) ) {
						$this->$key = $value;
					}
				}
			} elseif ( is_string( $data ) ) {
				$this->user_login = $data;
			} elseif ( is_object( $data ) ) {
				foreach ( get_object_vars( $data ) as $key => $value ) {
					if ( property_exists( $this, $key ) ) {
						$this->$key = $value;
					}
				}
			}
		}

		public function add_role( string $role ): void {
			$this->roles[] = $role;
			$this->roles   = array_values( array_unique( $this->roles ) );
		}

		public function remove_cap( string $cap ): void {
			unset( $this->caps[ $cap ] );
		}
	}
}

if ( ! class_exists( 'WP_User_Query' ) ) {
	class WP_User_Query {
		public array $query_vars = array();
		public string $query_from = '';
		public string $query_orderby = '';
		public string $query_where = '';
		public string $query_limit = '';

		public function get( string $key ) {
			return $this->query_vars[ $key ] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/** Minimal stand-in for WP_REST_Request, backed by a settable JSON payload and URL parameters. */
	class WP_REST_Request {
		public function __construct( private array $json_params = array(), private string $body = '', private array $url_params = array() ) {}

		public function get_json_params(): array {
			return $this->json_params;
		}

		public function get_body(): string {
			return $this->body;
		}

		public function get_param( string $key ) {
			return $this->url_params[ $key ] ?? $this->json_params[ $key ] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/** Minimal stand-in for WP_Error. */
	class WP_Error {
		public function __construct( private string $code = '', private string $message = '', private $data = '' ) {}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_message(): string {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/** Minimal stand-in for WP_REST_Response. */
	class WP_REST_Response {
		public function __construct( private $data = null, private int $status = 200 ) {}

		public function get_data() {
			return $this->data;
		}

		public function get_status(): int {
			return $this->status;
		}
	}
}

if ( ! class_exists( 'WP_Query' ) ) {
	/** Minimal base stand-in for WP_Query. */
	class WP_Query {
		public array $query_vars = array();

		public function is_main_query(): bool {
			return true;
		}
		public function is_post_type_archive( string $post_type = '' ): bool {
			return true;
		}
		public function get( $query_var, $default_value = '' ) {
			return $this->query_vars[ $query_var ] ?? $default_value;
		}

		public function set( $query_var, $value ): void {
			$this->query_vars[ $query_var ] = $value;
		}
	}
}

if ( ! class_exists( 'UM' ) ) {
	class UM {
	}
}

/** Models unrestricted posts and any matching allowed group; explicit access overrides remain supported. */
class Dmbc_Test_Um_Access {
	public function has_post_access( int $post_id ): bool {
		$GLOBALS['dmbc_test_state']['um_post_access_calls'][] = $post_id;

		if ( isset( $GLOBALS['dmbc_test_state']['um_post_access'][ $post_id ] ) ) {
			return $GLOBALS['dmbc_test_state']['um_post_access'][ $post_id ];
		}

		$allowed_groups = $GLOBALS['dmbc_test_state']['um_post_allowed_groups'][ $post_id ] ?? array();
		$user_groups    = $GLOBALS['dmbc_test_state']['um_user_groups'] ?? array();

		return empty( $allowed_groups ) || ! empty( array_intersect( $allowed_groups, $user_groups ) );
	}
}

/** Minimal Ultimate Member facade mock. */
class Dmbc_Test_Um {
	public function access(): Dmbc_Test_Um_Access {
		return new Dmbc_Test_Um_Access();
	}
}

if ( ! function_exists( 'UM' ) ) {
	function UM(): Dmbc_Test_Um {
		return new Dmbc_Test_Um();
	}
}

if ( ! class_exists( 'WP_Block_Template' ) ) {
	class WP_Block_Template {
		public string $type    = '';
		public string $theme   = '';
		public string $slug    = '';
		public string $id      = '';
		public string $title   = '';
		public string $content = '';
		public string $source  = '';
		public string $status  = '';
		public bool $is_custom = false;
	}
}

if ( ! class_exists( 'Dmbc_Test_Wpdb' ) ) {
	/** Minimal stand-in for $wpdb, recording insert() calls for assertions. */
	class Dmbc_Test_Wpdb {
		public string $prefix     = 'wp_';
		public string $last_error = '';

		public function get_charset_collate(): string {
			return '';
		}

		public function insert( string $table, array $data, $format = null ) {
			$GLOBALS['dmbc_test_state']['wpdb_inserts'][] = compact( 'table', 'data', 'format' );
			if ( isset( $GLOBALS['dmbc_test_state']['wpdb_insert_errors'][ $table ] ) ) {
				$this->last_error = $GLOBALS['dmbc_test_state']['wpdb_insert_errors'][ $table ];
				return false;
			}
			$this->last_error = '';
			return 1;
		}

		public function update( string $table, array $data, array $where, $format = null, $where_format = null ) {
			$GLOBALS['dmbc_test_state']['wpdb_updates'][] = compact( 'table', 'data', 'where', 'format', 'where_format' );
			return 1;
		}

		public function delete( string $table, array $where, $where_format = null ) {
			$GLOBALS['dmbc_test_state']['wpdb_deletes'][] = compact( 'table', 'where', 'where_format' );
			if ( isset( $GLOBALS['dmbc_test_state']['wpdb_delete_errors'][ $where['user_id'] ] ) ) {
				$this->last_error = $GLOBALS['dmbc_test_state']['wpdb_delete_errors'][ $where['user_id'] ];
				return false;
			}
			$this->last_error = '';
			return 1;
		}

		public function get_results( string $query = '', $output = OBJECT, $y = 0 ) {
			$GLOBALS['dmbc_test_state']['wpdb_get_results'][] = compact( 'query' );
			$this->last_error = $GLOBALS['dmbc_test_state']['wpdb_query_error'] ?? '';
			return $GLOBALS['dmbc_test_state']['wpdb_results'] ?? array();
		}

		public function get_var( string $query = '', $x = 0, $y = 0 ) {
			$GLOBALS['dmbc_test_state']['wpdb_get_var'][] = compact( 'query' );
			if ( 'SHOW TABLES LIKE %s' === $query ) {
				$prepared_query = end( $GLOBALS['dmbc_test_state']['wpdb_prepare'] );
				$table_pattern  = $prepared_query['args'][0] ?? '';
				foreach ( $GLOBALS['dmbc_test_state']['wpdb_existing_tables'] ?? array() as $table ) {
					if ( $this->esc_like( $table ) === $table_pattern ) {
						$this->last_error = '';
						return $table;
					}
				}
				$this->last_error = '';
				return null;
			}
			$this->last_error = '';
			return $GLOBALS['dmbc_test_state']['wpdb_var'] ?? null;
		}

		public function esc_like( string $text ): string {
			return addcslashes( $text, '_%\\' );
		}

		public function get_col( string $query = '', $x = 0 ) {
			$GLOBALS['dmbc_test_state']['wpdb_get_col'][] = compact( 'query' );
			$this->last_error = $GLOBALS['dmbc_test_state']['wpdb_col_error'] ?? '';
			return $GLOBALS['dmbc_test_state']['wpdb_col'] ?? array();
		}

		public function prepare( string $query = '', ...$args ) {
			$GLOBALS['dmbc_test_state']['wpdb_prepare'][] = compact(
				'query',
				'args'
			);
			return $query;
		}
	}
}

$GLOBALS['wpdb'] = new Dmbc_Test_Wpdb();

if ( ! function_exists( 'dbDelta' ) ) {
	function dbDelta( string|array $sql ): array {
		$GLOBALS['dmbc_test_state']['dbdelta_calls'][] = $sql;
		return array();
	}
}

/** Thrown by the wp_die() stub so tests can assert a fatal-abort occurred. */
class Dmbc_Test_Wp_Die_Exception extends \RuntimeException {}

/** Thrown by the wp_send_json_*() stubs to capture the response that would have been sent. */
class Dmbc_Test_Json_Response_Exception extends \RuntimeException {
	public bool $response_success;
	public $response_data;

	public function __construct( bool $success, $data ) {
		$this->response_success = $success;
		$this->response_data    = $data;
		parent::__construct( $success ? 'wp_send_json_success' : 'wp_send_json_error' );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $key, $default = false ) {
		$options = $GLOBALS['dmbc_test_state']['options'];
		return array_key_exists( $key, $options ) ? $options[ $key ] : $default;
	}
}

if ( ! function_exists( 'wp_normalize_path' ) ) {
	function wp_normalize_path( string $path ): string {
		$path = str_replace( '\\', '/', $path );
		$path = preg_replace( '|(?<=.)/+|', '/', $path );
		if ( ':' === substr( $path, 1, 1 ) ) {
			$path = ucfirst( $path );
		}
		return '/' === $path ? $path : rtrim( $path, '/' );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( string $email ): string {
		$email = trim( $email );
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
	}
}

if ( ! function_exists( 'sanitize_file_name' ) ) {
	function sanitize_file_name( string $filename ): string {
		$filename = trim( $filename );
		$filename = preg_replace( '/[^a-z0-9_\-\.]/', '', strtolower( $filename ) );
		return $filename;
	}
}

if ( ! class_exists( 'Dmbc_Test_Wp_Roles' ) ) {
	class Dmbc_Test_Wp_Roles {
		public array $roles;
		public function __construct( array $roles ) {
			$this->roles = $roles;
		}

		public function get_names(): array {
			$role_names = array_keys( $this->roles );
			return array_combine( $role_names, $role_names );
		}
	}
}

if ( ! function_exists( 'wp_roles' ) ) {
	function wp_roles(): Dmbc_Test_Wp_Roles {
		return new Dmbc_Test_Wp_Roles( $GLOBALS['dmbc_test_state']['wp_roles'] );
	}
}

if ( ! function_exists( 'translate_user_role' ) ) {
	function translate_user_role( string $name ): string {
		return $name;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( string $text, string $domain = 'default' ): void {
		echo $text;
	}
}

if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( string $text, string $domain = 'default' ): void {
		echo esc_attr( $text );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $value ): string {
		return rtrim( (string) $value, '/\\' ) . '/';
	}
}

if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current, bool $echo = true ): string {
		$result = (string) $selected === (string) $current ? 'selected="selected"' : '';
		if ( $echo && '' !== $result ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
}

if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ): string {
		if ( is_array( $text ) ) {
			$text = join( "\n", $text );
		}
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
}

if ( ! function_exists( 'esc_js' ) ) {
	function esc_js( $text ): string {
		return addslashes( (string) $text );
	}
}

if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, bool $echo = true ): string {
		$result = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
		if ( $echo ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ): string {
		return 'test-nonce';
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '' ): string {
		return 'http://example.test/wp-admin/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'nocache_headers' ) ) {
	function nocache_headers(): void {}
}

if ( ! function_exists( 'wp_logout_url' ) ) {
	function wp_logout_url( string $redirect = '' ): string {
		$GLOBALS['dmbc_test_state']['logout_redirect'] = $redirect;
		return 'http://example.test/wp-login.php?action=logout&_wpnonce=test-logout-nonce';
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	function is_admin(): bool {
		return $GLOBALS['dmbc_test_state']['is_admin'] ?? true;
	}
}

if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post = null ): string {
		return 'http://example.test/song-list';
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( string $path = '' ): string {
		return ( $GLOBALS['dmbc_test_state']['home_url'] ?? 'http://example.test' ) . $path;
	}
}

if ( ! function_exists( 'wp_make_link_relative' ) ) {
	function wp_make_link_relative( string $url ): string {
		return preg_replace( '|^(https?:)?//[^/]+(/?.*)|i', '$2', $url );
	}
}

if ( ! function_exists( 'get_stylesheet' ) ) {
	function get_stylesheet(): string {
		return 'dmbc-tools';
	}
}

if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $post = null ): string {
		if ( $post instanceof WP_Post ) {
			return $post->post_type;
		}
		return $GLOBALS['dmbc_test_state']['current_post_type'] ?? 'post';
	}
}

if ( ! function_exists( 'get_post_status_object' ) ) {
	function get_post_status_object( string|null $post_status ): stdClass|null {
		$display_status = 'Unknown';
		$labels         = array(
			'publish' => 'Published',
			'draft'   => 'Draft',
			'pending' => 'Pending',
			'private' => 'Private',
			'future'  => 'Scheduled',
			'trash'   => 'Trash',
		);

		if ( isset( $labels[ $post_status ] ) ) {
			$display_status = $labels[ $post_status ];
		}

		return (object) array( 'label' => $display_status );
	}
}

if ( ! function_exists( 'is_singular' ) ) {
	function is_singular( $post_types = '' ): bool {
		if ( empty( $GLOBALS['dmbc_test_state']['is_singular'] ) ) {
			return false;
		}

		if ( '' === $post_types ) {
			return true;
		}

		return in_array( get_post_type(), (array) $post_types, true );
	}
}

if ( ! function_exists( 'is_post_type_archive' ) ) {
	function is_post_type_archive( $post_types = '' ): bool {
		if ( empty( $GLOBALS['dmbc_test_state']['is_post_type_archive'] ) ) {
			return false;
		}

		if ( '' === $post_types ) {
			return true;
		}

		return in_array( get_post_type(), (array) $post_types, true );
	}
}

if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( string $file ): string {
		return rtrim( dirname( $file ), '/\\' ) . '/';
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( array $args, string $url ): string {
		return $url . '&' . http_build_query( $args );
	}
}

if ( ! function_exists( 'content_url' ) ) {
	function content_url( string $path = '' ): string {
		return 'http://example.test/wp-content/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'get_song_library_directory_path' ) ) {
	function get_song_library_directory_path(): string {
		return WP_CONTENT_DIR . '/dmbc-song-library';
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string {
		return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8', false );
	}
}

if ( ! function_exists( 'wp_kses_uri_attributes' ) ) {
	function wp_kses_uri_attributes(): array {
		return array( 'href', 'src', 'poster' );
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $value ): int {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '', $title = '', $args = array() ): void {
		throw new Dmbc_Test_Wp_Die_Exception( is_string( $message ) ? $message : 'wp_die' );
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( string $capability, int $post_id = 0 ): bool {
		return (bool) $GLOBALS['dmbc_test_state']['current_user_can'];
	}
}

if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action = -1, $query_arg = false, bool $die = true ) {
		if ( ! $GLOBALS['dmbc_test_state']['nonce_valid'] ) {
			if ( $die ) {
				wp_die( 'Invalid nonce' );
			}
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wp_send_json_success' ) ) {
	function wp_send_json_success( $data = null ): void {
		throw new Dmbc_Test_Json_Response_Exception( true, $data );
	}
}

if ( ! function_exists( 'wp_send_json_error' ) ) {
	function wp_send_json_error( $data = null, $status_code = null ): void {
		throw new Dmbc_Test_Json_Response_Exception( false, $data );
	}
}

if ( ! function_exists( 'register_setting' ) ) {
	function register_setting( string $group, string $name, array $args = array() ): void {
		$GLOBALS['dmbc_test_state']['registered_settings'][ $name ] = array(
			'group' => $group,
			'args'  => $args,
		);
	}
}

if ( ! function_exists( 'add_settings_section' ) ) {
	function add_settings_section( string $id, string $title, $callback, string $page ): void {
		$GLOBALS['dmbc_test_state']['settings_sections'][ $id ] = array(
			'title'    => $title,
			'callback' => $callback,
			'page'     => $page,
		);
	}
}

if ( ! function_exists( 'add_settings_field' ) ) {
	function add_settings_field( string $id, string $title, $callback, string $page, string $section, array $args = array() ): void {
		$GLOBALS['dmbc_test_state']['settings_fields'][ $id ] = array(
			'title'    => $title,
			'callback' => $callback,
			'args'     => $args,
			'page'     => $page,
			'section'  => $section,
		);
	}

	if ( ! function_exists( 'add_settings_error' ) ) {
		function add_settings_error( string $setting, string $code, string $message, string $type = 'error' ): void {
			$GLOBALS['dmbc_test_state']['settings_errors'][] = compact( 'setting', 'code', 'message', 'type' );
		}
	}
}

if ( ! function_exists( '__return_empty_string' ) ) {
	function __return_empty_string(): string {
		return '';
	}
}

if ( ! function_exists( 'settings_fields' ) ) {
	function settings_fields( string $group ): void {}
}

if ( ! function_exists( 'do_settings_sections' ) ) {
	function do_settings_sections( string $page ): void {}
}

if ( ! function_exists( 'submit_button' ) ) {
	function submit_button(): void {}
}

if ( ! function_exists( 'wp_add_dashboard_widget' ) ) {
	function wp_add_dashboard_widget( string $widget_id, string $widget_name, $callback ): void {
		$GLOBALS['dmbc_test_state']['dashboard_widgets'][ $widget_id ] = compact( 'widget_name', 'callback' );
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	function wp_get_current_user(): WP_User {
		return $GLOBALS['dmbc_test_state']['current_user'];
	}
}

if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( int $user_id, string $key = '', bool $single = false ) {
		$value = $GLOBALS['dmbc_test_state']['user_meta'][ $user_id ][ $key ] ?? '';
		return $single ? $value : array( $value );
	}
}

if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( string $key, string $group = '' ) {
		return $GLOBALS['dmbc_test_state']['cache'][ $group ][ $key ] ?? false;
	}
}

if ( ! function_exists( 'wp_cache_set' ) ) {
	function wp_cache_set( string $key, $data, string $group = '', int $expire = 0 ): bool {
		$GLOBALS['dmbc_test_state']['cache'][ $group ][ $key ] = $data;
		return true;
	}
}

if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( string $key, string $group = '' ): bool {
		unset( $GLOBALS['dmbc_test_state']['cache'][ $group ][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$GLOBALS['dmbc_test_state']['actions'][ $hook ][] = $callback;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$GLOBALS['dmbc_test_state']['actions'][ $hook ][] = $callback;
	}
}

if ( ! function_exists( 'add_shortcode' ) ) {
	function add_shortcode( string $tag, $callback ): void {
		$GLOBALS['dmbc_test_state']['shortcodes'][ $tag ] = $callback;
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	function register_rest_route( string $namespace, string $route, array $args = array() ): void {
		$GLOBALS['dmbc_test_state']['rest_routes'][ $namespace . $route ] = $args;
	}
}

if ( ! function_exists( 'register_activation_hook' ) ) {
	function register_activation_hook( string $file, $callback ): void {
		$GLOBALS['dmbc_test_state']['activation_hooks'][ $file ] = $callback;
	}
}

if ( ! function_exists( 'register_deactivation_hook' ) ) {
	function register_deactivation_hook( string $file, $callback ): void {}
}

if ( ! function_exists( 'post_type_exists' ) ) {
	function post_type_exists( string $post_type ): bool {
		return in_array( $post_type, $GLOBALS['dmbc_test_state']['existing_post_types'], true )
			|| array_key_exists( $post_type, $GLOBALS['dmbc_test_state']['registered_post_types'] );
	}
}

if ( ! function_exists( 'get_roles' ) ) {
	function get_roles(): array {
		$roles = array();
		foreach ( $GLOBALS['dmbc_test_state']['roles'] as $role_name => $caps ) {
			$roles[] = new Dmbc_Test_Wp_Role( $role_name );
		}
		return $roles;
	}
}

if ( ! function_exists( 'register_post_type' ) ) {
	function register_post_type( string $post_type, array $args = array() ) {
		$GLOBALS['dmbc_test_state']['registered_post_types'][ $post_type ] = $args;
	}
}

if ( ! function_exists( 'unregister_post_type' ) ) {
	function unregister_post_type( string $post_type ): bool {
		unset( $GLOBALS['dmbc_test_state']['registered_post_types'][ $post_type ] );
		return true;
	}
}

if ( ! function_exists( 'add_meta_box' ) ) {
	function add_meta_box( string $id, string $title, $callback, $screen = null, string $context = 'advanced', string $priority = 'default' ): void {
		$GLOBALS['dmbc_test_state']['meta_boxes'][ $id ] = compact( 'title', 'callback', 'screen', 'context', 'priority' );
	}
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, string $name = '_wpnonce', bool $referer = true, bool $echo = true ): string {
		$field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="test-nonce-field" />';
		if ( $echo ) {
			echo $field;
		}
		return $field;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( int $post_id, string $key = '', bool $single = false ) {
		$value = $GLOBALS['dmbc_test_state']['post_meta'][ $post_id ][ $key ] ?? '';
		return $single ? $value : array( $value );
	}
}

if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( array $args = array() ): array {
		$GLOBALS['dmbc_test_state']['last_get_posts_args'] = $args;
		return array_values( $GLOBALS['dmbc_test_state']['posts'] );
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( int $post_id ) {
		return $GLOBALS['dmbc_test_state']['posts'][ $post_id ] ?? null;
	}
}

if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( array $post_data, bool $wp_error = false ): int {
		$post_id            = $GLOBALS['dmbc_test_state']['next_post_id']++;
		$post               = new WP_Post( $post_id );
		$post->post_title   = $post_data['post_title'];
		$post->post_type    = $post_data['post_type'];
		$post->post_content = $post_data['post_content'];
		$post->post_status  = $post_data['post_status'] ?? 'draft';
		$GLOBALS['dmbc_test_state']['posts'][ $post_id ] = $post;
		return $post_id;
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $value ): bool {
		return $value instanceof WP_Error;
	}
}

if ( ! function_exists( 'wp_remote_request' ) ) {
	/** Records the request and returns the queued response (or a default empty 200). */
	function wp_remote_request( string $url, array $args = array() ) {
		$GLOBALS['dmbc_test_state']['remote_requests'][] = compact( 'url', 'args' );
		$queue = $GLOBALS['dmbc_test_state']['remote_responses'] ?? array();
		if ( empty( $queue ) ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => '',
			);
		}
		return array_shift( $GLOBALS['dmbc_test_state']['remote_responses'] );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return is_array( $response ) ? ( $response['response']['code'] ?? '' ) : '';
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ): string {
		return is_array( $response ) ? (string) ( $response['body'] ?? '' ) : '';
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url, int $component = -1 ) {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
	function plugin_dir_url( string $file ): string {
		return 'http://example.test/wp-content/plugins/dmbc-tools/src/';
	}
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style( string $handle, string $src = '', array $deps = array(), $ver = false, string $media = 'all' ): void {
		$GLOBALS['dmbc_test_state']['enqueued_styles'][ $handle ] = compact( 'src', 'deps' );
	}
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( string $handle, string $src = '', array $deps = array(), $ver = false, $args = array() ): void {
		$GLOBALS['dmbc_test_state']['enqueued_scripts'][ $handle ] = compact( 'src', 'deps', 'ver', 'args' );
	}
}

if ( ! function_exists( 'wp_localize_script' ) ) {
	function wp_localize_script( string $handle, string $object_name, array $l10n ): bool {
		$GLOBALS['dmbc_test_state']['localized_scripts'][ $handle ][ $object_name ] = $l10n;
		return true;
	}
}

if ( ! function_exists( 'clean_post_cache' ) ) {
	function clean_post_cache( int $post_id ): void {}
}


if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post = 0 ): string {
		if ( is_int( $post ) ) {
			$post = get_post( $post ? $post : get_the_ID() );
		}

		if ( ! $post instanceof WP_Post ) {
			return '';
		}

		return $post->post_title;
	}
}

if ( ! function_exists( 'get_the_date' ) ) {
	function get_the_date( string $format = '', $post = null ): string {
		if ( null === $post ) {
			$post = get_post( get_the_ID() );
		}
		if ( ! $post instanceof WP_Post || '' === $post->post_date ) {
			return '';
		}

		$timestamp = strtotime( $post->post_date );
		return false === $timestamp ? '' : gmdate( '' !== $format ? $format : 'F j, Y', $timestamp );
	}
}

if ( ! function_exists( 'wp_get_global_stylesheet' ) ) {
	function wp_get_global_stylesheet( array $types = array() ): string {
		return '.wp-block-paragraph{font-size:20px}';
	}
}

if ( ! function_exists( 'get_the_ID' ) ) {
	function get_the_ID(): int {
		return $GLOBALS['dmbc_test_state']['current_post_id'] ?? 0;
	}
}

if ( ! function_exists( 'get_the_excerpt' ) ) {
	function get_the_excerpt( WP_Post $post ): string {
		return $post->post_excerpt;
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in(): bool {
		return $GLOBALS['dmbc_test_state']['logged_in'];
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( string $format ): string {
		return '2026-09-02';
	}
}

if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( string $format, $timestamp = null, $timezone = null ): string {
		$GLOBALS['dmbc_test_state']['wp_date_calls'][] = compact( 'format', 'timestamp', 'timezone' );
		return $GLOBALS['dmbc_test_state']['wp_date_result'] ?? '2026-09-02 00:00:00';
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( int $post_id, string $key, $value ): bool {
		$GLOBALS['dmbc_test_state']['post_meta'][ $post_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $value ): string {
		return trim( strip_tags( $value ) );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( string $value ): string {
		return trim( strip_tags( $value ) );
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( string $value ): string {
		return $value;
	}
}

if ( ! function_exists( 'wpautop' ) ) {
	function wpautop( string $text ): string {
		return '<p>' . str_replace( "\n\n", '</p><p>', trim( $text ) ) . '</p>';
	}
}

if ( ! function_exists( 'get_users' ) ) {
	function get_users( array $args = array() ): array {
		$GLOBALS['dmbc_test_state']['last_get_users_args'] = $args;
		$GLOBALS['dmbc_test_state']['get_users_calls'][]   = $args;
		$users = $GLOBALS['dmbc_test_state']['users'];

		if ( 'ID' === ( $args['fields'] ?? '' ) ) {
			return array_map( fn( $user ) => $user->ID ?? 0, $users );
		}

		return $users;
	}
}

if ( ! function_exists( 'get_user_by' ) ) {
	function get_user_by( string $field, $value ) {
		foreach ( $GLOBALS['dmbc_test_state']['users'] as $user ) {
			if ( 'email' === $field ) {
				$email = $user->user_email ?? '';
				if ( $email === $value ) {
					return $user;
				}
			}
			if ( 'id' === $field ) {
				$id = isset( $user->ID ) ? (int) $user->ID : 0;
				if ( $id === (int) $value ) {
					return $user;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wp_insert_user' ) ) {
	function wp_insert_user( array $userdata ) {
		$user_id                               = $GLOBALS['dmbc_test_state']['next_user_id']++;
		$user                                  = new WP_User( $user_id, $userdata );
		$GLOBALS['dmbc_test_state']['users'][] = $user;
		return $user_id;
	}
}

if ( ! function_exists( 'wp_generate_password' ) ) {
	function wp_generate_password( int $length = 24, bool $special_chars = true, bool $extra_special_chars = false ): string {
		return 'generated-password';
	}
}

if ( ! function_exists( 'clean_user_cache' ) ) {
	function clean_user_cache( int $user_id ): void {}
}

if ( ! function_exists( 'update_field' ) ) {
	function update_field( string $field, $value, $post_id = null ) {
		return true;
	}
}

if ( ! function_exists( 'is_email' ) ) {
	function is_email( string $email ): bool {
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $text ): string {
		return trim( strip_tags( $text ) );
	}
}

if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( string $hook ) {
		return $GLOBALS['dmbc_test_state']['cron_events'][ $hook ]['timestamp'] ?? false;
	}
}

if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( int $timestamp, string $recurrence, string $hook ): bool {
		$GLOBALS['dmbc_test_state']['cron_events'][ $hook ] = compact( 'timestamp', 'recurrence' );
		return true;
	}
}

if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( string $hook ): void {
		unset( $GLOBALS['dmbc_test_state']['cron_events'][ $hook ] );
	}
}

if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $recipients, string $subject, string $message, $headers = array() ): bool {
		$GLOBALS['dmbc_test_state']['mail_calls'][] = compact( 'recipients', 'subject', 'message', 'headers' );
		return true;
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( string $nonce, $action = -1 ) {
		$GLOBALS['dmbc_test_state']['wp_verify_nonce_calls'][] = compact( 'nonce', 'action' );
		return $GLOBALS['dmbc_test_state']['wp_verify_nonce_result'];
	}
}

if ( ! function_exists( 'get_role' ) ) {
	function get_role( string $role_name ) {
		if ( ! array_key_exists( $role_name, $GLOBALS['dmbc_test_state']['roles'] ) ) {
			return null;
		}
		return new Dmbc_Test_Wp_Role( $role_name );
	}
}

if ( ! function_exists( 'get_query_var' ) ) {
	function get_query_var( string $name, $default_value = '' ) {
		return $GLOBALS['dmbc_test_state']['query_vars'][ $name ] ?? $default_value;
	}
}

if ( ! function_exists( 'add_rewrite_tag' ) ) {
	function add_rewrite_tag( string $tag, string $regex, string $query = '' ): void {
		$GLOBALS['dmbc_test_state']['rewrite_tags'][ $tag ] = compact( 'regex', 'query' );
	}
}

if ( ! function_exists( 'add_rewrite_rule' ) ) {
	function add_rewrite_rule( string $regex, $query, string $after = 'bottom' ): void {
		$GLOBALS['dmbc_test_state']['rewrite_rules'][ $regex ] = compact( 'query', 'after' );
	}
}

if ( ! function_exists( 'flush_rewrite_rules' ) ) {
	function flush_rewrite_rules(): void {
		++$GLOBALS['dmbc_test_state']['flush_rewrite_rules_calls'];
		$GLOBALS['dmbc_test_state']['post_types_at_rewrite_flush'] = $GLOBALS['dmbc_test_state']['registered_post_types'];
	}
}

if ( ! function_exists( 'add_option' ) ) {
	function add_option( string $name, $value ): bool {
		if ( array_key_exists( $name, $GLOBALS['dmbc_test_state']['options'] ) ) {
			return false;
		}
		$GLOBALS['dmbc_test_state']['options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $name, $value ): bool {
		$GLOBALS['dmbc_test_state']['options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $name ): bool {
		unset( $GLOBALS['dmbc_test_state']['options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'add_menu_page' ) ) {
	function add_menu_page( string $page_title, string $menu_title, string $capability, string $menu_slug, $callback = '', string $icon_url = '', $position = null ): string {
		$GLOBALS['dmbc_test_state']['menu_pages'][ $menu_slug ] = compact( 'page_title', 'menu_title', 'capability', 'callback', 'icon_url', 'position' );
		return $menu_slug;
	}
}

if ( ! function_exists( 'remove_menu_page' ) ) {
	function remove_menu_page( string $menu_slug ): bool {
		if ( array_key_exists( $menu_slug, $GLOBALS['dmbc_test_state']['menu_pages'] ) ) {
			unset( $GLOBALS['dmbc_test_state']['menu_pages'][ $menu_slug ] );
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'add_submenu_page' ) ) {
	function add_submenu_page( string $parent_slug, string $page_title, string $menu_title, string $capability, string $menu_slug, $callback = '' ) {
		$GLOBALS['dmbc_test_state']['submenu_pages'][ $menu_slug ] = compact( 'parent_slug', 'page_title', 'menu_title', 'capability', 'callback' );
		return $menu_slug;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $tag, $value ) {
		foreach ( $GLOBALS['dmbc_test_state']['filter_callbacks'][ $tag ] ?? array() as $callback ) {
			$value = $callback( $value );
		}
		return $value;
	}
}

if ( ! function_exists( 'get_the_post_thumbnail_url' ) ) {
	function get_the_post_thumbnail_url( $post = null, $size = 'post-thumbnail' ) {
		return '';
	}
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	class WP_List_Table {
		public $items           = array();
		public $_columns        = array();
		public $_column_headers = array();

		public function __construct( array $args = array() ) {}

		public function get_columns() {
			return $this->_columns;
		}
		public function row_actions( $item ) {
			return implode( ' | ', $item );
		}
		public function display() {
			foreach ( $this->items as $item ) {
				foreach ( $this->get_columns() as $column_name => $attributes ) {
					if ( \method_exists( $this, 'column_' . $column_name ) ) {
						echo \call_user_func( array( $this, 'column_' . $column_name ), $item );
					} else {
						echo $this->column_default( $item, $column_name );
					}
				}
			}
		}
		public function column_default( $item, $column_name ) {
			return isset( $item->$column_name ) ? $item->$column_name : '';
		}
		public function prepare_items() {
			$this->items = \get_posts();
		}
		public function get_items() {
			return $this->items;
		}
		// public function set_items( $items ) {
		// $this->items = $items;
		// }
		public function get_pagenum() {
			return 1;
		}
		// public function get_pagination_args() {
		// return [];
		// }
		public function set_pagination_args( $args ) {
		}
		// }
	}
}

if ( ! function_exists( 'map_deep' ) ) {
	function map_deep( $value, $callback ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = map_deep( $item, $callback );
			}
		} elseif ( is_object( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value->$key = map_deep( $item, $callback );
			}
		} else {
			$value = call_user_func( $callback, $value );
		}
		return $value;
	}
}

if (! function_exists('wp_delete_post')) {
	function wp_delete_post( $post_id, $force_delete = false ) {
		$GLOBALS['dmbc_test_state']['wp_delete_post_calls'][] = compact( 'post_id', 'force_delete' );
		return true;
	}
}
if (!function_exists('wp_safe_redirect')) {
	function wp_safe_redirect( $location, $status = 302 ) {
		$GLOBALS['dmbc_test_state']['redirects'][] = compact( 'location', 'status' );
		return true;
	}
}
if ( ! function_exists( 'auth_redirect' ) ) {
	function auth_redirect(): void {
		if ( ! is_user_logged_in() ) {
			throw new RuntimeException( 'Login required' );
		}
	}
}
if (!function_exists('wp_update_post')) {
	function wp_update_post( $post_data, $wp_error = false ) {
		$post_id = (int) $post_data['ID'];
		$post    = $GLOBALS['dmbc_test_state']['posts'][ $post_id ];
		foreach ( $post_data as $key => $value ) {
			if ( property_exists( $post, $key ) ) {
				$post->$key = $value;
			}
		}
		return $post_id;
	}
}
