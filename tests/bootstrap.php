<?php

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/DmbcUnitTestBase.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', str_replace( '\\', '/', sys_get_temp_dir() ) . '/dmbc-tools-test-abspath/' );
}

if ( ! defined( 'WP_CONTENT_DIR' ) ) {
	// Use forward slashes so the plugin's absolute-path detection behaves the same as on a real WP install.
	define( 'WP_CONTENT_DIR', str_replace( '\\', '/', sys_get_temp_dir() ) . '/dmbc-tools-test-wp-content' );
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

$dmbc_wordpress_root = getenv( 'WP_CORE_DIR' ) ?: dirname( __DIR__, 4 );
require_once $dmbc_wordpress_root . '/wp-includes/Requests/src/Autoload.php';
\WpOrg\Requests\Autoload::register();
require_once $dmbc_wordpress_root . '/wp-includes/class-wp-http.php';
require_once $dmbc_wordpress_root . '/wp-includes/class-wp-token-map.php';
require_once $dmbc_wordpress_root . '/wp-includes/utf8.php';
foreach ( array(
	'html5-named-character-references.php',
	'class-wp-html-attribute-token.php',
	'class-wp-html-span.php',
	'class-wp-html-doctype-info.php',
	'class-wp-html-text-replacement.php',
	'class-wp-html-decoder.php',
	'class-wp-html-tag-processor.php',
) as $dmbc_html_file ) {
	require_once $dmbc_wordpress_root . '/wp-includes/html-api/' . $dmbc_html_file;
}

require_once dirname( __DIR__ ) . '/src/plugin.php';

// Fixture layout shared by tests that rely on the default WP_CONTENT_DIR / song library location.
$dmbc_fixture_library = WP_CONTENT_DIR . '/dmbc-song-library';
if ( ! is_dir( $dmbc_fixture_library . '/Song A/Verses' ) ) {
	mkdir( $dmbc_fixture_library . '/Song A/Verses', 0777, true );
}
if ( ! is_dir( $dmbc_fixture_library . '/Song B' ) ) {
	mkdir( $dmbc_fixture_library . '/Song B', 0777, true );
}
