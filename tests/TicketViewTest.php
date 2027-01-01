<?php

require_once dirname( __DIR__ ) . '/src/ticket-table.php';
require_once dirname( __DIR__ ) . '/src/ticket-view.php';

use DmbcTools\TicketView;

/** @covers \DmbcTools\TicketView */
final class TicketViewTest extends DmbcUnitTestBase {
	public function test_ticket_table_page_renders_totals_and_rows(): void {
		$GLOBALS['dmbc_test_state']['wpdb_results'] = array(
			array(
				'transaction_id' => 'tx-100',
				'name'           => 'Test Buyer',
				'email'          => 'buyer@example.com',
				'items'          => wp_json_encode(
					array(
						array(
							'type'  => 'Adult',
							'count' => 2,
						),
						array(
							'type'  => 'Student',
							'count' => 1,
						),
					)
				),
				'total'          => '45.50',
				'tx_date'        => '2026-08-18 12:00:00',
			),
		);

		ob_start();
		( new TicketView() )->render_ticket_table_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Print tickets', $html );
		$this->assertStringContainsString( 'Ticket Purchases', $html );
		$this->assertStringContainsString( 'Total Items:', $html );
		$this->assertStringContainsString( '3', $html );
		$this->assertStringContainsString( '$45.50', $html );
		$this->assertStringContainsString( 'Test Buyer', $html );
		$this->assertStringContainsString( 'Adult: 2, Student: 1', $html );
		$this->assertStringContainsString( 'value="30" selected="selected"', $html );
		$this->assertStringContainsString( 'for="ticket-start" data-ticket-custom-date hidden', $html );
		$this->assertStringContainsString( 'for="ticket-end" data-ticket-custom-date hidden', $html );
		$this->assertSame( 4, substr_count( $html, 'data-ticket-custom-date hidden' ) );
		$this->assertStringContainsString( 'id="ticket-start" name="ticket_start"', $html );
		$this->assertStringContainsString( 'id="ticket-end" name="ticket_end"', $html );
		$this->assertStringContainsString( '2026-08-04 - 2026-09-02', $html );
	}

	public function test_custom_date_and_event_selection_is_preserved_and_filters_totals(): void {
		$GLOBALS['dmbc_test_state']['wpdb_results'] = array(
			array( 'transaction_id' => 'chosen', 'form_name' => 'Dinner & <Concert>', 'tx_date' => '2026-08-31 23:59:59', 'total' => '25', 'items' => '[{"type":"Guest","count":1}]' ),
			array( 'transaction_id' => 'other', 'form_name' => 'Other', 'tx_date' => '2026-08-31 12:00:00', 'total' => '100', 'items' => '[]' ),
			array( 'transaction_id' => 'outside', 'form_name' => 'Dinner & <Concert>', 'tx_date' => '2026-09-01 00:00:00', 'total' => '200', 'items' => '[]' ),
		);
		$_GET = array(
			'ticket_range'             => 'custom',
			'ticket_start'             => '2026-08-01',
			'ticket_end'               => '2026-08-31',
			'ticket_event'             => 'event:Dinner & <Concert>',
			'dmbc_ticket_filter_nonce' => 'valid',
		);
		ob_start();
		( new TicketView() )->render_ticket_table_page();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'value="custom" selected="selected"', $html );
		$this->assertStringContainsString( 'for="ticket-start" data-ticket-custom-date>', $html );
		$this->assertStringContainsString( 'for="ticket-end" data-ticket-custom-date>', $html );
		$this->assertSame( 0, substr_count( $html, 'data-ticket-custom-date hidden' ) );
		$this->assertStringContainsString( 'value="event:Dinner &amp; &lt;Concert&gt;" selected="selected"', $html );
		$this->assertStringContainsString( '$25.00', $html );
		$this->assertStringNotContainsString( '$325.00', $html );
		$this->assertStringContainsString( 'chosen', $html );
		$this->assertStringNotContainsString( 'outside', $html );
	}

	public function test_invalid_filters_and_nonce_are_rejected(): void {
		$cases = array(
			array( 'ticket_range' => 'custom', 'ticket_event' => 'all', 'ticket_start' => '2026-02-30', 'ticket_end' => '2026-03-01', 'dmbc_ticket_filter_nonce' => 'valid' ),
			array( 'ticket_range' => 'custom', 'ticket_event' => 'all', 'ticket_start' => '2026-08-02', 'ticket_end' => '2026-08-01', 'dmbc_ticket_filter_nonce' => 'valid' ),
			array( 'ticket_range' => 'invalid', 'ticket_event' => 'all', 'dmbc_ticket_filter_nonce' => 'valid' ),
			array( 'ticket_range' => 'all', 'ticket_event' => array( 'bad' ), 'dmbc_ticket_filter_nonce' => 'valid' ),
			array( 'ticket_range' => 'all', 'ticket_event' => 'event:unknown', 'dmbc_ticket_filter_nonce' => 'valid' ),
			array( 'ticket_range' => '30', 'ticket_event' => 'all' ),
		);
		foreach ( $cases as $request ) {
			$_GET = $request;
			try {
				( new TicketView() )->render_ticket_table_page();
				$this->fail( 'Invalid ticket filters must be rejected.' );
			} catch ( Dmbc_Test_Wp_Die_Exception $exception ) {
				$this->assertNotEmpty( $exception->getMessage() );
			}
		}
	}

	public function test_all_dates_and_no_event_selection_includes_legacy_sales(): void {
		$GLOBALS['dmbc_test_state']['wpdb_results'] = array(
			array( 'transaction_id' => 'legacy', 'tx_date' => '2020-01-01 00:00:00', 'total' => '10', 'items' => '[]' ),
			array( 'transaction_id' => 'event', 'form_name' => 'Dinner', 'tx_date' => '2020-01-01 00:00:00', 'total' => '100', 'items' => '[]' ),
		);
		$_GET = array( 'ticket_range' => 'all', 'ticket_event' => 'none', 'dmbc_ticket_filter_nonce' => 'valid' );
		ob_start();
		( new TicketView() )->render_ticket_table_page();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'value="all" selected="selected"', $html );
		$this->assertStringContainsString( 'value="none" selected="selected"', $html );
		$this->assertStringContainsString( 'legacy', $html );
		$this->assertStringContainsString( '$10.00', $html );
	}

	public function test_last_ninety_days_includes_both_boundary_days(): void {
		$GLOBALS['dmbc_test_state']['wpdb_results'] = array(
			array( 'transaction_id' => 'start', 'tx_date' => '2026-06-05 00:00:00', 'total' => '10', 'items' => '[]' ),
			array( 'transaction_id' => 'end', 'tx_date' => '2026-09-02 23:59:59', 'total' => '20', 'items' => '[]' ),
			array( 'transaction_id' => 'before', 'tx_date' => '2026-06-04 23:59:59', 'total' => '100', 'items' => '[]' ),
			array( 'transaction_id' => 'after', 'tx_date' => '2026-09-03 00:00:00', 'total' => '100', 'items' => '[]' ),
		);
		$_GET = array( 'ticket_range' => '90', 'ticket_event' => 'all', 'dmbc_ticket_filter_nonce' => 'valid' );
		ob_start();
		( new TicketView() )->render_ticket_table_page();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '2026-06-05 - 2026-09-02', $html );
		$this->assertStringContainsString( '$30.00', $html );
		$this->assertStringContainsString( 'value="90" selected="selected"', $html );
	}
}
