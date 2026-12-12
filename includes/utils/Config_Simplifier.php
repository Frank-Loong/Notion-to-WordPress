<?php
declare(strict_types=1);

namespace NTWP\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Config_Simplifier {

	const PERFORMANCE_PRESETS = array(
		'conservative' => array(
			'api_page_size' => 50, 'concurrent_requests' => 3, 'batch_size' => 10,
			'log_buffer_size' => 20, 'enable_performance_mode' => 1, 'description' => '保守模式 - 适合配置较低的服务器',
		),
		'balanced'     => array(
			'api_page_size' => 100, 'concurrent_requests' => 5, 'batch_size' => 20,
			'log_buffer_size' => 50, 'enable_performance_mode' => 1, 'description' => '平衡模式 - 推荐的默认配置',
		),
		'aggressive'   => array(
			'api_page_size' => 200, 'concurrent_requests' => 10, 'batch_size' => 50,
			'log_buffer_size' => 100, 'enable_performance_mode' => 1, 'description' => '激进模式 - 适合高性能服务器',
		),
	);

	const FIELD_MAPPING_TEMPLATES = array(
		'english' => array(
			'title' => 'Title', 'status' => 'Status', 'post_type' => 'Type', 'date' => 'Date',
			'excerpt' => 'Summary,Excerpt', 'featured_image' => 'Featured Image',
			'categories' => 'Categories,Category', 'tags' => 'Tags,Tag', 'password' => 'Password',
			'description' => '英文模板 - 适合英文Notion数据库',
		),
		'chinese' => array(
			'title' => '标题,Title', 'status' => '状态,Status', 'post_type' => '类型,Type', 'date' => '日期,Date',
			'excerpt' => '摘要,Summary,Excerpt', 'featured_image' => '特色图片,Featured Image',
			'categories' => '分类,Categories,Category', 'tags' => '标签,Tags,Tag', 'password' => '密码,Password',
			'description' => '中文模板 - 适合中文Notion数据库',
		),
		'mixed'   => array(
			'title' => 'Title,标题', 'status' => 'Status,状态', 'post_type' => 'Type,类型', 'date' => 'Date,日期',
			'excerpt' => 'Summary,摘要,Excerpt', 'featured_image' => 'Featured Image,特色图片',
			'categories' => 'Categories,分类,Category', 'tags' => 'Tags,标签,Tag', 'password' => 'Password,密码',
			'description' => '混合模板 - 中英文兼容',
		),
	);

	public static function get_performance_config( string $level ): array {
		return self::PERFORMANCE_PRESETS[ $level ] ?? self::PERFORMANCE_PRESETS['balanced'];
	}

	public static function get_field_mapping_template( string $template ): array {
		$data = self::FIELD_MAPPING_TEMPLATES[ $template ] ?? self::FIELD_MAPPING_TEMPLATES['mixed'];
		unset( $data['description'] );
		return $data;
	}

	public static function get_available_performance_levels(): array {
		$levels = array_map( fn( array $c ): string => $c['description'], self::PERFORMANCE_PRESETS );
		$levels['custom'] = '自定义 - 使用性能配置标签页中的参数';
		return $levels;
	}

	public static function get_available_field_templates(): array {
		$templates = array_map( fn( array $c ): string => $c['description'], self::FIELD_MAPPING_TEMPLATES );
		$templates['custom'] = '自定义 - 手动配置所有字段';
		return $templates;
	}

	public static function detect_performance_level( array $options ): string {
		$api_size    = (int) ( $options['api_page_size'] ?? 100 );
		$concurrency = (int) ( $options['concurrent_requests'] ?? 5 );
		$batch_size  = (int) ( $options['batch_size'] ?? 20 );

		$score = ( $api_size >= 150 ? 2 : ( $api_size >= 100 ? 1 : 0 ) )
			+ ( $concurrency >= 8 ? 2 : ( $concurrency >= 5 ? 1 : 0 ) )
			+ ( $batch_size >= 40 ? 2 : ( $batch_size >= 20 ? 1 : 0 ) );

		return $score >= 5 ? 'aggressive' : ( $score >= 2 ? 'balanced' : 'conservative' );
	}

	public static function detect_field_template( array $field_mapping ): string {
		$chinese = 0;
		$english = 0;
		$total   = 0;

		foreach ( $field_mapping as $mapping ) {
			if ( empty( $mapping ) ) {
				continue;
			}
			++$total;
			if ( preg_match( '/[\x{4e00}-\x{9fff}]/u', (string) $mapping ) ) {
				++$chinese;
			}
			if ( preg_match( '/[a-zA-Z]/', (string) $mapping ) ) {
				++$english;
			}
		}

		if ( 0 === $total ) {
			return 'mixed';
		}
		if ( $chinese / $total > 0.6 ) {
			return $english > 0 ? 'mixed' : 'chinese';
		}
		if ( $english / $total > 0.8 && 0 === $chinese ) {
			return 'english';
		}
		return 'mixed';
	}

	public static function detect_optimal_config(): array {
		$memory_mb       = (float) ( Helper::get_memory_usage()['limit_mb'] ?? 256 );
		$recommendations = array();

		if ( $memory_mb >= 512 ) {
			$recommendations['performance_level'] = 'aggressive';
			$recommendations['reason'][]          = '服务器内存充足，推荐激进模式';
		} elseif ( $memory_mb >= 256 ) {
			$recommendations['performance_level'] = 'balanced';
			$recommendations['reason'][]          = '服务器内存适中，推荐平衡模式';
		} else {
			$recommendations['performance_level'] = 'conservative';
			$recommendations['reason'][]          = '服务器内存有限，推荐保守模式';
		}

		if ( 0 === strpos( get_locale(), 'zh' ) ) {
			$recommendations['field_template'] = 'chinese';
			$recommendations['reason'][]       = '检测到中文环境，推荐中文字段模板';
		} else {
			$recommendations['field_template'] = 'english';
			$recommendations['reason'][]       = '检测到英文环境，推荐英文字段模板';
		}

		return $recommendations;
	}

	public static function migrate_legacy_config( array $options ): array {
		$migrated = $options;
		if ( ! isset( $options['performance_level'] ) ) {
			$migrated['performance_level'] = self::detect_performance_level( $options );
		}
		if ( ! isset( $options['field_template'] ) && isset( $options['field_mapping'] ) ) {
			$migrated['field_template'] = self::detect_field_template( $options['field_mapping'] );
		}
		$migrated['config_migrated'] = true;
		return $migrated;
	}

	public static function apply_simplified_config( array $options ): array {
		$updated = $options;
		if ( isset( $options['performance_level'], self::PERFORMANCE_PRESETS[ $options['performance_level'] ] ) ) {
			foreach ( self::get_performance_config( $options['performance_level'] ) as $key => $value ) {
				if ( 'description' !== $key ) {
					$updated[ $key ] = $value;
				}
			}
		}
		if ( isset( $options['field_template'] ) && 'custom' !== $options['field_template'] ) {
			$updated['field_mapping'] = array_merge(
				self::get_field_mapping_template( $options['field_template'] ),
				$updated['field_mapping'] ?? array()
			);
		}
		return $updated;
	}
}
