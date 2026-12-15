<?php
/**
 * Song list notification email template.
 *
 * @package DmbcTools
 *
 * @var string $song_list_title
 * @var string $rehearsal_date
 * @var array  $items
 * @var string $song_library_path
 * @var string $notes
 * @var string $zip_url
 */

if ( ! \defined( 'ABSPATH' ) ) {
	return;
}
?>
<div class="dmbc-songlist-email">
	<h1 class="dmbc-songlist-email-title"><?php echo \esc_html( $song_list_title ); ?> for <?php echo \esc_html( $rehearsal_date ); ?></h1>
	<p class="dmbc-songlist-email-download"><a class="dmbc-songlist-email-link" href="<?php echo \esc_url( $zip_url ); ?>"><?php \esc_html_e( 'Download playlist and music (ZIP)', 'dmbc-tools' ); ?></a></p>
	<?php if ( ! empty( $items ) ) : ?>
		<h2 class="dmbc-songlist-email-heading"><?php \esc_html_e( 'Rehearsal items', 'dmbc-extras' ); ?></h2>
		<ul class="dmbc-songlist-email-items">
			<?php foreach ( $items as $item ) : ?>
				<?php if ( DmbcTools\SongList::TYPE_NOTE === $item['type'] ) : ?>
					<li class="dmbc-songlist-email-item dmbc-songlist-email-note"><?php echo \esc_html( $item['value'] ); ?></li>
				<?php else : ?>
					<?php
					$song_path     = $item['value'];
					$song_url_path = DmbcTools\SongListView::convert_full_path_to_relative( WP_CONTENT_DIR, $song_path );
					$song_url      = \trailingslashit( \content_url( "$song_library_path/$song_url_path" ) );
					?>
					<li class="dmbc-songlist-email-item"><a class="dmbc-songlist-email-link" href="<?php echo \esc_url( $song_url ); ?>"><?php echo \esc_html( $song_path ); ?></a></li>
				<?php endif; ?>
			<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<p><?php \esc_html_e( 'No songs selected for this list.', 'dmbc-extras' ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== trim( $notes ) ) : ?>
		<h2 class="dmbc-songlist-email-heading"><?php \esc_html_e( 'Notes', 'dmbc-extras' ); ?></h2>
		<div><?php echo \wp_kses_post( $notes ); ?></div>
	<?php endif; ?>
</div>