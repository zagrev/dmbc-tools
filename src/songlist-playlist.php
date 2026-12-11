<?php
/**
 * Song-list playlist helpers.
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
 * Builds downloadable song-file groups and playlist metadata for song lists.
 */
final class SongListPlaylist {
	/**
	 * Whether the current logged-in user has the member role.
	 *
	 * @return bool
	 */
	public static function current_user_is_member(): bool {
		$current_user = \wp_get_current_user() ?? null;
		$user_roles   = \is_array( $current_user->roles ) ? $current_user->roles : array();

		return \is_user_logged_in() && ( in_array( 'um_member', $user_roles, true ) || in_array( 'member', $user_roles, true ) );
	}

	/**
	 * Get download groups for the ordered song items.
	 *
	 * @param array<int, array{type: string, value: string}> $items Song-list items.
	 * @return array<int, array{song: string, folder_url: string, files: array<int, array{name: string, url: string, relative_path: string, library_relative_path: string}>}>
	 */
	public static function get_download_groups( array $items ): array {
		$song_library_dir = rtrim( self::get_song_library_directory(), '/' );
		$download_groups  = array();

		foreach ( $items as $item ) {
			if ( SongList::TYPE_SONG !== $item['type'] ) {
				continue;
			}

			$song_path   = self::normalize_path( (string) $item['value'] );
			$folder_path = self::is_absolute_path( $song_path ) ? $song_path : $song_library_dir . '/' . ltrim( $song_path, '/' );
			$folder_path = rtrim( self::normalize_path( $folder_path ), '/' );

			if ( ! str_starts_with( $folder_path . '/', $song_library_dir . '/' ) || ! is_dir( $folder_path ) ) {
				continue;
			}

			$files    = array();
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $folder_path, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::LEAVES_ONLY
			);

			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}

				$file_path = self::normalize_path( $file->getPathname() );
				$files[]   = array(
					'name'                  => basename( $file_path ),
					'url'                   => self::make_content_relative_url( self::relative_to_content( $file_path ) ),
					'relative_path'         => substr( $file_path, strlen( $folder_path ) + 1 ),
					'library_relative_path' => substr( $file_path, strlen( $song_library_dir ) + 1 ),
				);
			}

			if ( empty( $files ) ) {
				continue;
			}

			usort(
				$files,
				static fn( array $first, array $second ): int => strnatcasecmp( $first['name'], $second['name'] )
			);

			$download_groups[] = array(
				'song'       => $song_path,
				'folder_url' => self::get_song_folder_url( $song_path ),
				'files'      => $files,
			);
		}

		return $download_groups;
	}

	/**
	 * Get the current member's ACF vocal-part selection.
	 *
	 * @return string[] Selected parts, or an empty array when none is selected.
	 */
	public static function get_current_voice_parts(): array {
		if ( ! \is_user_logged_in() ) {
			return array();
		}

		$user = \wp_get_current_user();
		if ( empty( $user->ID ) ) {
			return array();
		}

		$value  = \get_user_meta( (int) $user->ID, 'voice_part', true );
		$values = is_array( $value ) ? $value : array( $value );
		$parts  = array();
		foreach ( $values as $part ) {
			if ( ! is_string( $part ) ) {
				error_log( 'DMBC Tools: invalid voice_part user metadata.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Report invalid profile data without exposing user details.
				return array( '__invalid_voice_part__' );
			}
			$part = strtolower( trim( $part ) );
			if ( '' !== $part ) {
				$parts[] = $part;
			}
		}

		return array_values( array_unique( $parts ) );
	}

	/**
	 * Keep PDFs and files for the selected vocal parts.
	 *
	 * @param array    $groups Download groups.
	 * @param string[] $parts Selected vocal parts.
	 * @return array Filtered download groups.
	 */
	public static function filter_download_groups_by_voice_parts( array $groups, array $parts ): array {
		if ( empty( $parts ) ) {
			return $groups;
		}

		$filtered = array();
		foreach ( $groups as $group ) {
			$group['files'] = array_values(
				array_filter(
					$group['files'],
					static fn( array $file ): bool => 'pdf' === strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) )
						|| self::file_matches_voice_part( $file, $group['song'], $parts )
				)
			);
			if ( ! empty( $group['files'] ) ) {
				$filtered[] = $group;
			}
		}

		return $filtered;
	}

	/**
	 * Match a vocal part in a filename or its directories below the song folder.
	 *
	 * @param array    $file Download file.
	 * @param string   $song Song path.
	 * @param string[] $parts Selected vocal parts.
	 * @return bool
	 */
	private static function file_matches_voice_part( array $file, string $song, array $parts ): bool {
		$relative = str_replace( '\\', '/', $file['relative_path'] ?? $file['name'] );
		$segments = explode( '/', $relative );
		$filename = pathinfo( array_pop( $segments ), PATHINFO_FILENAME );
		$title    = basename( str_replace( '\\', '/', $song ) );
		$words    = preg_split( '/[^\p{L}\p{N}]+/u', $title, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! empty( $words ) ) {
			$pattern  = implode( '[^\p{L}\p{N}]+', array_map( static fn( string $word ): string => preg_quote( $word, '/' ), $words ) );
			$filename = preg_replace( '/^(?:\d{1,3}[\s_.-]*)?' . $pattern . '(?=$|[^\p{L}\p{N}])/iu', '', $filename ) ?? $filename;
		}
		$segments[] = $filename;

		foreach ( $parts as $part ) {
			$matched  = false;
			$excluded = false;
			$aliases  = in_array( $part, array( 'bari', 'baritone' ), true ) ? array( 'bari', 'baritone' ) : array( $part );
			$pattern  = '/(?<![[:alnum:]])(?:' . implode( '|', array_map( static fn( string $alias ): string => preg_quote( $alias, '/' ), $aliases ) ) . ')(?![[:alnum:]])/i';
			foreach ( $segments as $segment ) {
				if ( ! preg_match_all( $pattern, $segment, $matches, PREG_OFFSET_CAPTURE ) ) {
					continue;
				}
				foreach ( $matches[0] as $match ) {
					$before = substr( $segment, 0, $match[1] );
					$after  = substr( $segment, $match[1] + strlen( $match[0] ) );
					if ( preg_match( '/\b(?:no|without)[\s_-]*$/i', $before ) || preg_match( '/^[\s_-]*(?:missing|absent)\b/i', $after ) ) {
						$excluded = true;
						continue;
					}
					$matched = true;
				}
			}
			if ( $matched && ! $excluded ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get an ordered playlist for a song list, refreshing stored metadata when needed.
	 *
	 * @param int                                            $songlist_id Song-list post ID.
	 * @param array<int, array{type: string, value: string}> $items Song-list items.
	 * @return string[]
	 */
	public static function get_or_update_playlist( int $songlist_id, array $items ): array {
		$download_groups = self::get_download_groups( $items );
		$playlist        = self::get_or_update_playlist_from_download_groups( $songlist_id, $download_groups );
		$parts           = self::get_current_voice_parts();
		if ( empty( $parts ) ) {
			return $playlist;
		}

		return self::get_playlist_paths_from_download_groups( self::filter_download_groups_by_voice_parts( $download_groups, $parts ) );
	}

	/**
	 * Get an ordered playlist from download groups, refreshing stored metadata when needed.
	 *
	 * @param int                                                                        $songlist_id Song-list post ID.
	 * @param array<int, array{files: array<int, array{library_relative_path: string}>}> $download_groups Download groups.
	 * @return string[]
	 */
	public static function get_or_update_playlist_from_download_groups( int $songlist_id, array $download_groups ): array {
		$generated_playlist = self::get_playlist_paths_from_download_groups( $download_groups );
		$stored_playlist    = \get_post_meta( $songlist_id, Plugin::PLAYLIST_META_KEY, true );

		if ( ! is_array( $stored_playlist ) ) {
			$stored_playlist = array();
		}

		if ( $generated_playlist !== $stored_playlist ) {
			\update_post_meta( $songlist_id, Plugin::PLAYLIST_META_KEY, $generated_playlist );
			return $generated_playlist;
		}

		return $stored_playlist;
	}

	/**
	 * Flatten download groups into library-relative MP3 paths in song-list order.
	 *
	 * @param array<int, array{files: array<int, array{library_relative_path: string}>}> $download_groups Download groups.
	 * @return string[]
	 */
	public static function get_playlist_paths_from_download_groups( array $download_groups ): array {
		$playlist_paths = array();

		foreach ( $download_groups as $download_group ) {
			foreach ( $download_group['files'] as $download_file ) {
				$path = $download_file['library_relative_path'];
				if ( 'mp3' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
					$playlist_paths[] = './' . $path;
				}
			}
		}

		return $playlist_paths;
	}

	/**
	 * Get a browser URL to the song folder.
	 *
	 * @param string $song_path Stored song path.
	 * @return string
	 */
	public static function get_song_folder_url( string $song_path ): string {
		$song_library_dir  = rtrim( self::get_song_library_directory(), '/' );
		$song_path         = self::normalize_path( $song_path );
		$song_library_path = self::relative_to_content( $song_library_dir );
		$song_url_path     = self::is_absolute_path( $song_path )
			? self::relative_to_content( $song_path )
			: trim( $song_library_path . '/' . ltrim( $song_path, '/' ), '/' );

		return \trailingslashit( self::make_content_relative_url( $song_url_path ) );
	}

	/**
	 * Resolve the configured song-library directory on disk.
	 *
	 * @return string
	 */
	private static function get_song_library_directory(): string {
		$directory = rtrim( trim( str_replace( '\\', '/', (string) \get_option( Plugin::OPTION_SONGLIST_DIRECTORY, 'dmbc-song-library' ) ) ), '/' );
		if ( '' === $directory ) {
			$directory = 'dmbc-song-library';
		}

		return self::is_absolute_path( $directory )
			? self::normalize_path( $directory )
			: self::normalize_path( WP_CONTENT_DIR . '/' . $directory );
	}

	/**
	 * Normalize a filesystem path.
	 *
	 * @param string $path Path to normalize.
	 * @return string
	 */
	private static function normalize_path( string $path ): string {
		if ( function_exists( 'wp_normalize_path' ) ) {
			return \wp_normalize_path( $path );
		}

		return str_replace( '\\', '/', $path );
	}

	/**
	 * Whether a path is absolute.
	 *
	 * @param string $path Path to test.
	 * @return bool
	 */
	private static function is_absolute_path( string $path ): bool {
		$path = str_replace( '\\', '/', $path );

		return 1 === preg_match( '#^(?:[A-Za-z]:)?/#', $path );
	}

	/**
	 * Convert a filesystem path to a path relative to wp-content.
	 *
	 * @param string $path Path to convert.
	 * @return string
	 */
	private static function relative_to_content( string $path ): string {
		$path = self::normalize_path( $path );

		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$content_dir = rtrim( self::normalize_path( WP_CONTENT_DIR ), '/' ) . '/';
			if ( str_starts_with( $path, $content_dir ) ) {
				return ltrim( substr( $path, strlen( $content_dir ) ), '/' );
			}
		}

		return ltrim( $path, '/' );
	}

	/**
	 * Encode a URL path while preserving separators.
	 *
	 * @param string $path URL path.
	 * @return string
	 */
	private static function encode_url_path( string $path ): string {
		$parts = array_map( 'rawurlencode', explode( '/', trim( $path, '/' ) ) );

		return implode( '/', $parts );
	}

	/**
	 * Build a URL under wp-content, keeping it relative to the current host when possible.
	 *
	 * @param string $path Path under wp-content.
	 * @return string
	 */
	private static function make_content_relative_url( string $path ): string {
		$url = \content_url( self::encode_url_path( $path ) );

		return function_exists( 'wp_make_link_relative' ) ? \wp_make_link_relative( $url ) : $url;
	}
}
