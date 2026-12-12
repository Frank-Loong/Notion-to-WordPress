<?php
declare(strict_types=1);

namespace NTWP\Services;

use Exception;
use NTWP\Core\Logger;
use NTWP\Core\Text_Processor;
use NTWP\Handlers\Integrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Database_Renderer {

	const VIEW_TYPE_GALLERY = 'gallery';
	const VIEW_TYPE_TABLE   = 'table';
	const VIEW_TYPE_BOARD   = 'board';

	private static function read_view_records( string $database_id, array &$database_info, API $api ): array {
		try {
			$snapshot = $api->get_database_view_snapshot( $database_id );
			if ( ! empty( $snapshot ) ) {
				$database_info['notion_view'] = $snapshot['view'];
				return $snapshot['records'];
			}
		} catch ( Exception $error ) {
			$options = get_option( 'notion_to_wordpress_options', array() );
			$key     = strtolower( str_replace( '-', '', $database_id ) );
			if ( ! empty( $options['embedded_database_view_ids'][ $key ] ) ) {
				throw $error;
			}
			Logger::warning_log( '视图读取不可用，使用兼容数据库布局: ' . $error->getMessage(), 'Database View' );
		}
		return $api->get_database_pages( $database_id, array(), false );
	}

	public static function batch_preprocess_child_databases_optimized( array $child_databases, API $notion_api ): array {
		if ( empty( $child_databases ) ) {
			return array();
		}

		$preprocessed = array();
		try {
			$database_ids = array_column( $child_databases, 'id' );
			$batch_info   = $notion_api->batch_get_databases( $database_ids );
			foreach ( $database_ids as $db_id ) {
				try {
					$info                   = $batch_info[ $db_id ] ?? array();
					$records                = self::read_view_records( $db_id, $info, $notion_api );
					$preprocessed[ $db_id ] = array(
						'info'            => $info,
						'records'         => $records,
						'processed_at'    => time(),
						'record_count'    => count( $records ),
						'total_available' => count( $records ),
					);
				} catch ( Exception $e ) {
					Logger::warning_log( "预处理数据库 {$db_id} 失败: " . $e->getMessage(), 'Database Preprocess Error' );
					$preprocessed[ $db_id ] = array(
						'info'         => array(),
						'records'      => array(),
						'processed_at' => time(),
						'error'        => $e->getMessage(),
					);
				}
			}
		} catch ( Exception $e ) {
			Logger::error_log( '批量预处理失败: ' . $e->getMessage(), 'Database Batch Error' );
		}
		return $preprocessed;
	}

	public static function render_from_preprocessed_data( string $database_id, string $database_title, array $preprocessed_data ): string {
		if ( isset( $preprocessed_data['error'] ) ) {
			return '<div class="notion-child-database-error" style="border: 1px solid #e74c3c; padding: 10px; margin: 10px 0; background: #fdf2f2;"><strong>📊 数据库: ' . esc_html( $database_title ) . '</strong><br><small style="color: #e74c3c;">预处理失败: ' . esc_html( $preprocessed_data['error'] ) . '</small></div>';
		}

		$database_info       = $preprocessed_data['info'] ?? array();
		$database_info['id'] = $database_id;
		$records             = $preprocessed_data['records'] ?? array();
		if ( empty( $records ) ) {
			return '<div class="notion-child-database-empty" style="border: 1px dashed #ccc; padding: 10px; margin: 10px 0; background: #f9f9f9;"><strong>📊 数据库: ' . esc_html( $database_title ) . '</strong><br><small style="color: #666;">暂无数据</small></div>';
		}

		$html            = self::render_database( array( 'database_info' => $database_info, 'records' => $records ) );
		$record_count    = $preprocessed_data['record_count'] ?? 0;
		$total_available = $preprocessed_data['total_available'] ?? 0;
		if ( $total_available > $record_count ) {
			$html .= '<div class="notion-database-info" style="font-size: 12px; color: #666; margin-top: 5px;">显示 ' . $record_count . ' / ' . $total_available . ' 条记录（为提升性能已限制显示数量）</div>';
		}
		return $html;
	}

	public static function render_child_database_with_timeout( string $database_id, string $database_title, API $notion_api, int $timeout_seconds = 10 ): string {
		$start_time = microtime( true );
		try {
			set_time_limit( $timeout_seconds + 5 );
			$database_info       = $notion_api->get_database( $database_id );
			$database_info['id'] = $database_id;
			if ( ( microtime( true ) - $start_time ) > $timeout_seconds ) {
				throw new Exception( '获取数据库信息超时' );
			}
			$records = self::read_view_records( $database_id, $database_info, $notion_api );
			if ( ( microtime( true ) - $start_time ) > $timeout_seconds ) {
				throw new Exception( '获取数据库记录超时' );
			}
			return self::render_database( array( 'database_info' => $database_info, 'records' => $records ) );
		} catch ( Exception $e ) {
			Logger::warning_log( sprintf( '子数据库渲染超时: %s - %s', $database_title, $e->getMessage() ), 'Child Database Timeout' );
			return '<div class="notion-child-database-timeout" style="border: 1px solid #f39c12; padding: 10px; margin: 10px 0; background: #fef9e7;"><strong>📊 数据库: ' . esc_html( $database_title ) . '</strong><br><small style="color: #f39c12;">渲染超时，请稍后重试</small></div>';
		}
	}

	public static function render_database( array $database_data ): string {
		if ( empty( $database_data ) ) {
			return '';
		}

		$database_info = $database_data['database_info'] ?? array();
		$records       = $database_data['records'] ?? array();
		$title         = self::extract_database_title( $database_info );
		if ( empty( $records ) ) {
			return sprintf(
				'<div class="notion-database-empty"><h4>%s</h4><p>%s</p></div>',
				esc_html( $title ?: ( function_exists( '__' ) ? __( '数据库', 'notion-to-wordpress' ) : '数据库' ) ),
				esc_html( function_exists( '__' ) ? __( '暂无数据', 'notion-to-wordpress' ) : '暂无数据' )
			);
		}

		$options                         = get_option( 'notion_to_wordpress_options', array() );
		$database_id                     = strtolower( str_replace( '-', '', $database_info['id'] ?? '' ) );
		$configured_view                 = $options['embedded_database_views'][ $database_id ] ?? ( $options['embedded_database_view'] ?? 'auto' );
		$source_view                     = $database_info['notion_view'] ?? array();
		$database_info['_all_properties'] = $database_info['properties'] ?? array();
		$view_type                       = $database_data['view_type'] ?? $database_info['view_type'] ?? $configured_view;

		if ( 'auto' === $view_type && isset( $source_view['type'] ) ) {
			$view_type = $source_view['type'];
		}
		if ( isset( $source_view['configuration']['properties'] ) ) {
			$ordered = array();
			foreach ( $source_view['configuration']['properties'] as $column ) {
				if ( empty( $column['visible'] ) ) {
					continue;
				}
				foreach ( ( $database_info['properties'] ?? array() ) as $name => $property ) {
					if ( ( $property['id'] ?? '' ) === ( $column['property_id'] ?? '' ) ) {
						$ordered[ $name ] = $property;
					}
				}
			}
			$database_info['properties'] = $ordered;
		}
		if ( ! in_array( $view_type, array( 'table', 'gallery', 'list', 'board' ), true ) ) {
			$view_type = self::detect_view_type( $title );
		}

		switch ( $view_type ) {
			case 'gallery':
				return self::render_gallery_view( $records, $database_info );
			case 'board':
				return self::render_board_view( $records, $database_info );
			case 'list':
				return self::render_list_view( $records, $title );
			default:
				return self::render_table_view( $records, $database_info );
		}
	}

	public static function render_database_preview_records_with_data( string $database_id, array $database_info, array $records ): string {
		$database_info['id'] = $database_id;
		if ( empty( $records ) ) {
			return '<div class="notion-database-empty">' . __( '暂无记录', 'notion-to-wordpress' ) . '</div>';
		}
		try {
			return self::render_database( array( 'database_info' => $database_info, 'records' => $records ) );
		} catch ( Exception $e ) {
			Logger::error_log( '数据库记录预览异常（批量模式）: ' . $database_id . ', 错误: ' . $e->getMessage(), 'Database Block' );
			return '<div class="notion-database-preview-error">记录预览暂时无法加载</div>';
		}
	}

	private static function extract_database_title( array $database_info ): string {
		$title = '';
		if ( isset( $database_info['title'] ) && is_array( $database_info['title'] ) ) {
			foreach ( $database_info['title'] as $part ) {
				$title .= $part['plain_text'] ?? '';
			}
		}
		return $title;
	}

	private static function detect_view_type( string $title ): string {
		$lower = strtolower( $title );
		if ( false !== strpos( $lower, 'gallery' ) || false !== strpos( $lower, '画廊' ) ) {
			return 'gallery';
		}
		if ( false !== strpos( $lower, 'board' ) || false !== strpos( $lower, '看板' ) ) {
			return 'board';
		}
		if ( false !== strpos( $lower, 'list' ) || false !== strpos( $lower, '列表' ) ) {
			return 'list';
		}
		return 'table';
	}

	private static function render_table_view( array $records, array $database_info ): string {
		$title      = self::extract_database_title( $database_info ) ?: ( function_exists( '__' ) ? __( '表格视图', 'notion-to-wordpress' ) : '表格视图' );
		$properties = $database_info['properties'] ?? array();

		$html  = '<div class="notion-database notion-database-table"><h4 class="notion-database-title">' . esc_html( $title ) . '</h4><table class="notion-table"><thead><tr>';
		$html .= '<th class="notion-table-header-cell">' . ( function_exists( '__' ) ? __( '标题', 'notion-to-wordpress' ) : '标题' ) . '</th>';
		foreach ( $properties as $prop_name => $prop_config ) {
			if ( 'title' !== ( $prop_config['type'] ?? '' ) ) {
				$html .= '<th class="notion-table-header-cell">' . esc_html( $prop_name ) . '</th>';
			}
		}
		$html .= '</tr></thead><tbody>';

		foreach ( $records as $record ) {
			$rec_props = $record['properties'] ?? array();
			$icon      = self::extract_icon( $record );
			$html     .= '<tr><td class="notion-table-title-cell">'
				. ( $icon ? '<span class="notion-icon">' . $icon . '</span>' : '' )
				. self::render_record_link( $record, self::extract_title( $rec_props ) )
				. '</td>';

			foreach ( $properties as $prop_name => $prop_config ) {
				$prop_type = $prop_config['type'] ?? '';
				if ( 'title' !== $prop_type ) {
					$html .= '<td class="notion-table-cell">' . self::format_property_value( $rec_props[ $prop_name ] ?? null, $prop_type ) . '</td>';
				}
			}
			$html .= '</tr>';
		}

		return $html . '</tbody></table></div>';
	}

	private static function render_gallery_view( array $records, array $database_info ): string {
		$title   = self::extract_database_title( $database_info ) ?: __( '画廊视图', 'notion-to-wordpress' );
		$visible = isset( $database_info['notion_view']['configuration']['properties'] )
			? array_flip( array_keys( $database_info['properties'] ) )
			: null;

		$html = '<div class="notion-database notion-database-gallery"><h4 class="notion-database-title">' . esc_html( $title ) . '</h4><div class="notion-gallery-grid">';
		foreach ( $records as $record ) {
			$properties = $record['properties'] ?? array();
			$rec_title  = self::extract_title( $properties );
			$icon       = self::extract_icon( $record );
			$cover      = self::extract_cover( $record );
			$filtered   = null === $visible ? $properties : array_intersect_key( $properties, $visible );
			$max_props  = null === $visible ? 2 : PHP_INT_MAX;

			$html .= '<div class="notion-gallery-item">';
			if ( $cover ) {
				$html .= '<div class="notion-gallery-cover"><img src="' . esc_url( $cover ) . '" alt="' . esc_attr( $rec_title ) . '" loading="lazy"></div>';
			}
			$html .= '<div class="notion-gallery-content"><div class="notion-gallery-title">'
				. ( $icon ? '<span class="notion-icon">' . $icon . '</span>' : '' )
				. self::render_record_link( $record, $rec_title )
				. '</div><div class="notion-gallery-properties">';

			$count = 0;
			foreach ( $filtered as $prop_name => $prop_value ) {
				if ( $count >= $max_props ) {
					break;
				}
				$prop_type = is_array( $prop_value ) ? ( $prop_value['type'] ?? '' ) : '';
				if ( 'title' === $prop_type ) {
					continue;
				}
				$formatted = self::format_property_value( $prop_value, $prop_type );
				if ( $formatted ) {
					$html .= '<div class="notion-gallery-property"><span class="notion-property-name">' . esc_html( $prop_name ) . ':</span> ' . $formatted . '</div>';
					++$count;
				}
			}
			$html .= '</div></div></div>';
		}

		return $html . '</div></div>';
	}

	private static function render_board_view( array $records, array $database_info ): string {
		$title   = self::extract_database_title( $database_info ) ?: __( '看板视图', 'notion-to-wordpress' );
		$grouped = self::group_records_by_status( $records, $database_info );

		$html = '<div class="notion-database notion-database-board"><h4 class="notion-database-title">' . esc_html( $title ) . '</h4><div class="notion-board-columns">';
		foreach ( $grouped as $status => $status_records ) {
			$html .= '<div class="notion-board-column"><div class="notion-board-header"><h5>' . esc_html( $status ) . '</h5><span class="notion-board-count">' . count( $status_records ) . '</span></div><div class="notion-board-items">';
			foreach ( $status_records as $record ) {
				$rec_title = self::extract_title( $record['properties'] ?? array() );
				$icon      = self::extract_icon( $record );
				$cover     = self::extract_cover( $record );
				$html     .= '<div class="notion-board-item">'
					. ( $cover ? '<div class="notion-board-cover"><img src="' . esc_url( $cover ) . '" alt="' . esc_attr( $rec_title ) . '" loading="lazy"></div>' : '' )
					. '<div class="notion-board-title">' . ( $icon ? '<span class="notion-icon">' . $icon . '</span>' : '' ) . self::render_record_link( $record, $rec_title ) . '</div></div>';
			}
			$html .= '</div></div>';
		}
		return $html . '</div></div>';
	}

	private static function render_list_view( array $records, string $title ): string {
		$html = '<div class="notion-database notion-database-list"><h4 class="notion-database-title">' . esc_html( $title ) . '</h4><ul class="notion-database-list-items">';
		foreach ( $records as $record ) {
			$html .= '<li>' . self::extract_icon( $record ) . self::render_record_link( $record, self::extract_title( $record['properties'] ?? array() ) ) . '</li>';
		}
		return $html . '</ul></div>';
	}

	private static function render_record_link( array $record, string $title ): string {
		$notion_id = $record['id'] ?? '';
		if ( '' !== $notion_id && function_exists( 'get_permalink' ) ) {
			$normalized = strtolower( str_replace( '-', '', $notion_id ) );
			if ( preg_match( '/^[a-f0-9]{32}$/', $normalized ) ) {
				$hyphenated = substr( $normalized, 0, 8 ) . '-' . substr( $normalized, 8, 4 ) . '-' . substr( $normalized, 12, 4 ) . '-' . substr( $normalized, 16, 4 ) . '-' . substr( $normalized, 20 );
				foreach ( array_unique( array( $notion_id, $normalized, $hyphenated ) ) as $candidate ) {
					$post_id = Integrator::get_post_by_notion_id( $candidate );
					$post    = $post_id > 0 ? get_post( $post_id ) : null;
					if ( $post && 'publish' === $post->post_status ) {
						$permalink = get_permalink( $post_id );
						if ( $permalink ) {
							return '<a href="' . esc_url( $permalink ) . '">' . esc_html( $title ) . '</a>';
						}
					}
				}
			}
		}
		$url = esc_url( $record['url'] ?? '' );
		return '' === $url ? esc_html( $title ) : '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . esc_html( $title ) . '</a>';
	}

	private static function extract_title( array $properties ): string {
		foreach ( $properties as $prop_value ) {
			if ( is_array( $prop_value ) && 'title' === ( $prop_value['type'] ?? '' ) && ! empty( $prop_value['title'] ) && is_array( $prop_value['title'] ) ) {
				return implode( '', array_map( static fn( array $p ): string => $p['plain_text'] ?? ( $p['text']['content'] ?? '' ), $prop_value['title'] ) );
			}
		}
		return function_exists( '__' ) ? __( '无标题', 'notion-to-wordpress' ) : '无标题';
	}

	private static function extract_icon( array $record ): string {
		$icon = $record['icon'] ?? null;
		if ( ! $icon ) {
			return '';
		}
		if ( isset( $icon['emoji'] ) ) {
			return esc_html( $icon['emoji'] );
		}
		return isset( $icon['external']['url'] ) ? '<img src="' . esc_url( $icon['external']['url'] ) . '" alt="icon" class="notion-icon-img">' : '';
	}

	private static function extract_cover( array $record ): string {
		$url = $record['cover']['external']['url'] ?? $record['cover']['file']['url'] ?? '';
		return '' !== $url ? Attachment_Processor::resolve_url( $url, '', '', 'image' ) : '';
	}

	private static function format_property_value( $prop_value, string $prop_type ): string {
		if ( ! $prop_value ) {
			return '';
		}
		switch ( $prop_type ) {
			case 'select':
				return isset( $prop_value['select']['name'] ) ? '<span class="notion-select">' . esc_html( $prop_value['select']['name'] ) . '</span>' : '';
			case 'status':
				return isset( $prop_value['status']['name'] ) ? '<span class="notion-status">' . esc_html( $prop_value['status']['name'] ) . '</span>' : '';
			case 'multi_select':
				if ( empty( $prop_value['multi_select'] ) || ! is_array( $prop_value['multi_select'] ) ) {
					return '';
				}
				return implode( ' ', array_map( static fn( $item ) => '<span class="notion-tag">' . esc_html( $item['name'] ?? '' ) . '</span>', $prop_value['multi_select'] ) );
			case 'date':
				return isset( $prop_value['date']['start'] ) ? esc_html( $prop_value['date']['start'] ) : '';
			case 'url':
				$url = $prop_value['url'] ?? '';
				if ( '' === $url ) {
					return '';
				}
				return '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( strlen( $url ) > 20 ? substr( $url, 0, 17 ) . '…' : $url ) . '</a>';
			case 'rich_text':
				return ! empty( $prop_value['rich_text'] ) ? Text_Processor::extract_rich_text_complete( $prop_value['rich_text'] ) : '';
			default:
				return esc_html( is_string( $prop_value ) ? $prop_value : '' );
		}
	}

	private static function group_records_by_status( array $records, array $database_info = array() ): array {
		$grouped        = array();
		$config         = $database_info['notion_view']['configuration']['group_by'] ?? array();
		$group_property = '';
		$schema         = array();

		foreach ( ( $database_info['_all_properties'] ?? $database_info['properties'] ?? array() ) as $name => $property ) {
			if ( ! empty( $config['property_id'] ) && ( $property['id'] ?? '' ) === $config['property_id'] ) {
				$group_property = $name;
				$schema         = $property;
				break;
			}
		}

		$option_groups = array();
		if ( 'status' === ( $config['type'] ?? '' ) && 'group' === ( $config['group_by'] ?? '' ) ) {
			foreach ( ( $schema['status']['groups'] ?? array() ) as $group ) {
				foreach ( ( $group['option_ids'] ?? array() ) as $option_id ) {
					$option_groups[ $option_id ] = $group['name'];
				}
				$grouped[ $group['name'] ] = array();
			}
		} elseif ( '' !== $group_property ) {
			foreach ( ( $schema[ $schema['type'] ]['options'] ?? array() ) as $option ) {
				$grouped[ $option['name'] ] = array();
			}
		}

		$fallback_status = __( '未分类', 'notion-to-wordpress' );
		foreach ( $records as $record ) {
			$properties = $record['properties'] ?? array();
			if ( '' !== $group_property ) {
				$value  = $properties[ $group_property ] ?? array();
				$type   = $value['type'] ?? '';
				$labels = array();
				if ( 'multi_select' === $type ) {
					$labels = array_column( $value['multi_select'] ?? array(), 'name' );
				} elseif ( 'status' === $type || 'select' === $type ) {
					$option   = $value[ $type ] ?? array();
					$labels[] = $option_groups[ $option['id'] ?? '' ] ?? ( $option['name'] ?? $fallback_status );
				} else {
					$labels[] = wp_strip_all_tags( self::format_property_value( $value, $type ) ) ?: $fallback_status;
				}
				foreach ( array_unique( $labels ?: array( $fallback_status ) ) as $label ) {
					$grouped[ $label ][] = $record;
				}
				continue;
			}

			$status = $fallback_status;
			foreach ( $properties as $prop_name => $prop_value ) {
				if ( ! is_array( $prop_value ) || ! isset( $prop_value['type'] ) ) {
					continue;
				}
				if ( 'status' === $prop_value['type'] ) {
					$status = $prop_value['status']['name'] ?? $status;
					break;
				}
				if ( 'select' === $prop_value['type'] && preg_match( '/状态|status|state/i', $prop_name ) ) {
					$status = $prop_value['select']['name'] ?? $status;
					break;
				}
			}
			$grouped[ $status ][] = $record;
		}

		if ( ! empty( $config['hide_empty_groups'] ) ) {
			$grouped = array_filter( $grouped, static fn( array $items ): bool => ! empty( $items ) );
		}
		$sort = $config['sort']['type'] ?? 'manual';
		if ( 'ascending' === $sort ) {
			ksort( $grouped, SORT_NATURAL | SORT_FLAG_CASE );
		} elseif ( 'descending' === $sort ) {
			krsort( $grouped, SORT_NATURAL | SORT_FLAG_CASE );
		}
		return $grouped;
	}
}
