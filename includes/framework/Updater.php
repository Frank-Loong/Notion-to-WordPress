<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Offers the releases on GitHub as updates, on the same pages as those from WordPress.org.
 *
 * WordPress asks twice a day, because the plugin header has an "Update URI", and installs an
 * update only when an administrator chooses it or has switched on automatic updates.
 */
final class Updater {

	private const REPOSITORY = 'Frank-Loong/Foldship';
	private const SLUG       = 'foldship';

	public static function register(): void {
		add_filter( 'update_plugins_github.com', array( self::class, 'find_update' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( self::class, 'keep_folder' ), 10, 4 );
		add_filter( 'plugins_api', array( self::class, 'describe' ), 10, 3 );
	}

	/**
	 * The newest version, whether or not it is installed already. Beta versions are only offered to
	 * sites that use one.
	 *
	 * @param array<string, mixed>|false $update
	 * @param array<string, string>      $plugin Plugin header.
	 * @return array<string, mixed>|false
	 */
	public static function find_update( $update, array $plugin, string $file ) {
		if ( plugin_basename( FOLDSHIP_FILE ) !== $file ) {
			return $update; // Another plugin from GitHub.
		}
		$beta   = str_contains( $plugin['Version'], '-' );
		$newest = null;
		foreach ( (array) json_decode( self::get( '/releases?per_page=20' ), true ) as $release ) {
			$version  = ltrim( (string) ( $release['tag_name'] ?? '' ), 'v' );
			$packages = array_column( $release['assets'] ?? array(), 'browser_download_url', 'name' );
			$package  = $packages[ self::SLUG . "-$version.zip" ] ?? '';
			if ( '' !== $package && ( $beta || empty( $release['prerelease'] ) ) && ( null === $newest || version_compare( $version, $newest['version'], '>' ) ) ) {
				$newest = array(
					'slug'    => self::SLUG,
					'version' => $version,
					'url'     => (string) $release['html_url'],
					'package' => $package,
					'icons'   => array( 'default' => Helper::plugin_url( 'assets/icon.svg' ) ),
				);
			}
		}
		return null === $newest ? $update : $newest + self::readme( $newest['version'] );
	}

	/**
	 * Keep the name of the folder: WordPress switches a plugin off when its files move.
	 *
	 * @param string|\WP_Error     $source
	 * @param array<string, mixed> $extra
	 * @return string|\WP_Error
	 */
	public static function keep_folder( $source, string $parent_folder, \WP_Upgrader $upgrader, array $extra ) {
		global $wp_filesystem;
		$plugin = plugin_basename( FOLDSHIP_FILE );
		$folder = trailingslashit( $parent_folder ) . dirname( $plugin );
		if ( is_wp_error( $source ) || ( $extra['plugin'] ?? '' ) !== $plugin || untrailingslashit( $source ) === $folder ) {
			return $source;
		}
		return $wp_filesystem->move( $source, $folder ) ? trailingslashit( $folder ) : new \WP_Error( 'foldship_folder', __( 'The folder of the plugin could not be prepared.', 'foldship' ) );
	}

	/**
	 * What "View details" shows in the list of plugins.
	 *
	 * @param object|array<string, mixed>|false $result
	 * @return object|array<string, mixed>|false
	 */
	public static function describe( $result, string $action, object $request ) {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $request->slug ?? '' ) ) {
			return $result;
		}
		$known  = get_site_transient( 'update_plugins' );
		$plugin = plugin_basename( FOLDSHIP_FILE );
		$update = $known->response[ $plugin ] ?? $known->no_update[ $plugin ] ?? null;
		if ( null === $update ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Foldship',
			'slug'          => self::SLUG,
			'version'       => $update->new_version,
			'author'        => '<a href="https://github.com/Frank-Loong">Frank-Loong</a>',
			'homepage'      => 'https://github.com/' . self::REPOSITORY,
			'requires'      => $update->requires ?? '',
			'requires_php'  => $update->requires_php ?? '',
			'tested'        => $update->tested ?? '',
			'download_link' => $update->package,
			'sections'      => array( 'changelog' => $update->changelog ?? '' ),
		);
	}

	/**
	 * What a version needs, and what is new in it.
	 *
	 * @return array<string, string>
	 */
	private static function readme( string $version ): array {
		$text  = self::get( "/contents/readme.txt?ref=v$version" );
		$facts = array();
		foreach ( array(
			'requires'     => 'Requires at least',
			'requires_php' => 'Requires PHP',
			'tested'       => 'Tested up to',
		) as $key => $name ) {
			$facts[ $key ] = preg_match( "/^$name:\s*([\d.]+)/m", $text, $match ) ? $match[1] : '';
		}
		$changes = preg_match( '/^== Changelog ==\R(.*?)(?=^== |\z)/ms', $text, $match ) ? esc_html( trim( $match[1] ) ) : '';
		$changes = (string) preg_replace( array( '/^= (.+) =$/m', '/^\* (.+)$/m', '/\*\*(.+?)\*\*/' ), array( '<h4>$1</h4>', '<li>$1</li>', '<strong>$1</strong>' ), $changes );

		$facts['changelog'] = wp_kses_post( (string) preg_replace( '#(?:<li>.*</li>\R?)+#', '<ul>$0</ul>', $changes ) );
		return $facts;
	}

	/**
	 * Ask GitHub now, instead of with the next of the two daily checks.
	 *
	 * @return array{version: string, url: string}|\WP_Error Empty when this is the newest version.
	 */
	public static function check() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		$known  = get_site_transient( 'update_plugins' );
		$plugin = plugin_basename( FOLDSHIP_FILE );
		if ( ! isset( $known->response[ $plugin ] ) && ! isset( $known->no_update[ $plugin ] ) ) {
			return new \WP_Error( 'unreachable', __( 'GitHub did not answer. Please try again later.', 'foldship' ) );
		}
		return self::available();
	}

	/**
	 * A newer version that WordPress knows of.
	 *
	 * @return array{version: string, url: string}
	 */
	public static function available(): array {
		$plugin = plugin_basename( FOLDSHIP_FILE );
		$update = get_site_transient( 'update_plugins' )->response[ $plugin ] ?? null;
		$page   = 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $plugin );
		return array(
			'version' => $update->new_version ?? '',
			// On one site of a network, only the administrator of the network can update.
			'url'     => null !== $update && current_user_can( 'update_plugins' ) ? add_query_arg( '_wpnonce', wp_create_nonce( 'upgrade-plugin_' . $plugin ), is_multisite() ? network_admin_url( $page ) : admin_url( $page ) ) : '',
		);
	}

	/** The site stays unknown to GitHub: WordPress would send its address as the user agent. */
	private static function get( string $path ): string {
		$response = wp_remote_get(
			// GitHub redirects this if the repository gets another name.
			'https://api.github.com/repos/' . self::REPOSITORY . $path,
			array(
				'timeout'    => 8,
				'headers'    => array( 'Accept' => 'application/vnd.github.raw+json' ),
				'user-agent' => 'Foldship',
			)
		);
		return 200 === wp_remote_retrieve_response_code( $response ) ? wp_remote_retrieve_body( $response ) : '';
	}
}
