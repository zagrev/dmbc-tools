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
