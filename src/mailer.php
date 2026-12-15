<?php
/**
 * Mailer class file.
 *
 * @package DmbcTools
 */

declare(strict_types=1);
namespace DmbcTools;

use WP_User;

if ( ! \defined( 'ABSPATH' ) ) {
	print 'ABSPATH is not defined. This file (' . __FILE__ . ') should not be accessed directly.' . PHP_EOL;
	exit;
}

require_once __DIR__ . '/post-links.php';

/**
 * Sends plugin emails through wp_mail().
 */
class Mailer {
	/**
	 * The settings used to determine recipients.
	 *
	 * @var DmbcSettings
	 */
	private DmbcSettings $settings;

	/**
	 * Constructor.
	 *
	 * @param DmbcSettings $settings The plugin settings.
	 */
	public function __construct( DmbcSettings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Send an email to all users with the specified roles, bcc'ing them.
	 *
	 * @param string             $subject The email subject.
	 * @param string             $message The email body.
	 * @param array<string>|null $roles   The roles of users to email.
	 * @return array<string> The recipients who were emailed.
	 */
	public function send_email( string $subject, string $message, array|null $roles = null ): array {
		$message      = \apply_filters( 'dmbc_tools_email_html', PostLinks::for_email( $message ) );
		$roles        = null === $roles ? $this->settings->get_song_list_recipient_roles() : (array) $roles;
		$users        = (array) \get_users( array( 'role__in' => $roles ) );
		$emails       = array_map(
			fn ( $user ) => $user->user_email ?? '',
			$users,
		);
		$valid_emails = array_filter(
			$emails,
			fn( string $email ): bool => \is_email( $email ) !== false
		);
		$recipients   = array_values( array_unique( $valid_emails ) );

		if ( ! empty( $recipients ) ) {

			// This can never return empty, so no need to check the result.
			$recipient = $this->settings->get_email_recipient();

			foreach ( array_chunk( $recipients, $this->settings->get_max_bcc_per_email() ) as $bcc_batch ) {
				$headers = array(
					'Bcc: ' . implode( ', ', $bcc_batch ),
					'Content-Type: text/html; charset=UTF-8',
				);

				\wp_mail( $recipient, $subject, $message, $headers );
			}
		}
		return $recipients;
	}

	/**
	 *
	 * Create an email from the given template and send it
	 * to the
	 * customer email and copy the
	 * default email address.
	 *
	 * @param string $template_name The name of the email template to use.
	 * @param array  $ticket_data The data related to the ticket purchase to be used in the email template.
	 * @return void
	 */
	public function send_email_using_template( string $template_name, array $ticket_data ) {
		$logger           = Plugin::instance()->logger();
		$template_options = array(
			'Ticket Purchase Confirmation Email' => Plugin::OPTION_TICKET_EMAIL_TEMPLATE,
			'Donation Confirmation Email'        => Plugin::OPTION_DONATION_EMAIL_TEMPLATE,
		);
		$template_id      = isset( $template_options[ $template_name ] ) ? (int) \get_option( $template_options[ $template_name ], 0 ) : 0;
		if ( $template_id ) {
			$template_post = \get_post( $template_id );
			if ( ! $template_post || 'post' !== $template_post->post_type || 'publish' !== $template_post->post_status ) {
				$logger->error( 'Configured email template post is unavailable: ' . $template_id . ' for transaction ' . ( $ticket_data['transaction_id'] ?? '' ) );
				return;
			}
			$template = array( $template_post );
		} else {
			$template = \get_posts(
				array(
					'title'       => $template_name,
					'post_type'   => 'post',
					'numberposts' => 1,
				)
			);
		}
		if ( false === $template || empty( $template ) ) {
			$logger->error( 'Email template not found: ' . $template_name . ' for transaction ' . ( $ticket_data['transaction_id'] ?? '' ) );
			return;
		}

		$to = $ticket_data['email'];
		if ( empty( $to ) ) {
			$logger->error( 'No recipient email found in ticket data for transaction ' . $ticket_data['transaction_id'] ?? '' );
			return;
		}

		// Format the post so we can send it as HTML.
		$template_post = $template[0];
		$subject       = get_the_title( $template_post );
		$message       = apply_filters( 'the_content', $template_post->post_content );

		// Find the line item template within the message and replace it for each line item.
		$line_item_regex = '/\{\{ItemList\}\}(.*)\{\{\/ItemList\}\}/';

		$items              = \json_decode( $ticket_data['items'] ?? '[]', true );
		$line_item_template = preg_match( $line_item_regex, $message, $matches ) ? $matches[1] : '';

		$rows = array();
		foreach ( $items as &$item ) {
			$rows[] = str_replace(
				array( '{{ItemName}}', '{{ItemQuantity}}', '{{ItemPrice}}' ),
				array( $item['type'] ?? '', $item['count'] ?? '', $item['total'] ?? '' ),
				$line_item_template
			);
		}
		$message = preg_replace( $line_item_regex, implode( '', $rows ), $message );

		// Replace non-repeating placeholders in the message with actual ticket data.
		$message = str_replace(
			array( '{{CustomerName}}', '{{PurchaseAmount}}', '{{PurchaseDate}}' ),
			array( $ticket_data['name'] ?? '', number_format( $ticket_data['total'] ?? '', 2 ), $ticket_data['tx_date'] ?? '' ),
			$message
		);
		$message = PostLinks::for_email( $message, \get_permalink( $template_post ) );

		$cc = 'Cc: ' . $this->settings->get_email_recipient();
		if ( ! \wp_mail( $to, $subject, $message, array( $cc, 'Content-Type: text/html; charset=UTF-8' ) ) ) {
			$logger->error( 'Failed to send ticket purchase( $transaction: ' . ( $ticket_data['transaction_id'] ?? '' ) . ' ) confirmation email to: ' . $to );
		}
	}
}
