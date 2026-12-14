<?php
/**
 * Simple History login information in the WordPress users table.
 *
 * @package DmbcTools
 */

declare(strict_types=1);
namespace DmbcTools;

if ( ! \defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays successful logins recorded by Simple History.
 */
final class SimpleHistoryIntegration {
	/**
	 * Add the last-login column without changing existing columns.
	 *
	 * @param array<string, string> $columns User table columns.
	 * @return array<string, string> Updated columns.
	 */
	public static function add_user_column( array $columns ): array {
		$columns['dmbc_last_login'] = \__( 'Last login', 'dmbc-tools' );
		return $columns;
	}

	/**
	 * Make the login column sortable, initially newest first.
	 *
	 * @param array $columns Sortable user columns.
	 * @return array Updated sortable columns.
	 */
	public static function sortable_user_columns( array $columns ): array {
		if ( self::can_sort_user_column() ) {
			$columns['dmbc_last_login'] = array( 'dmbc_last_login', true );
		}
		return $columns;
	}

	/**
	 * Sort before pagination without excluding users with no recorded login.
	 *
	 * @param \WP_User_Query $query User query.
	 * @return void
	 */
	public static function sort_user_query( \WP_User_Query $query ): void {
		if ( ! \is_admin() || 'dmbc_last_login' !== $query->get( 'orderby' ) || ! self::can_sort_user_column() ) {
			return;
		}

		global $wpdb;

		$history              = \Simple_History\Simple_History::get_instance();
		$query->query_from   .= $wpdb->prepare(
			' LEFT JOIN (
				SELECT CAST(login_user.value AS UNSIGNED) AS user_id, MAX(login_event.date) AS last_login
				FROM %i AS login_event
				INNER JOIN %i AS login_user
					ON login_user.history_id = login_event.id AND login_user.`key` = %s
				WHERE login_event.logger = %s
					AND EXISTS (
						SELECT 1 FROM %i AS login_message
						WHERE login_message.history_id = login_event.id
							AND login_message.`key` = %s AND login_message.value = %s
					)
				GROUP BY CAST(login_user.value AS UNSIGNED)
			) AS dmbc_logins ON dmbc_logins.user_id = %i.ID',
			$history->get_events_table_name(),
			$history->get_contexts_table_name(),
			'_user_id',
			'SimpleUserLogger',
			$history->get_contexts_table_name(),
			'_message_key',
			'user_logged_in',
			$wpdb->users
		);
		$direction            = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';
		$query->query_orderby = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Direction is restricted to ASC or DESC above.
			"ORDER BY dmbc_logins.last_login IS NULL ASC, dmbc_logins.last_login {$direction}, %i.ID ASC",
			$wpdb->users
		);
	}

	/**
	 * Respect both history visibility and logger-specific read permissions.
	 *
	 * @return bool Whether login history can be used to sort users.
	 */
	private static function can_sort_user_column(): bool {
		return class_exists( \Simple_History\Simple_History::class )
			&& is_callable( array( \Simple_History\Helpers::class, 'current_user_can_view_history' ) )
			&& \Simple_History\Helpers::current_user_can_view_history()
			&& in_array(
				'SimpleUserLogger',
				\Simple_History\Simple_History::get_instance()->get_loggers_that_user_can_read( null, 'slugs' ),
				true
			);
	}

	/**
	 * Render the latest retained successful login in the site's timezone.
	 *
	 * @param string $output Existing column output.
	 * @param string $column Column name.
	 * @param int    $user_id User ID.
	 * @return string Column HTML.
	 */
	public static function render_user_column( string $output, string $column, int $user_id ): string {
		if ( 'dmbc_last_login' !== $column ) {
			return $output;
		}

		if ( ! class_exists( \Simple_History\Log_Query::class ) || ! is_callable( array( \Simple_History\Helpers::class, 'current_user_can_view_history' ) ) ) {
			return \esc_html__( 'Simple History unavailable', 'dmbc-tools' );
		}
		if ( ! \Simple_History\Helpers::current_user_can_view_history() ) {
			return \esc_html__( 'Not permitted', 'dmbc-tools' );
		}

		$query  = new \Simple_History\Log_Query();
		$result = $query->query(
			array(
				'user'             => $user_id,
				'messages'         => 'SimpleUserLogger:user_logged_in',
				'posts_per_page'   => 1,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'ungrouped'        => true,
				'skip_count_query' => true,
			)
		);
		if ( \is_wp_error( $result ) ) {
			Plugin::instance()->logger()->error( 'Unable to load Simple History login for user ' . $user_id . ': ' . $result->get_error_message() );
			return \esc_html__( 'Unable to load last login', 'dmbc-tools' );
		}
		if ( empty( $result['log_rows'] ) ) {
			return \esc_html__( 'No recorded login', 'dmbc-tools' );
		}

		// Simple History stores database dates in UTC, not the site's timezone.
		$timestamp = strtotime( $result['log_rows'][0]->date . ' UTC' );
		if ( false === $timestamp ) {
			Plugin::instance()->logger()->error( 'Invalid Simple History login date for user ' . $user_id );
			return \esc_html__( 'Unable to load last login', 'dmbc-tools' );
		}

		return \esc_html(
			\wp_date(
				\get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ),
				$timestamp
			)
		);
	}
}
