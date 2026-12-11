<?php

use DmbcTools\Plugin;
use DmbcTools\SongList;
use DmbcTools\SongListPlaylist;

/** @covers \DmbcTools\SongListPlaylist */
final class SongListPlaylistTest extends DmbcUnitTestBase {
	/**
	 * The member check is based on the current logged-in user's role slugs.
	 *
	 * @covers \DmbcTools\SongListPlaylist::current_user_is_member
	 */
	public function test_current_user_is_member_matches_logged_in_user_roles(): void {
		$cases = array(
			'logged out user with member role' => array( false, array( 'um_member' ), false ),
			'logged in user with no roles'     => array( true, array(), false ),
			'ultimate member role'            => array( true, array( 'um_member' ), true ),
			'legacy member role'              => array( true, array( 'member' ), true ),
			'ordinary subscriber role'        => array( true, array( 'subscriber' ), false ),
			'um member role after another role' => array( true, array( 'subscriber', 'um_member' ), true ),
			'mixed roles including legacy member' => array( true, array( 'subscriber', 'member' ), true ),
		);

		foreach ( $cases as $label => $case ) {
			$logged_in = $case[0];
			$roles     = $case[1];
			$expected  = $case[2];

			$GLOBALS['dmbc_test_state']['logged_in'] = $logged_in;
			$GLOBALS['dmbc_test_state']['current_user'] = new WP_User(
				$logged_in ? 15 : 0,
				array( 'roles' => $roles )
			);

			$this->assertSame( $expected, SongListPlaylist::current_user_is_member(), $label );
		}
	}

	public function test_get_or_update_playlist_stores_relative_paths_in_song_list_order(): void {
		$library = $this->create_temp_directory();
		$this->make_directory_tree(
			$library,
			array(
				'Song B' => array(),
				'Song A' => array(),
			)
		);
		file_put_contents( $library . '/Song B/02-b.pdf', 'test' );
		file_put_contents( $library . '/Song A/01-a.pdf', 'test' );
		file_put_contents( $library . '/Song B/02-b.MP3', 'test' );
		file_put_contents( $library . '/Song A/01-a.mp3', 'test' );
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );
		$this->set_post_meta( 55, Plugin::PLAYLIST_META_KEY, array( 'https://example.test/old.mp3' ) );

		$playlist = SongListPlaylist::get_or_update_playlist(
			55,
			array(
				array(
					'type'  => SongList::TYPE_SONG,
					'value' => 'Song B',
				),
				array(
					'type'  => SongList::TYPE_NOTE,
					'value' => 'Break',
				),
				array(
					'type'  => SongList::TYPE_SONG,
					'value' => 'Song A',
				),
			)
		);

		$expected = array(
			'./Song B/02-b.MP3',
			'./Song A/01-a.mp3',
		);

		$this->assertSame( $expected, $playlist );
		$this->assertSame( $expected, $this->get_stored_post_meta( 55, Plugin::PLAYLIST_META_KEY ) );
	}

	public function test_playlist_filters_files_by_their_actual_path_extension(): void {
		$groups = array(
			array(
				'files' => array(
					array( 'library_relative_path' => 'tracks/tenor.MP3' ),
					array( 'library_relative_path' => '#tracks/100% ready.mp3' ),
					array( 'library_relative_path' => 'tracks/score.pdf' ),
					array( 'library_relative_path' => 'tracks/song.mp3.pdf' ),
					array( 'library_relative_path' => 'tracks/song.wav' ),
				),
			),
		);
		$this->assertSame(
			array( './tracks/tenor.MP3', './#tracks/100% ready.mp3' ),
			SongListPlaylist::get_playlist_paths_from_download_groups( $groups )
		);
	}

	public function test_song_folder_url_preserves_one_trailing_slash_after_encoding(): void {
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, 'dmbc-song-library' );

		foreach ( array( 'Song A', 'Song A/', 'Song A\\' ) as $path ) {
			$this->assertSame(
				content_url( 'dmbc-song-library/Song%20A/' ),
				SongListPlaylist::get_song_folder_url( $path )
			);
		}
	}

	public function test_multiple_profile_parts_include_tracks_matching_any_selected_part(): void {
		$library = $this->create_temp_directory();
		$this->make_directory_tree( $library, array( 'Caroline' => array() ) );
		file_put_contents( $library . '/Caroline/Caroline - No Bass - Tenor.mp3', 'test' );
		file_put_contents( $library . '/Caroline/Caroline - Lead.mp3', 'test' );
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );
		$GLOBALS['dmbc_test_state']['current_user'] = new WP_User( 42 );
		$GLOBALS['dmbc_test_state']['user_meta'][42]['voice_part'] = array( 'Bass', 'Tenor' );

		$playlist = SongListPlaylist::get_or_update_playlist(
			55,
			array( array( 'type' => SongList::TYPE_SONG, 'value' => 'Caroline' ) )
		);
		$this->assertCount( 1, $playlist );
		$this->assertSame( './Caroline/Caroline - No Bass - Tenor.mp3', $playlist[0] );
		$this->assertCount( 2, $this->get_stored_post_meta( 55, Plugin::PLAYLIST_META_KEY ) );
	}

	public function test_get_or_update_playlist_accepts_absolute_library_and_windows_style_song_paths(): void {
		$library = $this->create_temp_directory();
		$this->make_directory_tree(
			$library,
			array(
				'Song C' => array(
					'Learning Tracks' => array(),
				),
			)
		);
		file_put_contents( $library . '/Song C/Learning Tracks/tenor.mp3', 'test' );
		$this->set_option( Plugin::OPTION_SONGLIST_DIRECTORY, $library );

		$playlist = SongListPlaylist::get_or_update_playlist(
			66,
			array(
				array(
					'type'  => SongList::TYPE_SONG,
					'value' => 'Song C\\Learning Tracks',
				),
			)
		);

		$expected = array( './Song C/Learning Tracks/tenor.mp3' );

		$this->assertSame( $expected, $playlist );
		$this->assertSame( $expected, $this->get_stored_post_meta( 66, Plugin::PLAYLIST_META_KEY ) );
		$this->assertSame(
			$expected,
			SongListPlaylist::get_or_update_playlist(
				66,
				array( array( 'type' => SongList::TYPE_SONG, 'value' => $library . '/Song C/Learning Tracks' ) )
			)
		);
	}
}
