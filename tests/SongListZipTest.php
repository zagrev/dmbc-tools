<?php

use DmbcTools\Plugin;
use DmbcTools\SongList;
use DmbcTools\SongListPlaylist;
use DmbcTools\SongListZip;

/** @covers \DmbcTools\SongListZip */
final class SongListZipTest extends DmbcUnitTestBase {
	public function test_email_link_redirects_to_authenticated_download_with_a_fresh_nonce(): void {
		$process = proc_open(
			array( PHP_BINARY, '-d', 'xdebug.mode=off', __DIR__ . '/songlist-zip-download-fixture.php', 'email' ),
			array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) ),
			$pipes
		);
		$this->assertIsResource( $process );
		fclose( $pipes[0] );
		$body = stream_get_contents( $pipes[1] );
		$errors = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$this->assertSame( 0, proc_close( $process ), $errors );
		$this->assertSame( '', $errors );
		$this->assertSame(
			array(
				array(
					'location' => 'http://example.test/wp-admin/admin-post.php?action=dmbc_songlist_zip&songlist_id=71&_wpnonce=test-nonce',
					'status'   => 302,
				),
			),
			json_decode( $body, true, flags: JSON_THROW_ON_ERROR )
		);
	}

	public function test_email_link_requires_login_before_issuing_a_download_nonce(): void {
		$GLOBALS['dmbc_test_state']['logged_in'] = false;
		$_GET = array( 'songlist_id' => '71' );
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Login required' );
		SongListZip::redirect_email_download();
	}

	public function test_email_link_rejects_an_invalid_song_list_id(): void {
		$_GET = array( 'songlist_id' => 'invalid' );
		$this->expectException( Dmbc_Test_Wp_Die_Exception::class );
		$this->expectExceptionMessage( 'Invalid download request' );
		SongListZip::redirect_email_download();
	}

	public function test_download_streams_zip_and_cleans_up_temporary_file(): void {
		if ( ! class_exists( ZipArchive::class ) ) {
			$this->markTestSkipped( 'PHP ZIP extension is not available.' );
		}

		$library = $this->create_temp_directory();
		$this->make_directory_tree( $library, array( 'Song A' => array() ) );
		file_put_contents( $library . '/Song A/Song A - Bass.mp3', 'bass audio' );
		file_put_contents( $library . '/Song A/Song A - Tenor.mp3', 'tenor audio' );
		file_put_contents( $library . '/Song A/score.pdf', 'score PDF' );
		$env = getenv();
		$env['TEMP'] = $library;
		$env['TMP']  = $library;
		$env['TMPDIR'] = $library;
		$process = proc_open(
			array( PHP_BINARY, '-d', 'xdebug.mode=off', __DIR__ . '/songlist-zip-download-fixture.php', $library ),
			array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) ),
			$pipes,
			null,
			$env
		);
		$this->assertIsResource( $process );
		fclose( $pipes[0] );
		$body = stream_get_contents( $pipes[1] );
		$errors = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$this->assertSame( 0, proc_close( $process ), $errors );
		$this->assertSame( '', $errors );
		$this->assertStringStartsWith( "PK\x03\x04", $body );
		$this->assertSame( array(), glob( $library . '/dmbc-zip-*' ) );

		$archive = $library . '/download.zip';
		file_put_contents( $archive, $body );
		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $archive ) );
		$this->assertSame( 'bass audio', $zip->getFromName( 'Song A/Song A - Bass.mp3' ) );
		$this->assertFalse( $zip->locateName( 'Song A/Song A - Tenor.mp3' ) );
		$this->assertSame( 'score PDF', $zip->getFromName( 'score.pdf' ) );
		$this->assertSame( "#EXTM3U\n./Song A/Song A - Bass.mp3\n", $zip->getFromName( 'rehearsal.m3u' ) );
		$zip->close();
	}

	public function test_archive_contains_playlist_and_only_selected_part_mp3s(): void {
		if ( ! class_exists( ZipArchive::class ) ) {
			$this->markTestSkipped( 'PHP ZIP extension is not available.' );
		}

		$library = $this->create_temp_directory();
		$this->make_directory_tree( $library, array( 'Song A' => array( 'Bass' => array() ) ) );
		file_put_contents( $library . '/Song A/Song A - Bass.mp3', 'bass' );
		file_put_contents( $library . '/Song A/Bass/guide.MP3', 'guide' );
		file_put_contents( $library . '/Song A/Song A - Tenor.mp3', 'tenor' );
		file_put_contents( $library . '/Song A/score.pdf', 'score' );
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );

		$items  = array( array( 'type' => SongList::TYPE_SONG, 'value' => 'Song A' ) );
		$groups = SongListPlaylist::filter_download_groups_by_voice_parts( SongListPlaylist::get_download_groups( $items ), array( 'bass' ) );
		$paths  = SongListPlaylist::get_playlist_paths_from_download_groups( $groups );
		$pdf_paths = array();
		foreach ( $groups as $group ) {
			foreach ( $group['files'] as $file ) {
				if ( 'pdf' === strtolower( pathinfo( $file['library_relative_path'], PATHINFO_EXTENSION ) ) ) {
					$pdf_paths[] = './' . $file['library_relative_path'];
				}
			}
		}
		$paths[] = $paths[0];
		$archive = $library . '/test.zip';
		SongListZip::create_archive( $archive, $paths, 'rehearsal.m3u', $pdf_paths );

		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $archive ) );
		$this->assertSame( 4, $zip->numFiles );
		$this->assertSame( 'bass', $zip->getFromName( 'Song A/Song A - Bass.mp3' ) );
		$this->assertSame( 'guide', $zip->getFromName( 'Song A/Bass/guide.MP3' ) );
		$this->assertFalse( $zip->locateName( 'Song A/Song A - Tenor.mp3' ) );
		$this->assertSame( 'score', $zip->getFromName( 'score.pdf' ) );
		$this->assertFalse( $zip->locateName( 'Song A/score.pdf' ) );
		$this->assertSame( "#EXTM3U\n" . implode( "\n", $paths ) . "\n", $zip->getFromName( 'rehearsal.m3u' ) );
		$zip->close();
	}

	public function test_duplicate_pdf_filenames_are_disambiguated_in_zip_root(): void {
		if ( ! class_exists( ZipArchive::class ) ) {
			$this->markTestSkipped( 'PHP ZIP extension is not available.' );
		}

		$library = $this->create_temp_directory();
		$this->make_directory_tree( $library, array( 'Song A' => array(), 'Song B' => array() ) );
		file_put_contents( $library . '/Song A/track.mp3', 'track' );
		file_put_contents( $library . '/Song A/score.pdf', 'first score' );
		file_put_contents( $library . '/Song B/score.pdf', 'second score' );
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );
		$archive = $library . '/test.zip';

		SongListZip::create_archive( $archive, array( './Song A/track.mp3' ), 'rehearsal.m3u', array( './Song A/score.pdf', './Song B/score.pdf' ) );

		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $archive ) );
		$this->assertSame( 'first score', $zip->getFromName( 'score.pdf' ) );
		$this->assertSame( 'second score', $zip->getFromName( 'Song B - score.pdf' ) );
		$zip->close();
	}

	public function test_archive_rejects_traversal_outside_library(): void {
		if ( ! class_exists( ZipArchive::class ) ) {
			$this->markTestSkipped( 'PHP ZIP extension is not available.' );
		}

		$library = $this->create_temp_directory();
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );
		$this->expectException( RuntimeException::class );
		SongListZip::create_archive( $library . '/test.zip', array( './../outside.mp3' ), 'rehearsal.m3u' );
	}

	public function test_download_rejects_requests_without_vocal_part(): void {
		$post = new WP_Post( 71 );
		$post->post_type = Plugin::SONGLIST_POST_TYPE;
		$GLOBALS['dmbc_test_state']['posts'][71] = $post;
		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User( 42, array( 'roles' => array( 'um_member' ) ) );
		$_GET = array( 'songlist_id' => '71', '_wpnonce' => 'test-nonce' );

		$this->expectException( Dmbc_Test_Wp_Die_Exception::class );
		$this->expectExceptionMessage( 'Select a vocal part' );
		SongListZip::download();
	}

	public function test_download_rejects_invalid_nonce(): void {
		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User( 42, array( 'roles' => array( 'um_member' ) ) );
		$this->set_wp_verify_nonce_result( false );
		$_GET = array( 'songlist_id' => '71', '_wpnonce' => 'invalid' );

		$this->expectException( Dmbc_Test_Wp_Die_Exception::class );
		$this->expectExceptionMessage( 'Invalid download request' );
		SongListZip::download();
	}

	public function test_download_rejects_non_members(): void {
		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User( 42, array( 'roles' => array( 'subscriber' ) ) );
		$this->expectException( Dmbc_Test_Wp_Die_Exception::class );
		$this->expectExceptionMessage( 'do not have permission' );
		SongListZip::download();
	}
}
