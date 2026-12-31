<?php
declare(strict_types=1);

namespace NTWP\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Config_Simplifier {

	const FIELD_MAPPING_TEMPLATES = array(
		'english' => array(
			'title' => 'Title', 'status' => 'Status', 'post_type' => 'Type', 'date' => 'Date',
			'excerpt' => 'Summary,Excerpt', 'featured_image' => 'Featured Image',
			'categories' => 'Categories,Category', 'tags' => 'Tags,Tag', 'password' => 'Password',
		),
		'chinese' => array(
			'title' => '标题,Title', 'status' => '状态,Status', 'post_type' => '类型,Type', 'date' => '日期,Date',
			'excerpt' => '摘要,Summary,Excerpt', 'featured_image' => '特色图片,Featured Image',
			'categories' => '分类,Categories,Category', 'tags' => '标签,Tags,Tag', 'password' => '密码,Password',
		),
		'mixed'   => array(
			'title' => 'Title,标题', 'status' => 'Status,状态', 'post_type' => 'Type,类型', 'date' => 'Date,日期',
			'excerpt' => 'Summary,摘要,Excerpt', 'featured_image' => 'Featured Image,特色图片',
			'categories' => 'Categories,分类,Category', 'tags' => 'Tags,标签,Tag', 'password' => 'Password,密码',
		),
	);

	public static function get_field_mapping_template( string $template ): array {
		return self::FIELD_MAPPING_TEMPLATES[ $template ] ?? self::FIELD_MAPPING_TEMPLATES['mixed'];
	}

	/** @return array<string, string> */
	public static function get_available_field_templates(): array {
		return array(
			'english' => __( '英文模板 - 适合英文Notion数据库', 'notion-to-wordpress' ),
			'chinese' => __( '中文模板 - 适合中文Notion数据库', 'notion-to-wordpress' ),
			'mixed'   => __( '混合模板 - 中英文兼容', 'notion-to-wordpress' ),
			'custom'  => __( '自定义 - 手动配置所有字段', 'notion-to-wordpress' ),
		);
	}

	/**
	 * Fill in the fields a template defines and the mapping leaves out. An empty name turns a field off.
	 *
	 * @param array<string, mixed> $options
	 * @return array<string, mixed>
	 */
	public static function apply_simplified_config( array $options ): array {
		if ( isset( $options['field_template'] ) && 'custom' !== $options['field_template'] ) {
			$options['field_mapping'] = array_merge( self::get_field_mapping_template( (string) $options['field_template'] ), $options['field_mapping'] ?? array() );
		}
		return $options;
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
}
