<?php
/**
 * Download a song list and its selected tracks as a ZIP.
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
 * Creates and serves member-specific song-list archives.
 */
final class SongListZip {
	/**
	 * Exchange a shared email link for a download nonce belonging to the recipient.
	 *
	 * @return void
	 */
	public static function redirect_email_download(): void {
		\auth_redirect();
		\nocache_headers();

		// Email links cannot carry the sender's user-specific, expiring nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The authenticated download endpoint validates a fresh recipient nonce and permissions.
		$id = isset( $_GET['songlist_id'] ) && is_string( $_GET['songlist_id'] ) ? \sanitize_text_field( \wp_unslash( $_GET['songlist_id'] ) ) : '';
		if ( ! ctype_digit( $id ) || 0 === (int) $id ) {
			\wp_die( \esc_html__( 'Invalid download request. Please reload the song list.', 'dmbc-tools' ), '', array( 'response' => 403 ) );
		}

		\wp_safe_redirect(
			\add_query_arg(
				array(
					'songlist_id' => (int) $id,
					'_wpnonce'    => \wp_create_nonce( 'dmbc_songlist_zip_' . (int) $id ),
				),
				\admin_url( 'admin-post.php?action=dmbc_songlist_zip' )
			)
		);
		exit;
	}

	/**
	 * Handle a ZIP download request.
	 *
	 * @return void
	 */
	public static function download(): void {
		if ( ! SongListPlaylist::current_user_is_member() || ! \current_user_can( Plugin::CAP_VIEW_SONGLISTS ) ) {
			\wp_die( \esc_html__( 'You do not have permission to download this song list.', 'dmbc-tools' ), '', array( 'response' => 403 ) );
		}

		$id    = isset( $_GET['songlist_id'] ) && is_string( $_GET['songlist_id'] ) ? \sanitize_text_field( \wp_unslash( $_GET['songlist_id'] ) ) : '';
		$id    = ctype_digit( $id ) ? (int) $id : 0;
		$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! $id || ! \wp_verify_nonce( $nonce, 'dmbc_songlist_zip_' . $id ) ) {
			\wp_die( \esc_html__( 'Invalid download request. Please reload the song list.', 'dmbc-tools' ), '', array( 'response' => 403 ) );
		}

		$post = \get_post( $id );
		if ( ! $post instanceof \WP_Post || Plugin::SONGLIST_POST_TYPE !== $post->post_type || ! \current_user_can( 'read_post', $id ) ) {
			\wp_die( \esc_html__( 'You do not have permission to download this song list.', 'dmbc-tools' ), '', array( 'response' => 403 ) );
		}

		$parts = SongListPlaylist::get_current_voice_parts();
		if ( empty( $parts ) || in_array( '__invalid_voice_part__', $parts, true ) ) {
			\wp_die( \esc_html__( 'Select a vocal part in your profile before downloading.', 'dmbc-tools' ), '', array( 'response' => 403 ) );
		}
		if ( ! class_exists( '\ZipArchive' ) ) {
			\wp_die( \esc_html__( 'ZIP downloads are unavailable on this server.', 'dmbc-tools' ), '', array( 'response' => 503 ) );
		}

		$items     = SongList::normalize_items( \get_post_meta( $id, Plugin::SONGS_META_KEY, true ) );
		$groups    = SongListPlaylist::filter_download_groups_by_voice_parts( SongListPlaylist::get_download_groups( $items ), $parts );
		$paths     = SongListPlaylist::get_playlist_paths_from_download_groups( $groups );
		$pdf_paths = array();
		foreach ( $groups as $group ) {
			foreach ( $group['files'] as $file ) {
				if ( 'pdf' === strtolower( pathinfo( $file['library_relative_path'], PATHINFO_EXTENSION ) ) ) {
					$pdf_paths[] = './' . $file['library_relative_path'];
				}
			}
		}
		if ( empty( $paths ) ) {
			\wp_die( \esc_html__( 'No MP3 files match your vocal part.', 'dmbc-tools' ), '', array( 'response' => 404 ) );
		}

		$name = \sanitize_file_name( $post->post_title );
		$name = '' !== $name ? $name : 'song-list';
		$temp = tempnam( sys_get_temp_dir(), 'dmbc-zip-' );
		if ( false === $temp ) {
			error_log( 'DMBC Tools: unable to create a temporary song-list ZIP.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Report temporary file creation failures.
			\wp_die( \esc_html__( 'Unable to create the ZIP download.', 'dmbc-tools' ), '', array( 'response' => 500 ) );
		}

		$error        = null;
		$ignore_abort = ignore_user_abort( true );
		try {
			self::create_archive( $temp, $paths, $name . '.m3u', $pdf_paths );
			$size = filesize( $temp );
			if ( false === $size ) {
				error_log( 'DMBC Tools: unable to read the song-list ZIP size.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Report archive read failures.
				$error = true;
			} else {
				\nocache_headers();
				header( 'Content-Type: application/zip' );
				header( 'Content-Disposition: attachment; filename="' . $name . '.zip"' );
				header( 'Content-Length: ' . $size );
				if ( false === readfile( $temp ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream the private temporary ZIP without loading it into memory.
					error_log( 'DMBC Tools: failed to stream a song-list ZIP.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Report an interrupted download.
				}
			}
		} catch ( \RuntimeException $exception ) {
			error_log( 'DMBC Tools: song-list ZIP creation failed: ' . $exception->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Report archive creation failures.
			$error = $exception;
		} finally {
			if ( file_exists( $temp ) && ! unlink( $temp ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Check whether private temporary file cleanup succeeded.
				error_log( 'DMBC Tools: unable to remove a temporary song-list ZIP.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Report temporary file cleanup failures.
			}
			ignore_user_abort( (bool) $ignore_abort );
		}
		if ( null !== $error ) {
			\wp_die( \esc_html__( 'Unable to create the ZIP download. Please try again later.', 'dmbc-tools' ), '', array( 'response' => 500 ) );
		}
		exit;
	}

	/**
	 * Write a playlist, selected MP3s, and matching PDFs to a ZIP file.
	 *
	 * @param string   $destination ZIP file path.
	 * @param string[] $paths Library-relative playlist paths.
	 * @param string   $playlist_name Playlist filename at the ZIP root.
	 * @param string[] $pdf_paths Library-relative PDF paths to add at the ZIP root.
	 * @return void
	 * @throws \RuntimeException If the archive cannot be created safely.
	 */
	public static function create_archive( string $destination, array $paths, string $playlist_name, array $pdf_paths = array() ): void {
		$root = realpath( SongListPlaylist::get_song_library_directory() );
		if ( false === $root || empty( $paths ) || '' === $playlist_name || preg_match( '#[/\\\\\r\n]#', $playlist_name ) ) {
			throw new \RuntimeException( 'Invalid song library, playlist, or archive filename.' );
		}
		$root = rtrim( str_replace( '\\', '/', $root ), '/' ) . '/';
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $destination, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			throw new \RuntimeException( 'Unable to open the ZIP file.' );
		}

		$open = true;
		try {
			$added = array();
			foreach ( $paths as $path ) {
				$file     = self::resolve_library_file( $root, $path, 'mp3' );
				$relative = $file['relative'];
				if ( isset( $added[ $relative ] ) ) {
					continue;
				}
				if ( ! $zip->addFile( $file['source'], $relative ) ) {
					throw new \RuntimeException( 'Unable to add a song to the ZIP.' );
				}
				$added[ $relative ] = true;
			}
			$pdf_names = array();
			foreach ( $pdf_paths as $path ) {
				$file     = self::resolve_library_file( $root, $path, 'pdf' );
				$relative = $file['relative'];
				if ( isset( $added[ $relative ] ) ) {
					continue;
				}
				$pdf_name = self::unique_pdf_name( $relative, $pdf_names );
				if ( ! $zip->addFile( $file['source'], $pdf_name ) ) {
					throw new \RuntimeException( 'Unable to add a PDF to the ZIP.' );
				}
				$added[ $relative ]                   = true;
				$pdf_names[ strtolower( $pdf_name ) ] = true;
			}
			if ( ! $zip->addFromString( $playlist_name, "#EXTM3U\n" . implode( "\n", $paths ) . "\n" ) ) {
				throw new \RuntimeException( 'Unable to add the playlist to the ZIP.' );
			}
			$closed = $zip->close();
			$open   = false;
			if ( ! $closed ) {
				throw new \RuntimeException( 'Unable to finish the ZIP file.' );
			}
		} finally {
			if ( $open ) {
				$zip->close();
			}
		}
	}

	/**
	 * Resolve and validate a library-relative archive file.
	 *
	 * @param string $root Real song-library directory with a trailing slash.
	 * @param string $path Playlist-style relative path.
	 * @param string $extension Required file extension.
	 * @return array{source: string, relative: string}
	 * @throws \RuntimeException If the path is invalid or outside the library.
	 */
	private static function resolve_library_file( string $root, string $path, string $extension ): array {
		$relative = str_starts_with( $path, './' ) ? substr( $path, 2 ) : '';
		if ( '' === $relative || str_starts_with( $relative, '/' ) || str_contains( $relative, '\\' ) || preg_match( '#(^|/)\.\.?(/|$)|^[a-zA-Z]:|[\r\n]#', $relative ) || 0 !== strcasecmp( $extension, pathinfo( $relative, PATHINFO_EXTENSION ) ) ) {
			throw new \RuntimeException( 'Invalid playlist file path.' );
		}

		$source = realpath( $root . $relative );
		if ( false === $source || ! is_file( $source ) || ! str_starts_with( str_replace( '\\', '/', $source ), $root ) ) {
			throw new \RuntimeException( 'A playlist file is missing or outside the song library.' );
		}

		return array(
			'source'   => $source,
			'relative' => $relative,
		);
	}

	/**
	 * Return a unique root filename for a PDF.
	 *
	 * @param string             $relative Library-relative PDF path.
	 * @param array<string,bool> $used_names Root filenames already assigned.
	 * @return string
	 */
	private static function unique_pdf_name( string $relative, array $used_names ): string {
		$name = basename( $relative );
		if ( ! isset( $used_names[ strtolower( $name ) ] ) ) {
			return $name;
		}

		$directory = dirname( $relative );
		$prefix    = '.' === $directory ? 'pdf' : str_replace( '/', ' - ', $directory );
		$filename  = pathinfo( $name, PATHINFO_FILENAME );
		$extension = pathinfo( $name, PATHINFO_EXTENSION );
		$number    = 2;
		$candidate = $prefix . ' - ' . $name;
		while ( isset( $used_names[ strtolower( $candidate ) ] ) ) {
			$candidate = $prefix . ' - ' . $filename . ' (' . $number . ').' . $extension;
			++$number;
		}

		return $candidate;
	}
}
