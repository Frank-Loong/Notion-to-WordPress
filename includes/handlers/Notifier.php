<?php
declare(strict_types=1);

namespace Foldship\Handlers;

use Foldship\Admin\Settings_Page;
use Foldship\Core\Logger;
use Foldship\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Tells a chat channel, or any other address, about published posts and failed syncs. */
final class Notifier {

	/** Posts published by the sync that is still running. */
	private const POSTS_OPTION = 'foldship_notify_posts';
	/** Exists from the message about a failure until a scheduled sync has worked. */
	private const FAILED_OPTION = 'foldship_notified_failure';

	private const MAX_LINES = 10;

	/** @var array<int, true> Posts that became public in this request. */
	private static array $published = array();

	public static function register(): void {
		add_action( 'transition_post_status', array( self::class, 'watch_status' ), 10, 3 );
		add_action( 'foldship_page_imported', array( self::class, 'remember' ) );
		add_action( 'publish_future_post', array( self::class, 'announce_scheduled' ), 20 );
		add_action( 'foldship_sync_finished', array( self::class, 'report' ), 10, 3 );
	}

	/**
	 * @param string   $status
	 * @param string   $before
	 * @param \WP_Post $post
	 */
	public static function watch_status( $status, $before, $post ): void {
		if ( 'publish' === $status && 'publish' !== $before ) {
			self::$published[ (int) $post->ID ] = true;
		} elseif ( 'publish' !== $status ) {
			unset( self::$published[ (int) $post->ID ] );
		}
	}

	/** @param int $post_id */
	public static function remember( $post_id ): void {
		if ( isset( self::$published[ $post_id ] ) && self::wants( 'notify_published' ) ) {
			// A long sync runs in several requests.
			$posts   = (array) get_option( self::POSTS_OPTION, array() );
			$posts[] = (int) $post_id;
			update_option( self::POSTS_OPTION, array_values( array_unique( $posts ) ), false );
		}
		unset( self::$published[ $post_id ] );
	}

	/** @param int $post_id A post whose date in Notion has been reached. */
	public static function announce_scheduled( $post_id ): void {
		if ( self::wants( 'notify_published' ) && '' !== (string) get_post_meta( $post_id, '_notion_page_id', true ) ) {
			self::announce( array( (int) $post_id ) );
		}
	}

	/** @param array<string, mixed> $stats */
	public static function report( array $stats, string $status, string $trigger ): void {
		$posts = (array) get_option( self::POSTS_OPTION, array() );
		if ( $posts ) {
			delete_option( self::POSTS_OPTION );
			if ( self::wants( 'notify_published' ) ) {
				self::announce( array_map( 'intval', $posts ) );
			}
		}
		if ( 'cron' !== $trigger || 'completed' !== $status ) {
			return;
		}
		if ( 0 === $stats['aborted'] + $stats['failed'] ) {
			if ( get_option( self::FAILED_OPTION ) ) {
				delete_option( self::FAILED_OPTION );
			}
		} elseif ( self::wants( 'notify_failed' ) && ! get_option( self::FAILED_OPTION ) ) {
			update_option( self::FAILED_OPTION, 1, false );
			$lines = array_values( array_unique( array_map( static fn( array $error ): string => $error['page'] . ': ' . $error['message'], $stats['errors'] ) ) );
			self::send(
				array(
					'event'  => 'failed',
					'site'   => home_url( '/' ),
					'text'   => self::text( __( 'Some Notion content could not be synced', 'foldship' ), array_merge( self::shorten( $lines ), array( Settings_Page::url() ) ) ),
					'errors' => $stats['errors'],
				)
			);
		}
	}

	/** @return string What went wrong, or nothing. */
	public static function test( string $url ): string {
		if ( '' === $url ) {
			return __( 'Enter an address that starts with https://.', 'foldship' );
		}
		return self::deliver(
			$url,
			array(
				'event' => 'test',
				'site'  => home_url( '/' ),
				'text'  => self::text( __( 'Messages from your site will arrive here.', 'foldship' ), array() ),
			)
		);
	}

	private static function wants( string $setting ): bool {
		return '' !== (string) Settings::get( 'notify_url' ) && (bool) Settings::get( $setting );
	}

	/** @param array<int, int> $post_ids */
	private static function announce( array $post_ids ): void {
		$posts = array();
		foreach ( $post_ids as $post_id ) {
			if ( 'publish' === get_post_status( $post_id ) ) {
				$posts[] = array(
					'id'    => $post_id,
					'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES, 'UTF-8' ),
					'url'   => (string) get_permalink( $post_id ),
				);
			}
		}
		if ( $posts ) {
			$lines = array_map( static fn( array $post ): string => $post['title'] . "\n" . $post['url'], $posts );
			self::send(
				array(
					'event' => 'published',
					'site'  => home_url( '/' ),
					'text'  => self::text( __( 'Newly published', 'foldship' ), self::shorten( $lines ) ),
					'posts' => $posts,
				)
			);
		}
	}

	/**
	 * Chat services can require a fixed word in every message, which is "Foldship" here.
	 *
	 * @param array<int, string> $lines
	 */
	private static function text( string $headline, array $lines ): string {
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		return implode( "\n", array_merge( array( "Foldship · $site", $headline ), $lines ) );
	}

	/**
	 * @param array<int, string> $lines
	 * @return array<int, string>
	 */
	private static function shorten( array $lines ): array {
		$more = count( $lines ) - self::MAX_LINES;
		return $more > 0 ? array_merge( array_slice( $lines, 0, self::MAX_LINES ), array( "+ $more" ) ) : $lines;
	}

	/** @param array<string, mixed> $message */
	private static function send( array $message ): void {
		/**
		 * A message before it is sent. Return an empty array to send nothing.
		 *
		 * @param array<string, mixed> $message "event" ("published" or "failed"), "site", "text", and "posts" or "errors".
		 */
		$message = (array) apply_filters( 'foldship_notification', $message );
		if ( ! $message ) {
			return;
		}
		$error = self::deliver( (string) Settings::get( 'notify_url' ), $message );
		if ( '' !== $error ) {
			// Without the address, because whoever knows it can post to the channel.
			Logger::error_log( 'A notification could not be sent: ' . $error, 'Notification' );
		}
	}

	/**
	 * @param array<string, mixed> $message
	 * @return string What went wrong, or nothing.
	 */
	private static function deliver( string $url, array $message ): string {
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => (string) wp_json_encode( self::payload( $url, $message ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$answer = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 'telegram' === self::format( $url ) && is_string( $answer['description'] ?? null ) ) {
			return sanitize_text_field( $answer['description'] );
		}
		if ( $status < 200 || $status > 299 ) {
			/* translators: %d: HTTP status code. */
			return sprintf( __( 'The address answered with error %d.', 'foldship' ), $status );
		}
		// Lark, WeCom and DingTalk report their errors with status 200.
		$code = is_array( $answer ) && 'json' !== self::format( $url ) ? ( $answer['errcode'] ?? $answer['code'] ?? 0 ) : 0;
		return 0 === $code ? '' : sanitize_text_field( (string) ( $answer['errmsg'] ?? $answer['msg'] ?? $code ) );
	}

	/** @return string How the service behind an address wants its messages. */
	private static function format( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( 'hooks.slack.com' === $host ) {
			return 'slack';
		}
		if ( 'discord.com' === $host || 'discordapp.com' === $host ) {
			return 'discord';
		}
		if ( 'open.feishu.cn' === $host || 'open.larksuite.com' === $host ) {
			return 'lark';
		}
		if ( 'api.telegram.org' === $host ) {
			return 'telegram';
		}
		return 'qyapi.weixin.qq.com' === $host || 'oapi.dingtalk.com' === $host ? 'msgtype' : 'json';
	}

	/**
	 * @param array<string, mixed> $message
	 * @return array<string, mixed>
	 */
	public static function payload( string $url, array $message ): array {
		$text = (string) ( $message['text'] ?? '' );
		switch ( self::format( $url ) ) {
			case 'slack':
				return array( 'text' => str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text ) );
			case 'discord':
				return array(
					'content'          => mb_substr( $text, 0, 2000 ),
					// A title with "@everyone" must not notify everyone.
					'allowed_mentions' => array( 'parse' => array() ),
				);
			case 'lark':
				return array(
					'msg_type' => 'text',
					'content'  => array( 'text' => $text ),
				);
			case 'telegram':
				// The address names the chat.
				return array(
					'text'                 => mb_substr( $text, 0, 4096 ),
					'link_preview_options' => array( 'is_disabled' => true ),
				);
			case 'msgtype':
				return array(
					'msgtype' => 'text',
					'text'    => array( 'content' => $text ),
				);
			default:
				return $message;
		}
	}
}
