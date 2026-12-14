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
			}
			$GLOBALS['dmbc_test_state']['history_allowed'] = true;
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
