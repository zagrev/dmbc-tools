<?php

use DmbcTools\Plugin;
use DmbcTools\SongListPlaylist;
use DmbcTools\SongListTable;
use DmbcTools\DeluxeCcTransaction;
/**
 * Tests for the DMBC Tools plugin metadata and Plugin class behavior.
 */
final class PluginTest extends DmbcUnitTestBase {

	public function test_wp_query_mock_get_and_set_preserve_query_values(): void {
		$query = new WP_Query();

		$this->assertSame( '', $query->get( 'missing' ) );
		$this->assertSame( array(), $query->get( 'missing', array() ) );

		$query->set( 'post__not_in', array( 101, 102 ) );
		$this->assertSame( array( 101, 102 ), $query->get( 'post__not_in' ) );
		$this->assertSame( array( 101, 102 ), $query->query_vars['post__not_in'] );

		foreach ( array( false, 0, '', array(), null ) as $value ) {
			$query->set( 'value', $value );
			$this->assertSame( $value ?? 'default', $query->get( 'value', 'default' ) );
		}
	}

	/**
	 * Method test_plugin_file_contains_expected_metadata() verifies that the plugin file contains the expected metadata.
	 *
	 * @covers \dmbc_tools\Plugin
	 */
	public function test_plugin_file_contains_expected_metadata(): void {
		$contents = \file_get_contents( dirname( __DIR__ ) . '/dmbc-tools.php' );

		$this->assertIsString( $contents );
		$this->assertStringContainsString( 'Plugin Name: DMBC Tools', $contents );
		$this->assertStringContainsString( 'Text Domain: dmbc-tools', $contents );
	}

	/**
	 * Method instance() always returns the same singleton object.
	 *
	 * @covers \DmbcTools\Plugin::instance
	 */
	public function test_instance_returns_the_same_singleton(): void {
		$this->assertSame( Plugin::instance(), Plugin::instance() );
	}

	/**
	 * Method register_songlist_type() registers the custom post type when it isn't already registered.
	 *
	 * @covers \DmbcTools\Plugin::register_songlist_type
	 */
	public function test_register_songlist_type_registers_when_not_already_registered(): void {
		$plugin = Plugin::instance();
		$this->set_existing_post_types( array() );

		$plugin->register_songlist_type();

		$registered = $GLOBALS['dmbc_test_state']['registered_post_types'];
		$this->assertArrayHasKey( 'dmbc-songlist', $registered );
		$this->assertSame( 'Song Lists', $registered['dmbc-songlist']['labels']['name'] );
		$this->assertSame( 'dashicons-playlist-audio', $registered['dmbc-songlist']['menu_icon'] );
		$this->assertTrue( $registered['dmbc-songlist']['public'] );
		$this->assertSame( array( 'slug' => 'songlists' ), $registered['dmbc-songlist']['rewrite'] );
	}

	/**
	 * Single song-list requests use the plugin's frontend template.
	 *
	 * @covers \DmbcTools\Plugin::dmbc_single_songlist_template
	 */
	public function test_single_songlist_template_returns_plugin_template_for_songlist_posts(): void {
		$plugin = Plugin::instance();
		$this->set_current_singular_post_type( Plugin::SONGLIST_POST_TYPE );

		$template = $plugin->dmbc_single_songlist_template( '/theme/single.php' );

		$this->assertSame(
			str_replace( '\\', '/', dirname( __DIR__ ) ) . '/src/templates/single-songlist.php',
			str_replace( '\\', '/', $template )
		);
	}

	/**
	 * Song-list archive requests use the plugin's member-facing archive template.
	 *
	 * @covers \DmbcTools\Plugin::dmbc_single_songlist_template
	 */
	public function test_songlist_archive_template_returns_plugin_archive_template(): void {
		$plugin = Plugin::instance();
		$this->set_current_post_type_archive( Plugin::SONGLIST_POST_TYPE );

		$template = $plugin->dmbc_single_songlist_template( '/theme/archive.php' );

		$this->assertSame(
			str_replace( '\\', '/', dirname( __DIR__ ) ) . '/src/templates/archive-songlist.php',
			str_replace( '\\', '/', $template )
		);
	}

	public function test_learning_tracks_query_uses_its_template(): void {
		$GLOBALS['dmbc_test_state']['query_vars']['dmbc_learning_tracks'] = '1';

		$template = Plugin::instance()->dmbc_single_songlist_template( '/theme/index.php' );

		$this->assertSame(
			str_replace( '\\', '/', dirname( __DIR__ ) ) . '/src/templates/learning-tracks.php',
			str_replace( '\\', '/', $template )
		);
	}

	/**
	 * The public song-list archive is ordered by rehearsal date, newest first.
	 *
	 * @covers \DmbcTools\Plugin::order_songlist_archive_query
	 */
	public function test_order_songlist_archive_query_orders_by_rehearsal_date_descending(): void {
		$GLOBALS['dmbc_test_state']['is_admin'] = false;
		$query                                = new class() extends WP_Query {
			public array $query_vars = array();

			public function is_main_query(): bool {
				return true;
			}

			public function is_post_type_archive( $post_types = '' ): bool {
				return Plugin::SONGLIST_POST_TYPE === $post_types;
			}

			public function set( $query_var, $value ): void {
				$this->query_vars[ $query_var ] = $value;
			}
		};

		Plugin::instance()->order_songlist_archive_query( $query );

		$this->assertSame( Plugin::PERFORMANCE_DATE_META_KEY, $query->query_vars['meta_key'] );
		$this->assertSame( 'meta_value', $query->query_vars['orderby'] );
		$this->assertSame( 'DESC', $query->query_vars['order'] );
	}

	/**
	 * Restricted events are looked up and excluded from the matching archive query.
	 *
	 * @covers \DmbcTools\Plugin::dmbc_exclude_restricted_events_from_list
	 */
	public function test_exclude_restricted_events_from_list_excludes_inaccessible_posts(): void {
		$GLOBALS['dmbc_test_state']['is_admin'] = false;
		$GLOBALS['dmbc_test_state']['posts']    = array( 101, 102, 103 );
		$this->set_post_meta(
			102,
			'um_content_restriction',
			array(
				'_um_custom_access_settings' => true,
				'_um_accessible'             => 2,
				'_um_access_roles'           => array( 'um_member' => 1 ),
			)
		);
		$query = $this->create_events_query(
			true,
			true,
			false,
			array(
				'post_type'      => 'tribe_events',
				'posts_per_page' => 10,
				'orderby'        => 'date',
			)
		);

		Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );

		$this->assertSame(
			array(
				'post_type'      => 'tribe_events',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'dmbc-recursive' => true,
				'nopaging'       => true,
				'fields'         => 'ids',
			),
			$GLOBALS['dmbc_test_state']['last_get_posts_args']
		);
		$this->assertSame( array( 102 ), $query->get( 'post__not_in', array() ) );
		$this->assertEmpty( $query->get( 'dmbc-recursive' ) );
	}

	/**
	 * The events page is checked, but unrestricted posts do not modify the query.
	 *
	 * @covers \DmbcTools\Plugin::dmbc_exclude_restricted_events_from_list
	 */
	public function test_exclude_restricted_events_from_list_checks_events_page_without_empty_exclusion(): void {
		$GLOBALS['dmbc_test_state']['is_admin'] = false;
		$GLOBALS['dmbc_test_state']['posts']    = array( 201, 202 );
		$query                                  = $this->create_events_query(
			true,
			false,
			true,
			array( 'pagename' => 'events' )
		);

		Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );

		$this->assertSame(
			array(
				'pagename'       => 'events',
				'dmbc-recursive' => true,
				'posts_per_page' => -1,
				'nopaging'       => true,
				'fields'         => 'ids',
			),
			$GLOBALS['dmbc_test_state']['last_get_posts_args']
		);
		$this->assertSame( array(), $query->get( 'post__not_in', array() ) );
		$this->assertEmpty( $query->get( 'dmbc-recursive' ) );
	}

	public function test_exclude_restricted_events_lookup_disables_inherited_pagination(): void {
		$GLOBALS['dmbc_test_state']['is_admin'] = false;
		$GLOBALS['dmbc_test_state']['posts'] = array( 101, 102 );
		$this->set_post_meta(
			102,
			'um_content_restriction',
			array(
				'_um_custom_access_settings' => true,
				'_um_accessible'             => 1,
			)
		);
		$GLOBALS['dmbc_test_state']['logged_in'] = false;
		$query = $this->create_events_query(
			true,
			true,
			false,
			array(
				'post_type'      => 'tribe_events',
				'posts_per_page' => 10,
				'nopaging'       => false,
				'paged'          => 3,
				'offset'         => 20,
			)
		);

		Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );

		$args = $GLOBALS['dmbc_test_state']['last_get_posts_args'];
		$this->assertSame( -1, $args['posts_per_page'] );
		$this->assertTrue( $args['nopaging'] );
		$this->assertFalse( $query->get( 'nopaging' ) );
		$this->assertSame( 10, $query->get( 'posts_per_page' ) );
		$this->assertSame( 3, $query->get( 'paged' ) );
		$this->assertSame( 20, $query->get( 'offset' ) );
		$this->assertSame( array( 102 ), $query->get( 'post__not_in' ) );
	}

	/**
	 * Post restrictions are checked directly against all of the current user's roles.
	 *
	 * @param array $user_groups Groups the user belongs to.
	 * @param array $restriction Stored UM content restriction metadata.
	 * @param array $excluded_ids Expected excluded post IDs.
	 * @param bool  $logged_in Whether the current user is logged in.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'event_access_group_scenarios' )]
	public function test_exclude_restricted_events_from_list_honors_group_access(
		array $user_groups,
		array $restriction,
		array $excluded_ids,
		bool $logged_in = true
	): void {
		$GLOBALS['dmbc_test_state']['is_admin']  = false;
		$GLOBALS['dmbc_test_state']['posts']     = array( 301, 302 );
		$GLOBALS['dmbc_test_state']['logged_in'] = $logged_in;

		$GLOBALS['dmbc_test_state']['current_user']->roles = $user_groups;
		$this->set_post_meta( 302, 'um_content_restriction', $restriction );
		$query = $this->create_events_query( true, true, false );

		Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );

		$this->assertSame( array(), $GLOBALS['dmbc_test_state']['um_post_access_calls'] );
		$this->assertSame(
			$excluded_ids,
			$query->get( 'post__not_in', array() )
		);
		$this->assertEmpty( $query->get( 'dmbc-recursive' ) );
	}

	/**
	 * Post 301 has no restriction metadata; post 302 uses the supplied settings.
	 *
	 * @return array Group-membership scenarios and their expected exclusions.
	 */
	public static function event_access_group_scenarios(): array {
		return array(
			'no restrictions allows every post' => array(
				array(),
				array(),
				array(),
			),
			'no allowed group membership excludes the restricted post' => array(
				array( 'um_guest' ),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 2,
					'_um_access_roles'           => array(
		'um_member' => 1,
		'um_board' => 1
				),
				),
				array( 302 ),
			),
			'allowed group membership allows the restricted post' => array(
				array( 'um_member' ),
				array(
					'_um_custom_access_settings' => '1',
					'_um_accessible'             => '2',
					'_um_access_roles'           => array(
		'um_member' => '1',
		'um_board' => '1'
				),
				),
				array(),
			),
			'multiple memberships with one allowed group allows the restricted post' => array(
				array( 'um_guest', 'um_member', 'um_volunteer' ),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 2,
					'_um_access_roles'           => array(
		'um_member' => 1,
		'um_board' => 1
				),
				),
				array(),
			),
			'disabled restrictions ignore stored roles' => array(
				array( 'um_guest' ),
				array(
					'_um_custom_access_settings' => false,
					'_um_accessible'             => 2,
					'_um_access_roles'           => array( 'um_member' => 1 ),
				),
				array(),
			),
			'everyone can access despite stored roles' => array(
				array(),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 0,
					'_um_access_roles'           => array( 'um_member' => 1 ),
				),
				array(),
				false,
			),
			'logged out users cannot access members only posts' => array(
				array(),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 2,
					'_um_access_roles'           => array( 'um_member' => 1 ),
				),
				array( 302 ),
				false,
			),
			'logged in users cannot access logged out only posts' => array(
				array( 'um_member' ),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 1,
				),
				array( ),
			),
			'logged out users can access logged out only posts' => array(
				array(),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 1,
				),
				array( 302),
				false,
			),
			'logged in users can access posts with no selected roles' => array(
				array( 'um_member' ),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 2,
				),
				array(),
			),
			'unselected roles do not grant access' => array(
				array( 'um_guest' ),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 2,
					'_um_access_roles'           => array(
		'um_guest' => 0,
		'um_member' => 1
				),
				),
				array( 302 ),
			),
			'all unselected roles allow any logged in user' => array(
				array( 'um_guest' ),
				array(
					'_um_custom_access_settings' => true,
					'_um_accessible'             => 2,
					'_um_access_roles'           => array( 'um_member' => 0 ),
				),
				array(),
			),
		);
	}

	/**
	 * Admin and recursive queries are left untouched.
	 *
	 * @covers \DmbcTools\Plugin::dmbc_exclude_restricted_events_from_list
	 */
	public function test_exclude_restricted_events_from_list_skips_admin_and_recursive_queries(): void {
		$cases = array(
			array( true, array() ),
			array( false, array( 'dmbc-recursive' => true ) ),
		);

		foreach ( $cases as [ $is_admin, $query_vars ] ) {
			$GLOBALS['dmbc_test_state']['is_admin'] = $is_admin;
			$query                                = $this->create_events_query( true, true, false, $query_vars );

			Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );

			$this->assertSame( array(), $GLOBALS['dmbc_test_state']['last_get_posts_args'] );
			$this->assertSame( array(), $query->set_values );
		}
	}

	public function test_exclude_restricted_events_from_list_does_not_process_the_same_query_twice(): void {
		$GLOBALS['dmbc_test_state']['is_admin'] = false;
		$query                                = $this->create_events_query( true, true, false );

		Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );
		$this->assertEmpty( $query->get( 'dmbc-recursive' ) );

		$GLOBALS['dmbc_test_state']['last_get_posts_args'] = array();
		Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );

		$this->assertSame( array(), $GLOBALS['dmbc_test_state']['last_get_posts_args'] );
	}

	public function test_exclude_restricted_events_rechecks_reused_query_with_new_arguments(): void {
		$GLOBALS['dmbc_test_state']['is_admin'] = false;
		$GLOBALS['dmbc_test_state']['posts'] = array( 101 );
		$GLOBALS['dmbc_test_state']['logged_in'] = false;
		$query = $this->create_events_query( true, true, false, array( 'post_type' => 'tribe_events' ) );

		Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );

		$this->set_post_meta(
			102,
			'um_content_restriction',
			array(
				'_um_custom_access_settings' => true,
				'_um_accessible'             => 1,
			)
		);
		$GLOBALS['dmbc_test_state']['posts'] = array( 102 );
		$GLOBALS['dmbc_test_state']['last_get_posts_args'] = array();
		$query->query_vars = array( 'post_type' => 'tribe_events', 'paged' => 2 );

		Plugin::instance()->dmbc_exclude_restricted_events_from_list( $query );

		$this->assertSame( 2, $GLOBALS['dmbc_test_state']['last_get_posts_args']['paged'] );
		$this->assertSame( array( 102 ), $query->get( 'post__not_in' ) );
		$this->assertEmpty( $query->get( 'dmbc-recursive' ) );
	}

	/**
	 * Create a WP_Query stand-in with configurable main-query and endpoint checks.
	 *
	 * @param bool  $is_main_query Whether this is the main query.
	 * @param bool  $is_archive Whether this is the events archive.
	 * @param bool  $is_events_page Whether this is the events page.
	 * @param array $query_vars Query variables to expose.
	 */
	private function create_events_query(
		bool $is_main_query,
		bool $is_archive,
		bool $is_events_page,
		array $query_vars = array()
	): WP_Query {
		return new class( $is_main_query, $is_archive, $is_events_page, $query_vars ) extends WP_Query {
			public array $set_values = array();

			public function __construct(
				private bool $main_query,
				private bool $events_archive,
				private bool $events_page,
				public array $query_vars
			) {
			}

			public function is_main_query(): bool {
				return $this->main_query;
			}

			public function is_post_type_archive( string $post_type = '' ): bool {
				return 'tribe_events' === $post_type && $this->events_archive;
			}

			public function is_page( string $page = '' ): bool {
				return 'events' === $page && $this->events_page;
			}

			public function set( $key, $value ): void {
				parent::set( $key, $value );
				$this->set_values[ $key ] = $value;
			}
		};
	}

	/**
	 * Legacy capability cleanup removes stale caps from roles and users and unregisters the old menu type.
	 *
	 * @covers \DmbcTools\Plugin::unregister_old_post_types
	 */
	public function test_unregister_old_post_types_removes_legacy_caps_and_unregisters_post_type(): void {
		$GLOBALS['dmbc_test_state']['registered_post_types']['rehearsal-notes'] = array();
		$GLOBALS['dmbc_test_state']['menu_pages']['rehearsal-notes'] = array( 'slug' => 'rehearsal-notes' );
		$GLOBALS['dmbc_test_state']['roles']['editor'] = array(
			'view-song-lists' => true,
			'edit_song_list'  => true,
		);
		$GLOBALS['dmbc_test_state']['users'][] = new WP_User( 7, array(
		'caps' => array(
		'view-song-lists' => true,
		'edit_song_list' => true
		) ) );

		Plugin::instance()->unregister_old_post_types();

		$this->assertArrayNotHasKey( 'rehearsal-notes', $GLOBALS['dmbc_test_state']['registered_post_types'] );
		$this->assertArrayNotHasKey( 'rehearsal-notes', $GLOBALS['dmbc_test_state']['menu_pages'] );
		$this->assertArrayNotHasKey( 'view-song-lists', $GLOBALS['dmbc_test_state']['roles']['editor'] );
		$this->assertArrayNotHasKey( 'edit_song_list', $GLOBALS['dmbc_test_state']['roles']['editor'] );
		$this->assertArrayNotHasKey( 'view-song-lists', $GLOBALS['dmbc_test_state']['users'][0]->caps );
		$this->assertArrayNotHasKey( 'edit_song_list', $GLOBALS['dmbc_test_state']['users'][0]->caps );
	}

	/**
	 * Method register_songlist_type() does not re-register the post type when it already exists.
	 *
	 * @covers \DmbcTools\Plugin::register_songlist_type
	 */
	public function test_register_songlist_type_skips_when_already_registered(): void {
		$plugin = Plugin::instance();
		$this->set_existing_post_types( array( 'dmbc-songlist' ) );

		$plugin->register_songlist_type();

		$this->assertArrayNotHasKey( 'dmbc-songlist', $GLOBALS['dmbc_test_state']['registered_post_types'] );
	}

	/**
	 * Member updates are registered as a private custom post type.
	 *
	 * @covers \DmbcTools\Plugin::register_member_update_type
	 */
	public function test_register_member_update_type_registers_the_custom_post_type(): void {
		$plugin = Plugin::instance();
		$this->set_existing_post_types( array() );

		$plugin->register_member_update_type();

		$registered = $GLOBALS['dmbc_test_state']['registered_post_types'];
		$this->assertArrayHasKey( Plugin::MEMBER_UPDATE_POST_TYPE, $registered );
		$this->assertSame( 'Member Updates', $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['labels']['name'] );
		$this->assertTrue( $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['public'] );
		$this->assertTrue( $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['show_ui'] );
		$this->assertFalse( $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['show_in_menu'] );
		$this->assertTrue( $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['has_archive'] );
		$this->assertSame( array( 'slug' => 'member-updates' ), $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['rewrite'] );
		$this->assertSame( Plugin::CAP_EDIT_MEMBER_UPDATES, $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['capabilities']['edit_post'] );
		$this->assertSame( Plugin::CAP_EDIT_MEMBER_UPDATES, $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['capabilities']['edit_published_posts'] );
		$this->assertSame( Plugin::CAP_EDIT_MEMBER_UPDATES, $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['capabilities']['edit_others_posts'] );
		$this->assertSame( Plugin::CAP_EDIT_MEMBER_UPDATES, $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['capabilities']['create_posts'] );
	}

	/**
	 * Song-list block templates are loaded from Gutenberg HTML template files.
	 *
	 * @covers \DmbcTools\Plugin::register_songlist_templates
	 */
	public function test_register_songlist_templates_loads_html_templates_for_canonical_slug(): void {
		$templates = Plugin::instance()->register_songlist_templates( array(), array( 'slug__in' => array( 'single-dmbc-songlist' ) ), 'wp_template' );

		$this->assertCount( 1, $templates );
		$this->assertSame( 'single-dmbc-songlist', $templates[0]->slug );
		$this->assertSame( 'Single Songlist', $templates[0]->title );
		$this->assertStringContainsString( '[dmbc_songlist]', $templates[0]->content );
	}

	/**
	 * Song-list templates tolerate theme-qualified lookup keys.
	 *
	 * @covers \DmbcTools\Plugin::register_songlist_templates
	 */
	public function test_register_songlist_templates_loads_html_templates_for_theme_qualified_slug(): void {
		$templates = Plugin::instance()->register_songlist_templates( array(), array( 'slug__in' => array( 'dmbc-tools/single-songlist' ) ), 'wp_template' );

		$this->assertCount( 1, $templates );
		$this->assertSame( 'single-songlist', $templates[0]->slug );
		$this->assertSame( 'dmbc-tools//single-songlist', $templates[0]->id );
	}

	/**
	 * Member-update block templates are loaded from Gutenberg HTML template files.
	 *
	 * @covers \DmbcTools\Plugin::register_member_update_templates
	 */
	public function test_register_member_update_templates_loads_html_templates_for_canonical_slug(): void {
		$templates = Plugin::instance()->register_member_update_templates( array(), array( 'slug__in' => array( 'single-dmbc-member-updates' ) ), 'wp_template' );

		$this->assertCount( 1, $templates );
		$this->assertSame( 'single-dmbc-member-updates', $templates[0]->slug );
		$this->assertSame( 'Single Member Update', $templates[0]->title );
		$this->assertStringContainsString( '<main class="wp-block-group dmbc-member-update-container">', $templates[0]->content );
	}

	/**
	 * Member-update templates tolerate theme-qualified lookup keys.
	 *
	 * @covers \DmbcTools\Plugin::register_member_update_templates
	 */
	public function test_register_member_update_templates_loads_html_templates_for_theme_qualified_slugs(): void {
		$single_template = Plugin::instance()->register_member_update_templates( array(), array( 'slug__in' => array( 'dmbc-tools/single-member-update' ) ), 'wp_template' );
		$archive_template = Plugin::instance()->register_member_update_templates( array(), array( 'slug__in' => array( 'dmbc-tools/archive-member-update' ) ), 'wp_template' );

		$this->assertCount( 1, $single_template );
		$this->assertSame( 'single-member-update', $single_template[0]->slug );
		$this->assertSame( 'dmbc-tools//single-member-update', $single_template[0]->id );
		$this->assertStringContainsString( '<main class="wp-block-group dmbc-member-update-container">', $single_template[0]->content );

		$this->assertCount( 1, $archive_template );
		$this->assertSame( 'archive-member-update', $archive_template[0]->slug );
		$this->assertSame( 'dmbc-tools//archive-member-update', $archive_template[0]->id );
		$this->assertStringContainsString( '<main class="wp-block-group dmbc-member-update-archive">', $archive_template[0]->content );
	}

	/**
	 * Member-update layouts resolve header and footer parts from the active theme.
	 *
	 * @covers \DmbcTools\Plugin::register_member_update_templates
	 */
	public function test_member_update_templates_use_active_theme_header_and_footer(): void {
		foreach ( array( 'single-dmbc-member-updates', 'archive-dmbc-member-updates', 'single-member-update', 'archive-member-update' ) as $slug ) {
			$templates = Plugin::instance()->register_member_update_templates( array(), array( 'slug__in' => array( $slug ) ), 'wp_template' );

			$this->assertCount( 1, $templates );
			$this->assertSame( get_stylesheet(), $templates[0]->theme );
			$this->assertStringContainsString( '<!-- wp:template-part {"slug":"header"} /-->', $templates[0]->content );
			$this->assertStringContainsString( '<!-- wp:template-part {"slug":"footer"} /-->', $templates[0]->content );
			$this->assertStringNotContainsString( '"theme":"dmbc-tools"', $templates[0]->content );
		}
	}

	/**
	 * Members can manage updates but do not receive song-list editing access.
	 *
	 * @covers \DmbcTools\Plugin::add_songlist_capabilities
	 */
	public function test_um_member_role_receives_only_member_update_management_capabilities(): void {
		$this->define_role( 'um_member', array( Plugin::CAP_EDIT_MEMBER_UPDATES => true ) );

		Plugin::instance()->add_songlist_capabilities();

		$this->assertTrue( $this->role_has_cap( 'um_member', Plugin::CAP_EDIT_MEMBER_UPDATES ) );
		$this->assertTrue( $this->role_has_cap( 'um_member', Plugin::CAP_VIEW_MEMBER_UPDATES ) );
		$this->assertFalse( $this->role_has_cap( 'um_member', Plugin::CAP_EDIT_SONGLIST ) );
	}

	/**
	 * Admin initialization refreshes role capabilities before admin screen permission checks.
	 *
	 * @covers \DmbcTools\Plugin::run
	 */
	public function test_run_registers_admin_capability_refresh(): void {
		$plugin = Plugin::instance();

		$plugin->run();

		$this->assertContains( array( $plugin, 'handle_admin_init' ), $GLOBALS['dmbc_test_state']['actions']['admin_init'] );
	}

	/**
	 * Runtime hook registration wires plugin callbacks without flushing rewrite rules on every request.
	 *
	 * @covers \DmbcTools\Plugin::run
	 */
	public function test_run_registers_core_hooks_without_flushing_rewrite_rules(): void {
		$plugin = Plugin::instance();

		$plugin->run();

		$this->assertContains( array( $plugin, 'initialize' ), $GLOBALS['dmbc_test_state']['actions']['init'] );
		$this->assertContains( array( $plugin, 'register_admin' ), $GLOBALS['dmbc_test_state']['actions']['admin_menu'] );
		$this->assertContains( array( $plugin, 'send_member_update_email_on_save' ), $GLOBALS['dmbc_test_state']['actions'][ 'save_post_' . Plugin::MEMBER_UPDATE_POST_TYPE ] );
		$this->assertArrayNotHasKey( Plugin::MEMBER_UPDATE_CRON_HOOK, $GLOBALS['dmbc_test_state']['actions'] );
		$this->assertContains( array( $plugin, 'register_deluxe_cc_notification_route' ), $GLOBALS['dmbc_test_state']['actions']['rest_api_init'] );
		$rest_callbacks = array_map( static fn( $callback ) => is_array( $callback ) ? $callback[1] : $callback, $GLOBALS['dmbc_test_state']['actions']['rest_api_init'] );
		$this->assertContains( 'register_routes', $rest_callbacks );
		$this->assertSame( array( $plugin, 'render_songlist_shortcode' ), $GLOBALS['dmbc_test_state']['shortcodes']['dmbc_songlist'] );
		foreach ( array( 'admin_post_dmbc_songlist_email_zip', 'admin_post_nopriv_dmbc_songlist_email_zip' ) as $hook ) {
			$this->assertContains( array( \DmbcTools\SongListZip::class, 'redirect_email_download' ), $GLOBALS['dmbc_test_state']['actions'][ $hook ] );
		}
		$this->assertSame( 0, $GLOBALS['dmbc_test_state']['flush_rewrite_rules_calls'] );
	}

	/**
	 * Activation registers both archive routes before flushing rewrite rules.
	 *
	 * @covers \DmbcTools\Plugin::run
	 * @covers \DmbcTools\Plugin::activate
	 */
	public function test_activation_hook_registers_post_types_before_flushing_rewrite_rules(): void {
		$plugin = Plugin::instance();
		$plugin->run();
		$file = dirname( __DIR__ ) . '/dmbc-tools.php';
		$callback = $GLOBALS['dmbc_test_state']['activation_hooks'][ $file ];
		$this->assertSame( array( $plugin, 'activate' ), $callback );
		$callback();

		$this->assertSame( 1, $GLOBALS['dmbc_test_state']['flush_rewrite_rules_calls'] );
		$registered = $GLOBALS['dmbc_test_state']['post_types_at_rewrite_flush'];
		$this->assertTrue( $registered[ Plugin::SONGLIST_POST_TYPE ]['has_archive'] );
		$this->assertSame( 'songlists', $registered[ Plugin::SONGLIST_POST_TYPE ]['rewrite']['slug'] );
		$this->assertTrue( $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['has_archive'] );
		$this->assertSame( 'member-updates', $registered[ Plugin::MEMBER_UPDATE_POST_TYPE ]['rewrite']['slug'] );
	}

	/**
	 * Song-list shortcode renders the current song-list article for block templates.
	 *
	 * @covers \DmbcTools\Plugin::render_songlist_shortcode
	 * @covers \DmbcTools\Plugin::render_songlist_post
	 */
	public function test_render_songlist_shortcode_renders_current_songlist_article(): void {
		$post             = new WP_Post( 207 );
		$post->post_type  = Plugin::SONGLIST_POST_TYPE;
		$post->post_title = 'October Rehearsal';

		$GLOBALS['dmbc_test_state']['posts'][207] = $post;
		$GLOBALS['dmbc_test_state']['current_post_id'] = 207;
		$GLOBALS['dmbc_test_state']['current_post_type'] = Plugin::SONGLIST_POST_TYPE;

		$this->set_post_meta( 207, Plugin::PERFORMANCE_DATE_META_KEY, '2026-10-04' );
		$this->set_post_meta(
			207,
			Plugin::SONGS_META_KEY,
			array(
				array(
					'type'  => 'song',
					'value' => 'Deasfinado (Slightly Out of Time)',
				),
				array(
					'type'  => 'note',
					'value' => 'Bring chart copies',
				),
			)
		);
		$this->set_post_meta( 207, Plugin::NOTES_META_KEY, 'Review the bridge.' );

		$html = Plugin::instance()->render_songlist_shortcode();

		$this->assertStringContainsString( 'id="post-207"', $html );
		$this->assertStringContainsString( 'dmbc-songlist-article', $html );
		$this->assertStringContainsString( 'October Rehearsal', $html );
		$this->assertStringContainsString( 'datetime="2026-10-04"', $html );
		$this->assertStringContainsString( 'Deasfinado (Slightly Out of Time)', $html );
		$this->assertStringContainsString( 'Bring chart copies', $html );
		$this->assertStringContainsString( 'Review the bridge.', $html );
	}

	/**
	 * Song-list shortcode renders every file in a song folder for members.
	 *
	 * @covers \DmbcTools\Plugin::render_songlist_shortcode
	 * @covers \DmbcTools\Plugin::render_songlist_post
	 */
	public function test_render_songlist_shortcode_renders_all_song_folder_files_for_um_member(): void {
		$library = $this->create_temp_directory();
		$this->make_directory_tree(
			$library,
			array(
				'Deasfinado (Slightly Out of Time)' => array(
					'Tracks' => array(),
				),
			)
		);
		file_put_contents( $library . '/Deasfinado (Slightly Out of Time)/01-chart.pdf', 'test' );
		file_put_contents( $library . '/Deasfinado (Slightly Out of Time)/02-learning-track.mp3', 'test' );
		file_put_contents( $library . '/Deasfinado (Slightly Out of Time)/Tracks/03-tenor.mp3', 'test' );

		$post             = new WP_Post( 208 );
		$post->post_type  = Plugin::SONGLIST_POST_TYPE;
		$post->post_title = 'Member Rehearsal';

		$GLOBALS['dmbc_test_state']['posts'][208]        = $post;
		$GLOBALS['dmbc_test_state']['current_post_id']   = 208;
		$GLOBALS['dmbc_test_state']['current_post_type'] = Plugin::SONGLIST_POST_TYPE;
		$GLOBALS['dmbc_test_state']['current_user']      = new WP_User( 42, array( 'roles' => array( 'um_member' ) ) );
		$GLOBALS['dmbc_test_state']['logged_in']         = true;

		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );
		$this->set_post_meta(
			208,
			Plugin::SONGS_META_KEY,
			array(
				array(
					'type'  => 'song',
					'value' => 'Deasfinado (Slightly Out of Time)',
				),
			)
		);

		$html = Plugin::instance()->render_songlist_shortcode();

		$this->assertStringContainsString( 'dmbc-songlist-song-details', $html );
		$this->assertStringContainsString( '01-chart.pdf', $html );
		$this->assertStringContainsString( '02-learning-track.mp3', $html );
		$this->assertStringContainsString( '03-tenor.mp3', $html );
		$this->assertStringNotContainsString( 'dmbc-songlist-playlist-download', $html );
		$this->assertSame(
			1,
			preg_match( '/href="([^"]+)"[^>]*>Open song folder<\/a>/', $html, $folder_link )
		);
		$this->assertStringEndsWith( '/', $folder_link[1] );
		$this->assertFalse( str_ends_with( $folder_link[1], '//' ) );
	}

	public function test_songlist_sort_control_uses_song_names_and_preserves_saved_order(): void {
		$this->set_post_meta(
			209,
			Plugin::SONGS_META_KEY,
			array(
				array( 'type' => 'note', 'value' => 'Before Zebra' ),
				array( 'type' => 'song', 'value' => 'Archived Music/Zebra & Co' ),
				array( 'type' => 'song', 'value' => 'Christmas/Alpha' ),
			)
		);
		$html = Plugin::render_songlist_post( 209 );
		$this->assertStringContainsString( 'class="dmbc-songlist-sort" hidden', $html );
		$this->assertStringContainsString( 'class="dmbc-songlist-sort-toggle"', $html );
		$this->assertStringContainsString( 'data-song-name="Zebra &amp; Co"', $html );
		$this->assertStringContainsString( 'data-song-name="Alpha"', $html );
		$this->assertLessThan( strpos( $html, 'data-song-name="Alpha"' ), strpos( $html, 'data-song-name="Zebra &amp; Co"' ) );

		$this->set_post_meta( 209, Plugin::SONGS_META_KEY, array( array( 'type' => 'song', 'value' => 'Only Song' ) ) );
		$this->assertStringNotContainsString( 'dmbc-songlist-sort-toggle', Plugin::render_songlist_post( 209 ) );
		}
		
	public function test_songlist_filters_links_and_playlist_without_changing_shared_playlist(): void {
		$library = $this->create_temp_directory();
		$this->make_directory_tree( $library, array( 'Lead Me Home' => array( 'Baritone' => array() ) ) );
		foreach ( array(
			'Lead Me Home - Tenor.mp3',
			'Lead Me Home - Lead.mp3',
			'Lead Me Home - Bari.mp3',
			'Lead Me Home - No Bass.mp3',
			'Lead Me Home - Bass missing.mp3',
			'Lead Me Home - Bass.mp3',
			'Lead Me Home - Bassoon.mp3',
			'Lead Me Home - Full Mix.mp3',
			'Lead Me Home.pdf',
			'Baritone/guide.mp3',
		) as $file ) {
			file_put_contents( $library . '/Lead Me Home/' . $file, 'test' );
		}
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );
		$this->set_post_meta( 208, Plugin::SONGS_META_KEY, array( array( 'type' => 'song', 'value' => 'Lead Me Home' ) ) );
		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User( 42, array( 'roles' => array( 'um_member' ) ) );
		$GLOBALS['dmbc_test_state']['user_meta'][42]['voice_part'] = 'bass';

		$html = Plugin::render_songlist_post( 208 );
		$this->assertStringContainsString( 'Lead Me Home - Bass.mp3', $html );
		$this->assertStringNotContainsString( 'Lead Me Home - No Bass.mp3', $html );
		$this->assertStringNotContainsString( 'Lead Me Home - Bass missing.mp3', $html );
		$this->assertStringNotContainsString( 'Lead Me Home - Bassoon.mp3', $html );
		$this->assertStringNotContainsString( 'Lead Me Home - Lead.mp3', $html );
		$this->assertStringNotContainsString( 'Lead Me Home - Full Mix.mp3', $html );
		$this->assertStringContainsString( 'Lead Me Home.pdf', $html );
		$this->assertStringNotContainsString( 'Open song folder', $html );
		$this->assertStringContainsString( 'action=dmbc_songlist_zip', $html );
		$this->assertStringContainsString( 'songlist_id=208', $html );
		$this->assertStringNotContainsString( 'disabled', $html );
		$this->assertCount( 9, $this->get_stored_post_meta( 208, Plugin::PLAYLIST_META_KEY ) );
		$this->assertStringNotContainsString( 'dmbc-songlist-playlist-download', $html );
		$this->assertCount( 1, SongListPlaylist::get_or_update_playlist(
			208,
			array( array( 'type' => 'song', 'value' => 'Lead Me Home' ) )
		) );

		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User( 43, array( 'roles' => array( 'um_member' ) ) );
		$GLOBALS['dmbc_test_state']['user_meta'][43]['voice_part'] = 'bari';
		$html = Plugin::render_songlist_post( 208 );
		$this->assertStringContainsString( 'Lead Me Home - Bari.mp3', $html );
		$this->assertStringContainsString( 'guide.mp3', $html );
		$this->assertStringNotContainsString( 'Lead Me Home - Bass.mp3', $html );
		$this->assertCount( 9, $this->get_stored_post_meta( 208, Plugin::PLAYLIST_META_KEY ) );

		$GLOBALS['dmbc_test_state']['user_meta'][43]['voice_part'] = 'Lead';
		$html = Plugin::render_songlist_post( 208 );
		$this->assertStringContainsString( 'Lead Me Home - Lead.mp3', $html );
		$this->assertStringNotContainsString( 'Lead Me Home - Tenor.mp3', $html );
		$this->assertStringNotContainsString( 'Lead Me Home - Full Mix.mp3', $html );
		$this->assertStringContainsString( 'Lead Me Home.pdf', $html );

		$GLOBALS['dmbc_test_state']['user_meta'][43]['voice_part'] = '';
		$html = Plugin::render_songlist_post( 208 );
		$this->assertStringContainsString( 'Lead Me Home - Tenor.mp3', $html );
		$this->assertStringContainsString( 'Lead Me Home - Full Mix.mp3', $html );
		$this->assertStringContainsString( 'Lead Me Home.pdf', $html );
		$this->assertStringContainsString( 'Open song folder', $html );
		$this->assertStringContainsString( 'type="button" disabled', $html );
		$this->assertStringNotContainsString( 'action=dmbc_songlist_zip', $html );
		$this->assertCount( 9, SongListPlaylist::get_or_update_playlist(
			208,
			array( array( 'type' => 'song', 'value' => 'Lead Me Home' ) )
		) );

		$this->set_current_user_can( false );
		$html = Plugin::render_songlist_post( 208 );
		$this->assertStringContainsString( 'Open song folder', $html );
		$this->assertStringContainsString( 'You do not have permission to download this song list.', $html );
		$this->assertStringNotContainsString( 'action=dmbc_songlist_zip', $html );
	}

	public function test_song_without_matching_part_has_no_folder_link(): void {
		$library = $this->create_temp_directory();
		$this->make_directory_tree( $library, array( 'Caroline' => array() ) );
		file_put_contents( $library . '/Caroline/Caroline - Tenor.mp3', 'test' );
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );
		$this->set_post_meta( 209, Plugin::SONGS_META_KEY, array( array( 'type' => 'song', 'value' => 'Caroline' ) ) );
		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User( 42, array( 'roles' => array( 'um_member' ) ) );
		$GLOBALS['dmbc_test_state']['user_meta'][42]['voice_part'] = 'Bass';

		$html = Plugin::render_songlist_post( 209 );
		$this->assertStringContainsString( 'Caroline', $html );
		$this->assertStringNotContainsString( 'Caroline - Tenor.mp3', $html );
		$this->assertStringNotContainsString( 'href=', $html );
	}

	public function test_songlist_always_shows_pdfs_even_in_another_parts_folder(): void {
		$library = $this->create_temp_directory();
		$this->make_directory_tree( $library, array( 'Caroline' => array( 'Baritone' => array() ) ) );
		foreach ( array( 'Caroline - Tenor.mp3', 'Caroline - Baritone.pdf', 'Caroline.pdf.txt', 'Baritone/chart.PDF' ) as $file ) {
			file_put_contents( $library . '/Caroline/' . $file, 'test' );
		}
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );
		$this->set_post_meta( 210, Plugin::SONGS_META_KEY, array( array( 'type' => 'song', 'value' => 'Caroline' ) ) );
		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User( 42, array( 'roles' => array( 'um_member' ) ) );
		$GLOBALS['dmbc_test_state']['user_meta'][42]['voice_part'] = 'Bass';

		$html = Plugin::render_songlist_post( 210 );
		$this->assertStringContainsString( 'Caroline - Baritone.pdf', $html );
		$this->assertStringContainsString( 'chart.PDF', $html );
		$this->assertStringNotContainsString( 'Caroline - Tenor.mp3', $html );
		$this->assertStringNotContainsString( 'Caroline.pdf.txt', $html );
		$this->assertStringNotContainsString( 'data-playlist-paths=', $html );
		$this->assertStringContainsString( 'No MP3 files match your vocal part.', $html );
		$this->assertCount( 1, $this->get_stored_post_meta( 210, Plugin::PLAYLIST_META_KEY ) );
	}

	/**
	 * Song-list shortcode stays empty outside song-list posts.
	 *
	 * @covers \DmbcTools\Plugin::render_songlist_shortcode
	 */
	public function test_render_songlist_shortcode_returns_empty_string_for_non_songlist_context(): void {
		$GLOBALS['dmbc_test_state']['current_post_id'] = 301;
		$GLOBALS['dmbc_test_state']['current_post_type'] = 'post';

		$this->assertSame( '', Plugin::instance()->render_songlist_shortcode() );
	}

	/**
	 * Initialization registers core plugin objects without flushing rewrite rules on every request.
	 *
	 * @covers \DmbcTools\Plugin::initialize
	 */
	public function test_initialize_registers_content_and_runtime_hooks_without_flushing_rewrite_rules(): void {
		$plugin = Plugin::instance();
		$GLOBALS['dmbc_test_state']['cron_events'][ Plugin::MEMBER_UPDATE_CRON_HOOK ] = array( 'recurrence' => 'daily' );

		$plugin->initialize();

		$this->assertArrayHasKey( Plugin::SONGLIST_POST_TYPE, $GLOBALS['dmbc_test_state']['registered_post_types'] );
		$this->assertArrayHasKey( Plugin::MEMBER_UPDATE_POST_TYPE, $GLOBALS['dmbc_test_state']['registered_post_types'] );
		$this->assertSame( Plugin::VERSION, get_option( Plugin::OPTION_VERSION ) );
		$this->assertArrayNotHasKey( Plugin::MEMBER_UPDATE_CRON_HOOK, $GLOBALS['dmbc_test_state']['cron_events'] );
		$this->assertContains( array( $plugin, 'order_songlist_archive_query' ), $GLOBALS['dmbc_test_state']['actions']['pre_get_posts'] );
		$this->assertSame( '1', $GLOBALS['dmbc_test_state']['rewrite_tags']['%dmbc_learning_tracks%']['regex'] );
		$this->assertSame( '([^&]+)', $GLOBALS['dmbc_test_state']['rewrite_tags']['%dmbc_learning_tracks_path%']['regex'] );
		$this->assertSame(
			array(
				'query' => 'index.php?dmbc_learning_tracks=1&dmbc_learning_tracks_path=$matches[1]',
				'after' => 'top',
			),
			$GLOBALS['dmbc_test_state']['rewrite_rules']['^learning-tracks/?(.*)$']
		);
		$this->assertSame( 0, $GLOBALS['dmbc_test_state']['flush_rewrite_rules_calls'] );
	}

	/**
	 * The user capabilities dashboard widget is registered with the expected callback.
	 *
	 * @covers \DmbcTools\Plugin::register_user_capabilities_dashboard_widget
	 */
	public function test_register_user_capabilities_dashboard_widget_registers_widget(): void {
		$plugin = Plugin::instance();

		$plugin->register_user_capabilities_dashboard_widget();

		$this->assertArrayHasKey( 'wp_user_capabilities_widget', $GLOBALS['dmbc_test_state']['dashboard_widgets'] );
		$this->assertSame( 'Your Current Capabilities', $GLOBALS['dmbc_test_state']['dashboard_widgets']['wp_user_capabilities_widget']['widget_name'] );
		$this->assertSame( array( $plugin, 'render_user_capabilities_widget' ), $GLOBALS['dmbc_test_state']['dashboard_widgets']['wp_user_capabilities_widget']['callback'] );
	}

	/**
	 * The dashboard widget reports when no user is logged in.
	 *
	 * @covers \DmbcTools\Plugin::render_user_capabilities_widget
	 */
	public function test_render_user_capabilities_widget_handles_logged_out_user(): void {
		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User();

		ob_start();
		Plugin::instance()->render_user_capabilities_widget();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'No user logged in.', $html );
	}

	/**
	 * The dashboard widget renders active capabilities and hides disabled caps.
	 *
	 * @covers \DmbcTools\Plugin::render_user_capabilities_widget
	 */
	public function test_render_user_capabilities_widget_lists_active_capabilities(): void {
		$user             = new WP_User( 9 );
		$user->user_login = 'member-one';
		$user->roles      = array( 'test_roles' );
		$user->allcaps    = array(
			Plugin::CAP_VIEW_MEMBER_UPDATES => true,
			'disabled_capability'           => false,
		);
		$GLOBALS['dmbc_test_state']['current_user'] = $user;

		ob_start();
		Plugin::instance()->render_user_capabilities_widget();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'member-one', $html );
		$this->assertStringContainsString( 'test_roles', $html );
		$this->assertStringContainsString( Plugin::CAP_VIEW_MEMBER_UPDATES, $html );
		$this->assertStringNotContainsString( 'disabled_capability', $html );
	}

	/**
	 * Method register_options() adds the plugin's version option with its default value.
	 *
	 * @covers \DmbcTools\Plugin::register_options
	 */
	public function test_register_options_adds_version_option(): void {
		$plugin = Plugin::instance();

		$plugin->register_options();

		$this->assertSame( Plugin::VERSION, get_option( Plugin::OPTION_VERSION ) );
	}

	/**
	 * Method uninstall() preserves plugin data unless cleanup is explicitly enabled.
	 *
	 * @covers \DmbcTools\Plugin::uninstall
     * @runInSeparateProcess
     * @preserveGlobalState disabled
	 */
	public function test_uninstall_preserves_version_option_when_cleanup_is_disabled(): void {
		$this->set_option( Plugin::OPTION_VERSION, '0.1.0' );
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'updates@example.com' );
		$this->set_option( Plugin::OPTION_REMOVE_DATA_ON_UNINSTALL, false );

		if (! \defined( 'WP_UNINSTALL_PLUGIN' )) {
			\define( 'WP_UNINSTALL_PLUGIN', true );
		}
		Plugin::uninstall();

		$this->assertSame( '0.1.0', get_option( Plugin::OPTION_VERSION, false ) );
		$this->assertSame( 'updates@example.com', get_option( Plugin::OPTION_EMAIL_RECIPIENT, false ) );
		$this->assertSame( false, get_option( Plugin::OPTION_REMOVE_DATA_ON_UNINSTALL, false ) );
	}

	/**
	 * Method uninstall() removes plugin options when cleanup is explicitly enabled.
	 *
	 * @covers \DmbcTools\Plugin::uninstall
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
	public function test_uninstall_removes_plugin_options_when_cleanup_is_enabled(): void {
		$this->set_option( Plugin::OPTION_VERSION, '0.1.0' );
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'updates@example.com' );
		$this->set_option( Plugin::OPTION_REMOVE_DATA_ON_UNINSTALL, true );

		if (! \defined( 'WP_UNINSTALL_PLUGIN' )) {
			\define( 'WP_UNINSTALL_PLUGIN', true );
		}
		Plugin::uninstall();

		$this->assertFalse( get_option( Plugin::OPTION_VERSION, false ) );
		$this->assertFalse( get_option( Plugin::OPTION_EMAIL_RECIPIENT, false ) );
		$this->assertFalse( get_option( Plugin::OPTION_REMOVE_DATA_ON_UNINSTALL, false ) );
	}

	/**
	 * Method deactivate() flushes the rewrite rules.
	 *
	 * @covers \DmbcTools\Plugin::deactivate
	 */
	public function test_deactivate_flushes_rewrite_rules(): void {
		$plugin = Plugin::instance();

		$plugin->deactivate();

		$this->assertSame( 1, $GLOBALS['dmbc_test_state']['flush_rewrite_rules_calls'] );
	}

	/**
	 * Legacy member update digest events are cleared on deactivation.
	 *
	 * @covers \DmbcTools\Plugin::deactivate
	 */
	public function test_legacy_member_update_digest_is_cleared_on_deactivation(): void {
		$plugin = Plugin::instance();
		$GLOBALS['dmbc_test_state']['cron_events'][ Plugin::MEMBER_UPDATE_CRON_HOOK ] = array( 'recurrence' => 'daily' );

		$plugin->deactivate();

		$this->assertArrayNotHasKey( Plugin::MEMBER_UPDATE_CRON_HOOK, $GLOBALS['dmbc_test_state']['cron_events'] );
	}

	/**
	 * Published member updates are sent when published and on later published saves, but not drafts.
	 *
	 * @covers \DmbcTools\Plugin::send_member_update_email_on_save
	 */
	public function test_member_update_email_is_sent_on_publish_and_published_edits(): void {
		$update = new \WP_Post( 87 );
		$update->post_type = Plugin::MEMBER_UPDATE_POST_TYPE;
		$update->post_status = 'draft';
		$update->post_title = 'New schedule';
		$update->post_content = '<p>Practice starts at 7.</p>';
		$update->post_modified_gmt = '2026-09-04 12:00:00';
		$GLOBALS['dmbc_test_state']['posts'][87] = $update;
		$GLOBALS['dmbc_test_state']['users'] = array(
			(object) array( 'user_email' => 'member@example.com' ),
		);
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'updates@example.com' );
		$plugin = Plugin::instance();

		$plugin->send_member_update_email_on_save( 87, $update );
		$this->assertCount( 0, $GLOBALS['dmbc_test_state']['mail_calls'] );

		$update->post_status = 'publish';
		$plugin->send_member_update_email_on_save( 87, $update );
		$this->assertCount( 1, $GLOBALS['dmbc_test_state']['mail_calls'] );
		$this->assertNotEmpty( $this->get_stored_post_meta( 87, Plugin::MEMBER_UPDATE_SENT_META_KEY ) );

		$update->post_content = '<p>Practice now starts at 7:30.</p>';
		$update->post_modified_gmt = '2026-09-04 12:30:00';
		$plugin->send_member_update_email_on_save( 87, $update );

		$this->assertCount( 2, $GLOBALS['dmbc_test_state']['mail_calls'] );
		$this->assertStringContainsString( 'Practice now starts at 7:30.', $GLOBALS['dmbc_test_state']['mail_calls'][1]['message'] );
	}

	/**
	 * Updated published member updates are sent once to all member recipients.
	 *
	 * @covers \DmbcTools\Plugin::send_member_update_digest
	 */
	public function test_member_update_digest_emails_updates_and_records_delivery(): void {
		$update                                  = new \WP_Post( 81 );
		$update->post_type                       = Plugin::MEMBER_UPDATE_POST_TYPE;
		$update->post_title                      = 'Schedule change';
		$update->post_content                    = '<p>Practice starts at 7.</p>';
		$update->post_date                        = '2026-09-04 12:00:00';
		$update->post_modified_gmt               = '2026-09-04 12:00:00';
		$GLOBALS['dmbc_test_state']['posts'][81] = $update;
		$GLOBALS['dmbc_test_state']['users']     = array(
			(object) array( 'user_email' => 'member@example.com' ),
			(object) array( 'user_email' => 'member@example.com' ),
		);
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'updates@example.com' );

		Plugin::instance()->send_member_update_digest();

		$this->assertCount( 1, $GLOBALS['dmbc_test_state']['mail_calls'] );
		$this->assertSame( 'updates@example.com', $GLOBALS['dmbc_test_state']['mail_calls'][0]['recipients'] );
		$this->assertSame( array( 'Bcc: member@example.com', 'Content-Type: text/html; charset=UTF-8' ), $GLOBALS['dmbc_test_state']['mail_calls'][0]['headers'] );
		$this->assertStringContainsString( 'Schedule change', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertStringNotContainsString( '.wp-block-paragraph{font-size:20px}', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertStringContainsString( 'class="dmbc-member-email-title"', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertStringContainsString( 'September 4, 2026', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertStringContainsString( '<p>Practice starts at 7.</p>', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertSame( array( 'um_member' ), $GLOBALS['dmbc_test_state']['get_users_calls'][0]['role__in'] );
		$this->assertNotEmpty( $this->get_stored_post_meta( 81, Plugin::MEMBER_UPDATE_SENT_META_KEY ) );

		Plugin::instance()->send_member_update_digest();
		$this->assertCount( 1, $GLOBALS['dmbc_test_state']['mail_calls'] );
	}

	/**
	 * Updates with different audiences are sent only in their selected role's digest.
	 *
	 * @covers \DmbcTools\Plugin::send_member_update_digest
	 */
	public function test_member_update_digest_separates_updates_by_selected_role(): void {
		$member_update = new \WP_Post( 82 );
		$member_update->post_title = 'Member-only update';
		$member_update->post_content = '<p>Member content.</p>';
		$member_update->post_modified_gmt = '2026-09-04 12:00:00';

		$editor_update = new \WP_Post( 83 );
		$editor_update->post_title = 'Editor-only update';
		$editor_update->post_content = '<p>Editor content.</p>';
		$editor_update->post_modified_gmt = '2026-09-04 12:00:00';

		$GLOBALS['dmbc_test_state']['posts'] = array(
			82 => $member_update,
			83 => $editor_update,
		);
		$this->set_post_meta( 83, Plugin::MEMBER_UPDATE_ROLE_META_KEY, 'editor' );
		$GLOBALS['dmbc_test_state']['users'] = array(
			(object) array( 'user_email' => 'member@example.com' ),
		);
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'updates@example.com' );

		Plugin::instance()->send_member_update_digest();

		$this->assertCount( 2, $GLOBALS['dmbc_test_state']['mail_calls'] );
		$this->assertSame( array( 'um_member' ), $GLOBALS['dmbc_test_state']['get_users_calls'][0]['role__in'] );
		$this->assertSame( array( 'editor' ), $GLOBALS['dmbc_test_state']['get_users_calls'][1]['role__in'] );
		$this->assertStringContainsString( 'Member-only update', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertStringNotContainsString( 'Editor-only update', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertStringContainsString( 'Editor-only update', $GLOBALS['dmbc_test_state']['mail_calls'][1]['message'] );
		$this->assertStringNotContainsString( 'Member-only update', $GLOBALS['dmbc_test_state']['mail_calls'][1]['message'] );
	}

	/**
	 * Each member update is sent in its own formatted email.
	 *
	 * @covers \DmbcTools\Plugin::send_member_update_digest
	 */
	public function test_member_update_digest_sends_each_post_separately(): void {
		$first_update = new \WP_Post( 85 );
		$first_update->post_title = 'First update';
		$first_update->post_content = '<p>First content.</p>';
		$first_update->post_modified_gmt = '2026-09-04 12:00:00';

		$second_update = new \WP_Post( 86 );
		$second_update->post_title = 'Second update';
		$second_update->post_content = '<p>Second content.</p>';
		$second_update->post_modified_gmt = '2026-09-04 12:00:00';

		$GLOBALS['dmbc_test_state']['posts'] = array(
			85 => $first_update,
			86 => $second_update,
		);
		$GLOBALS['dmbc_test_state']['users'] = array(
			(object) array( 'user_email' => 'member@example.com' ),
		);
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'updates@example.com' );

		$count = Plugin::instance()->send_member_update_digest();

		$this->assertSame( 2, $count );
		$this->assertCount( 2, $GLOBALS['dmbc_test_state']['mail_calls'] );
		$this->assertStringContainsString( 'First update', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertStringNotContainsString( 'Second update', $GLOBALS['dmbc_test_state']['mail_calls'][0]['message'] );
		$this->assertStringContainsString( 'Second update', $GLOBALS['dmbc_test_state']['mail_calls'][1]['message'] );
		$this->assertStringNotContainsString( 'First update', $GLOBALS['dmbc_test_state']['mail_calls'][1]['message'] );
	}

	/**
	 * Member update audience selector displays available roles and the default member group.
	 *
	 * @covers \DmbcTools\Plugin::render_member_update_meta_box
	 */
	public function test_render_member_update_meta_box_displays_role_selector(): void {
		ob_start();
		Plugin::instance()->render_member_update_meta_box( new \WP_Post( 84 ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'name="dmbc_member_update_role"', $html );
		$this->assertStringContainsString( 'value="um_member"', $html );
		$this->assertStringContainsString( 'Members', $html );
		$this->assertStringContainsString( 'value="editor"', $html );
	}

	/**
	 * Saving a member update stores only a valid selected user role.
	 *
	 * @covers \DmbcTools\Plugin::save_member_update_meta
	 */
	public function test_save_member_update_meta_stores_a_valid_role(): void {
		$_POST = array(
			Plugin::MEMBER_UPDATE_META_NONCE => 'some-nonce',
			'dmbc_member_update_role'        => 'editor',
		);

		Plugin::instance()->save_member_update_meta( 85 );

		$this->assertSame( 'editor', $this->get_stored_post_meta( 85, Plugin::MEMBER_UPDATE_ROLE_META_KEY ) );
	}

	/**
	 * Saving a member update ignores role slugs that are not registered.
	 *
	 * @covers \DmbcTools\Plugin::save_member_update_meta
	 */
	public function test_save_member_update_meta_rejects_an_unknown_role(): void {
		$_POST = array(
			Plugin::MEMBER_UPDATE_META_NONCE => 'some-nonce',
			'dmbc_member_update_role'        => 'unknown-role',
		);

		Plugin::instance()->save_member_update_meta( 86 );

		$this->assertNull( $this->get_stored_post_meta( 86, Plugin::MEMBER_UPDATE_ROLE_META_KEY ) );
	}

	/**
	 * Method admin_success() registers an admin_notices callback that surfaces the given message.
	 *
	 * @covers \DmbcTools\Plugin::admin_success
	 */
	public function test_admin_success_registers_notice_containing_message(): void {
		$plugin = Plugin::instance();

		$plugin->admin_success( 'Saved successfully' );

		$callbacks = $this->get_registered_actions( 'admin_notices' );
		$this->assertCount( 1, $callbacks );
		$this->assertStringContainsString( 'Saved successfully', call_user_func( $callbacks[0] ) );
	}

	/**
	 * Method add_admin_menu() registers the top-level menu and its submenu pages with the expected capabilities.
	 *
	 * @covers \DmbcTools\Plugin::add_admin_menu
	 */
	public function test_add_admin_menu_registers_menu_and_submenu_pages(): void {
		$plugin = Plugin::instance();

		$plugin->create_song_list_view();
		$plugin->add_admin_menu();

		$menu_pages = $GLOBALS['dmbc_test_state']['menu_pages'];
		$this->assertArrayHasKey( 'dmbc-songlists-menu', $menu_pages );
		$this->assertSame( Plugin::CAP_VIEW_SONGLISTS, $menu_pages['dmbc-songlists-menu']['capability'] );
		$this->assertSame( 'manage_options', $menu_pages['dmbc-donations']['capability'] );
		$this->assertSame( 'render_donation_table_page', $menu_pages['dmbc-donations']['callback'][1] );
		$this->assertSame( 'manage_options', $menu_pages['dmbc-mailserver']['capability'] );
		$this->assertSame( 'render_page', $menu_pages['dmbc-mailserver']['callback'][1] );

		$submenu_pages = $GLOBALS['dmbc_test_state']['submenu_pages'];
		$this->assertArrayHasKey( 'dmbc-songlist-edit', $submenu_pages );
		$this->assertSame( Plugin::CAP_EDIT_SONGLIST, $submenu_pages['dmbc-songlist-edit']['capability'] );
		$this->assertArrayHasKey( 'dmbc-member-updates-menu', $menu_pages );
		$this->assertSame( Plugin::CAP_VIEW_MEMBER_UPDATES, $menu_pages['dmbc-member-updates-menu']['capability'] );
		$this->assertArrayHasKey( 'dmbc-tools-settings', $submenu_pages );
		$this->assertSame( 'options-general.php', $submenu_pages['dmbc-tools-settings']['parent_slug'] );
		$this->assertSame( 'manage_options', $submenu_pages['dmbc-tools-settings']['capability'] );
	}

	/**
	 * Method save_songlist_meta() does nothing when the meta nonce is missing from the request.
	 *
	 * @covers \DmbcTools\Plugin::save_songlist_meta
	 */
	public function test_save_songlist_meta_skips_when_nonce_missing(): void {
		$plugin = Plugin::instance();
		$_POST  = array( 'dmbc_notes' => 'should not be saved' );

		$plugin->save_songlist_meta( 101 );

		$this->assertNull( $this->get_stored_post_meta( 101, '_dmbc_notes' ) );
	}

	/**
	 * Method save_songlist_meta() does nothing when the meta nonce fails verification.
	 *
	 * @covers \DmbcTools\Plugin::save_songlist_meta
	 */
	public function test_save_songlist_meta_skips_when_nonce_invalid(): void {
		$plugin = Plugin::instance();
		$this->set_wp_verify_nonce_result( false );
		$_POST = array(
			'dmbc_songlist_meta_nonce' => 'some-nonce',
			'dmbc_notes'               => 'should not be saved',
		);

		$plugin->save_songlist_meta( 102 );

		$this->assertNull( $this->get_stored_post_meta( 102, '_dmbc_notes' ) );
	}

	/**
	 * Method save_songlist_meta() does nothing when the current user lacks edit permission.
	 *
	 * @covers \DmbcTools\Plugin::save_songlist_meta
	 */
	public function test_save_songlist_meta_skips_when_user_cannot_edit(): void {
		$plugin = Plugin::instance();
		$this->set_current_user_can( false );
		$_POST = array(
			'dmbc_songlist_meta_nonce' => 'some-nonce',
			'dmbc_notes'               => 'should not be saved',
		);

		$plugin->save_songlist_meta( 103 );

		$this->assertNull( $this->get_stored_post_meta( 103, '_dmbc_notes' ) );
	}

	/**
	 * Method save_songlist_meta() sanitizes and stores only the fields present in the request.
	 *
	 * @covers \DmbcTools\Plugin::save_songlist_meta
	 */
	public function test_save_songlist_meta_saves_only_submitted_fields(): void {
		$plugin = Plugin::instance();
		$_POST  = array(
			'dmbc_songlist_meta_nonce' => 'some-nonce',
			'dmbc_performance_date'    => '2024-01-01',
			'dmbc_notes'               => 'some notes',
		);

		$plugin->save_songlist_meta( 104 );

		$this->assertSame( '2024-01-01', $this->get_stored_post_meta( 104, '_dmbc_performance_date' ) );
		$this->assertSame( 'some notes', $this->get_stored_post_meta( 104, '_dmbc_notes' ) );
		$this->assertNull( $this->get_stored_post_meta( 104, '_dmbc_songs' ) );
	}

	/**
	 * Method save_songlist_meta() parses song textarea lines into typed rehearsal items.
	 *
	 * @covers \DmbcTools\Plugin::save_songlist_meta
	 */
	public function test_save_songlist_meta_parses_song_lines_into_rehearsal_items(): void {
		$plugin = Plugin::instance();
		$_POST  = array(
			'dmbc_songlist_meta_nonce' => 'some-nonce',
			'dmbc_songs'               => "Song A\nnote: Ten-minute break\n\nSong B",
		);

		$plugin->save_songlist_meta( 106 );

		$this->assertSame(
			array(
				array(
					'type'  => 'song',
					'value' => 'Song A',
				),
				array(
					'type'  => 'note',
					'value' => 'Ten-minute break',
				),
				array(
					'type'  => 'song',
					'value' => 'Song B',
				),
			),
			$this->get_stored_post_meta( 106, '_dmbc_songs' )
		);
	}

	/**
	 * Method render_songlist_meta_box() outputs the currently stored meta values.
	 *
	 * @covers \DmbcTools\Plugin::render_songlist_meta_box
	 */
	public function test_render_songlist_meta_box_outputs_stored_values(): void {
		$plugin = Plugin::instance();
		$this->set_post_meta( 105, '_dmbc_performance_date', '2024-05-01' );
		$this->set_post_meta( 105, '_dmbc_songs', "Song A\nSong B" );
		$this->set_post_meta( 105, '_dmbc_notes', 'Bring extra chairs' );

		ob_start();
		$plugin->render_songlist_meta_box( new \WP_Post( 105 ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( '2024-05-01', $html );
		$this->assertStringContainsString( 'Song A', $html );
		$this->assertStringContainsString( 'Bring extra chairs', $html );
	}

	/**
	 * Method register_deluxe_cc_notification_route() registers the POST route with the REST API.
	 *
	 * @covers \DmbcTools\Plugin::register_deluxe_cc_notification_route
	 */
	public function test_register_deluxe_cc_notification_route_registers_expected_route(): void {
		Plugin::instance()->register_deluxe_cc_notification_route();

		$route = $this->get_registered_rest_route( 'dmbc', '/deluxe_cc_notification' );
		$this->assertNotNull( $route );
		$this->assertSame( 'POST', $route['methods'] );
		$this->assertSame( '__return_true', $route['permission_callback'] );
		$this->assertInstanceOf( DeluxeCcTransaction::class, $route['callback'][0] );
		$this->assertSame( 'handle_deluxe_cc_notification', $route['callback'][1] );
	}
}
