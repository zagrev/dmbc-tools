<?php

use DmbcTools\Navigation;
use DmbcTools\Plugin;

final class NavigationTest extends DmbcUnitTestBase {
	protected function setUp(): void {
		parent::setUp();
		Plugin::instance()->run();
	}

	public function test_members_only_link_is_hidden_for_guests(): void {
		$GLOBALS['dmbc_test_state']['logged_in'] = false;
		$this->assertSame( '', $this->render_members_link() );
	}

	public function test_members_only_link_is_hidden_for_logged_in_non_members(): void {
		$GLOBALS['dmbc_test_state']['current_user']->roles = array( 'subscriber' );
		$this->assertSame( '', $this->render_members_link() );
	}

	public function test_members_only_link_is_visible_for_logged_in_members(): void {
		$GLOBALS['dmbc_test_state']['current_user']->roles = array( 'um_member' );
		$link = '<a href="/account/">Members Only</a>';
		$this->assertSame( $link, $this->render_members_link( $link ) );
	}

	public function test_other_navigation_links_are_not_filtered(): void {
		$block = array( 'attrs' => array( 'label' => 'About Us' ) );
		$content = '<a href="/about-us/">About Us</a>';
		$this->assertSame( $content, $this->navigation_filter()( $content, $block ) );
		$this->assertSame( $content, $this->navigation_filter()( $content, array() ) );
	}

	public function test_members_only_submenu_preserves_member_visibility(): void {
		$filter = $this->get_registered_actions( 'render_block_core/navigation-submenu' )[0];
		$block = array( 'attrs' => array( 'label' => 'Members Only' ) );
		$content = '<li>Members Only<ul><li>Learning Tracks</li></ul></li>';

		$GLOBALS['dmbc_test_state']['logged_in'] = false;
		$this->assertSame( '', $filter( $content, $block ) );
		$GLOBALS['dmbc_test_state']['logged_in'] = true;
		$GLOBALS['dmbc_test_state']['current_user']->roles = array( 'subscriber' );
		$this->assertSame( '', $filter( $content, $block ) );
		$GLOBALS['dmbc_test_state']['current_user']->roles = array( 'um_member' );
		$this->assertSame( $content, $filter( $content, $block ) );
		$this->assertSame( $content, $filter( $content, array( 'attrs' => array( 'label' => 'About Us' ) ) ) );
	}

	public function test_login_link_is_hidden_only_after_login(): void {
		$filter = $this->navigation_filter();
		$block = array( 'attrs' => array( 'label' => 'Login' ) );
		$content = '<a href="/login/">Login</a>';
		$this->assertSame( '', $filter( $content, $block ) );
		$GLOBALS['dmbc_test_state']['logged_in'] = false;
		$this->assertSame( $content, $filter( $content, $block ) );
	}

	public function test_admin_and_logoff_links_use_wordpress_urls(): void {
		$filter = $this->get_registered_actions( 'render_block_data' )[0];
		$block = array(
			'blockName' => 'core/navigation-link',
			'attrs'     => array( 'className' => 'custom-class dmbc-nav-admin', 'url' => '/wp-admin/' ),
		);
		$this->assertSame( admin_url(), $filter( $block )['attrs']['url'] );
		$block['attrs']['className'] = 'dmbc-nav-logoff custom-class';
		$result = $filter( $block );
		$this->assertStringContainsString( 'action=logout&_wpnonce=test-logout-nonce', $result['attrs']['url'] );
		$this->assertSame( home_url( '/' ), $GLOBALS['dmbc_test_state']['logout_redirect'] );
		$block['attrs']['className'] = 'ordinary-link';
		$this->assertSame( $block, $filter( $block ) );
		$block['blockName'] = 'core/group';
		$block['attrs']['className'] = 'dmbc-nav-logoff';
		$this->assertSame( $block, $filter( $block ) );
		$this->assertSame( array( 'blockName' => 'core/navigation-link' ), $filter( array( 'blockName' => 'core/navigation-link' ) ) );
	}

	public function test_learning_tracks_link_uses_wordpress_route(): void {
		$filter = $this->get_registered_actions( 'render_block_data' )[0];
		$block = array(
			'blockName' => 'core/navigation-link',
			'attrs'     => array( 'className' => "custom-class\t dmbc-nav-learning-tracks", 'url' => '/old-learning-tracks/' ),
		);
		$this->assertSame( home_url( '/learning-tracks/' ), $filter( $block )['attrs']['url'] );
	}

	public function test_navigation_script_loads_from_plugin(): void {
		$callback = $this->get_registered_actions( 'wp_enqueue_scripts' )[0];
		$this->assertSame( array( Navigation::class, 'enqueue_navigation' ), $callback );
		$callback();
		$this->assertSame(
			array(
				'src'  => 'http://example.test/wp-content/plugins/dmbc-tools/src/header-navigation.js',
				'deps' => array(),
				'ver'  => (string) filemtime( dirname( __DIR__ ) . '/src/header-navigation.js' ),
				'args' => true,
			),
			$GLOBALS['dmbc_test_state']['enqueued_scripts']['dmbc-tools-navigation']
		);
	}

	private function render_members_link( string $content = '<a href="/account/">Members Only</a>' ): string {
		$block = array( 'attrs' => array( 'label' => 'Members Only' ) );
		return $this->navigation_filter()( $content, $block );
	}

	private function navigation_filter(): callable {
		return $this->get_registered_actions( 'render_block_core/navigation-link' )[0];
	}
}
