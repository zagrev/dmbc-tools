<?php
/**
 * DeluxeCcTransaction class file.
 *
 * @package DmbcTools
 */

declare(strict_types=1);
namespace DmbcTools;

if ( ! \defined( 'ABSPATH' ) ) {
	print 'ABSPATH is not defined . This file( ' . __FILE__ . ' ) should not be accessed directly . ' . PHP_EOL;
	exit;
}

require_once 'transaction-exception.php';

use DateTimeZone;
use InvalidArgumentException;
use WP_User;
use DmbcTools\TransactionException;


/**
 * Handles Deluxe credit card transaction notifications.
 */
class DeluxeCcTransaction {
	/**
	 *  The transaction id field name.
	 *
	 * @var string
	 */
	public const string FIELD_TX_ID = 'TransactionId';
	/**
	 * The name of the database table (without the site's table prefix) that records notifications.
	 *
	 * @var string
	 */
	public const string NOTIFICATION_TABLE_NAME = 'dmbc_cc_notification';
	/**
	 * The name of the database table (without the site's table prefix) that records notifications.
	 *
	 * @var string
	 */
	public const string TICKET_TABLE_NAME = 'dmbc_ticket';

	/**
	 * The table recording approved donations.
	 *
	 * @var string
	 */
	public const string DONATION_TABLE_NAME = 'dmbc_donation';

	/**
	 * Creates the database table that records Deluxe credit card transaction notifications.
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$sql             = array();

		$table_name = $wpdb->prefix . self::NOTIFICATION_TABLE_NAME;
		$sql[]      = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			tx_id TEXT NOT NULL,
			post_body LONGTEXT NOT NULL,
			received_at DATETIME(3) NOT NULL,
			processing_result TEXT NOT NULL,
			PRIMARY KEY  (id)
		) {$charset_collate};";

		$donation_table = $wpdb->prefix . self::DONATION_TABLE_NAME;
		$sql[]          = "CREATE TABLE {$donation_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			transaction_id varchar(191) NOT NULL,
			tx_date DATETIME NOT NULL,
			processed_at DATETIME(3) NOT NULL,
			email TEXT,
			total decimal(10,2) NOT NULL,
			name TEXT NOT NULL,
			items TEXT NOT NULL,
			form_name TEXT,
			PRIMARY KEY  (id),
			UNIQUE KEY unique_transaction_id (transaction_id)
		) {$charset_collate};";

		$table_name2 = $wpdb->prefix . self::TICKET_TABLE_NAME;
		$sql[]       = "CREATE TABLE {$table_name2} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			transaction_id TEXT NOT NULL,
			tx_date DATETIME NOT NULL,
            processed_at DATETIME(3) NOT NULL,
            email TEXT,
			total decimal(10,2) NOT NULL,
            name TEXT NOT NULL,
            items TEXT NOT NULL,
			form_name TEXT,
			PRIMARY KEY  (id),
            UNIQUE KEY unique_transaction_id (transaction_id)
		) {$charset_collate};";

		if ( ! \function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		\dbDelta( $sql );
	}

	/**
	 * Handle a new transaction notification received from Deluxe.
	 *
	 * @param array $transaction The decoded JSON payload of the notification.
	 * @return void
	 * @throws TransactionException Catches everything and return nothing.
	 */
	public function handle_new_transaction( array $transaction ): void {
		// Process the Deluxe transaction payload.
		// 1. Find the existing user or create a new one based on the email address
		// 2. Add the user to the Donor Member Directory or set the Donor role?
		//
		// 2a. If the transaction is Status === APPROVED
		//
		// 3. If the transaction is a donation,
		// a. record it in Charitable?
		// b. Send the email to the user confirming the donation.
		//
		// 4. If the transaction is a show purchase, record the purchase details to the db.
		// 5. Send the email to the user.

		$submission_method = $transaction['SubmissionMethod'] ?? '';
		$form_name         = $this->get_online_form_name( $transaction );
		$is_donation       = null !== $form_name
			? false !== stripos( $form_name, 'donation' )
			: is_string( $submission_method )
				&& ( str_contains( $submission_method, 'Donation' ) || str_contains( $submission_method, 'Portal-Payments' ) );

		$customer_email = $this->get_customer_email( $transaction );
		if ( ! $is_donation || ( is_string( $customer_email ) && '' !== trim( $customer_email ) ) ) {
			$user              = $this->get_or_create_user( $transaction );
			$processing_result = __( 'User retrieved or created successfully.', 'dmbc-tools' );
			$this->log_cc_notification( $transaction[ self::FIELD_TX_ID ], '', $processing_result );

			// Add the donor role to the user.
			$user->add_role( 'donor' );
		}

		// We want to use the user info even if the transaction is not approved.
		if ( 'APPROVED' !== $transaction['Status'] ) {
			throw new TransactionException( 'Transaction not approved.' );
		}

		if ( isset( $transaction['SubmissionMethod'] ) ) {
			$method = $transaction['SubmissionMethod'];
			if ( null !== $form_name && $is_donation ) {
				$this->handle_donation( $transaction );
			} elseif ( null !== $form_name || str_contains( $method, 'Spaghetti' ) ) {
				$this->handle_ticket_purchase( $transaction );
			} elseif ( str_contains( $method, 'Donation' ) ) {
				$this->handle_donation( $transaction );
			} elseif ( str_contains( $method, 'Portal-Payments' ) ) {
				$this->handle_donation( $transaction );
			} else {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				throw new TransactionException( "Unknown submission method ({$method})" );
			}
		} else {
				throw new TransactionException( 'No submission method provided in the transaction.' );
		}
	}

	/**
	 * Ticket handling workflow.
	 *
	 * @param array<string, mixed> $transaction The ticket purchase transaction payload.
	 * @return void
	 */
	public function handle_ticket_purchase( array $transaction ): void {

		$data = $this->log_ticket_purchase( $transaction );
		$this->send_ticket_purchase_email( $data );
	}

	/**
	 *
	 * Provides the interface for the mailer to the rest of the plugin.
	 *
	 * @param array $ticket_data The data related to the ticket purchase to be used in the email template.
	 * @return void
	 */
	public function send_ticket_purchase_email( array $ticket_data ): void {
		// TODO Add config setting for the email template name.
		Plugin::instance()->send_email_using_template( 'Ticket Purchase Confirmation Email', $ticket_data );
	}

	/**
	 *  Make a record of the ticket purchase transaction.
	 *
	 * @param array $transaction The data sent for the ticket purchase transaction.
	 * @throws TransactionException If there is an error recording the ticket purchase.
	 * @return array The recorded ticket purchase data.
	 */
	public function log_ticket_purchase( array $transaction ): array {
		return $this->log_transaction( $transaction, self::TICKET_TABLE_NAME );
	}

	/**
	 * Record a transaction using the shared ticket/donation data shape.
	 *
	 * @param array  $transaction The transaction payload.
	 * @param string $table_name The destination table suffix.
	 * @return array The recorded data used by confirmation emails.
	 * @throws TransactionException If the insert fails.
	 */
	private function log_transaction( array $transaction, string $table_name ): array {
		global $wpdb;

		$logger = Plugin::instance()->logger();

		$logger->info( 'Recording transaction in ' . $table_name . '. Transaction ID: ' . $transaction[ self::FIELD_TX_ID ] );

		// Record the ticket purchase (types of tickets, counts, update total?).
		$transaction_id = $transaction[ self::FIELD_TX_ID ];
		$amount         = $transaction['TransactionAmount'] ?? null;
		$tx_date        = $transaction['DateTime'];
		$customer_name  = $transaction['Customer']['Name'] ?? '';
		$customer_email = $this->get_customer_email( $transaction );

		if ( ! is_numeric( $amount ) || ! is_finite( (float) $amount ) ) {
			throw new TransactionException( 'Invalid transaction amount.' );
		}
		$amount = (float) $amount;

		$items = array();
		foreach ( $transaction['SaleItems'] ?? array() as $ticket ) {
			$ticket_type  = $ticket['Name'] ?? '';
			$ticket_count = $ticket['Quantity'] ?? 0;
			$ticket_total = $ticket['Total'] ?? 0;

			$items[] = array(
				'type'  => $ticket_type,
				'count' => $ticket_count,
				'total' => $ticket_total,
			);
		}

		if ( self::DONATION_TABLE_NAME === $table_name && empty( $items ) ) {
			$items[] = array(
				'type'  => __( 'Donation', 'dmbc-tools' ),
				'count' => 1,
				'total' => $amount,
			);
		}

		$data = array(
			'transaction_id' => $transaction_id,
			'name'           => $customer_name,
			'email'          => $customer_email,
			'tx_date'        => $tx_date,
			'processed_at'   => wp_date( 'Y-m-d H:i:s.v', null, new DateTimeZone( 'UTC' ) ),
			'items'          => \wp_json_encode( $items ),
			'total'          => $amount,
			'form_name'      => $this->get_online_form_name( $transaction ),
		);

		$result = $wpdb->insert(
			$wpdb->prefix . $table_name,
			$data,
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%s' )
		);

		if ( false === $result ) {

			// 3. Inspect the last database error for unique key constraints
			// MySQL unique constraint error codes usually contain "Duplicate entry"
			if ( strpos( $wpdb->last_error, 'Duplicate entry' ) !== false ) {
				// Handle the unique index error gracefully.
				throw new TransactionException( 'Insertion skipped: This transaction ID (' . esc_html( $transaction_id ) . ') has already been processed.' );

			}
			throw new TransactionException( 'Failed to insert transaction ID (' . esc_html( $transaction_id ) . ') into the database: ' . esc_html( $wpdb->last_error ) );
		}
		if ( self::TICKET_TABLE_NAME === $table_name ) {
			\wp_cache_delete( 'dmbc_ticket_table_rows_' . $wpdb->prefix . $table_name, 'dmbc_ticket_table' );
		}
		$this->log_cc_notification( $transaction_id, $transaction, 'logged' );
		return $data;
	}

	/**
	 * Handle donation workflow
	 *
	 * @param array<string, mixed> $transaction The donation transaction payload.
	 * @return void
	 * @throws TransactionException If the donation is invalid or cannot be recorded.
	 */
	public function handle_donation( array $transaction ): void {
		if ( 'APPROVED' !== ( $transaction['Status'] ?? '' ) ) {
			throw new TransactionException( 'Transaction not approved.' );
		}
		$transaction_id = $transaction[ self::FIELD_TX_ID ] ?? null;
		$amount         = $transaction['TransactionAmount'] ?? null;
		$date           = $transaction['DateTime'] ?? null;
		$customer       = $transaction['Customer'] ?? array();
		$email          = is_array( $customer ) ? $this->get_customer_email( $transaction ) : null;
		$parsed_date    = is_string( $date ) ? date_parse( $date ) : array();
		if ( ! is_string( $transaction_id ) || '' === trim( $transaction_id ) || strlen( $transaction_id ) > 191
		|| ! is_numeric( $amount ) || ! is_finite( (float) $amount ) || (float) $amount < 0.01 || (float) $amount > 99999999.99
		|| empty( $parsed_date['year'] ) || empty( $parsed_date['month'] ) || empty( $parsed_date['day'] )
		|| ! empty( $parsed_date['error_count'] ) || ! empty( $parsed_date['warning_count'] )
		|| ! is_array( $customer )
		|| ( null !== $email && '' !== $email && ( ! is_string( $email ) || ! \is_email( $email ) ) )
		|| ( isset( $customer['Name'] ) && ! is_string( $customer['Name'] ) )
		|| ( isset( $transaction['SaleItems'] ) && ! is_array( $transaction['SaleItems'] ) ) ) {
			throw new TransactionException( 'Invalid donation transaction data.' );
		}
		foreach ( $transaction['SaleItems'] ?? array() as $item ) {
			if ( ! is_array( $item )
			|| ( isset( $item['Name'] ) && ! is_string( $item['Name'] ) )
			|| ( isset( $item['Quantity'] ) && ! is_numeric( $item['Quantity'] ) )
			|| ( isset( $item['Total'] ) && ! is_numeric( $item['Total'] ) ) ) {
				throw new TransactionException( 'Invalid donation line item data.' );
			}
		}

		$transaction['TransactionAmount'] = round( (float) $amount, 2 );
		$transaction['DateTime']          = ( new \DateTimeImmutable( $date ) )->format( 'Y-m-d H:i:s' );

		$data = $this->log_transaction( $transaction, self::DONATION_TABLE_NAME );
		Plugin::instance()->send_email_using_template( 'Donation Confirmation Email', $data );
	}

	/**
	 * Retrieves an existing user by email or creates a new one.
	 *
	 * @param array $transaction The decoded JSON payload of the notification.
	 * @return WP_User The existing or newly created user.
	 *
	 * @throws InvalidArgumentException If the user has no email defined.
	 */
	private function get_or_create_user( array $transaction ): WP_User {
		$customer = $transaction['Customer'];

		if ( ! $customer ) {
			throw new InvalidArgumentException( 'Malformed request - No customer data.' );
		}
		$user_email = $this->get_customer_email( $transaction );

		if ( ! $user_email ) {
			throw new InvalidArgumentException( 'User email is required.' );
		}

		$user = \get_user_by( 'email', $user_email );

		if ( ! $user ) {
			$custom_fields = $transaction['CustomFields'] ?? array();
			$first_name    = $this->get_custom_field( $custom_fields, 'CustomerFirstName' );
			$last_name     = $this->get_custom_field( $custom_fields, 'CustomerLastName' );

			$user_data = array(
				'user_login'      => $user_email,
				'user_email'      => $user_email,
				'user_registered' => \wp_date( 'Y-m-d H:i:s.v', null, new DateTimeZone( 'UTC' ) ),
				'display_name'    => $customer['Name'],
				'first_name'      => $first_name,
				'last_name'       => $last_name,
				'user_pass'       => wp_generate_password(),
				'user_status'     => 'approved',
			);

			// Create a new user.
			$user_id = \wp_insert_user( $user_data );
			if ( is_wp_error( $user_id ) ) {
				throw new InvalidArgumentException( 'Failed to create user:  ' . esc_html( $user_id->get_error_message() ) );
			}

			$this->set_acf_address( $user_id, $customer );

			\clean_user_cache( $user_id );
			$user = \get_user_by( 'id', $user_id );
		}
		return $user;
	}

	/**
	 * Set the user address for the given user ID based on the customer data. This routine uses
	 * the field keys instead of the field label so it will always work for the user.
	 *
	 * @param int   $user_id  The ID of the user.
	 * @param array $customer The customer data containing the address information.
	 * @return void
	 */
	private function set_acf_address( int $user_id, array $customer ): void {

		$user_key = 'user_' . $user_id;
		foreach ( array(
			'field_69a4b16aa4a13' => $customer['Address'] ?? '',
			'field_69a4b1a6a4a14' => $customer['City'] ?? '',
			'field_69a4b1bba4a15' => $customer['State'] ?? '',
			'field_69a4b1caa4a16' => $customer['PostalCode'] ?? '',
			'field_6aa438ce4ed00' => $customer['Phone'] ?? '',
		) as $name => $value ) {
			\update_field( $name, $value, $user_key );
		}
	}

	/**
	 * Return the form name for a recognized online form submission.
	 *
	 * @param array $transaction The decoded transaction.
	 * @return string|null The form name, or null for other submission methods.
	 */
	private function get_online_form_name( array $transaction ): ?string {
		$method = $transaction['SubmissionMethod'] ?? '';
		if ( ! is_string( $method ) || ! preg_match( '/^\s*Online\s+Form\s*(?:\(\s*(.*?)\s*\))?\s*$/is', $method, $matches ) ) {
			return null;
		}

		$custom_fields = $transaction['CustomFields'] ?? array();
		$title         = is_array( $custom_fields ) ? $this->get_custom_field( $custom_fields, 'FormTitle' ) : null;
		$method_name   = trim( $matches[1] ?? '' );
		if ( preg_match( '/^Form\s+name\s*:\s*(.*)$/is', $method_name, $name_match ) ) {
			$method_name = trim( $name_match[1] );
		}
		$name = is_string( $title ) && '' !== trim( $title ) ? trim( $title ) : $method_name;
		return '' !== $name ? $name : null;
	}

	/**
	 * Select the customer email, falling back to the form's Email custom field.
	 *
	 * @param array $transaction The decoded transaction.
	 * @return mixed The selected email, or an empty string when unavailable.
	 */
	private function get_customer_email( array $transaction ): mixed {
		$email = $transaction['Customer']['EmailAddress'] ?? '';
		if ( '' !== $email && ( ! is_string( $email ) || '' !== trim( $email ) ) ) {
			return $email;
		}

		$custom_fields = $transaction['CustomFields'] ?? array();
		if ( ! is_array( $custom_fields ) ) {
			return $email;
		}
		return $this->get_custom_field( $custom_fields, 'Email' ) ?? $email;
	}

	/**
	 * Get the custom field value for the given field name
	 *
	 * @param array  $custom_fields The array of customer fields(Name/Value pairs) from the transaction.
	 * @param string $field_name The name of the custom field to retrieve.
	 * @return string|null The value of the custom field, or null if not found.
	 */
	public function get_custom_field( array $custom_fields, string $field_name ): ?string {
		foreach ( $custom_fields as $custom_field ) {
			if ( isset( $custom_field['Name'] ) && $custom_field['Name'] === $field_name ) {
				return $custom_field['Value'];
			}
		}
		return null;
	}

	/**
	 * Passes the notification's decoded JSON body to handle_new_transaction().
	 *
	 * @param \WP_REST_Request $request The incoming REST request.
	 * @return \WP_REST_Response
	 */
	public function handle_deluxe_cc_notification( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$body           = (string) $request->get_body();
			$transaction    = $request->get_json_params();
			$transaction_id = $transaction[ self::FIELD_TX_ID ];
			$this->log_cc_notification( $transaction_id, $body, 'starting' );

			$logger = Plugin::instance()->logger();
			$logger->info( 'processing transaction: ' . $transaction_id );
			$this->handle_new_transaction( $transaction );

			$this->log_cc_notification( $transaction_id, $body, 'complete' );
			return new \WP_REST_Response( null, 204 );

		} catch ( TransactionException $e ) {
			$processing_result = 'Transaction Error: ' . $e->getMessage();
			$this->log_cc_notification( $transaction_id, $body, $processing_result );
			return new \WP_REST_Response( array( 'error' => $e->getMessage() ), 422 );

		} catch ( \Throwable $e ) {
			$this->log_cc_notification( $transaction_id, $body, 'error: ' . $e->getMessage() );
			return new \WP_REST_Response( array( 'error' => $e->getMessage() ), 500 );
		}
	}

	/**
	 * Records a Deluxe credit card notification and its processing result.
	 *
	 * @param string              $transaction_id     The ID of the transaction being recorded, if record already exists.
	 * @param string|array<mixed> $post_body         The raw JSON body of the notification.
	 * @param string              $processing_result The result of processing the notification.
	 * @return void
	 */
	public function log_cc_notification( string $transaction_id, string|array $post_body, string $processing_result ): void {
		global $wpdb;

		if ( is_array( $post_body ) ) {
			$content = wp_json_encode( $post_body );
		} else {
			$content = $post_body;
		}

		$data = array(
			'tx_id'             => $transaction_id,
			'post_body'         => $content,
			'received_at'       => \wp_date( 'Y-m-d H:i:s.v', null, new DateTimeZone( 'UTC' ) ),
			'processing_result' => $processing_result,
		);

		$wpdb->insert(
			$wpdb->prefix . self::NOTIFICATION_TABLE_NAME,
			$data,
			array( '%s', '%s', '%s', '%s' )
		);
		Plugin::instance()->logger()->info( 'Transaction ID:' . $transaction_id . ', Result: ' . $processing_result );
	}
}
