<?php
/**
 * Navigation behavior shared with the chorus theme.
 *
 * @package DmbcTools
 */

declare(strict_types=1);

namespace DmbcTools;

/**
 * Navigation behavior for the chorus site.
 */
final class Navigation {

	/**
	 * Load navigation behavior independently of the active theme.
	 *
	 * @return void
	 */
	public static function enqueue_navigation(): void {
		\wp_enqueue_script(
			'dmbc-tools-navigation',
			\plugin_dir_url( __FILE__ ) . 'header-navigation.js',
			array(),
			(string) \filemtime( __DIR__ . '/header-navigation.js' ),
			true
		);
	}

	/**
	 * Preserve the visibility of member navigation and login links.
	 *
	 * @param string $block_content Rendered navigation.
	 * @param array  $block Parsed block.
	 * @return string Visible navigation.
	 */
	public static function filter_navigation_visibility( string $block_content, array $block ): string {
		if ( \is_user_logged_in() && 'Login' === ( $block['attrs']['label'] ?? '' ) ) {
			return '';
		}
		if ( 'Members Only' === ( $block['attrs']['label'] ?? '' ) ) {
			if ( ! \is_user_logged_in() ) {
				return '';
			}
			return \in_array( 'um_member', \wp_get_current_user()->roles, true ) ? $block_content : '';
		}
		return $block_content;
	}

	/**
	 * Resolve site-specific navigation destinations through WordPress.
	 *
	 * @param array $block Parsed block.
	 * @return array Block with its destination resolved.
	 */
	public static function filter_navigation_urls( array $block ): array {
		if ( 'core/navigation-link' !== ( $block['blockName'] ?? '' ) ) {
			return $block;
		}
		$classes = \preg_split( '/\s+/', \trim( $block['attrs']['className'] ?? '' ) );
		if ( \in_array( 'dmbc-nav-admin', $classes, true ) ) {
			$block['attrs']['url'] = \admin_url();
		} elseif ( \in_array( 'dmbc-nav-logoff', $classes, true ) ) {
			$block['attrs']['url'] = \wp_logout_url( \home_url( '/' ) );
		} elseif ( \in_array( 'dmbc-nav-learning-tracks', $classes, true ) ) {
			$block['attrs']['url'] = \home_url( '/learning-tracks/' );
		}
		return $block;
	}
}
