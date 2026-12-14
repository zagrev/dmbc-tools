<?php

namespace {
	use DmbcTools\Plugin;
	use DmbcTools\SimpleHistoryIntegration;
	use PHPUnit\Framework\Attributes\PreserveGlobalState;
	use PHPUnit\Framework\Attributes\RunInSeparateProcess;

	final class SimpleHistoryIntegrationTest extends DmbcUnitTestBase {
		private function enable_history(): void {
			if ( ! class_exists( \Simple_History\Log_Query::class ) ) {
				class_alias( \DmbcTools\Tests\HistoryQueryStub::class, \Simple_History\Log_Query::class );
				class_alias( \DmbcTools\Tests\HistoryHelpersStub::class, \Simple_History\Helpers::class );
				class_alias( \DmbcTools\Tests\HistoryCoreStub::class, \Simple_History\Simple_History::class );
			}
			$GLOBALS['dmbc_test_state']['history_allowed'] = true;
		}

		private function make_user_query( string $order = 'DESC' ): WP_User_Query {
			$query = new WP_User_Query();
			$query->query_vars = array( 'orderby' => 'dmbc_last_login', 'order' => $order );
			$query->query_from = 'FROM fixture_users';
			$query->query_orderby = 'ORDER BY user_login ASC';
			$query->query_where = 'WHERE 1=1';
			$query->query_limit = '';
			return $query;
		}

		public function test_sorting_uses_latest_successful_login_before_filters_and_pagination(): void {
			if ( ! in_array( 'sqlite', PDO::getAvailableDrivers(), true ) ) {
				$this->markTestSkipped( 'PDO SQLite is required to exercise the generated sorting SQL.' );
			}
			$this->enable_history();
			Plugin::instance()->run();
			$sortable = $this->get_registered_actions( 'manage_users_sortable_columns' )[0];
			$this->assertSame(
				array( 'email' => 'email', 'dmbc_last_login' => array( 'dmbc_last_login', true ) ),
				$sortable( array( 'email' => 'email' ) )
			);
			$sort = $this->get_registered_actions( 'pre_user_query' )[0];
			$db = new PDO( 'sqlite::memory:' );
			$db->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
			$db->exec( 'CREATE TABLE fixture_users (ID INTEGER PRIMARY KEY)' );
			$db->exec( 'INSERT INTO fixture_users VALUES (1), (2), (3), (4)' );
			$db->exec( 'CREATE TABLE fixture_events (id INTEGER, date TEXT, logger TEXT)' );
			$db->exec( 'CREATE TABLE fixture_contexts (history_id INTEGER, `key` TEXT, value TEXT)' );
			$events = array(
				array( 1, 1, '2026-12-01 10:00:00', 'SimpleUserLogger', 'user_logged_in' ),
				array( 2, 1, '2026-12-10 10:00:00', 'SimpleUserLogger', 'user_logged_in' ),
				array( 3, 2, '2026-12-09 10:00:00', 'SimpleUserLogger', 'user_logged_in' ),
				array( 4, 2, '2026-12-14 10:00:00', 'SimpleUserLogger', 'user_logged_out' ),
				array( 5, 3, '2026-12-14 11:00:00', 'SimpleUserLogger', 'user_login_failed' ),
				array( 6, 3, '2026-12-14 12:00:00', 'OtherLogger', 'user_logged_in' ),
				array( 7, 4, '2026-12-10 10:00:00', 'SimpleUserLogger', 'user_logged_in' ),
			);
			foreach ( $events as [ $id, $user_id, $date, $logger, $message ] ) {
				$db->prepare( 'INSERT INTO fixture_events VALUES (?, ?, ?)' )->execute( array( $id, $date, $logger ) );
				$db->prepare( 'INSERT INTO fixture_contexts VALUES (?, ?, ?), (?, ?, ?)' )->execute(
					array( $id, '_user_id', $user_id, $id, '_message_key', $message )
				);
			}

			$original_wpdb = $GLOBALS['wpdb'];
			$GLOBALS['wpdb'] = new \DmbcTools\Tests\HistorySortingDatabaseStub( $db );
			try {
				foreach ( array( 'DESC' => array( 1, 4, 2, 3 ), 'ASC' => array( 2, 1, 4, 3 ) ) as $order => $expected ) {
					$query = $this->make_user_query( $order );
					$sort( $query );
					$this->assertSame(
						$expected,
						$db->query( "SELECT fixture_users.ID {$query->query_from} {$query->query_where} {$query->query_orderby}" )->fetchAll( PDO::FETCH_COLUMN )
					);
				}
				$query = $this->make_user_query();
				$query->query_where = 'WHERE fixture_users.ID <> 4';
				$query->query_limit = 'LIMIT 1 OFFSET 1';
				$sort( $query );
				$this->assertSame(
					array( 2 ),
					$db->query( "SELECT fixture_users.ID {$query->query_from} {$query->query_where} {$query->query_orderby} {$query->query_limit}" )->fetchAll( PDO::FETCH_COLUMN )
				);
			} finally {
				$GLOBALS['wpdb'] = $original_wpdb;
			}
		}

		public function test_sorting_does_not_change_other_queries_or_expose_restricted_history(): void {
			$this->enable_history();
			$query = $this->make_user_query();
			$query->query_vars['orderby'] = 'email';
			SimpleHistoryIntegration::sort_user_query( $query );
			$this->assertSame( 'FROM fixture_users', $query->query_from );
			$this->assertSame( 'ORDER BY user_login ASC', $query->query_orderby );

			$query->query_vars['orderby'] = 'dmbc_last_login';
			$GLOBALS['dmbc_test_state']['history_allowed'] = false;
			SimpleHistoryIntegration::sort_user_query( $query );
			$this->assertSame( array(), SimpleHistoryIntegration::sortable_user_columns( array() ) );
			$this->assertSame( 'FROM fixture_users', $query->query_from );
			$this->assertSame( 'ORDER BY user_login ASC', $query->query_orderby );

			$GLOBALS['dmbc_test_state']['history_allowed'] = true;
			$GLOBALS['dmbc_test_state']['history_readable_loggers'] = array( 'OtherLogger' );
			SimpleHistoryIntegration::sort_user_query( $query );
			$this->assertSame( array(), SimpleHistoryIntegration::sortable_user_columns( array() ) );
			$this->assertSame( 'FROM fixture_users', $query->query_from );
		}

		public function test_user_table_hooks_preserve_other_columns_and_render_login_dates(): void {
			$this->enable_history();
			Plugin::instance()->run();
			$add_column = $this->get_registered_actions( 'manage_users_columns' )[0];
			$render_column = $this->get_registered_actions( 'manage_users_custom_column' )[0];
			$columns = $add_column( array( 'email' => 'Email' ) );
			$this->assertSame( array( 'email' => 'Email', 'dmbc_last_login' => 'Last login' ), $columns );
			$this->assertSame( 'Existing output', $render_column( 'Existing output', 'email', 42 ) );
			$GLOBALS['dmbc_test_state']['history_result'] = array(
				'log_rows' => array( (object) array( 'date' => '2026-12-14 18:25:00' ) ),
			);
			$this->set_option( 'date_format', 'Y-m-d' );
			$this->set_option( 'time_format', 'H:i' );
			$GLOBALS['dmbc_test_state']['wp_date_result'] = '2026-12-14 13:25 <local>';

			$this->assertSame(
				'2026-12-14 13:25 &lt;local&gt;',
				$render_column( '', 'dmbc_last_login', 42 )
			);
			$this->assertSame(
				array(
					array(
						'user'             => 42,
						'messages'         => 'SimpleUserLogger:user_logged_in',
						'posts_per_page'   => 1,
						'orderby'          => 'date',
						'order'            => 'DESC',
						'ungrouped'        => true,
						'skip_count_query' => true,
					),
				),
				$GLOBALS['dmbc_test_state']['history_queries']
			);
			$this->assertSame(
				array(
					'format'    => 'Y-m-d H:i',
					'timestamp' => ( new DateTimeImmutable( '2026-12-14T18:25:00Z' ) )->getTimestamp(),
					'timezone'  => null,
				),
				$GLOBALS['dmbc_test_state']['wp_date_calls'][0]
			);
		}

		public function test_no_retained_login_is_not_reported_as_never_logged_in(): void {
			$this->enable_history();
			$this->assertSame( 'No recorded login', SimpleHistoryIntegration::render_user_column( '', 'dmbc_last_login', 42 ) );
		}

		public function test_history_permissions_are_checked_before_querying(): void {
			$this->enable_history();
			$GLOBALS['dmbc_test_state']['history_allowed'] = false;
			$this->assertSame( 'Not permitted', SimpleHistoryIntegration::render_user_column( '', 'dmbc_last_login', 42 ) );
			$this->assertArrayNotHasKey( 'history_queries', $GLOBALS['dmbc_test_state'] );
		}

		#[RunInSeparateProcess]
		#[PreserveGlobalState( false )]
		public function test_inactive_simple_history_is_handled_without_querying(): void {
			$this->assertSame( 'Simple History unavailable', SimpleHistoryIntegration::render_user_column( '', 'dmbc_last_login', 42 ) );
			$this->assertSame( array(), SimpleHistoryIntegration::sortable_user_columns( array() ) );
			$query = $this->make_user_query();
			SimpleHistoryIntegration::sort_user_query( $query );
			$this->assertSame( 'FROM fixture_users', $query->query_from );
		}

		public function test_query_failure_is_distinct_from_no_recorded_login(): void {
			$this->enable_history();
			$GLOBALS['dmbc_test_state']['history_result'] = new WP_Error( 'database_error', 'Query failed' );
			$this->assertSame( 'Unable to load last login', SimpleHistoryIntegration::render_user_column( '', 'dmbc_last_login', 42 ) );
		}

		public function test_invalid_history_date_does_not_render_as_the_epoch(): void {
			$this->enable_history();
			$GLOBALS['dmbc_test_state']['history_result'] = array(
				'log_rows' => array( (object) array( 'date' => 'not a date' ) ),
			);
			$this->assertSame( 'Unable to load last login', SimpleHistoryIntegration::render_user_column( '', 'dmbc_last_login', 42 ) );
			$this->assertArrayNotHasKey( 'wp_date_calls', $GLOBALS['dmbc_test_state'] );
		}
	}
}

namespace DmbcTools\Tests {
	final class HistoryCoreStub {
		public static function get_instance(): self {
			return new self();
		}

		public function get_events_table_name(): string {
			return 'fixture_events';
		}

		public function get_contexts_table_name(): string {
			return 'fixture_contexts';
		}

		public function get_loggers_that_user_can_read( $user_id = null, string $format = 'array' ): array {
			return $GLOBALS['dmbc_test_state']['history_readable_loggers'] ?? array( 'SimpleUserLogger' );
		}
	}

	final class HistorySortingDatabaseStub extends \Dmbc_Test_Wpdb {
		public string $users = 'fixture_users';

		public function __construct( private \PDO $db ) {}

		public function prepare( string $query = '', ...$args ) {
			return preg_replace_callback(
				'/%[is]/',
				function ( array $match ) use ( &$args ): string {
					$value = (string) array_shift( $args );
					return '%i' === $match[0] ? '`' . str_replace( '`', '``', $value ) . '`' : $this->db->quote( $value );
				},
				$query
			);
		}
	}

	final class HistoryQueryStub {
		public function query( array $args ): array|\WP_Error {
			$GLOBALS['dmbc_test_state']['history_queries'][] = $args;
			return $GLOBALS['dmbc_test_state']['history_result'] ?? array( 'log_rows' => array() );
		}
	}

	final class HistoryHelpersStub {
		public static function current_user_can_view_history(): bool {
			return $GLOBALS['dmbc_test_state']['history_allowed'];
		}
	}
}
