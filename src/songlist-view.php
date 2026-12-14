<?php
/**
 * SongListView class file.
 *
 * @package DmbcTools
 */

declare(strict_types=1);
namespace DmbcTools;

if ( ! \defined( 'ABSPATH' ) ) {
	print 'ABSPATH is not defined. This file (' . __FILE__ . ') should not be accessed directly.' . PHP_EOL;
	exit;
}

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/songlist.php';

use DmbcTools\SongListTable;

/**
 * Class to render the standard song list pages
 */
class SongListView {
	/**
	 * The settings for this plugin.
	 *
	 * @var DmbcSettings
	 */
	private DmbcSettings $settings;
	/**
	 * The mailer used to send plugin emails.
	 *
	 * @var Mailer
	 */
	private Mailer $mailer;
	/**
	 * The table layout.
	 *
	 * @var SongListTable
	 */
	private SongListTable $song_list_table;

	/**
	 * Constructor.
	 *
	 * @param DmbcSettings $settings The plugin settings.
	 * @param Mailer|null  $mailer   The mailer used to send emails.
	 */
	public function __construct( DmbcSettings $settings, ?Mailer $mailer = null ) {

		$this->settings = $settings;
		$this->mailer   = $mailer ?? new Mailer( $settings );
		\add_action( 'admin_menu', array( $this, 'create_song_list_table' ) );
	}
	/**
	 * Creates the song list table instance.
	 */
	public function create_song_list_table(): void {
		if ( ! isset( $this->song_list_table ) ) {
			$this->song_list_table = new SongListTable();
		}
	}

	/**
	 *
	 * Render the list of song lists page.
	 *
	 * @return void
	 */
	public function dmbc_render_songlist_table_page(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->render_song_list_table_page();
	}

	/**
	 * Renders the admin page for editing a single song list.
	 *
	 * @param int $song_list_id The ID of the song list to edit.
	 * @return void
	 */
	public function dmbc_render_songlist_edit_page( $song_list_id = 0 ): void {
		if ( 0 === (int) $song_list_id && isset( $_GET['song_list_id'] ) ) {
			if ( ! isset( $_GET['_wpnonce'] ) || ! is_string( $_GET['_wpnonce'] )
				|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'dmbc_song_list_request' ) ) {
				echo '<p>Invalid song list request.</p>';
				return;
			}
			$song_list_id = \absint( \wp_unslash( $_GET['song_list_id'] ) );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->render_song_list_edit_page( $song_list_id );
	}

	/**
	 * Convert a full file path to a relative path based on the given prefix.
	 *
	 * @param string $path_to_remove The prefix of the path to remove.
	 * @param string $full_path The full file path to convert.
	 * @return string The relative path.
	 */
	public static function convert_full_path_to_relative( string $path_to_remove, string $full_path ): string {
		$normalized_path = \wp_normalize_path( $full_path );
		return \str_replace( \wp_normalize_path( $path_to_remove ) . '/', '', $normalized_path );
	}

	/**
	 * Renders the song list view page.
	 *
	 * @param int         $song_list_id The ID of the song list to view.
	 * @param string|null $date The date of the rehearsal.
	 * @return void
	 */
	public function dmbc_render_song_list_view_page( $song_list_id = 0, $date = null ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->render_song_list_view_page( $song_list_id, $date );
	}

	/**
	 * Renders the song list table page.
	 *
	 * @return void
	 */
	public function dmbc_render_song_list_table_page(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->render_song_list_table_page();
	}

	/**
	 * Renders the song list view page.
	 *
	 * @param int         $song_list_id The ID of the song list to view.
	 * @param string|null $date The date of the rehearsal.
	 * @return string The HTML content of the song list view page.
	 */
	public function render_song_list_view_page( $song_list_id = 0, $date = null ): string {
		if ( ! \is_user_logged_in() ) {
			return '<p>Please log in to view this song list.</p>';
		}

		// if no id and no date provided, find the rehearsal song list that has the lowest date and is greater than or equal to today.
		$song_list = $song_list_id ? \get_post( $song_list_id ) : null;
		if ( $song_list && 'draft' === $song_list->post_status
			&& ! \current_user_can( Plugin::CAP_EDIT_SONGLIST ) && ! \current_user_can( 'manage_options' ) ) {
			return '<p>Rehearsal Song List not found.</p>';
		}
		if ( ! $song_list && ! $date ) {
			$upcoming_song_lists = \get_posts(
				array(
					'post_type'      => Plugin::SONGLIST_POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
				)
			);
			$today               = \current_time( 'Y-m-d' );
			$upcoming_song_lists = array_filter(
				$upcoming_song_lists,
				static function ( $candidate ) use ( $today ) {
					return \get_post_meta( $candidate->ID, Plugin::PERFORMANCE_DATE_META_KEY, true ) >= $today;
				}
			);
			usort(
				$upcoming_song_lists,
				static function ( $first, $second ) {
					$first_date  = \get_post_meta( $first->ID, Plugin::PERFORMANCE_DATE_META_KEY, true );
					$second_date = \get_post_meta( $second->ID, Plugin::PERFORMANCE_DATE_META_KEY, true );

					return strcmp( $first_date, $second_date );
				}
			);
			$song_list = ! empty( $upcoming_song_lists ) ? $upcoming_song_lists[0] : null;
		}

		if ( ( ! $song_list || Plugin::SONGLIST_POST_TYPE !== $song_list->post_type ) && ! $date ) {
			return '<p>Rehearsal Song List not found.</p>';
		}

		$song_list_title = \get_the_title( $song_list );
		$rehearsal_date  = \get_post_meta( $song_list->ID, Plugin::PERFORMANCE_DATE_META_KEY, true );
		if ( empty( $rehearsal_date ) ) {
			$rehearsal_date = date( 'Y-m-d', strtotime( $date ) );
		}
		$items = SongList::normalize_items( \get_post_meta( $song_list->ID, Plugin::SONGS_META_KEY, true ) );

		$song_library_dir  = $this->settings->get_song_library_directory_path();
		$song_library_path = $this->convert_full_path_to_relative( WP_CONTENT_DIR, $song_library_dir );

		ob_start();
		require __DIR__ . '/templates/admin/song-list-view-page.php';
		return PostLinks::for_web( ob_get_clean() );
	}

	/**
	 * Render the page to delete a song list.
	 *
	 * @return bool|string
	 */
	public function dmbc_render_song_list_delete_page(): string {
		if ( isset( $_GET['song_list_id'] ) ) {
			if ( ! isset( $_GET['_wpnonce'] ) || ! is_string( $_GET['_wpnonce'] )
				|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'dmbc_song_list_request' ) ) {
				return '<p>Invalid song list request.</p>';
			}
		}
		$_GET['action'] = 'view';
		$edit_id        = isset( $_GET['song_list_id'] ) ? \absint( \wp_unslash( $_GET['song_list_id'] ) ) : 0;
		$view_page      = $this->render_song_list_view_page( $edit_id );

		ob_start();
		require __DIR__ . '/templates/admin/song-list-delete-page.php';
		return ob_get_clean();
	}

	/**
	 * Render the page that displays the song list table.
	 *
	 * @return string The HTML content of the song list table page.
	 */
	public function render_song_list_table_page(): string {
		global $dmbc_song_lists_table;

		if ( ! \is_user_logged_in() ) {
			return '<p>Please log in to view the rehearsal song lists.</p>';
		}

		if ( isset( $_GET['song_list_id'] ) ) {
			if ( ! isset( $_GET['_wpnonce'] ) || ! is_string( $_GET['_wpnonce'] )
				|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'dmbc_song_list_request' ) ) {
				return '<p>Invalid song list request.</p>';
			}

			$song_list_id = absint( wp_unslash( $_GET['song_list_id'] ) );
			$action       = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
			if ( 'edit' === $action ) {
				return $this->dmbc_render_song_lists_admin_page();
			} elseif ( 'delete' === $action ) {
				return $this->dmbc_render_song_list_delete_page();
			}
			return $this->render_song_list_edit_page( $song_list_id );
		} else {
			return $this->generate_member_song_lists_table_page();
		}
	}

	/**
	 * Render the page to edit a song list.
	 *
	 * @param int $edit_id The ID of the song list to edit.
	 * @return string The HTML content of the song list edit page.
	 */
	public function render_song_list_edit_page( $edit_id = 0 ): string {
		$edit_post      = $edit_id > 0 ? \get_post( $edit_id ) : null;
		if ( $edit_post && 'draft' === $edit_post->post_status
			&& ! \current_user_can( Plugin::CAP_EDIT_SONGLIST ) && ! \current_user_can( 'manage_options' ) ) {
			return '<p>Rehearsal Song List not found.</p>';
		}

		$edit_title     = '';
		$edit_items     = array();
		$edit_notes     = '';
		$rehearsal_date = ''; // Default to the next monday.
		$next_monday    = strtotime( 'next monday' );
		if ( $next_monday ) {
			$rehearsal_date = date( 'Y-m-d', $next_monday );
		}

		if ( $edit_post ) {
			$edit_title     = \get_the_title( $edit_post );
			$edit_items     = SongList::normalize_items( \get_post_meta( $edit_post->ID, Plugin::SONGS_META_KEY, true ) );
			$edit_notes     = \get_post_meta( $edit_post->ID, Plugin::NOTES_META_KEY, true );
			$rehearsal_date = \get_post_meta( $edit_post->ID, Plugin::PERFORMANCE_DATE_META_KEY, true );
		}

		$song_folders                = $this->get_song_folder_choices();
		$song_library_directory_path = $this->settings->get_song_library_directory_path();

		ob_start();
		require __DIR__ . '/templates/admin/song-list-edit-page.php';
		return ob_get_clean();
	}

	/**
	 * Render the song list table view.
	 *
	 * @return bool|string
	 */
	public function generate_member_song_lists_table_page(): string|bool {
		$this->create_song_list_table();
		$this->song_list_table->prepare_items();
		$song_list_table = $this->song_list_table;

		ob_start();
		require __DIR__ . '/templates/admin/song-list-table-page.php';
		return ob_get_clean();
	}

	/**
	 * Renders the rehearsal song lists admin page.
	 *
	 * @return string
	 */
	public function dmbc_render_song_lists_admin_page(): string {
		if ( isset( $_GET['song_list_id'] ) ) {
			if ( ! isset( $_GET['_wpnonce'] ) || ! is_string( $_GET['_wpnonce'] )
				|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'dmbc_song_list_request' ) ) {
				return '<p>Invalid song list request.</p>';
			}
		}
		$edit_id = isset( $_GET['song_list_id'] ) ? \absint( \wp_unslash( $_GET['song_list_id'] ) ) : 0;
		return $this->render_song_list_edit_page( $edit_id );
	}

	/**
	 * Get the list of songs in the song library.
	 *
	 * @return array
	 */
	public function get_song_folder_choices() {
		$song_library_dir = $this->settings->get_song_library_directory_path();

		if ( ! is_dir( $song_library_dir ) ) {
			return array();
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $song_library_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		$choices = array();

		$exclusion_regexes = $this->settings->get_song_library_exclusion_regexes();
		foreach ( $iterator as $path ) {

			$full_path = \wp_normalize_path( $path->getpathname() );
			if ( $path->isDir() && ! \str_contains( $full_path, 'Archived Music' ) ) {
				$exclude = false;

				foreach ( $exclusion_regexes as $regex ) {
					if ( preg_match( '/' . $regex . '/', $full_path ) ) {
						$exclude = true;
						break;
					}
				}

				if ( ! $exclude ) {

					$relative_path = $this->convert_full_path_to_relative( $song_library_dir, $full_path );

					if ( ! empty( $relative_path ) ) {
						$choices[ $full_path ] = $relative_path;
					}
				}
			}
		}

		ksort( $choices, SORT_NATURAL | SORT_FLAG_CASE );

		return $choices;
	}

	/**
	 * Process the user's delete song list request.
	 *
	 * @return void
	 */
	public function handle_delete_song_list_form() {
		if ( ! isset( $_POST['dmbc_delete_song_list'] ) && ! isset( $_POST['dmbc_song_list_id'] ) && ! isset( $_POST['dmbc_song_list_delete_nonce'] ) ) {
			return;
		}

		if ( ! isset( $_POST['dmbc_song_list_delete_nonce'] ) || ! is_string( $_POST['dmbc_song_list_delete_nonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['dmbc_song_list_delete_nonce'] ) ), 'dmbc_delete_song_list' ) ) {
			\wp_die( \esc_html__( 'Invalid song list request. Please reload the page and try again.', 'dmbc-extras' ), '', array( 'response' => 403 ) );
		}

		if ( ! isset( $_POST['dmbc_song_list_id'] ) ) {
			return;
		}

		if ( ! \current_user_can( Plugin::CAP_EDIT_SONGLIST ) && ! \current_user_can( 'manage_options' ) ) {
			die( 'You do not have permission to delete this song list.' );
		}

		$song_list_id = isset( $_POST['dmbc_song_list_id'] ) ? \absint( \wp_unslash( $_POST['dmbc_song_list_id'] ) ) : 0;
		if ( $song_list_id > 0 ) {
			$deleted_post = \wp_delete_post( $song_list_id, true );
			if ( $deleted_post ) {
				\add_action(
					'admin_notices',
					function () {
						echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Rehearsal song list deleted successfully.', 'dmbc-extras' ) . '</p></div>';
					}
				);
				\add_action(
					'admin_menu',
					function () {
						\wp_safe_redirect( \admin_url( 'admin.php?page=dmbc-song-lists' ) );
						exit;
					}
				);
			} else {
				\add_action(
					'admin_notices',
					function () {
						echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Unable to delete the rehearsal song list.', 'dmbc-extras' ) . '</p></div>';
					}
				);
			}
		} else {
			\add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'No rehearsal song list was selected for deletion.', 'dmbc-extras' ) . '</p></div>';
				}
			);
		}
	}

	/**
	 * Sends a rehearsal song list to users who belong to configured roles.
	 *
	 * @param int        $song_list_id The rehearsal song list post ID.
	 * @param array|null $roles        Optional role slugs to notify.
	 * @return array<string> The recipients who were emailed.
	 */
	public function send_song_list_to_roles( int $song_list_id, array|null $roles = null ): array {

		$song_list = \get_post( $song_list_id );
		if ( ! $song_list || Plugin::SONGLIST_POST_TYPE !== $song_list->post_type ) {
			Plugin::instance()->logger()->error( 'DMBC SongListView: Cannot send song list to roles. Invalid song list ID ' . $song_list_id );
			return array();
		}

		if ( 'draft' === $song_list->post_status ) {
			Plugin::instance()->logger()->error( 'DMBC SongListView: Cannot email a draft song list. Song list ID ' . $song_list_id );
			return array();
		}

		$rehearsal_date    = \get_post_meta( $song_list_id, Plugin::PERFORMANCE_DATE_META_KEY, true );
		$subject           = "Rehearsal song list: {$rehearsal_date}";
		$song_list_title   = \get_the_title( $song_list );
		$items             = SongList::normalize_items( \get_post_meta( $song_list_id, Plugin::SONGS_META_KEY, true ) );
		$notes             = \apply_filters( 'the_content', $song_list->post_content );
		$song_library_path = $this->convert_full_path_to_relative( WP_CONTENT_DIR, $this->settings->get_song_library_directory_path() );
		$zip_url           = \add_query_arg(
			array( 'songlist_id' => $song_list_id ),
			\admin_url( 'admin-post.php?action=dmbc_songlist_email_zip' )
		);

		ob_start();
		require __DIR__ . '/templates/song-list-email.php';
		$message = PostLinks::for_email( ob_get_clean(), \get_permalink( $song_list ) );

		return $this->mailer->send_email( $subject, $message, $roles );
	}

	/**
	 * Sends a rehearsal song list to users who belong to one role.
	 *
	 * @param int    $song_list_id The rehearsal song list post ID.
	 * @param string $role         The role slug whose members should receive the list.
	 * @return array<string> The recipients who were emailed.
	 */
	public function send_song_list_to_role( int $song_list_id, string $role ): array {
		return $this->send_song_list_to_roles( $song_list_id, array( $role ) );
	}

	/**
	 * Handles the rehearsal song list form submission.
	 *
	 * Validates the nonce and user capabilities, sanitizes submitted values,
	 * saves the song list post, and stores the selected songs in post meta.
	 *
	 * @return void
	 */
	public function handle_song_list_form(): void {
		if ( isset( $_POST['dmbc_delete_song_list'] ) ) {
			$this->handle_delete_song_list_form();
			return;
		}

		if ( ! isset( $_POST['dmbc_song_list_title'] ) && ! isset( $_POST['dmbc_song_list_id'] ) && ! isset( $_POST['dmbc_song_list_nonce'] ) ) {
			return;
		}

		if ( ! isset( $_POST['dmbc_song_list_nonce'] ) || ! is_string( $_POST['dmbc_song_list_nonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['dmbc_song_list_nonce'] ) ), 'dmbc_create_song_list' ) ) {
			\wp_die( \esc_html__( 'Invalid song list request. Please reload the page and try again.', 'dmbc-extras' ), '', array( 'response' => 403 ) );
		}

		if ( ! \current_user_can( Plugin::CAP_EDIT_SONGLIST ) && ! \current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['dmbc_song_list_status'] ) && ! is_string( $_POST['dmbc_song_list_status'] ) ) {
			\wp_die( \esc_html__( 'Invalid song list status. Please select Draft or Published.', 'dmbc-extras' ), '', array( 'response' => 400 ) );
		}
		$post_status = isset( $_POST['dmbc_song_list_status'] )
			? \sanitize_key( \wp_unslash( $_POST['dmbc_song_list_status'] ) )
			: 'publish';
		if ( ! in_array( $post_status, array( 'draft', 'publish' ), true ) ) {
			\wp_die( \esc_html__( 'Invalid song list status. Please select Draft or Published.', 'dmbc-extras' ), '', array( 'response' => 400 ) );
		}

		$title          = isset( $_POST['dmbc_song_list_title'] ) ? \sanitize_text_field( \wp_unslash( $_POST['dmbc_song_list_title'] ) ) : '';
		$content        = isset( $_POST['dmbc_notes'] ) ? \wp_kses_post( \wp_unslash( $_POST['dmbc_notes'] ) ) : '';
		$song_list_id   = isset( $_POST['dmbc_song_list_id'] ) ? \absint( \wp_unslash( $_POST['dmbc_song_list_id'] ) ) : 0;
		$rehearsal_date = isset( $_POST['dmbc_performance_date'] ) ? \sanitize_text_field( \wp_unslash( $_POST['dmbc_performance_date'] ) ) : '';
		if ( ! empty( $rehearsal_date ) ) {
			$date = \DateTime::createFromFormat( '!Y-m-d', $rehearsal_date );
			if ( ! $date || $date->format( 'Y-m-d' ) !== $rehearsal_date ) {
				$rehearsal_date = '';
			}
		}

		$submitted_rehearsal_items = isset( $_POST['dmbc_rehearsal_items'] )
			? \map_deep( \wp_unslash( $_POST['dmbc_rehearsal_items'] ), 'sanitize_text_field' )
			: array();

		if ( ! empty( $submitted_rehearsal_items ) && is_array( $submitted_rehearsal_items ) ) {
			$song_library_dir = $this->settings->get_song_library_directory_path();
			$selected_items   = array();
			foreach ( $submitted_rehearsal_items as $raw_item ) {
				if ( ! is_array( $raw_item ) || ! isset( $raw_item['value'] ) ) {
					continue;
				}
				$type  = isset( $raw_item['type'] ) && SongList::TYPE_NOTE === \sanitize_key( (string) $raw_item['type'] )
					? SongList::TYPE_NOTE
					: SongList::TYPE_SONG;
				$value = trim( (string) $raw_item['value'] );
				if ( SongList::TYPE_SONG === $type ) {
					$value = $this->convert_full_path_to_relative( $song_library_dir, $value );
				}
				if ( '' === $value ) {
					continue;
				}
				$selected_items[] = array(
					'type'  => $type,
					'value' => $value,
				);
			}

			$selected_items = array_values( array_unique( $selected_items, SORT_REGULAR ) );
		} else {
			\add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Please select songs for the rehearsal song list.', 'dmbc-extras' ) . '</p></div>';
				}
			);
			return;
		}

		if ( empty( $title ) ) {
			\add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Please enter a title for the rehearsal song list.', 'dmbc-extras' ) . '</p></div>';
				}
			);
			return;
		}

		$post_data = array(
			'ID'           => $song_list_id,
			'post_type'    => Plugin::SONGLIST_POST_TYPE,
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => $post_status,
		);

		$post_id = $song_list_id > 0 ? \wp_update_post( $post_data, true ) : \wp_insert_post( $post_data, true );

		if ( \is_wp_error( $post_id ) ) {
			\add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error is-dismissible"><p>' . \esc_html__( 'Unable to save the rehearsal song list.', 'dmbc-extras' ) . '</p></div>';
				}
			);
			return;
		}

		/* Ensure selected rehearsal items are stored explicitly in post meta on updates and creates. */
		\update_post_meta( $post_id, Plugin::SONGS_META_KEY, $selected_items );
		\update_post_meta( $post_id, Plugin::PERFORMANCE_DATE_META_KEY, $rehearsal_date );
		\update_post_meta( $post_id, Plugin::NOTES_META_KEY, $content );

		\clean_post_cache( $post_id );
		if ( 'publish' === $post_status ) {
			$this->send_song_list_to_roles( $post_id );
		}

		$action = 'draft' === $post_status
			? __( 'Rehearsal song list saved as a draft.', 'dmbc-extras' )
			: ( $song_list_id > 0 ? __( 'Rehearsal song list updated successfully.', 'dmbc-extras' ) : __( 'Rehearsal song list created successfully.', 'dmbc-extras' ) );
		\add_action(
			'admin_notices',
			function () use ( $action ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $action ) . '</p></div>';
			}
		);

		$redirect_url = \add_query_arg(
			array( 'dmbc_song_list_saved' => $post_status ),
			\admin_url( 'admin.php?page=dmbc-songlists-menu' )
		);
		if ( ! \wp_safe_redirect( $redirect_url, 303 ) ) {
			Plugin::instance()->logger()->error( 'DMBC SongListView: Unable to redirect after saving song list ' . $post_id );
			return;
		}
		$this->finish_song_list_redirect();
	}

	/**
	 * Stop rendering the editor after a successful redirect.
	 */
	protected function finish_song_list_redirect(): void {
		exit;
	}
} // End of SongListView class
