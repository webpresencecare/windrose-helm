<?php
/**
 * Old post addresses of a site Windrose Helm made a network (Network_Maker). The conversion changes the main site's
 * post address structure: "keep the current structure" puts /blog in front (/%postname%/ became /blog/%postname%/),
 * "WordPress's default for networks" replaces it (/blog/%year%/%monthnum%/%day%/%postname%/, or without /blog on a
 * subdomain network). WordPress's own guess for a missing address goes by the start of the post name and knows nothing
 * of an address that held the post's ID, so on the main site a missing address is redirected (301) to the post it
 * named: first its /blog/ form when that is a post, then the post whose address under the old structure is exactly the
 * one asked for.
 *
 * Main site option windrose_helm_old_addresses: the structure before the conversion (removed on uninstall). Networks
 * made before 0.6.11 hold 1: the old structure is then today's without its /blog.
 *
 * @package Windrose\Helm
 */

declare( strict_types=1 );

namespace Windrose\Helm;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redirects old post addresses.
 */
final class Old_Addresses {

	public const OPTION = 'windrose_helm_old_addresses';

	/**
	 * Hooks the redirect on the main site, when the conversion changed the structure.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( is_main_site() && '' !== (string) get_option( self::OPTION, '' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 9 );
		}
	}

	/**
	 * Keeps the structure the main site had before the conversion, when the conversion changed it. Nothing to keep for
	 * plain addresses (?p=123): they go on working.
	 *
	 * @param string $old The structure before.
	 * @param string $now The structure after.
	 * @return void
	 */
	public static function remember( string $old, string $now ): void {
		if ( '' !== $old && $old !== $now ) {
			update_option( self::OPTION, $old );
		}
	}

	/**
	 * The structure before the conversion, or '' when none is known.
	 *
	 * @return string
	 */
	public static function old_structure(): string {
		$stored = (string) get_option( self::OPTION, '' );
		if ( '1' !== $stored ) {
			return str_starts_with( $stored, '/' ) ? $stored : '';
		}
		$now = (string) get_option( 'permalink_structure', '' );
		return str_starts_with( $now, '/blog/' ) ? substr( $now, 5 ) : '';
	}

	/**
	 * The new address of an old one, or '' (the path relative to the site's address, without the query string).
	 *
	 * @param string $path Path relative to the home address, for example "welcome/".
	 * @return string
	 */
	public static function target( string $path ): string {
		$path = ltrim( $path, '/' );
		// WordPress's own folders are never a post's address.
		if ( '' === $path || 1 === preg_match( '#^wp-(admin|content|includes)(/|$)#', $path ) ) {
			return '';
		}
		if ( ! str_starts_with( $path, 'blog/' ) ) {
			$url = home_url( '/blog/' . $path );
			if ( url_to_postid( $url ) > 0 ) {
				return $url;
			}
		}
		$old   = self::old_structure();
		$asked = self::comparable( $path );
		foreach ( self::candidates( $path, $old ) as $post_id ) {
			if ( self::comparable( self::old_path( $post_id, $old ) ) === $asked ) {
				$now = (string) get_permalink( $post_id );
				return self::comparable( (string) wp_parse_url( $now, PHP_URL_PATH ) ) === self::comparable( (string) wp_parse_url( home_url( '/' . $path ), PHP_URL_PATH ) ) ? '' : $now;
			}
		}
		return '';
	}

	/**
	 * A path as it is compared: without its last slash, decoded and in small letters. WordPress stores a post name in
	 * another script as codes in small letters (%d9%85); browsers and other tools often send them in capitals.
	 *
	 * @param string $path A path.
	 * @return string
	 */
	private static function comparable( string $path ): string {
		return strtolower( rawurldecode( untrailingslashit( ltrim( $path, '/' ) ) ) );
	}

	/**
	 * Published posts an old address may have named: by the post name or the post ID the old structure puts in it. A
	 * candidate only counts when its whole old address is the one asked for (target()).
	 *
	 * @param string $path Path relative to the home address, without a leading slash.
	 * @param string $old  The structure before the conversion.
	 * @return list<int>
	 */
	private static function candidates( string $path, string $old ): array {
		if ( '' === $old || ( ! str_contains( $old, '%postname%' ) && ! str_contains( $old, '%post_id%' ) ) ) {
			return array();
		}
		$pattern = '';
		foreach ( (array) preg_split( '/(%[a-z_]+%)/', trim( $old, '/' ), -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
			$part = (string) $part;
			if ( '%postname%' === $part ) {
				$pattern .= '(?P<name>[^/]+)';
			} elseif ( '%post_id%' === $part ) {
				$pattern .= '(?P<id>[0-9]+)';
			} elseif ( 1 === preg_match( '/^%[a-z_]+%$/', $part ) ) {
				$pattern .= '.+?';
			} else {
				$pattern .= preg_quote( $part, '#' );
			}
		}
		if ( 1 !== preg_match( '#^' . $pattern . '/?$#', $path, $found ) ) {
			return array();
		}
		if ( isset( $found['id'] ) && '' !== $found['id'] ) {
			$post = get_post( (int) $found['id'] );
			return $post && 'post' === $post->post_type && 'publish' === $post->post_status ? array( $post->ID ) : array();
		}
		$ids = get_posts(
			array(
				'name'             => sanitize_title_for_query( rawurldecode( (string) ( $found['name'] ?? '' ) ) ),
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'posts_per_page'   => 5,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * A post's address as it was under the old structure, relative to the home address.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $old     The structure before the conversion.
	 * @return string
	 */
	private static function old_path( int $post_id, string $old ): string {
		$as_before = static fn(): string => $old;
		add_filter( 'pre_option_permalink_structure', $as_before );
		$url       = (string) get_permalink( $post_id );
		remove_filter( 'pre_option_permalink_structure', $as_before );
		$home = trailingslashit( home_url() );
		return str_starts_with( $url, $home ) ? substr( $url, strlen( $home ) ) : '';
	}

	/**
	 * On a missing address, redirects to the post it named (target()).
	 *
	 * @return void
	 */
	public static function redirect(): void {
		if ( ! is_404() ) {
			return;
		}
		$request = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		$path    = (string) wp_parse_url( $request, PHP_URL_PATH );
		$home    = (string) wp_parse_url( trailingslashit( home_url() ), PHP_URL_PATH );
		if ( '' === $path || ! str_starts_with( $path, $home ) ) {
			return;
		}
		$target = self::target( substr( $path, strlen( $home ) ) );
		if ( '' === $target ) {
			return;
		}
		$query = (string) wp_parse_url( $request, PHP_URL_QUERY );
		wp_safe_redirect( '' === $query ? $target : $target . '?' . $query, 301 );
		exit;
	}
}
