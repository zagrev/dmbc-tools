<?php
/**
 * Context-aware URLs in rendered post content.
 *
 * @package DmbcTools
 */

declare(strict_types=1);
namespace DmbcTools;

/**
 * Format HTML links without modifying saved post content.
 */
final class PostLinks {
	/**
	 * Use root-relative same-site links on the website.
	 *
	 * @param string $html Rendered post content.
	 * @return string
	 */
	public static function for_web( string $html ): string {
		return self::format( $html, false, \home_url( '/' ) );
	}

	/**
	 * Resolve relative email links against the source post or site homepage.
	 *
	 * @param string $html Rendered email content.
	 * @param string $base_url Source post permalink.
	 * @return string
	 */
	public static function for_email( string $html, string $base_url = '' ): string {
		return self::format( $html, true, '' !== $base_url ? $base_url : \home_url( '/' ) );
	}

	/**
	 * Convert a URL for its output context, preserving external destinations.
	 *
	 * @param string $url Attribute URL.
	 * @param bool   $email Whether the output is an email.
	 * @param string $base_url URL used to resolve relative links.
	 * @return string
	 */
	public static function format_url( string $url, bool $email, string $base_url ): string {
		if ( '' === $url || ( ! $email && '#' === $url[0] ) ) {
			return $url;
		}

		$parts = \wp_parse_url( $url );
		if ( false === $parts || ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) ) {
			return $url;
		}
		if ( $email ) {
			if ( '#' === $url[0] ) {
				return preg_replace( '/#.*$/', '', $base_url ) . $url;
			}
			return \WP_Http::make_absolute_url( $url, $base_url );
		}

		$home = \wp_parse_url( \home_url( '/' ) );
		if ( ! isset( $parts['host'], $home['host'] )
			|| 0 !== strcasecmp( $parts['host'], $home['host'] )
			|| ( $parts['port'] ?? null ) !== ( $home['port'] ?? null )
			|| isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $url;
		}

		return ( $parts['path'] ?? '/' )
			. ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' )
			. ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );
	}

	/**
	 * Rewrite URL attributes using WordPress's HTML parser.
	 *
	 * @param string $html HTML to format.
	 * @param bool   $email Whether the output is an email.
	 * @param string $base_url Source URL for relative links.
	 * @return string
	 */
	private static function format( string $html, bool $email, string $base_url ): string {
		$processor = new \WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			foreach ( array( 'href', 'src', 'poster' ) as $attribute ) {
				$value = $processor->get_attribute( $attribute );
				if ( is_string( $value ) ) {
					$url = self::format_url( $value, $email, $base_url );
					if ( $value !== $url ) {
						$processor->set_attribute( $attribute, $url );
					}
				}
			}
		}

		return $processor->get_updated_html();
	}
}
