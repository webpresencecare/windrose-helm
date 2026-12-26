<?php
/**
 * Make a network: the rules it applies (the conversion itself runs on a single site: Windrose Shiplaunch's
 * tests/e2e/existing-single-helm.spec.mjs), and the redirect of old post addresses on the network.
 *
 * @package Windrose\Helm
 */

use Windrose\Helm\Network_Maker;
use Windrose\Helm\Old_Addresses;

/**
 * Make a network tests.
 */
class NetworkMakerTest extends WP_UnitTestCase {

	public function test_post_addresses_keep_the_structure_with_blog_in_front(): void {
		$this->assertSame( '/blog/%postname%/', Network_Maker::structure( '/%postname%/', false, 'keep' ) );
		$this->assertSame( '/blog/%year%/%postname%/', Network_Maker::structure( '/%year%/%postname%/', false, 'keep' ) );
		$this->assertSame( '/blog/%postname%/', Network_Maker::structure( '%postname%/', false, 'keep' ) );
		$this->assertSame( '/blog/%postname%/', Network_Maker::structure( '/blog/%postname%/', false, 'keep' ) );
		// Subdomains: no prefix needed. Plain addresses stay plain. index.php structures: core's default.
		$this->assertSame( '/%postname%/', Network_Maker::structure( '/%postname%/', true, 'keep' ) );
		$this->assertSame( '', Network_Maker::structure( '', false, 'keep' ) );
		$this->assertNull( Network_Maker::structure( '/index.php/%postname%/', false, 'keep' ) );
		$this->assertNull( Network_Maker::structure( '/%postname%/', false, 'default' ) );
	}

	public function test_config_lines(): void {
		$lines = Network_Maker::config_lines( 'example.com', '/site/', false );
		$this->assertStringContainsString( "define( 'SUBDOMAIN_INSTALL', false );", $lines );
		$this->assertStringContainsString( "define( 'DOMAIN_CURRENT_SITE', 'example.com' );", $lines );
		$this->assertStringContainsString( "define( 'PATH_CURRENT_SITE', '/site/' );", $lines );
		$this->assertStringContainsString( "define( 'SUBDOMAIN_INSTALL', true );", Network_Maker::config_lines( 'example.com', '/', true ) );
		$this->assertStringContainsString( "define( 'DOMAIN_CURRENT_SITE', 'it\\'s.example' );", Network_Maker::config_lines( "it's.example", '/', false ) );
		$this->assertSame( "'a\\\\b\\'c'", Network_Maker::php_string( "a\\b'c" ) );
	}

	public function test_config_lines_go_above_the_stop_editing_line_once(): void {
		$sample   = "<?php\ndefine( 'DB_NAME', 'x' );\n/* That's all, stop editing! Happy publishing. */\nrequire_once ABSPATH . 'wp-settings.php';\n";
		$lines    = Network_Maker::config_lines( 'example.com', '/', false );
		$contents = Network_Maker::add_config( $sample, $lines );
		$this->assertIsString( $contents );
		$this->assertLessThan( strpos( $contents, "/* That's all" ), strpos( $contents, "define( 'MULTISITE', true );" ) );
		$this->assertNull( Network_Maker::add_config( $contents, $lines ) );
		$this->assertNull( Network_Maker::add_config( "<?php\n// no place\n", $lines ) );
	}

	public function test_nginx_rules(): void {
		$this->assertStringContainsString( 'rewrite ^/site/[_0-9a-zA-Z-]+(/wp-.*) /site$1 last;', Network_Maker::nginx_rules( '/site/', false ) );
		$this->assertStringNotContainsString( 'rewrite', Network_Maker::nginx_rules( '/', true ) );
	}

	public function test_old_post_addresses_find_their_blog_form(): void {
		$this->set_permalink_structure( '/blog/%postname%/' );
		self::factory()->post->create(
			array(
				'post_name'   => 'welcome',
				'post_status' => 'publish',
			)
		);
		$this->assertSame( home_url( '/blog/welcome/' ), Old_Addresses::target( 'welcome/' ) );
		$this->assertSame( home_url( '/blog/welcome/' ), Old_Addresses::target( '/welcome/' ) );
		$this->assertSame( '', Old_Addresses::target( 'missing/' ) );
		$this->assertSame( '', Old_Addresses::target( 'blog/welcome/' ) );
		$this->assertSame( '', Old_Addresses::target( 'wp-admin/' ) );
		$this->assertSame( '', Old_Addresses::target( '' ) );
	}

	public function test_old_post_addresses_are_found_after_wordpress_default_for_networks(): void {
		// Before the conversion: /%postname%/. After it, core's default for a subdirectory network.
		$this->set_permalink_structure( '/blog/%year%/%monthnum%/%day%/%postname%/' );
		$post = self::factory()->post->create(
			array(
				'post_name'   => 'welcome',
				'post_status' => 'publish',
				'post_date'   => '2025-03-04 10:00:00',
			)
		);
		self::factory()->post->create(
			array(
				'post_name'   => 'unseen',
				'post_status' => 'draft',
			)
		);
		$this->assertSame( '', Old_Addresses::target( 'welcome/' ), 'Nothing is known about the structure before.' );

		Old_Addresses::remember( '/%postname%/', '/blog/%year%/%monthnum%/%day%/%postname%/' );
		$this->assertSame( '/%postname%/', get_option( Old_Addresses::OPTION ) );
		$this->assertSame( home_url( '/blog/2025/03/04/welcome/' ), Old_Addresses::target( 'welcome/' ) );
		$this->assertSame( home_url( '/blog/2025/03/04/welcome/' ), Old_Addresses::target( '/welcome' ) );
		$this->assertSame( '', Old_Addresses::target( 'missing/' ) );
		$this->assertSame( '', Old_Addresses::target( 'unseen/' ), 'A draft has no address to send anyone to.' );
		$this->assertSame( '', Old_Addresses::target( 'elsewhere/welcome/' ), 'Not the address the post had.' );
		$this->assertSame( '', Old_Addresses::target( 'blog/2025/03/04/welcome/' ), 'Already the new address.' );
		$this->assertSame( get_permalink( $post ), Old_Addresses::target( 'welcome/' ) );

		// The exact post, where WordPress's own guess takes the first whose name starts the same way.
		$longer = self::factory()->post->create(
			array(
				'post_name'   => 'welcome-back',
				'post_status' => 'publish',
				'post_date'   => '2025-05-06 10:00:00',
			)
		);
		$this->assertSame( get_permalink( $post ), Old_Addresses::target( 'welcome/' ) );
		$this->assertSame( get_permalink( $longer ), Old_Addresses::target( 'welcome-back/' ) );
	}

	public function test_old_dated_and_numbered_addresses_are_found_only_when_they_are_the_posts_own(): void {
		$this->set_permalink_structure( '/blog/%postname%/' );
		$post = self::factory()->post->create(
			array(
				'post_name'   => 'welcome',
				'post_status' => 'publish',
				'post_date'   => '2025-03-04 10:00:00',
			)
		);
		// A subdomain network with core's default: no /blog, the dates are new in the address.
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		update_option( Old_Addresses::OPTION, '/archives/%post_id%' );
		// WordPress's own guess goes by the post name: it has nothing for an address that held the post's ID.
		$this->go_to( home_url( "/archives/$post" ) );
		$this->assertTrue( is_404() );
		$this->assertFalse( redirect_guess_404_permalink() );
		$this->assertSame( home_url( '/2025/03/04/welcome/' ), Old_Addresses::target( "archives/$post" ) );
		$this->assertSame( '', Old_Addresses::target( 'archives/999999' ) );
		$this->assertSame( '', Old_Addresses::target( "archive/$post" ) );

		// An old structure that already started with /blog, and a post named like one of WordPress's folders.
		update_option( Old_Addresses::OPTION, '/blog/%postname%/' );
		$this->assertSame( home_url( '/2025/03/04/welcome/' ), Old_Addresses::target( 'blog/welcome/' ) );
		$tips = self::factory()->post->create(
			array(
				'post_name'   => 'wp-cli-tips',
				'post_status' => 'publish',
				'post_date'   => '2025-03-05 10:00:00',
			)
		);
		$this->assertSame( get_permalink( $tips ), Old_Addresses::target( 'blog/wp-cli-tips/' ) );
		$this->assertSame( '', Old_Addresses::target( 'wp-content/uploads/2025/03/missing.jpg' ) );
		$this->assertSame( '', Old_Addresses::target( 'wp-includes' ) );

		// A post name in another script: stored as codes in small letters, often asked for in capitals.
		update_option( Old_Addresses::OPTION, '/%postname%/' );
		$arabic = self::factory()->post->create(
			array(
				'post_title'  => 'مرحبا',
				'post_status' => 'publish',
				'post_date'   => '2025-03-06 10:00:00',
			)
		);
		$name   = (string) get_post_field( 'post_name', $arabic );
		$this->assertSame( strtolower( $name ), $name );
		$this->assertStringContainsString( '%d9%85', $name );
		$this->assertSame( get_permalink( $arabic ), Old_Addresses::target( strtoupper( $name ) . '/' ) );
		$this->assertSame( get_permalink( $arabic ), Old_Addresses::target( $name . '/' ) );
		$this->assertSame( get_permalink( $post ), Old_Addresses::target( 'Welcome/' ), 'Capitals in a plain name too.' );

		update_option( Old_Addresses::OPTION, '/%year%/%postname%.html' );
		$this->assertSame( home_url( '/2025/03/04/welcome/' ), Old_Addresses::target( '2025/welcome.html' ) );
		$this->assertSame( '', Old_Addresses::target( '2024/welcome.html' ), 'Another year: not this post\'s old address.' );
	}

	public function test_what_is_kept_of_the_structure_before_the_conversion(): void {
		Old_Addresses::remember( '', '/blog/%year%/%monthnum%/%day%/%postname%/' );
		$this->assertSame( '', (string) get_option( Old_Addresses::OPTION, '' ), 'Plain addresses go on working: nothing to keep.' );
		Old_Addresses::remember( '/%postname%/', '/%postname%/' );
		$this->assertSame( '', (string) get_option( Old_Addresses::OPTION, '' ), 'Unchanged (a subdomain network that keeps its structure).' );
		Old_Addresses::remember( '/%postname%/', '/blog/%postname%/' );
		$this->assertSame( '/%postname%/', Old_Addresses::old_structure() );

		// A network made before the structure was kept: 1, and the structure today tells the one before.
		update_option( Old_Addresses::OPTION, '1' );
		$this->set_permalink_structure( '/blog/%postname%/' );
		$this->assertSame( '/%postname%/', Old_Addresses::old_structure() );
		$this->set_permalink_structure( '/%postname%/' );
		$this->assertSame( '', Old_Addresses::old_structure() );
		update_option( Old_Addresses::OPTION, 'not a structure' );
		$this->assertSame( '', Old_Addresses::old_structure() );
	}

	public function test_the_redirect_is_only_hooked_after_a_conversion_on_the_main_site(): void {
		remove_all_actions( 'template_redirect' );
		Old_Addresses::init();
		$this->assertFalse( has_action( 'template_redirect', array( Old_Addresses::class, 'redirect' ) ) );
		update_option( Old_Addresses::OPTION, '1' );
		Old_Addresses::init();
		$this->assertSame( 9, has_action( 'template_redirect', array( Old_Addresses::class, 'redirect' ) ) );
		remove_all_actions( 'template_redirect' );
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		update_option( Old_Addresses::OPTION, '1' );
		Old_Addresses::init();
		restore_current_blog();
		$this->assertFalse( has_action( 'template_redirect', array( Old_Addresses::class, 'redirect' ) ) );
	}

	public function test_backups_are_copies_next_to_the_file_and_never_overwritten(): void {
		$dir = get_temp_dir() . 'windrose-helm-backup-' . wp_generate_password( 8, false );
		mkdir( $dir );
		$file = $dir . '/wp-config.php';
		file_put_contents( $file, 'first' );
		chmod( $file, 0600 );
		$this->assertSame( $dir . '/wp-config.backup.php', Network_Maker::backup( $file, 'wp-config.backup', '.php' ) );
		// The copy keeps the permissions of the file it copies.
		clearstatcache();
		$this->assertSame( 0600, fileperms( $dir . '/wp-config.backup.php' ) & 0777 );
		file_put_contents( $file, 'second' );
		$second = Network_Maker::backup( $file, 'wp-config.backup', '.php' );
		$this->assertMatchesRegularExpression( '#/wp-config\.backup-\d{8}-\d{6}\.php$#', $second );
		$this->assertSame( 'first', file_get_contents( $dir . '/wp-config.backup.php' ) );
		$this->assertSame( 'second', file_get_contents( $second ) );
		$this->assertSame( '', Network_Maker::backup( $dir . '/missing', '.htaccess', '.backup' ) );
		array_map( 'unlink', glob( $dir . '/*' ) );
		rmdir( $dir );
	}

	public function test_make_refuses_on_a_network(): void {
		$result = Network_Maker::make( 'subdirectory', 'keep', 'Test' );
		$this->assertWPError( $result );
		$this->assertSame( 'This site is already part of a network.', $result->get_error_message() );
	}
}
