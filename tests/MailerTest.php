<?php

use DmbcTools\DmbcSettings;
use DmbcTools\Mailer;
use DmbcTools\Plugin;

/**
 * Tests for the Mailer class.
 */
final class MailerTest extends DmbcUnitTestBase {
	public function test_both_confirmation_emails_use_the_selected_post(): void {
		$post = new WP_Post( 73 );
		$post->post_type = 'post';
		$post->post_status = 'publish';
		$post->post_title = 'Custom Confirmation';
		$post->post_content = 'Thanks {{CustomerName}} for {{PurchaseAmount}}. <a href="/members/">Members</a>';
		$GLOBALS['dmbc_test_state']['posts'][73] = $post;
		foreach ( array(
			'Ticket Purchase Confirmation Email' => Plugin::OPTION_TICKET_EMAIL_TEMPLATE,
			'Donation Confirmation Email' => Plugin::OPTION_DONATION_EMAIL_TEMPLATE,
		) as $name => $option ) {
			$this->set_option( $option, 73 );
			$this->make_mailer()->send_email_using_template( $name, array( 'transaction_id' => 'tx-73', 'email' => 'customer@example.com', 'name' => 'Donor', 'total' => 50 ) );
		}
		$this->assertCount( 2, $GLOBALS['dmbc_test_state']['mail_calls'] );
		foreach ( $GLOBALS['dmbc_test_state']['mail_calls'] as $mail ) {
			$this->assertSame( 'Custom Confirmation', $mail['subject'] );
			$this->assertSame( 'Thanks Donor for 50.00. <a href="http://example.test/members/">Members</a>', $mail['message'] );
		}
		$post->post_status = 'draft';
		$this->make_mailer()->send_email_using_template( 'Donation Confirmation Email', array( 'transaction_id' => 'tx-74', 'email' => 'customer@example.com' ) );
		$this->assertCount( 2, $GLOBALS['dmbc_test_state']['mail_calls'] );
	}


	private function make_mailer(): Mailer {
		return new Mailer( new DmbcSettings() );
	}

	public function test_theme_can_style_role_emails_before_delivery_without_changing_links(): void {
		$GLOBALS['dmbc_test_state']['users'] = array(
			(object) array( 'user_email' => 'member@example.com' ),
		);
		$GLOBALS['dmbc_test_state']['filter_callbacks']['dmbc_tools_email_html'][] = function ( string $html ): string {
			$this->assertStringContainsString( 'href="http://example.test/members/"', $html );
			$this->assertStringNotContainsString( 'style=', $html );
			return str_replace( '<p>', '<p style="color:#222222;">', $html );
		};
		$this->make_mailer()->send_email( 'Practice', '<p><a href="/members/">Members</a></p>', array( 'um_member' ) );
		$this->assertSame(
			'<p style="color:#222222;"><a href="http://example.test/members/">Members</a></p>',
			$GLOBALS['dmbc_test_state']['mail_calls'][0]['message']
		);
	}

	/**
	 * No recipients match the requested roles, so no email is sent.
	 *
	 * @covers \DmbcTools\Mailer::send_email
	 */
	public function test_send_email_returns_empty_array_when_no_recipients_match_roles(): void {
		$GLOBALS['dmbc_test_state']['users'] = array();
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'admin@example.com' );

		$recipients = $this->make_mailer()->send_email( 'Subject', 'Body', array( 'um_member' ) );

		$this->assertSame( array(), $recipients );
		$this->assertCount( 0, $GLOBALS['dmbc_test_state']['mail_calls'] );
	}

	/**
	 * Recipients match the requested roles, but no email recipient is configured.
	 *
	 * @covers \DmbcTools\Mailer::send_email
	 */
	public function test_send_email_returns_empty_array_when_no_recipient_configured(): void {
		$GLOBALS['dmbc_test_state']['users'] = array();

		$recipients = $this->make_mailer()->send_email( 'Subject', 'Body', array( 'um_member' ) );

		$this->assertSame( array(), $recipients );
		$this->assertCount( 0, $GLOBALS['dmbc_test_state']['mail_calls'] );
	}

	/**
	 * Duplicate and invalid addresses are filtered out of the bcc'd role recipients.
	 *
	 * @covers \DmbcTools\Mailer::send_email
	 */
	public function test_send_email_sends_to_configured_recipient_and_bccs_deduplicated_valid_roles(): void {
		$GLOBALS['dmbc_test_state']['users'] = array(
			(object) array( 'user_email' => 'member@example.com', 'ID' => 11111),
			(object) array( 'user_email' => 'member@example.com' , 'ID' => 22222),
			(object) array( 'user_email' => 'not-an-email' ),
		);
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'admin@example.com' );

		$recipients = $this->make_mailer()->send_email( 'Member Updates', '<p>Body</p>', array( 'um_member' ) );

		$this->assertSame( array( 'member@example.com' ), $recipients );
		$this->assertCount( 1, $GLOBALS['dmbc_test_state']['mail_calls'] );

		$mail_call = $GLOBALS['dmbc_test_state']['mail_calls'][0];
		$this->assertSame( 'admin@example.com', $mail_call['recipients'] );
		$this->assertSame( 'Member Updates', $mail_call['subject'] );
		$this->assertSame( '<p>Body</p>', $mail_call['message'] );
		$this->assertSame(
			array( 'Bcc: member@example.com', 'Content-Type: text/html; charset=UTF-8' ),
			$mail_call['headers']
		);
	}

	/**
	 * Falls back to the site admin email when no recipient option is configured.
	 *
	 * @covers \DmbcTools\Mailer::send_email
	 */
	public function test_send_email_falls_back_to_admin_email_when_no_recipient_configured(): void {
		$GLOBALS['dmbc_test_state']['users'] = array(
			(object) array( 'user_email' => 'member@example.com' ),
		);
		$this->set_option( 'admin_email', 'site-admin@example.com' );

		$recipients = $this->make_mailer()->send_email( 'Subject', 'Body', array( 'um_member' ) );

		$this->assertSame( array( 'member@example.com' ), $recipients );
		$this->assertCount( 1, $GLOBALS['dmbc_test_state']['mail_calls'] );
		$this->assertSame( 'site-admin@example.com', $GLOBALS['dmbc_test_state']['mail_calls'][0]['recipients'] );
	}

	/**
	 * BCC recipients are split into batches using the configured maximum.
	 *
	 * @covers \DmbcTools\Mailer::send_email
	 */
	public function test_send_email_splits_bcc_recipients_into_configured_batches(): void {
		$GLOBALS['dmbc_test_state']['users'] = array(
			(object) array( 'user_email' => 'one@example.com' ),
			(object) array( 'user_email' => 'two@example.com' ),
			(object) array( 'user_email' => 'three@example.com' ),
		);
		$this->set_option( Plugin::OPTION_EMAIL_RECIPIENT, 'admin@example.com' );
		$this->set_option( Plugin::OPTION_MAX_BCC_PER_EMAIL, 2 );

		$recipients = $this->make_mailer()->send_email( 'Subject', '<p>Body</p>', array( 'um_member' ) );

		$this->assertSame( array( 'one@example.com', 'two@example.com', 'three@example.com' ), $recipients );
		$this->assertCount( 2, $GLOBALS['dmbc_test_state']['mail_calls'] );
		$this->assertSame( 'Bcc: one@example.com, two@example.com', $GLOBALS['dmbc_test_state']['mail_calls'][0]['headers'][0] );
		$this->assertSame( 'Bcc: three@example.com', $GLOBALS['dmbc_test_state']['mail_calls'][1]['headers'][0] );
	}

	/**
	 * Missing template posts abort template email sending without calling wp_mail().
	 *
	 * @covers \DmbcTools\Mailer::send_email_using_template
	 */
	public function test_send_email_using_template_returns_without_template_post(): void {
		$this->make_mailer()->send_email_using_template(
			'Ticket Purchase Confirmation Email',
			array(
				'transaction_id' => 'tx-missing-template',
				'email'          => 'buyer@example.com',
			)
		);

		$this->assertCount( 0, $GLOBALS['dmbc_test_state']['mail_calls'] );
	}

	/**
	 * Template emails abort before wp_mail() when ticket data has no recipient.
	 *
	 * @covers \DmbcTools\Mailer::send_email_using_template
	 */
	public function test_send_email_using_template_returns_without_recipient_email(): void {
		$template               = new WP_Post( 51 );
		$template->post_title   = 'Ticket Purchase Confirmation Email';
		$template->post_content = '<p>Thanks</p>';
		$GLOBALS['dmbc_test_state']['posts'][51] = $template;

		$this->make_mailer()->send_email_using_template(
			'Ticket Purchase Confirmation Email',
			array(
				'transaction_id' => 'tx-missing-email',
				'email'          => '',
			)
		);

		$this->assertCount( 0, $GLOBALS['dmbc_test_state']['mail_calls'] );
	}
}
