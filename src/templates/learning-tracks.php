<?php
/**
 * Learning tracks directory view.
 *
 * @package DmbcTools
 */

if ( ! \defined( 'ABSPATH' ) ) {
	return;
}

$directory = (string) \get_option( 'song_library_directory', 'dmbc-song-library' );
$directory = \wp_normalize_path( trim( str_replace( '\\', '/', $directory ) ) );
$directory = '' === $directory ? 'dmbc-song-library' : trim( $directory, '/' );

if ( ! str_starts_with( $directory, '/' ) ) {
	$base_path = rtrim( \wp_normalize_path( WP_CONTENT_DIR ), '/' ) . '/' . $directory;
} else {
	$base_path = $directory;
}

$route_path = trim( (string) \get_query_var( 'dmbc_learning_tracks_path', '' ), '/' );
if ( '' === $route_path ) {
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	$request_path = (string) \wp_parse_url( $request_uri, PHP_URL_PATH );
	$route_path = preg_replace( '#^/learning-tracks/?#', '', $request_path ) ?: '';
}
$route_path = implode( '/', array_filter( explode( '/', str_replace( '\\', '/', rawurldecode( $route_path ) ) ) ) );
if ( '' !== $route_path && preg_match( '(?:^|/)\.{1,2}(?:/|$)', '/' . $route_path . '/' ) ) {
	$route_path = '';
}

$current_path = realpath( $base_path . ( '' !== $route_path ? '/' . $route_path : '' ) );
$base_real    = realpath( $base_path );
if ( false === $base_real || false === $current_path ) {
	$current_path = false;
	$route_path   = '';
} elseif ( \wp_normalize_path( $current_path ) !== rtrim( \wp_normalize_path( $base_real ), '/' )
	&& 0 !== strncmp( \wp_normalize_path( $current_path ), rtrim( \wp_normalize_path( $base_real ), '/' ) . '/', strlen( rtrim( \wp_normalize_path( $base_real ), '/' ) ) + 1 ) ) {
	$current_path = $base_real;
	$route_path   = '';
}

$entries = false !== $current_path && is_dir( $current_path ) ? scandir( $current_path ) : false;
$entries = is_array( $entries ) ? array_values( array_diff( $entries, array( '.', '..' ) ) ) : array();
sort( $entries, SORT_NATURAL | SORT_FLAG_CASE );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
	<div class="wp-site-blocks">
		<?php block_template_part( 'header' ); ?>
		<main id="primary" class="dmbc-learning-tracks" style="width:min(90%, 1280px); margin-inline:auto; padding-block:2rem;">
			<h1><?php esc_html_e( 'Learning Tracks', 'dmbc-tools' ); ?></h1>
			<?php if ( '' !== $route_path ) : ?>
				<p><a href="<?php echo esc_url( home_url( '/learning-tracks/' ) ); ?>"><?php esc_html_e( 'All learning tracks', 'dmbc-tools' ); ?></a></p>
			<?php endif; ?>
			<?php if ( false !== $entries && count( $entries ) > 0 ) : ?>
				<ul>
					<?php foreach ( $entries as $entry ) :
						$full_path = rtrim( $current_path, '/\\' ) . DIRECTORY_SEPARATOR . $entry;
						$is_dir    = is_dir( $full_path );
						$entry_path = '' !== $route_path ? $route_path . '/' . $entry : $entry;
						if ( $is_dir ) {
							$url = home_url( '/learning-tracks/' . implode( '/', array_map( 'rawurlencode', explode( '/', $entry_path ) ) ) . '/' );
							$icon = '/';
						} else {
							$content_root = rtrim( \wp_normalize_path( WP_CONTENT_DIR ), '/' );
							$normalized_full = rtrim( \wp_normalize_path( $full_path ), '/' );
							if ( str_starts_with( $normalized_full, $content_root . '/' ) ) {
								$content_relative = ltrim( substr( $normalized_full, strlen( $content_root ) ), '/' );
								$url = content_url( implode( '/', array_map( 'rawurlencode', explode( '/', $content_relative ) ) ) );
							} else {
								$url = home_url( '/learning-tracks/' . implode( '/', array_map( 'rawurlencode', explode( '/', $entry_path ) ) ) );
							}
							$icon = '';
						}
						?>
						<li><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $entry . $icon ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'No learning tracks were found in this folder.', 'dmbc-tools' ); ?></p>
			<?php endif; ?>
		</main>
		<?php block_template_part( 'footer' ); ?>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
