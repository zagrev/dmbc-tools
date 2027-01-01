<?php
/**
 * Ticket table admin page template.
 *
 * @package DmbcTools
 *
 * @var DmbcTools\TicketTable $ticket_table
 * @var string $range
 * @var string $event
 * @var string[] $event_names
 * @var DateTimeImmutable|null $start_date
 * @var DateTimeImmutable|null $end_date
 */

if ( ! \defined( 'ABSPATH' ) ) {
	return;
}

$custom_date_hidden = 'custom' !== $range ? ' hidden' : '';
?>
<div class="wrap">
	<div class="dmbc-ticket-print-actions dmbc-filter-actions">
		<button type="button" class="button button-primary" onclick="window.print();">
			<?php esc_html_e( 'Print tickets', 'dmbc-tools' ); ?>
		</button>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="dmbc-ticket-sales">
			<?php wp_nonce_field( 'dmbc_filter_tickets', 'dmbc_ticket_filter_nonce', false ); ?>
			<label for="ticket-range"><?php esc_html_e( 'Date range', 'dmbc-tools' ); ?></label>
			<select id="ticket-range" name="ticket_range">
				<option value="30" <?php selected( $range, '30' ); ?>><?php esc_html_e( 'Last 30 days', 'dmbc-tools' ); ?></option>
				<option value="90" <?php selected( $range, '90' ); ?>><?php esc_html_e( 'Last 90 days', 'dmbc-tools' ); ?></option>
				<option value="all" <?php selected( $range, 'all' ); ?>><?php esc_html_e( 'All dates', 'dmbc-tools' ); ?></option>
				<option value="custom" <?php selected( $range, 'custom' ); ?>><?php esc_html_e( 'Custom date range', 'dmbc-tools' ); ?></option>
			</select>
			<label for="ticket-start" data-ticket-custom-date<?php echo $custom_date_hidden; ?>><?php esc_html_e( 'Start date (custom)', 'dmbc-tools' ); ?></label>
			<input type="date" id="ticket-start" name="ticket_start" value="<?php echo esc_attr( $start_date ? $start_date->format( 'Y-m-d' ) : '' ); ?>" data-ticket-custom-date<?php echo $custom_date_hidden; ?>>
			<label for="ticket-end" data-ticket-custom-date<?php echo $custom_date_hidden; ?>><?php esc_html_e( 'End date (custom)', 'dmbc-tools' ); ?></label>
			<input type="date" id="ticket-end" name="ticket_end" value="<?php echo esc_attr( $end_date ? $end_date->format( 'Y-m-d' ) : '' ); ?>" data-ticket-custom-date<?php echo $custom_date_hidden; ?>>
			<label for="ticket-event"><?php esc_html_e( 'Event', 'dmbc-tools' ); ?></label>
			<select id="ticket-event" name="ticket_event">
				<option value="all" <?php selected( $event, 'all' ); ?>><?php esc_html_e( 'All events', 'dmbc-tools' ); ?></option>
				<option value="none" <?php selected( $event, 'none' ); ?>><?php esc_html_e( 'No event', 'dmbc-tools' ); ?></option>
				<?php foreach ( $event_names as $event_name ) : ?>
					<option value="<?php echo esc_attr( 'event:' . $event_name ); ?>" <?php selected( $event, 'event:' . $event_name ); ?>><?php echo esc_html( $event_name ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Apply filters', 'dmbc-tools' ), 'secondary', 'filter_tickets', false ); ?>
		</form>
	</div>
	<script>
		(function () {
			const range = document.getElementById('ticket-range');
			const customDateFields = document.querySelectorAll('[data-ticket-custom-date]');
			if (!range) {
				return;
			}
			range.addEventListener('change', function () {
				customDateFields.forEach(function (field) {
					field.hidden = 'custom' !== range.value;
				});
			});
		})();
	</script>
	<div class="dmbc-ticket-print-area">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Ticket Purchases', 'dmbc-tools' ); ?></h1>
		<hr class="wp-header-end">
		<div class="notice notice-info inline dmbc-ticket-totals">
			<p>
				<strong><?php esc_html_e( 'Selected dates:', 'dmbc-tools' ); ?></strong>
				<?php echo esc_html( $start_date && $end_date ? $start_date->format( 'Y-m-d' ) . ' - ' . $end_date->format( 'Y-m-d' ) : __( 'All dates', 'dmbc-tools' ) ); ?>
				&nbsp;|&nbsp;
				<strong><?php esc_html_e( 'Event:', 'dmbc-tools' ); ?></strong>
				<?php echo esc_html( 'all' === $event ? __( 'All events', 'dmbc-tools' ) : ( 'none' === $event ? __( 'No event', 'dmbc-tools' ) : substr( $event, 6 ) ) ); ?>
				&nbsp;|&nbsp;
				<strong><?php esc_html_e( 'Total Items:', 'dmbc-tools' ); ?></strong>
				<?php echo esc_html( (string) $ticket_table->get_grand_item_count() ); ?>
				&nbsp;|&nbsp;
				<strong><?php esc_html_e( 'Total Sales:', 'dmbc-tools' ); ?></strong>
				<?php echo esc_html( '$' . number_format( $ticket_table->get_grand_total(), 2 ) ); ?>
			</p>
		</div>
		<form method="post">
			<?php $ticket_table->display(); ?>
		</form>
	</div>
</div>
