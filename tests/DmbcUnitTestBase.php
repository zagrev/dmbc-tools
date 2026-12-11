<?php

use PHPUnit\Framework\TestCase;

/**
 * Base test case for DMBC Tools plugin unit tests. Resets the WordPress
 * function stub state before each test and provides helpers for configuring it.
 */
abstract class DmbcUnitTestBase extends TestCase {
	/**
	 * Directories created during a test, cleaned up automatically afterwards.
	 *
	 * @var string[]
	 */
	private array $temp_directories = array();

	protected function setUp(): void {
		parent::setUp();

		$_POST    = array();
		$_GET     = array();
		$_REQUEST = array();

		$GLOBALS['dmbc_test_state'] = array(
			'options'                   => array(),
			'current_user_can'          => true,
			'next_user_id'              => 1,
			'wp_roles'                  => array(
				'administrator' => array( 'name' => 'Administrator' ),
				'editor'        => array( 'name' => 'Editor' ),
				'subscriber'    => array( 'name' => 'Subscriber' ),
			),
			'nonce_valid'               => true,
			'registered_settings'       => array(),
			'settings_sections'         => array(),
			'settings_fields'           => array(),
			'actions'                   => array(),
			'shortcodes'                => array(),
			'post_meta'                 => array(),
			'user_meta'                 => array(),
			'posts'                     => array(),
			'um_post_access'            => array(),
			'um_post_access_calls'      => array(),
			'um_post_allowed_groups'    => array(),
			'um_user_groups'            => array(),
			'logged_in'                 => true,
			'last_get_posts_args'       => array(),
			'mail_calls'                => array(),
			'redirects'                 => array(),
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
			'wpdb_inserts'              => array(),
			'wpdb_results'              => array(),
			'dbdelta_calls'             => array(),
			'remote_requests'           => array(),
			'remote_responses'          => array(),
			'cache'                     => array(),
			'dashboard_widgets'         => array(),
			'current_user'              => new WP_User(),
			'current_post_id'           => 0,
			'current_post_type'         => 'post',
			'is_singular'               => false,
			'is_post_type_archive'      => false,
		);
	}

	protected function tearDown(): void {
		foreach ( $this->temp_directories as $directory ) {
			$this->remove_directory_tree( $directory );
		}
		$this->temp_directories = array();

		parent::tearDown();
	}

	/** Set the value returned by get_option() for the given key. */
	protected function set_option( string $key, $value ): void {
		$GLOBALS['dmbc_test_state']['options'][ $key ] = $value;
	}

	/** Control the value returned by current_user_can(). */
	protected function set_current_user_can( bool $can ): void {
		$GLOBALS['dmbc_test_state']['current_user_can'] = $can;
	}

	/** Control the roles returned by wp_roles(). */
	protected function set_wp_roles( array $roles ): void {
		$GLOBALS['dmbc_test_state']['wp_roles'] = $roles;
	}

	/** Control whether check_ajax_referer() considers the nonce valid. */
	protected function set_nonce_valid( bool $valid ): void {
		$GLOBALS['dmbc_test_state']['nonce_valid'] = $valid;
	}

	/** Control what wp_verify_nonce() returns. */
	protected function set_wp_verify_nonce_result( bool $valid ): void {
		$GLOBALS['dmbc_test_state']['wp_verify_nonce_result'] = $valid;
	}

	/** Declare a role known to get_role(), with an optional starting set of capabilities. */
	protected function define_role( string $role_name, array $caps = array() ): void {
		$GLOBALS['dmbc_test_state']['roles'][ $role_name ] = $caps;
		$GLOBALS['dmbc_test_state']['wp_roles'][ $role_name ] = array( 'name' => $role_name );
	}

	/** Whether the given role currently has the given capability. */
	protected function role_has_cap( string $role_name, string $cap ): bool {
		return ! empty( $GLOBALS['dmbc_test_state']['roles'][ $role_name ][ $cap ] );
	}

	/** Mark a post type as already registered, for post_type_exists(). */
	protected function set_existing_post_types( array $post_types ): void {
		$GLOBALS['dmbc_test_state']['existing_post_types'] = $post_types;
	}

	/** Control the post type reported for the current singular query. */
	protected function set_current_singular_post_type( string $post_type ): void {
		$GLOBALS['dmbc_test_state']['current_post_type'] = $post_type;
		$GLOBALS['dmbc_test_state']['is_singular']       = true;
	}

	/** Control the post type reported for the current archive query. */
	protected function set_current_post_type_archive( string $post_type ): void {
		$GLOBALS['dmbc_test_state']['current_post_type']    = $post_type;
		$GLOBALS['dmbc_test_state']['is_post_type_archive'] = true;
	}

	/** Get the callbacks registered for a given add_action() hook. */
	protected function get_registered_actions( string $hook ): array {
		return $GLOBALS['dmbc_test_state']['actions'][ $hook ] ?? array();
	}

	/** Invoke every callback registered for a given add_action() hook. */
	protected function invoke_registered_actions( string $hook, ...$args ): void {
		foreach ( $this->get_registered_actions( $hook ) as $callback ) {
			call_user_func_array( $callback, $args );
		}
	}

	/** Get the args registered for a given register_rest_route() namespace/route. */
	protected function get_registered_rest_route( string $namespace, string $route ): ?array {
		return $GLOBALS['dmbc_test_state']['rest_routes'][ $namespace . $route ] ?? null;
	}

	/** Get the rows passed to $wpdb->insert(), in insertion order. */
	protected function get_wpdb_inserts(): array {
		return $GLOBALS['dmbc_test_state']['wpdb_inserts'] ?? array();
	}

	/** Seed the value get_post_meta() returns for a given post/key. */
	protected function set_post_meta( int $post_id, string $key, $value ): void {
		$GLOBALS['dmbc_test_state']['post_meta'][ $post_id ][ $key ] = $value;
	}

	/** Read back a value previously stored via update_post_meta(). */
	protected function get_stored_post_meta( int $post_id, string $key ) {
		return $GLOBALS['dmbc_test_state']['post_meta'][ $post_id ][ $key ] ?? null;
	}

	/**
	 * Create a fresh temporary directory that will be removed after the test.
	 *
	 * @return string The normalized (forward-slash) path to the directory.
	 */
	protected function create_temp_directory(): string {
		$path = str_replace( '\\', '/', sys_get_temp_dir() ) . '/dmbc-tools-test-' . uniqid();
		mkdir( $path, 0777, true );
		$this->temp_directories[] = $path;

		return $path;
	}

	/** Create nested subdirectories under $base, e.g. ['Song A' => ['Verses' => []], 'Song B' => []]. */
	protected function make_directory_tree( string $base, array $structure ): void {
		foreach ( $structure as $name => $children ) {
			$path = $base . '/' . $name;
			mkdir( $path, 0777, true );
			if ( is_array( $children ) && ! empty( $children ) ) {
				$this->make_directory_tree( $path, $children );
			}
		}
	}

	/** Recursively delete a directory tree. */
	protected function remove_directory_tree( string $path ): void {
		if ( ! is_dir( $path ) ) {
			return;
		}
		foreach ( scandir( $path ) as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$item_path = $path . '/' . $item;
			if ( is_dir( $item_path ) ) {
				$this->remove_directory_tree( $item_path );
			} else {
				unlink( $item_path );
			}
		}
		rmdir( $path );
	}
}
