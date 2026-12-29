<?php
/**
 * TicketTable class file.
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
 * Shows Deluxe ticket transactions in the WordPress admin.
 */
class TicketTable extends \WP_List_Table {
	/**
	 * Running total across all displayed ticket rows.
	 *
	 * @var float
	 */
	private float $grand_total = 0.0;

	/**
	 * Running item count across all displayed ticket rows.
	 *
	 * @var int
	 */
	private int $grand_item_count = 0;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => __( 'Ticket', 'dmbc-tools' ),
				'plural'   => __( 'Tickets', 'dmbc-tools' ),
				'ajax'     => false,
			)
		);
	}

	/**
	 * Retrieve the columns for the table.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'tx_date'        => __( 'Date', 'dmbc-tools' ),
			'form_name'      => __( 'Event', 'dmbc-tools' ),
			'name'           => __( 'Customer Name', 'dmbc-tools' ),
			'email'          => __( 'Email', 'dmbc-tools' ),
			'item_count'     => __( 'Items', 'dmbc-tools' ),
			'items_by_type'  => __( 'Items by Type', 'dmbc-tools' ),
			'total'          => __( 'Total', 'dmbc-tools' ),
			'transaction_id' => __( 'Transaction ID', 'dmbc-tools' ),
		);
	}

	/**
	 * Load the ticket rows shared by the event choices and the filtered table.
	 *
	 * @return array The stored ticket rows.
	 */
	private function get_rows(): array {
		global $wpdb;

		$table_name = $wpdb->prefix . DeluxeCcTransaction::TICKET_TABLE_NAME;
		$cache_key  = 'dmbc_ticket_table_rows_' . $table_name;
		$rows       = \wp_cache_get( $cache_key, 'dmbc_ticket_table' );
		if ( false === $rows ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i ORDER BY tx_date DESC, id DESC', $table_name ),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
				Plugin::instance()->logger()->error( 'Unable to load ticket sales: ' . $wpdb->last_error );
				\wp_die( \esc_html__( 'Unable to load ticket sales.', 'dmbc-tools' ) );
			}
			\wp_cache_set( $cache_key, $rows, 'dmbc_ticket_table', 300 );
		}
		return $rows;
	}

	/**
	 * Return the distinct nonempty event names across all ticket sales.
	 *
	 * @return string[] The event names.
	 */
	public function get_event_names(): array {
		$names = array();
		foreach ( $this->get_rows() as $row ) {
			$name = $row['form_name'] ?? '';
			if ( is_string( $name ) && '' !== $name && ! in_array( $name, $names, true ) ) {
				$names[] = $name;
			}
		}
		natcasesort( $names );
		return array_values( $names );
	}

	/**
	 * Prepare the filtered ticket rows and totals.
	 *
	 * @param \DateTimeImmutable|null $start_date First included date, or null for all dates.
	 * @param \DateTimeImmutable|null $end_date Last included date, or null for all dates.
	 * @param string                  $event Event selector: all, none, or event:<name>.
	 * @return void
	 */
	public function prepare_items( ?\DateTimeImmutable $start_date = null, ?\DateTimeImmutable $end_date = null, string $event = 'all' ): void {
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$rows                  = $this->get_rows();
		$lower                 = $start_date ? $start_date->format( 'Y-m-d' ) . ' 00:00:00' : null;
		$upper                 = $end_date ? $end_date->modify( '+1 day' )->format( 'Y-m-d' ) . ' 00:00:00' : null;

		$this->items            = array();
		$this->grand_total      = 0.0;
		$this->grand_item_count = 0;

		foreach ( $rows as $row ) {
			$date = $row['tx_date'] ?? '';
			$name = $row['form_name'] ?? '';
			if ( ( null !== $lower && $date < $lower ) || ( null !== $upper && $date >= $upper )
				|| ( 'none' === $event && '' !== $name )
				|| ( str_starts_with( $event, 'event:' ) && substr( $event, 6 ) !== $name ) ) {
				continue;
			}
			$items_json    = $row['items'] ?? '[]';
			$item_count    = $this->get_item_count( $items_json );
			$items_by_type = $this->get_items_by_type( $items_json );
			$total         = (float) ( $row['total'] ?? 0 );

			$this->grand_total      += $total;
			$this->grand_item_count += $item_count;

			$this->items[] = array(
				'transaction_id' => $row['transaction_id'] ?? '',
				'form_name'      => $row['form_name'] ?? '',
				'name'           => $row['name'] ?? '',
				'email'          => $row['email'] ?? '',
				'item_count'     => $item_count,
				'items_by_type'  => $items_by_type,
				'total'          => $total,
				'tx_date'        => $row['tx_date'] ?? '',
			);
		}

		$this->set_pagination_args(
			array(
				'total_items' => count( $this->items ),
				'per_page'    => 20,
			)
		);
	}

	/**
	 * Render a cell for the default column output.
	 *
	 * @param array<string, mixed> $item The current row.
	 * @param string               $column_name The column name.
	 * @return string
	 */
	public function column_default( $item, $column_name ): string {
		switch ( $column_name ) {
			case 'transaction_id':
				return esc_html( (string) ( $item['transaction_id'] ?? '' ) );
			case 'form_name':
				return esc_html( (string) ( $item['form_name'] ?? '' ) );
			case 'name':
				return esc_html( (string) ( $item['name'] ?? '' ) );
			case 'email':
				return esc_html( (string) ( $item['email'] ?? '' ) );
			case 'item_count':
				return esc_html( (string) ( $item['item_count'] ?? 0 ) );
			case 'items_by_type':
				return esc_html( (string) ( $item['items_by_type'] ?? '' ) );
			case 'total':
				return esc_html( '$' . number_format( (float) ( $item['total'] ?? 0 ), 2 ) );
			case 'tx_date':
				return esc_html( (string) ( $item['tx_date'] ?? '' ) );
			default:
				return '';
		}
	}

	/**
	 * Return the total item count across all ticket records.
	 *
	 * @return int
	 */
	public function get_grand_item_count(): int {
		return $this->grand_item_count;
	}

	/**
	 * Return the gross total across all ticket records.
	 *
	 * @return float
	 */
	public function get_grand_total(): float {
		return $this->grand_total;
	}

	/**
	 * Sum the quantities embedded in the JSON item list.
	 *
	 * @param string $items_json JSON string from the items column.
	 * @return int
	 */
	private function get_item_count( string $items_json ): int {
		$items = json_decode( $items_json, true );
		if ( ! is_array( $items ) ) {
			return 0;
		}

		$count = 0;
		foreach ( $items as $item ) {
			if ( is_array( $item ) && isset( $item['count'] ) ) {
				$count += (int) $item['count'];
			}
		}

		return $count;
	}

	/**
	 * Format the quantities grouped by ticket type from the JSON item list.
	 *
	 * @param string $items_json JSON string from the items column.
	 * @return string
	 */
	private function get_items_by_type( string $items_json ): string {
		$items = json_decode( $items_json, true );
		if ( ! is_array( $items ) ) {
			return '';
		}

		$counts = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['type'], $item['count'] ) ) {
				continue;
			}

			$type = (string) $item['type'];
			if ( '' === $type ) {
				continue;
			}
			$counts[ $type ] = ( $counts[ $type ] ?? 0 ) + (int) $item['count'];
		}

		$formatted_counts = array();
		foreach ( $counts as $type => $count ) {
			$formatted_counts[] = $type . ': ' . $count;
		}

		return implode( ', ', $formatted_counts );
	}
}
