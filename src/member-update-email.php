<?php
/**
 * Member update email formatting.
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
 * Format member update markup for email; the active theme may add styling.
 *
 * @param \WP_Post $post The member update to format.
 * @return string The formatted HTML email body.
 */
function format_member_update_post( \WP_Post $post ): string {
	$title   = \esc_html( \get_the_title( $post ) );
	$date    = \esc_html( \get_the_date( 'F j, Y', $post ) );
	$content = PostLinks::for_email( \apply_filters( 'the_content', $post->post_content ), \get_permalink( $post ) );

	return <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
</head>
<body class="dmbc-member-email">
	<table role="presentation" class="dmbc-member-email-table">
		<tr>
			<td class="dmbc-member-email-padding">
				<table role="presentation" class="dmbc-member-email-table dmbc-member-email-layout">
					<tr>
						<td>
							<h1 class="dmbc-member-email-title">{$title}</h1>
							<p class="dmbc-member-email-date">{$date}</p>
							<div class="dmbc-member-email-content">{$content}</div>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
HTML;
}
