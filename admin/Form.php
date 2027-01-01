<?php
declare(strict_types=1);

namespace Foldship\Admin;

use Foldship\Core\Settings;
use Foldship\Framework\Placed_Databases;
use Foldship\Handlers\Product_Writer;
use Foldship\Services\Database_Config;
use Foldship\Services\Database_Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Prints the building blocks of the settings page: groups of rows, each with a label and a control. */
final class Form {

	/** Line icons on a grid of 24 × 24. */
	private const ICONS = array(
		'overview' => '<rect x="4" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.8"/>',
		'link'     => '<path d="M10.2 13.8a4 4 0 0 0 5.7 0l2.9-2.9a4 4 0 0 0-5.7-5.7l-1.3 1.3"/><path d="M13.8 10.2a4 4 0 0 0-5.7 0l-2.9 2.9a4 4 0 0 0 5.7 5.7l1.3-1.3"/>',
		'sync'     => '<path d="M19.5 10.5A7.8 7.8 0 0 0 5.6 7.4L4.2 9.3"/><path d="M4.2 4.6v4.7h4.7"/><path d="M4.5 13.5a7.8 7.8 0 0 0 13.9 3.1l1.4-1.9"/><path d="M19.8 19.4v-4.7h-4.7"/>',
		'fields'   => '<path d="M4 8.2h15"/><path d="m15.4 4.6 3.6 3.6-3.6 3.6"/><path d="M20 15.8H5"/><path d="m8.6 12.2L5 15.8l3.6 3.6"/>',
		'document' => '<path d="M13.8 3.5H7.5A2.5 2.5 0 0 0 5 6v12a2.5 2.5 0 0 0 2.5 2.5h9A2.5 2.5 0 0 0 19 18V8.7Z"/><path d="M13.6 3.7v5.2h5.2"/><path d="M8.7 13h6.6M8.7 16.6h4.2"/>',
		'sliders'  => '<path d="M4 7.5h7.5M17.5 7.5H20M4 16.5h2.5M12.5 16.5H20"/><circle cx="14.5" cy="7.5" r="2.7"/><circle cx="9.5" cy="16.5" r="2.7"/>',
		'help'     => '<path d="M8.4 9.2a3.6 3.6 0 1 1 5.6 3c-1.2.8-2 1.5-2 2.8"/><path d="M12 18.6v.1"/>',
		'eye'      => '<path d="M2.8 12S6 5.8 12 5.8 21.2 12 21.2 12 18 18.2 12 18.2 2.8 12 2.8 12Z"/><circle cx="12" cy="12" r="2.8"/>',
		'copy'     => '<rect x="8.5" y="8.5" width="11.5" height="11.5" rx="2.6"/><path d="M15.5 8.3V6.6A2.6 2.6 0 0 0 12.9 4H6.6A2.6 2.6 0 0 0 4 6.6v6.3a2.6 2.6 0 0 0 2.6 2.6h1.7"/>',
		'plus'     => '<path d="M12 5.5v13M5.5 12h13"/>',
		'trash'    => '<path d="M4.8 7h14.4M9.7 6.8V4.4h4.6v2.4"/><path d="m6.7 7.2.8 10.9a2 2 0 0 0 2 1.9h5a2 2 0 0 0 2-1.9l.8-10.9"/>',
		'check'    => '<path d="m5.8 12.6 4.1 4.1 8.3-9.4"/>',
		'alert'    => '<path d="M12 6v7.4M12 17.8v.1"/>',
		'stop'     => '<rect x="7.5" y="7.5" width="9" height="9" rx="2"/>',
		'chevron'  => '<path d="m9.5 6 6 6-6 6"/>',
		'external' => '<path d="M7.8 16.2 16.4 7.6M9.4 7h7.6v7.6"/>',
		'database' => '<ellipse cx="12" cy="6.3" rx="7" ry="2.8"/><path d="M5 6.3v11.4c0 1.6 3.1 2.8 7 2.8s7-1.2 7-2.8V6.3"/><path d="M5 12c0 1.6 3.1 2.8 7 2.8s7-1.2 7-2.8"/>',
	);

	/** @var array<string, mixed> */
	private array $settings;

	/** @param array<string, mixed> $settings */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	// ==================== Icons ====================

	/** Prints every icon once, invisibly, for icon() and for scripts. */
	public static function icon_sprite(): void {
		echo '<svg hidden aria-hidden="true">';
		foreach ( self::ICONS as $name => $shapes ) {
			echo '<symbol id="foldship-icon-' . esc_attr( $name ) . '" viewBox="0 0 24 24">' . $shapes . '</symbol>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Constant.
		}
		echo '</svg>';
	}

	public static function icon( string $name ): void {
		echo '<svg class="foldship-icon" aria-hidden="true"><use href="#foldship-icon-' . esc_attr( $name ) . '"/></svg>';
	}

	// ==================== Groups and rows ====================

	public function open( string $title = '', string $description = '' ): void {
		echo '<section class="foldship-group">';
		if ( '' !== $title ) {
			echo '<h3>' . esc_html( $title ) . '</h3>';
		}
		if ( '' !== $description ) {
			echo '<p class="foldship-group-text">' . esc_html( $description ) . '</p>';
		}
		echo '<div class="foldship-rows">';
	}

	public function close( string $footnote = '' ): void {
		echo '</div>';
		if ( '' !== $footnote ) {
			echo '<p class="foldship-group-text">' . esc_html( $footnote ) . '</p>';
		}
		echo '</section>';
	}

	/** Start a row. The control follows, then close_row(). An empty ID makes the label plain text. */
	public function open_row( string $label, string $id = '', string $help = '', bool $wide = false ): void {
		echo '<div class="foldship-row' . ( $wide ? ' is-wide' : '' ) . '"><div class="foldship-row-text">';
		if ( '' !== $id ) {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo '<span class="foldship-label">' . esc_html( $label ) . '</span>';
		}
		if ( '' !== $help ) {
			echo '<p class="foldship-help"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '-help"' : '' ) . '>' . esc_html( $help ) . '</p>';
		}
		echo '</div><div class="foldship-control">';
	}

	public function close_row(): void {
		echo '</div></div>';
	}

	// ==================== Controls for one setting ====================

	public function toggle( string $name, string $label, string $help = '' ): void {
		$this->open_row( $label, $name, $help );
		echo '<input type="checkbox" role="switch" class="foldship-switch" value="1"';
		self::attributes(
			array(
				'id'               => $name,
				'name'             => $name,
				'aria-describedby' => '' !== $help ? $name . '-help' : null,
			)
		);
		echo checked( ! empty( $this->settings[ $name ] ), true, false ) . '>';
		$this->close_row();
	}

	/** @param array<int|string, string> $choices */
	public function select( string $name, string $label, array $choices, string $help = '' ): void {
		$this->open_row( $label, $name, $help );
		self::options( $name, $name, $choices, (string) $this->settings[ $name ] );
		$this->close_row();
	}

	/**
	 * Two to four choices, all visible.
	 *
	 * @param array<string, string> $choices
	 */
	public function segments( string $name, string $label, array $choices, string $help = '' ): void {
		$this->open_row( $label, '', $help );
		echo '<div class="foldship-segments" role="radiogroup" aria-label="' . esc_attr( $label ) . '">';
		foreach ( $choices as $value => $text ) {
			echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $this->settings[ $name ], $value, false ) . '><span>' . esc_html( $text ) . '</span></label>';
		}
		echo '</div>';
		$this->close_row();
	}

	/** @param array<string, string> $attributes */
	public function text( string $name, string $label, string $help = '', array $attributes = array() ): void {
		$this->open_row( $label, $name, $help, true );
		self::input(
			array_merge(
				array(
					'type'  => 'text',
					'id'    => $name,
					'name'  => $name,
					'value' => (string) $this->settings[ $name ],
				),
				$attributes
			)
		);
		$this->close_row();
	}

	// ==================== Plain controls ====================

	/** @param array<int|string, string> $choices */
	public static function options( string $name, string $id, array $choices, string $value ): void {
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $choices as $key => $label ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( $value, (string) $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/** @param array<string, string|null> $attributes */
	public static function input( array $attributes ): void {
		echo '<input spellcheck="false"';
		self::attributes( $attributes );
		echo '>';
	}

	/** @param array<string, string|null> $attributes Null leaves an attribute out. */
	private static function attributes( array $attributes ): void {
		foreach ( $attributes as $name => $value ) {
			if ( null !== $value ) {
				echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
			}
		}
	}

	/** @param array<string, string> $attributes */
	public static function button( string $label, string $id = '', string $style = '', string $icon = '', array $attributes = array() ): void {
		echo '<button type="button" class="' . esc_attr( trim( 'foldship-button ' . $style ) ) . '"';
		self::attributes( array_merge( array( 'id' => '' !== $id ? $id : null ), $attributes ) );
		echo '>';
		if ( '' !== $icon ) {
			self::icon( $icon );
		}
		echo '<span>' . esc_html( $label ) . '</span></button>';
	}

	/** @param array<string, string> $attributes */
	public static function icon_button( string $label, string $icon, array $attributes = array() ): void {
		echo '<button type="button" class="foldship-icon-button" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '"';
		self::attributes( $attributes );
		echo '>';
		self::icon( $icon );
		echo '</button>';
	}

	public static function link( string $label, string $url ): void {
		echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>';
	}

	// ==================== Lists that can grow ====================

	/**
	 * Rows people can add and remove. The page script copies the template and numbers the copies.
	 *
	 * @param callable                         $print_row Called with an index and the values of a row.
	 * @param array<int, array<string, mixed>> $rows
	 */
	public function repeater( string $name, callable $print_row, array $rows, string $add_label ): void {
		echo '<div class="foldship-list" id="foldship-' . esc_attr( $name ) . '" data-next="' . count( $rows ) . '">';
		foreach ( array_values( $rows ) as $index => $row ) {
			$print_row( (string) $index, $row );
		}
		echo '</div><template id="foldship-' . esc_attr( $name ) . '-template">';
		$print_row( '__index__', array() );
		echo '</template><div class="foldship-row">';
		self::button( $add_label, 'foldship-' . $name . '-add', 'is-plain', 'plus' );
		echo '</div>';
	}

	/** @param array<string, mixed> $database One entry of the "databases" setting. */
	public function database_row( string $index, array $database ): void {
		$name  = "databases[$index]";
		$id    = "databases_$index";
		$types = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			if ( ! in_array( $type->name, array( 'attachment', 'wp_block', 'wp_navigation' ), true ) ) {
				$types[ $type->name ] = $type->labels->singular_name;
			}
		}
		?>
		<details class="foldship-database" data-row<?php echo $database ? '' : ' open'; ?>>
			<summary>
				<span class="foldship-tile is-gray"><?php self::icon( 'database' ); ?></span>
				<span class="foldship-row-text">
					<span class="foldship-label" data-database-title><?php echo esc_html( ( $database['name'] ?? '' ) ? $database['name'] : ( $database['id'] ?? __( 'New database or page', 'foldship' ) ) ); ?></span>
					<span class="foldship-help" data-database-status role="status"></span>
				</span>
				<?php self::icon( 'chevron' ); ?>
			</summary>
			<div class="foldship-subrows">
				<?php
				$this->open_row( __( 'Notion link', 'foldship' ), $id . '_id', '', true );
				self::input(
					array(
						'type'          => 'text',
						'id'            => $id . '_id',
						'name'          => $name . '[id]',
						'value'         => $database['id'] ?? '',
						'placeholder'   => 'https://www.notion.so/…',
						'data-database' => '',
					)
				);
				$this->close_row();
				$this->open_row( __( 'Name', 'foldship' ), $id . '_name', __( 'Leave empty to use the name in Notion.', 'foldship' ), true );
				self::input(
					array(
						'type'               => 'text',
						'id'                 => $id . '_name',
						'name'               => $name . '[name]',
						'value'              => $database['name'] ?? '',
						'data-database-name' => '',
					)
				);
				$this->close_row();
				$this->open_row( __( 'Default type', 'foldship' ), $id . '_post_type', __( 'Used when a page has no type property.', 'foldship' ) );
				self::options( $name . '[post_type]', $id . '_post_type', $types, $database['post_type'] ?? 'post' );
				$this->close_row();
				$this->open_row( __( 'Default status', 'foldship' ), $id . '_post_status', __( 'Used when a page has no status property.', 'foldship' ) );
				self::options(
					$name . '[post_status]',
					$id . '_post_status',
					array(
						'draft'   => __( 'Draft', 'foldship' ),
						'publish' => __( 'Published', 'foldship' ),
					),
					$database['post_status'] ?? 'draft'
				);
				$this->close_row();
				$this->filter_rows( $name, $id, $database ? Database_Config::filters( $database ) : array() );
				$this->own_names( $name, $id, (array) ( $database['field_mapping'] ?? array() ) );
				?>
				<div class="foldship-row"><?php self::button( __( 'Remove from the list', 'foldship' ), '', 'is-plain is-danger', '', array( 'data-remove' => '' ) ); ?></div>
			</div>
		</details>
		<?php
	}

	/**
	 * Conditions for the pages of a database.
	 *
	 * @param array<int, array{property: string, value: string, not: bool}> $filters
	 */
	private function filter_rows( string $name, string $id, array $filters ): void {
		echo '<div data-database-filter>';
		$this->open_row( __( 'Only some pages', 'foldship' ), '', __( 'Publish only the pages that meet all conditions, for example when several sites share a database. Separate values with commas if one of them is enough. A checkbox needs no value.', 'foldship' ), true );
		echo '<div class="foldship-filters" data-filters data-next="' . count( $filters ) . '">';
		foreach ( $filters as $index => $filter ) {
			self::filter_row( $name, $id, (string) $index, $filter );
		}
		echo '</div><template>';
		self::filter_row( $name, $id, '__filter__', array() );
		echo '</template>';
		self::button( __( 'Add condition', 'foldship' ), '', 'is-plain', 'plus', array( 'data-add-filter' => '' ) );
		echo '<datalist id="' . esc_attr( $id ) . '_properties"></datalist>';
		$this->close_row();
		echo '</div>';
	}

	/** @param array{property?: string, value?: string, not?: bool} $filter */
	private static function filter_row( string $name, string $id, string $index, array $filter ): void {
		$name .= "[filters][$index]";
		echo '<div data-filter><div class="foldship-pair">';
		self::input(
			array(
				'type'                 => 'text',
				'name'                 => $name . '[property]',
				'value'                => $filter['property'] ?? '',
				'list'                 => $id . '_properties',
				'placeholder'          => __( 'Notion property', 'foldship' ),
				'aria-label'           => __( 'Notion property', 'foldship' ),
				'data-filter-property' => '',
			)
		);
		echo '<select name="' . esc_attr( $name . '[not]' ) . '" aria-label="' . esc_attr__( 'Condition', 'foldship' ) . '">';
		foreach ( array( __( 'is', 'foldship' ), __( 'is not', 'foldship' ) ) as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( ! empty( $filter['not'] ), 1 === $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		self::input(
			array(
				'type'              => 'text',
				'name'              => $name . '[value]',
				'value'             => $filter['value'] ?? '',
				'list'              => "{$id}_values_$index",
				'placeholder'       => __( 'Value', 'foldship' ),
				'aria-label'        => __( 'Value', 'foldship' ),
				'data-filter-value' => '',
			)
		);
		self::icon_button( __( 'Remove this condition', 'foldship' ), 'trash', array( 'data-remove-filter' => '' ) );
		echo '</div><span class="foldship-match" data-match role="status"></span><datalist id="' . esc_attr( "{$id}_values_$index" ) . '"></datalist></div>';
	}

	/**
	 * Names of properties for one database only.
	 *
	 * @param array<string, string> $names
	 */
	private function own_names( string $name, string $id, array $names ): void {
		echo '<details class="foldship-question" data-own-names' . ( $names ? ' open' : '' ) . '><summary><span class="foldship-row-text"><span class="foldship-label">' . esc_html__( 'Different property names', 'foldship' ) . '</span>';
		echo '<span class="foldship-help">' . esc_html__( 'Fill in only what has another name in this database. The rest comes from “Fields”.', 'foldship' ) . '</span></span>';
		self::icon( 'chevron' );
		echo '</summary>';
		foreach ( self::field_labels() as $field => $label ) {
			$this->open_row( $label, "{$id}_{$field}" );
			echo '<div class="foldship-mapping">';
			self::input(
				array(
					'type'          => 'text',
					'id'            => "{$id}_{$field}",
					'name'          => "{$name}[field_mapping][$field]",
					'value'         => $names[ $field ] ?? '',
					'placeholder'   => (string) ( $this->settings['field_mapping'][ $field ] ?? '' ),
					'list'          => $id . '_properties',
					'data-own-name' => '',
				)
			);
			echo '<span class="foldship-match" data-match></span></div>';
			$this->close_row();
		}
		echo '</details>';
	}

	/** @return array<string, string> Names of the entries in the "field_mapping" setting. */
	public static function field_labels(): array {
		return array(
			'title'           => __( 'Title', 'foldship' ),
			'status'          => __( 'Status', 'foldship' ),
			'post_type'       => __( 'Type', 'foldship' ),
			'date'            => __( 'Publish date', 'foldship' ),
			'slug'            => __( 'Slug', 'foldship' ),
			'author'          => __( 'Author', 'foldship' ),
			'password'        => __( 'Password', 'foldship' ),
			'sticky'          => __( 'Stick to the top of the blog', 'foldship' ),
			'comments'        => __( 'Allow comments', 'foldship' ),
			'excerpt'         => __( 'Excerpt', 'foldship' ),
			'featured_image'  => __( 'Featured image', 'foldship' ),
			'categories'      => __( 'Categories', 'foldship' ),
			'tags'            => __( 'Tags', 'foldship' ),
			'language'        => __( 'Language', 'foldship' ),
			'translations'    => __( 'Translations', 'foldship' ),
			'seo_title'       => __( 'SEO title', 'foldship' ),
			'seo_description' => __( 'SEO description', 'foldship' ),
			'seo_keyword'     => __( 'Focus keyword', 'foldship' ),
		) + ( Product_Writer::is_available() ? array(
			'price'      => __( 'Price', 'foldship' ),
			'sale_price' => __( 'Sale price', 'foldship' ),
			'sku'        => __( 'SKU', 'foldship' ),
			'stock'      => __( 'Stock', 'foldship' ),
			'gallery'    => __( 'More images', 'foldship' ),
		) : array() );
	}

	/** @param array<string, mixed> $field One entry of the "custom_field_mappings" setting. */
	public function custom_field_row( string $index, array $field ): void {
		$name   = "custom_field_mappings[$index]";
		$id     = "custom_field_$index";
		$labels = array(
			'text'         => __( 'Text', 'foldship' ),
			'number'       => __( 'Number', 'foldship' ),
			'date'         => __( 'Date', 'foldship' ),
			'checkbox'     => __( 'Checkbox', 'foldship' ),
			'multi_select' => __( 'Multi-select', 'foldship' ),
			'rich_text'    => __( 'Formatted text', 'foldship' ),
			'file'         => __( 'Image or file', 'foldship' ),
			'taxonomy'     => __( 'Taxonomy', 'foldship' ),
		);
		?>
		<div class="foldship-pair foldship-custom-field" data-row>
			<?php
			self::input(
				array(
					'type'        => 'text',
					'name'        => $name . '[notion_property]',
					'value'       => $field['notion_property'] ?? '',
					'list'        => 'foldship-properties',
					'placeholder' => __( 'Notion property', 'foldship' ),
					'aria-label'  => __( 'Notion property', 'foldship' ),
				)
			);
			self::icon( 'chevron' );
			self::input(
				array(
					'type'        => 'text',
					'name'        => $name . '[wp_field]',
					'value'       => $field['wp_field'] ?? '',
					'placeholder' => __( 'WordPress field', 'foldship' ),
					'aria-label'  => __( 'WordPress field', 'foldship' ),
				)
			);
			self::options( $name . '[field_type]', $id . '_type', $labels, in_array( $field['field_type'] ?? '', Settings::FIELD_TYPES, true ) ? $field['field_type'] : 'text' );
			self::icon_button( __( 'Remove this field', 'foldship' ), 'trash', array( 'data-remove' => '' ) );
			?>
		</div>
		<?php
	}

	/** @param array<string, mixed> $view A database link and the layout it is shown in. */
	public function embedded_view_row( string $index, array $view ): void {
		$name = "embedded_views[$index]";
		?>
		<div class="foldship-pair" data-row>
			<?php
			self::input(
				array(
					'type'        => 'text',
					'id'          => "embedded_views_{$index}_link",
					'name'        => $name . '[link]',
					'value'       => $view['link'] ?? '',
					'placeholder' => 'https://www.notion.so/…?v=…',
					'aria-label'  => __( 'View link', 'foldship' ),
				)
			);
			self::options( $name . '[view]', "embedded_views_{$index}_view", array( '' => __( 'Same as Notion', 'foldship' ) ) + self::database_views(), $view['view'] ?? '' );
			self::icon_button( __( 'Delete', 'foldship' ), 'trash', array( 'data-remove' => '' ) );
			?>
		</div>
		<?php
	}

	/** @param string|array{} $address See Settings::view_address(). The template has none. */
	public function placed_database_row( string $index, $address ): void {
		?>
		<div class="foldship-pair" data-row>
			<?php
			self::input(
				array(
					'type'        => 'text',
					'id'          => "placed_databases_{$index}_link",
					'name'        => "placed_databases[$index][link]",
					'value'       => $address ? 'https://www.notion.so/' . $address : '',
					'placeholder' => 'https://www.notion.so/…?v=…',
					'aria-label'  => __( 'Notion link', 'foldship' ),
				)
			);
			self::icon_button( __( 'Copy shortcode', 'foldship' ), 'copy', array( 'data-shortcode' => Placed_Databases::SHORTCODE ) );
			self::icon_button( __( 'Delete', 'foldship' ), 'trash', array( 'data-remove' => '' ) );
			?>
		</div>
		<?php
	}

	/** @return array<string, string> */
	public static function database_views(): array {
		return array_combine( Settings::DATABASE_VIEWS, array_map( array( Database_Renderer::class, 'layout_name' ), Settings::DATABASE_VIEWS ) );
	}
}
