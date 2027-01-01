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

	// GitHub redirects these if the repository gets another name.
	private const WEBSITE = 'https://github.com/Frank-Loong/Foldship';
	private const API     = 'https://api.github.com/repos/Frank-Loong/Foldship';
	private const SLUG    = 'foldship';

	/** Why GitHub could not be asked, for the administrator. Null as long as nobody has tried. */
	private static ?string $problem = null;

	public static function register(): void {
		add_filter( 'update_plugins_github.com', array( self::class, 'find_update' ), 10, 3 );
		add_action( 'wp_update_plugins', array( self::class, 'check_if_skipped' ), 20 );
		add_filter( 'upgrader_source_selection', array( self::class, 'keep_folder' ), 10, 4 );
		add_filter( 'plugins_api', array( self::class, 'describe' ), 10, 3 );
	}

	/**
	 * The newest version, whether or not it is installed already. Beta versions are only offered to
	 * sites that use one.
	 *
	 * @param array<string, mixed>|false $update
	 * @param array<string, mixed>       $plugin Plugin header.
	 * @return array<string, mixed>|false
	 */
	public static function find_update( $update, array $plugin, string $file ) {
		if ( plugin_basename( FOLDSHIP_FILE ) !== $file ) {
			return $update; // Another plugin from GitHub.
		}
		$beta   = str_contains( (string) $plugin['Version'], '-' );
		$newest = null;
		foreach ( (array) json_decode( self::get( self::API . '/releases?per_page=10' ), true ) as $release ) {
			$version  = ltrim( (string) ( $release['tag_name'] ?? '' ), 'v' );
			$packages = array_column( $release['assets'] ?? array(), 'browser_download_url', 'name' );
			$package  = $packages[ self::SLUG . "-$version.zip" ] ?? '';
			if ( '' !== $package && ( $beta || empty( $release['prerelease'] ) ) && ( null === $newest || version_compare( $version, $newest['version'], '>' ) ) ) {
				$newest = self::release( $version, $package );
			}
		}
		if ( null === $newest ) {
			// The API answers only 60 questions an hour for all sites on a server. This file has no such limit.
			$files  = self::get( self::WEBSITE . '/releases/latest/download/checksums.txt' );
			$newest = preg_match( '/ ' . self::SLUG . '-([\d.]+)\.zip$/m', $files, $match )
				? self::release( $match[1], self::WEBSITE . "/releases/download/v{$match[1]}/" . self::SLUG . "-{$match[1]}.zip" )
				: null;
		}
		return null === $newest ? $update : $newest + self::readme( $newest['version'] );
	}

	/** @return array<string, mixed> */
	private static function release( string $version, string $package ): array {
		return array(
			'slug'    => self::SLUG,
			'version' => $version,
			'url'     => self::WEBSITE . '/releases/tag/v' . $version,
			'package' => $package,
			'icons'   => array( 'default' => Helper::plugin_url( 'assets/icon.svg' ) ),
		);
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
			'homepage'      => self::WEBSITE,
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
		$text  = self::get( self::API . "/contents/readme.txt?ref=v$version" );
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
	 * Ask GitHub now, instead of with the next of the two daily checks. WordPress would ask WordPress.org first,
	 * and nobody else if that does not answer within three seconds.
	 *
	 * @return array{version: string, url: string}|\WP_Error Empty when this is the newest version.
	 */
	public static function check() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin = plugin_basename( FOLDSHIP_FILE );
		$header = get_plugin_data( FOLDSHIP_FILE, false, false );
		$newest = self::find_update( false, $header, $plugin );
		if ( false === $newest ) {
			return new \WP_Error( 'unreachable', __( 'GitHub did not answer. Please try again later.', 'foldship' ) . ( '' === (string) self::$problem ? '' : ' (' . self::$problem . ')' ) );
		}
		// As wp_update_plugins() stores it.
		$newest += array(
			'id'          => $header['UpdateURI'],
			'plugin'      => $plugin,
			'new_version' => $newest['version'],
		);
		$known   = get_site_transient( 'update_plugins' );
		$known   = $known instanceof \stdClass ? $known : new \stdClass();
		unset( $known->response[ $plugin ], $known->no_update[ $plugin ] );
		if ( version_compare( $newest['version'], FOLDSHIP_VERSION, '>' ) ) {
			$known->response[ $plugin ] = (object) $newest;
		} else {
			$known->no_update[ $plugin ] = (object) $newest;
		}
		set_site_transient( 'update_plugins', $known );
		$update = self::available();
		if ( '' === $update['version'] && isset( $known->response[ $plugin ] ) ) {
			// Another plugin has switched updates off, so WordPress would not install it.
			return array(
				'version' => $newest['version'],
				'url'     => $newest['url'],
			);
		}
		return $update;
	}

	/** The daily check of a server that cannot reach WordPress.org. */
	public static function check_if_skipped(): void {
		if ( null === self::$problem ) {
			self::check();
		}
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
	private static function get( string $address ): string {
		$response = wp_remote_get(
			$address,
			array(
				'timeout'    => 10,
				'headers'    => array( 'Accept' => str_starts_with( $address, self::API ) ? 'application/vnd.github.raw+json' : '*/*' ),
				'user-agent' => 'Foldship',
			)
		);
		if ( is_wp_error( $response ) ) {
			self::$problem = $response->get_error_message();
			return '';
		}
		$status        = (int) wp_remote_retrieve_response_code( $response );
		self::$problem = 200 === $status ? '' : 'HTTP ' . $status;
		return 200 === $status ? wp_remote_retrieve_body( $response ) : '';
	}
}
