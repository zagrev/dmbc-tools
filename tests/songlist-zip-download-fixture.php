<?php

require __DIR__ . '/bootstrap.php';

if ( 'email' === ( $argv[1] ?? '' ) ) {
	$GLOBALS['dmbc_test_state']['logged_in'] = true;
	$_GET = array( 'songlist_id' => '71' );
	register_shutdown_function(
		static function (): void {
			echo json_encode( $GLOBALS['dmbc_test_state']['redirects'] );
		}
	);
	DmbcTools\SongListZip::redirect_email_download();
}

$post = new WP_Post( 71 );
$post->post_type  = DmbcTools\Plugin::SONGLIST_POST_TYPE;
$post->post_title = 'Rehearsal';
$GLOBALS['dmbc_test_state'] = array(
	'current_user'           => new WP_User( 42, array( 'roles' => array( 'um_member' ) ) ),
	'logged_in'              => true,
	'current_user_can'       => true,
	'wp_verify_nonce_result' => true,
	'posts'                  => array( 71 => $post ),
	'options'                => array( DmbcTools\Plugin::OPTION_SONGLIST_DIRECTORY => $argv[1] ),
	'user_meta'              => array( 42 => array( 'voice_part' => 'bass' ) ),
	'post_meta'              => array(
		71 => array(
			DmbcTools\Plugin::SONGS_META_KEY => array( array( 'type' => 'song', 'value' => 'Song A' ) ),
		),
	),
);
file_put_contents( $argv[1] . '/Song A/score.pdf', 'score PDF' );
$_GET = array( 'songlist_id' => '71', '_wpnonce' => 'test-nonce' );
DmbcTools\SongListZip::download();
