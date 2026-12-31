<?php
declare(strict_types=1);

namespace NTWP\Services;

use NTWP\Core\Logger;
use NTWP\Core\Settings;
use NTWP\Core\Text_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Renders databases embedded in a page as table, gallery, list or board. */
class Database_Renderer {

	/** @throws API_Exception When the database is temporarily unavailable. */
	public static function render( string $database_id, string $title, API $api ): string {
		try {
			$info       = $api->get_database( $database_id );
			$info['id'] = $database_id;
			$records    = self::read_records( $database_id, $info, $api );
		} catch ( API_Exception $error ) {
			if ( ! $error->is_inaccessible() ) {
				throw $error;
			}
			Logger::warning_log( sprintf( '内嵌数据库「%s」未授权给集成，仅显示标题。', $title ), 'Database View' );
			return '<div class="notion-database notion-database-empty">' . esc_html( '' !== $title ? $title : __( '数据库', 'notion-to-wordpress' ) ) . '</div>';
		}
		if ( empty( $info['title'] ) && '' !== $title ) {
			$info['title'] = array( array( 'plain_text' => $title ) );
		}
		return self::render_database(
			array(
				'database_info' => $info,
				'records'       => $records,
			)
		);
	}

	/**
	 * @param array<string, mixed> $info
	 * @return array<int, array<string, mixed>>
	 */
	private static function read_records( string $database_id, array &$info, API $api ): array {
		try {
			$snapshot = $api->get_database_view_snapshot( $database_id );
			if ( $snapshot ) {
				$info['notion_view'] = $snapshot['view'];
				return $snapshot['records'];
			}
		} catch ( API_Exception $error ) {
			if ( $error->is_retryable() || ! empty( Settings::get( 'embedded_database_view_ids' )[ Database_Config::normalize_hex_id( $database_id ) ] ) ) {
				throw $error;
			}
			Logger::warning_log( '视图读取不可用，使用兼容数据库布局: ' . $error->getMessage(), 'Database View' );
		}
		return $api->get_database_pages( $database_id );
	}

	/**
	 * @param array<string, mixed>             $database_info
	 * @param array<int, array<string, mixed>> $records
	 */
	public static function render_database_preview_records_with_data( string $database_id, array $database_info, array $records ): string {
		$database_info['id'] = $database_id;
		return self::render_database(
			array(
				'database_info' => $database_info,
				'records'       => $records,
			)
		);
	}

	/** @param array<string, mixed> $database_data */
	public static function render_database( array $database_data ): string {
		$info    = $database_data['database_info'] ?? array();
		$records = $database_data['records'] ?? array();
		$title   = Text_Processor::get_text_from_rich_text( $info['title'] ?? array() );
		$heading = '' === $title ? '' : '<h4 class="notion-database-title">' . esc_html( $title ) . '</h4>';
		if ( ! $records ) {
			return '<div class="notion-database notion-database-empty">' . $heading . '<p>' . esc_html__( '暂无数据', 'notion-to-wordpress' ) . '</p></div>';
		}

		$config  = $info['notion_view']['configuration'] ?? array();
		$all     = $info['properties'] ?? array();
		$visible = $all;
		$columns = $config['properties'] ?? null;
		if ( is_array( $columns ) ) {
			$visible = array();
			foreach ( $columns as $column ) {
				$name = self::property_name( $all, (string) ( $column['property_id'] ?? '' ) );
				if ( '' !== $name && ( $column['visible'] ?? true ) ) {
					$visible[ $name ] = $all[ $name ];
				}
			}
		}

		$view   = self::choose_view( (string) ( $database_data['view_type'] ?? $info['view_type'] ?? '' ), $info, $title );
		$covers = array();
		if ( 'gallery' === $view || 'board' === $view ) {
			$cover  = $config['cover'] ?? array();
			$type   = $cover['type'] ?? '';
			$covers = self::covers( $records, 'property' === $type ? self::property_name( $all, (string) ( $cover['property_id'] ?? '' ) ) : null );
		}
		self::prefetch_media( $records, $visible, $covers );
		$links = self::local_links( $records );
		switch ( $view ) {
			case 'gallery':
				// Without a view, Notion does not say which properties a card shows: two keep it readable.
				$content = self::gallery( $records, $links, $covers, $visible, is_array( $columns ) ? PHP_INT_MAX : 2 );
				break;
			case 'board':
				$content = self::board( $links, $covers, self::group_records( $records, $all, $config['group_by'] ?? array() ), is_array( $columns ) ? $visible : array() );
				break;
			case 'list':
				$content = self::listing( $records, $links );
				break;
			default:
				$content = self::table( $records, $links, $visible );
		}
		return '<div class="notion-database notion-database-' . $view . '">' . $heading . $content . '</div>';
	}

	/**
	 * Views write the IDs of properties sometimes encoded, sometimes not.
	 *
	 * @param array<string, array<string, mixed>> $properties
	 */
	private static function property_name( array $properties, string $id ): string {
		foreach ( $properties as $name => $property ) {
			if ( '' !== $id && rawurldecode( (string) ( $property['id'] ?? '' ) ) === rawurldecode( $id ) ) {
				return (string) $name;
			}
		}
		return '';
	}

	/** @param array<string, mixed> $info */
	private static function choose_view( string $requested, array $info, string $title ): string {
		$configured = Settings::get( 'embedded_database_views' )[ Database_Config::normalize_hex_id( (string) ( $info['id'] ?? '' ) ) ] ?? Settings::get( 'embedded_database_view' );
		foreach ( array( $requested, $configured, $info['notion_view']['type'] ?? '' ) as $view ) {
			if ( in_array( $view, Settings::DATABASE_VIEWS, true ) ) {
				return $view;
			}
		}
		foreach ( array(
			'gallery' => '/gallery|画廊/iu',
			'board'   => '/board|看板/iu',
			'list'    => '/list|列表/iu',
		) as $view => $pattern ) {
			if ( preg_match( $pattern, $title ) ) {
				return $view;
			}
		}
		return 'table';
	}

	/**
	 * Addresses of the images on the cards, by row.
	 *
	 * @param array<int, array<string, mixed>> $records
	 * @param string|null                      $property Property with the images, or null for the covers of the pages.
	 * @return array<string, string>
	 */
	private static function covers( array $records, ?string $property ): array {
		$covers = array();
		foreach ( $records as $record ) {
			$files = null === $property ? array( $record['cover'] ?? array() ) : array_filter(
				$record['properties'][ $property ]['files'] ?? array(),
				static fn( array $file ): bool => str_starts_with( (string) wp_check_filetype( (string) ( $file['name'] ?? '' ) )['type'], 'image/' )
			);
			$file  = $files ? reset( $files ) : array();
			$url   = $file['external']['url'] ?? $file['file']['url'] ?? '';
			if ( '' !== $url ) {
				$covers[ $record['id'] ?? '' ] = $url;
			}
		}
		return $covers;
	}

	/**
	 * Load covers and attached files together instead of one per row.
	 *
	 * @param array<int, array<string, mixed>>    $records
	 * @param array<string, array<string, mixed>> $visible
	 * @param array<string, string>               $covers
	 */
	private static function prefetch_media( array $records, array $visible, array $covers ): void {
		$files = array();
		foreach ( $covers as $url ) {
			$files[] = array(
				'url'  => $url,
				'name' => '',
				'alt'  => '',
				'kind' => 'image',
			);
		}
		foreach ( $records as $record ) {
			foreach ( array_intersect_key( $record['properties'] ?? array(), $visible ) as $property ) {
				foreach ( $property['files'] ?? array() as $file ) {
					if ( isset( $file['file']['url'] ) ) {
						$files[] = array(
							'url'  => $file['file']['url'],
							'name' => (string) ( $file['name'] ?? '' ),
							'alt'  => '',
							'kind' => 'file',
						);
					}
				}
			}
		}
		if ( $files ) {
			Attachment_Processor::prefetch( $files, (int) Settings::get( 'concurrent_requests' ) );
		}
	}

	/**
	 * Addresses of the rows that are published on this site, found with a single query.
	 *
	 * @param array<int, array<string, mixed>> $records
	 * @return array<string, string>
	 */
	private static function local_links( array $records ): array {
		global $wpdb;
		$links = array();
		$ids   = array();
		foreach ( $records as $record ) {
			$ids = array_merge( $ids, Database_Config::id_variants( (string) ( $record['id'] ?? '' ) ) );
		}
		foreach ( array_chunk( array_unique( $ids ), 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$rows         = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_status = 'publish'
					WHERE pm.meta_key = '_notion_page_id' AND pm.meta_value IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One placeholder per ID.
					...$chunk
				)
			);
			if ( $rows ) {
				_prime_post_caches( array_column( $rows, 'ID' ), false, false );
			}
			foreach ( $rows as $row ) {
				$links[ Database_Config::normalize_hex_id( $row->meta_value ) ] = (string) get_permalink( (int) $row->ID );
			}
		}
		return $links;
	}

	/**
	 * @param array<int, array<string, mixed>>    $records
	 * @param array<string, string>               $links
	 * @param array<string, array<string, mixed>> $properties
	 */
	private static function table( array $records, array $links, array $properties ): string {
		$title_name = __( '标题', 'notion-to-wordpress' );
		$columns    = array();
		foreach ( $properties as $name => $property ) {
			if ( 'title' === ( $property['type'] ?? '' ) ) {
				$title_name = $name;
			} else {
				$columns[] = $name;
			}
		}

		$html = '<div class="notion-table-wrap"><table class="notion-table"><thead><tr><th scope="col">' . esc_html( $title_name ) . '</th>';
		foreach ( $columns as $name ) {
			$html .= '<th scope="col">' . esc_html( (string) $name ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $records as $record ) {
			$html .= '<tr><td class="notion-table-title-cell">' . self::record_title( $record, $links ) . '</td>';
			foreach ( $columns as $name ) {
				$html .= '<td>' . Property_Formatter::to_html( $record['properties'][ $name ] ?? array() ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/**
	 * @param array<int, array<string, mixed>>    $records
	 * @param array<string, string>               $links
	 * @param array<string, string>               $covers
	 * @param array<string, array<string, mixed>> $properties
	 */
	private static function gallery( array $records, array $links, array $covers, array $properties, int $limit ): string {
		$html = '<div class="notion-gallery-grid">';
		foreach ( $records as $record ) {
			$html .= '<div class="notion-gallery-item">' . self::cover( $record, $covers, 'notion-gallery-cover' )
				. '<div class="notion-gallery-content"><div class="notion-gallery-title">' . self::record_title( $record, $links ) . '</div>'
				. self::card_properties( $record, $properties, $limit ) . '</div></div>';
		}
		return $html . '</div>';
	}

	/**
	 * @param array<string, string>                           $links
	 * @param array<string, string>                           $covers
	 * @param array<string, array<int, array<string, mixed>>> $groups
	 * @param array<string, array<string, mixed>>             $properties
	 */
	private static function board( array $links, array $covers, array $groups, array $properties ): string {
		$html = '<div class="notion-board-columns">';
		foreach ( $groups as $label => $items ) {
			$html .= '<div class="notion-board-column"><div class="notion-board-header"><h5>' . esc_html( (string) $label ) . '</h5><span class="notion-board-count">' . count( $items ) . '</span></div><div class="notion-board-items">';
			foreach ( $items as $record ) {
				$html .= '<div class="notion-board-item">' . self::cover( $record, $covers, 'notion-board-cover' ) . '<div class="notion-board-title">' . self::record_title( $record, $links ) . '</div>'
					. self::card_properties( $record, $properties, PHP_INT_MAX ) . '</div>';
			}
			$html .= '</div></div>';
		}
		return $html . '</div>';
	}

	/**
	 * @param array<int, array<string, mixed>> $records
	 * @param array<string, string>            $links
	 */
	private static function listing( array $records, array $links ): string {
		$html = '<ul class="notion-database-list-items">';
		foreach ( $records as $record ) {
			$html .= '<li>' . self::record_title( $record, $links ) . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * @param array<string, mixed>                $record
	 * @param array<string, array<string, mixed>> $properties
	 */
	private static function card_properties( array $record, array $properties, int $limit ): string {
		$html = '';
		foreach ( array_keys( $properties ) as $name ) {
			$property = $record['properties'][ $name ] ?? array();
			$value    = 'title' === ( $property['type'] ?? '' ) ? '' : Property_Formatter::to_html( $property );
			if ( '' !== $value && $limit-- > 0 ) {
				$html .= '<div class="notion-card-property"><span class="notion-property-name">' . esc_html( (string) $name ) . '</span> ' . $value . '</div>';
			}
		}
		return '' === $html ? '' : '<div class="notion-card-properties">' . $html . '</div>';
	}

	/**
	 * @param array<string, mixed>  $record
	 * @param array<string, string> $links
	 */
	private static function record_title( array $record, array $links ): string {
		$title = '';
		foreach ( $record['properties'] ?? array() as $property ) {
			if ( 'title' === ( $property['type'] ?? '' ) ) {
				$title = Property_Formatter::to_text( $property );
			}
		}
		$title = '' === $title ? __( '无标题', 'notion-to-wordpress' ) : $title;
		$icon  = Content_Converter::icon( $record['icon'] ?? null );
		$html  = '' === $icon ? '' : '<span class="notion-icon">' . $icon . '</span>';
		$local = $links[ Database_Config::normalize_hex_id( (string) ( $record['id'] ?? '' ) ) ] ?? '';
		if ( '' !== $local ) {
			return $html . '<a href="' . esc_url( $local ) . '">' . esc_html( $title ) . '</a>';
		}
		$url = (string) ( $record['url'] ?? '' );
		return $html . ( '' === $url ? esc_html( $title ) : '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $title ) . '</a>' );
	}

	/**
	 * @param array<string, mixed>  $record
	 * @param array<string, string> $covers
	 */
	private static function cover( array $record, array $covers, string $class_name ): string {
		$url = $covers[ $record['id'] ?? '' ] ?? '';
		return '' === $url ? '' : '<div class="' . $class_name . '"><img src="' . esc_url( Attachment_Processor::resolve_url( $url, '', '', 'image' ) ) . '" alt="" loading="lazy"></div>';
	}

	/**
	 * @param array<int, array<string, mixed>>    $records
	 * @param array<string, array<string, mixed>> $schema
	 * @param array<string, mixed>                $config Group settings of the Notion view.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function group_records( array $records, array $schema, array $config ): array {
		$groups        = array();
		$option_groups = array();
		$group_by      = self::property_name( $schema, (string) ( $config['property_id'] ?? '' ) );
		foreach ( empty( $config['property_id'] ) ? $schema : array() as $name => $property ) {
			$type = $property['type'] ?? '';
			if ( '' === $group_by && ( 'status' === $type || ( 'select' === $type && preg_match( '/状态|status|state/iu', (string) $name ) ) ) ) {
				$group_by = (string) $name;
			}
		}

		// Columns appear in the order of the options in Notion, including empty ones.
		$property = $schema[ $group_by ] ?? array();
		if ( 'status' === ( $config['type'] ?? '' ) && 'group' === ( $config['group_by'] ?? '' ) ) {
			foreach ( $property['status']['groups'] ?? array() as $group ) {
				$groups[ $group['name'] ] = array();
				$option_groups           += array_fill_keys( $group['option_ids'] ?? array(), $group['name'] );
			}
		} else {
			foreach ( $property[ $property['type'] ?? '' ]['options'] ?? array() as $option ) {
				$groups[ $option['name'] ] = array();
			}
		}

		$fallback = __( '未分类', 'notion-to-wordpress' );
		foreach ( $records as $record ) {
			$value  = $record['properties'][ $group_by ] ?? array();
			$type   = $value['type'] ?? '';
			$labels = 'multi_select' === $type ? array_column( $value['multi_select'], 'name' ) : array( $option_groups[ $value[ $type ]['id'] ?? '' ] ?? Property_Formatter::to_text( $value ) );
			$labels = array_filter( $labels, static fn( $label ): bool => '' !== (string) $label );
			foreach ( $labels ? $labels : array( $fallback ) as $label ) {
				$groups[ $label ][] = $record;
			}
		}

		if ( ! empty( $config['hide_empty_groups'] ) || empty( $config ) ) {
			$groups = array_filter( $groups );
		}
		$sort = $config['sort']['type'] ?? 'manual';
		if ( 'ascending' === $sort ) {
			ksort( $groups, SORT_NATURAL | SORT_FLAG_CASE );
		} elseif ( 'descending' === $sort ) {
			krsort( $groups, SORT_NATURAL | SORT_FLAG_CASE );
		}
		return $groups;
	}
}
