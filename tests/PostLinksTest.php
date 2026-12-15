<?php

use DmbcTools\PostLinks;

final class PostLinksTest extends DmbcUnitTestBase {
	public function test_web_links_are_relative_only_for_the_same_site(): void {
		$html = '<a href="http://example.test/members/?a=1&amp;b=2#news">News</a>'
			. '<a href="https://elsewhere.test/members/">External</a>'
			. '<img src="http://example.test/wp-content/photo.jpg">'
			. '<a href="mailto:member@example.test">Mail</a><a href="#notes">Notes</a>';
		$result = PostLinks::for_web( $html );

		$this->assertStringContainsString( 'href="/members/?a=1&amp;b=2#news"', $result );
		$this->assertStringContainsString( 'href="https://elsewhere.test/members/"', $result );
		$this->assertStringContainsString( 'src="/wp-content/photo.jpg"', $result );
		$this->assertStringContainsString( 'href="mailto:member@example.test"', $result );
		$this->assertStringContainsString( 'href="#notes"', $result );
	}

	public function test_email_links_and_images_resolve_against_source_post(): void {
		$html = '<a href="/members/?a=1&amp;b=2#news">News</a>'
			. '<a href="../schedule/">Schedule</a><a href="#notes">Notes</a>'
			. '<img src="/wp-content/photo.jpg">'
			. '<a href="//elsewhere.test/help">Help</a><a href="tel:+15555555555">Call</a>';
		$result = PostLinks::for_email( $html, 'https://example.test/news/update/' );

		$this->assertStringContainsString( 'href="https://example.test/members/?a=1&amp;b=2#news"', $result );
		$this->assertStringContainsString( 'href="https://example.test/news/schedule/"', $result );
		$this->assertStringContainsString( 'href="https://example.test/news/update/#notes"', $result );
		$this->assertStringContainsString( 'src="https://example.test/wp-content/photo.jpg"', $result );
		$this->assertStringContainsString( 'href="https://elsewhere.test/help"', $result );
		$this->assertStringContainsString( 'href="tel:+15555555555"', $result );
	}

	public function test_query_permalink_fragments_and_homepage_links_preserve_their_targets(): void {
		$this->assertSame(
			'http://example.test/?p=42#notes',
			PostLinks::format_url( '#notes', true, 'http://example.test/?p=42' )
		);
		$this->assertSame( '/', PostLinks::format_url( 'http://example.test', false, 'http://example.test/' ) );
		$this->assertSame( '/?p=42', PostLinks::format_url( 'http://example.test?p=42', false, 'http://example.test/' ) );
	}

	public function test_member_update_email_formats_relative_content_without_changing_the_post(): void {
		$post = new WP_Post( 82 );
		$post->post_title = 'Practice';
		$post->post_content = '<p><a href="/members/">Members</a><img src="/wp-content/chart.jpg"></p>';
		$original = $post->post_content;

		$result = \DmbcTools\format_member_update_post( $post );

		$this->assertStringContainsString( 'href="http://example.test/members/"', $result );
		$this->assertStringContainsString( 'src="http://example.test/wp-content/chart.jpg"', $result );
		$this->assertSame( $original, $post->post_content );
		$this->assertStringNotContainsString( 'style=', $result );
		$this->assertStringNotContainsString( '<style>', $result );
		$this->assertStringContainsString( 'class="dmbc-member-email"', $result );
	}
}
