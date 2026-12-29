<?php
/**
 * TicketView class file.
 *
 * @package DmbcTools
 */

declare(strict_types=1);
namespace DmbcTools;

if ( ! \defined( 'ABSPATH' ) ) {
	print 'ABSPATH is not defined. This file (' . __FILE__ . ') should not be accessed directly.' . PHP_EOL;
	exit;
}

/**
 * Renders the admin page for Deluxe ticket records.
 */
class TicketView {
	/**
	 * The table layout.
	 *
	 * @var TicketTable
	 */
	private TicketTable $ticket_table;

	/**
	 * Create the table used by the list page.
	 *
	 * @return void
	 */
	private function create_ticket_table(): void {
		if ( ! isset( $this->ticket_table ) ) {
			$this->ticket_table = new TicketTable();
		}
	}

	/**
	 * Render the ticket table page.
	 *
	 * @return void
	 */
	public function render_ticket_table_page(): void {
		// TODO add access control check here.
		$range      = '30';
		$event      = 'all';
		$end_date   = new \DateTimeImmutable( \current_time( 'Y-m-d' ) );
		$start_date = $end_date->modify( '-29 days' );
		if ( isset( $_GET['ticket_range'] ) || isset( $_GET['ticket_event'] ) ) {
			if ( ! isset( $_GET['dmbc_ticket_filter_nonce'] ) || ! is_string( $_GET['dmbc_ticket_filter_nonce'] )
				|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['dmbc_ticket_filter_nonce'] ) ), 'dmbc_filter_tickets' ) ) {
				\wp_die( \esc_html__( 'Invalid ticket filter request. Please reload the Ticket Sales page.', 'dmbc-tools' ), '', array( 'response' => 403 ) );
			}
			$range = isset( $_GET['ticket_range'] ) && is_string( $_GET['ticket_range'] ) ? \sanitize_text_field( \wp_unslash( $_GET['ticket_range'] ) ) : '';
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The exact value is validated against stored event names below.
			$event = isset( $_GET['ticket_event'] ) && is_string( $_GET['ticket_event'] ) ? \wp_unslash( $_GET['ticket_event'] ) : '';
			if ( ! in_array( $range, array( '30', '90', 'all', 'custom' ), true ) ) {
				\wp_die( \esc_html__( 'Please select a valid ticket date range.', 'dmbc-tools' ) );
			}
			if ( 'custom' === $range ) {
				$start_value = isset( $_GET['ticket_start'] ) && is_string( $_GET['ticket_start'] ) ? \sanitize_text_field( \wp_unslash( $_GET['ticket_start'] ) ) : '';
				$end_value   = isset( $_GET['ticket_end'] ) && is_string( $_GET['ticket_end'] ) ? \sanitize_text_field( \wp_unslash( $_GET['ticket_end'] ) ) : '';
				$start_date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $start_value );
				$end_date    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $end_value );
				if ( ! $start_date || ! $end_date || $start_date->format( 'Y-m-d' ) !== $start_value || $end_date->format( 'Y-m-d' ) !== $end_value || $start_date > $end_date ) {
					\wp_die( \esc_html__( 'Please enter valid start and end dates, with the start date on or before the end date.', 'dmbc-tools' ) );
				}
			} elseif ( 'all' === $range ) {
				$start_date = null;
				$end_date   = null;
			} else {
				$start_date = $end_date->modify( '90' === $range ? '-89 days' : '-29 days' );
			}
		}
		$this->create_ticket_table();
		$event_names = $this->ticket_table->get_event_names();
		if ( ! in_array( $event, array( 'all', 'none' ), true )
			&& ( ! str_starts_with( $event, 'event:' ) || ! in_array( substr( $event, 6 ), $event_names, true ) ) ) {
			\wp_die( \esc_html__( 'Please select a valid ticket event.', 'dmbc-tools' ) );
		}
		$this->ticket_table->prepare_items( $start_date, $end_date, $event );
		$ticket_table = $this->ticket_table;
		require __DIR__ . '/templates/admin/ticket-table-page.php';
	}
}
