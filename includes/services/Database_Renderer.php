<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Core\Text_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Renders a database embedded in a page the way its Notion view shows it. */
class Database_Renderer {

	/** Without a view, Notion does not say which properties a card shows: two keep it readable. */
	private const CARD_PROPERTIES = 2;

	/** @var array<string, mixed> */
	private array $view;
	/** @var array<string, mixed> Settings of the view. */
	private array $config;
	/** @var array<int, array<string, mixed>> */
	private array $records;
	/** @var array<string, array<string, mixed>> All properties of the database by name. */
	private array $schema;
	/** @var array<string, array<string, mixed>> The properties this view shows. */
	private array $visible;
	/** Whether Notion said which properties are visible. */
	private bool $has_columns;
	/** @var array<string, string> Addresses of the rows published on this site. */
	private array $links = array();
	/** @var array<int|string, string> Addresses of the pictures on the cards by row. */
	private array $covers = array();

	/**
	 * @param array<string, mixed>                $view
	 * @param array<int, array<string, mixed>>    $records
	 * @param array<string, array<string, mixed>> $schema
	 */
	private function __construct( array $view, array $records, array $schema ) {
		$this->view        = $view;
		$this->config      = (array) ( $view['configuration'] ?? array() );
		$this->records     = $records;
		$this->schema      = $schema;
		$this->visible     = $schema;
		$this->has_columns = is_array( $this->config['properties'] ?? null );
		if ( $this->has_columns ) {
			$this->visible = array();
			foreach ( $this->config['properties'] as $column ) {
				$name = self::property_name( $schema, (string) ( $column['property_id'] ?? '' ) );
				if ( '' !== $name ) {
					$this->schema[ $name ]['display'] = $column;
					if ( $column['visible'] ?? true ) {
						$this->visible[ $name ] = $this->schema[ $name ];
					}
				}
			}
		}
	}

	/** @throws API_Exception When the database is temporarily unavailable. */
	public static function render( string $database_id, string $title, API $api ): string {
		try {
			return self::render_current( $database_id, $title, $api );
		} catch ( API_Exception $error ) {
			if ( ! $error->is_inaccessible() ) {
				throw $error;
			}
			Logger::warning_log( sprintf( 'The connection has no access to the inline database “%s”, so only its title is shown.', $title ), 'Database View' );
			return '<div class="notion-database notion-database-empty">' . esc_html( '' !== $title ? $title : __( 'Database', 'foldship' ) ) . '</div>';
		}
	}

	/**
	 * @param string $view_id Show this view instead of the ones that the settings choose.
	 * @throws API_Exception When the database cannot be read.
	 */
	public static function render_current( string $database_id, string $title, API $api, string $view_id = '' ): string {
		$info       = $api->get_database( $database_id );
		$info['id'] = '' === $view_id ? $database_id : '';
		$snapshots  = self::read_views( $database_id, $api, $view_id );
		// Notion calls a database without a title "New database", and a view without a name "Untitled".
		if ( empty( $info['title'] ) && ! in_array( $title, array( '', 'New database', 'Untitled' ), true ) ) {
			$info['title'] = array( array( 'plain_text' => $title ) );
		}
		if ( count( $snapshots ) < 2 ) {
			$shown = array( 'notion_view' => $snapshots[0]['view'] );
			if ( ! empty( $snapshots[0]['properties'] ) ) {
				$shown['properties'] = $snapshots[0]['properties'];
			}
			return self::render_records( $shown + $info, $snapshots[0]['records'], $snapshots[0]['widgets'] ?? array(), $api );
		}

		$tabs = array();
		foreach ( $snapshots as $snapshot ) {
			$layout = self::layout( $snapshot['view'] );
			$name   = self::view_name( $snapshot['view'] );
			$tabs[] = array(
				'title'   => esc_html( '' !== $name ? $name : self::layout_name( $layout ) ),
				'content' => self::render_view( $layout, $snapshot, $info['properties'] ?? array(), $api ),
			);
		}
		return '<div class="notion-database">' . self::heading( $info ) . Content_Converter::tabs( $tabs ) . '</div>';
	}

	/**
	 * @return array<int, array{view: array<string, mixed>, records: array<int, array<string, mixed>>, widgets?: array<string, mixed>, properties?: array<string, mixed>}>
	 */
	private static function read_views( string $database_id, API $api, string $view_id ): array {
		try {
			$snapshots = $api->get_database_view_snapshots( $database_id, (bool) Settings::get( 'embedded_database_tabs' ), $view_id );
			if ( $snapshots ) {
				return $snapshots;
			}
		} catch ( API_Exception $error ) {
			if ( $error->is_retryable() || '' !== $view_id || ! empty( Settings::get( 'embedded_database_view_ids' )[ Database_Config::normalize_hex_id( $database_id ) ] ) ) {
				throw $error;
			}
			Logger::warning_log( 'The views cannot be read, so the database appears without them: ' . $error->getMessage(), 'Database View' );
		}
		return array(
			array(
				'view'    => array(),
				'records' => $api->get_database_pages( $database_id ),
			),
		);
	}

	/**
	 * A database with a single view.
	 *
	 * @param array<string, mixed>             $info    Title, properties and view of the database.
	 * @param array<int, array<string, mixed>> $records
	 * @param array<string, mixed>             $widgets Views of a dashboard by ID, see API::get_database_view_snapshots().
	 */
	public static function render_records( array $info, array $records, array $widgets = array(), ?API $api = null ): string {
		$view   = (array) ( $info['notion_view'] ?? array() );
		$layout = self::layout( $view, (string) ( $info['id'] ?? '' ), Text_Processor::get_text_from_rich_text( $info['title'] ?? array() ) );
		$body   = self::render_view(
			$layout,
			array(
				'view'    => $view,
				'records' => $records,
				'widgets' => $widgets,
			),
			$info['properties'] ?? array(),
			$api
		);
		return '<div class="notion-database notion-database-' . $layout . '">' . self::heading( $info ) . $body . '</div>';
	}

	/** @param array<string, mixed> $info */
	private static function heading( array $info ): string {
		$title = Text_Processor::get_text_from_rich_text( $info['title'] ?? array() );
		return '' === $title ? '' : '<h4 class="notion-database-title">' . esc_html( $title ) . '</h4>';
	}

	/**
	 * How a view appears: as set by the user, as in Notion, or as the title suggests.
	 *
	 * @param array<string, mixed> $view
	 * @param string|null          $database_id Null for one of several views, which always look as in Notion.
	 */
	private static function layout( array $view, ?string $database_id = null, string $title = '' ): string {
		$type     = (string) ( $view['type'] ?? '' );
		$selected = null === $database_id ? '' : ( Settings::get( 'embedded_database_views' )[ Database_Config::normalize_hex_id( $database_id ) ] ?? '' );
		if ( in_array( $selected, Settings::DATABASE_VIEWS, true ) ) {
			return $selected;
		}
		// These have nothing in common with a list of rows, and the answers to a form are nobody's business.
		if ( in_array( $type, array( 'form', 'chart', 'dashboard', 'custom' ), true ) ) {
			return $type;
		}
		$default = null === $database_id ? '' : Settings::get( 'embedded_database_view' );
		foreach ( array( $default, $type ) as $layout ) {
			if ( in_array( $layout, array_merge( Settings::DATABASE_VIEWS, array( 'map' ) ), true ) ) {
				return $layout;
			}
		}
		foreach ( array(
			'gallery'  => '/gallery|画廊/iu',
			'board'    => '/board|看板/iu',
			'list'     => '/list|列表/iu',
			'calendar' => '/calendar|日历/iu',
			'timeline' => '/timeline|时间线/iu',
		) as $layout => $pattern ) {
			if ( preg_match( $pattern, $title ) ) {
				return $layout;
			}
		}
		return 'table';
	}

	/**
	 * The name of a view, or nothing: Notion calls a view without one "Untitled".
	 *
	 * @param array<string, mixed> $view
	 */
	private static function view_name( array $view ): string {
		$name = (string) ( $view['name'] ?? '' );
		return 'Untitled' === $name ? '' : $name;
	}

	public static function layout_name( string $layout ): string {
		$names = array(
			'table'     => __( 'Table', 'foldship' ),
			'board'     => __( 'Board', 'foldship' ),
			'gallery'   => __( 'Gallery', 'foldship' ),
			'list'      => __( 'List', 'foldship' ),
			'calendar'  => __( 'Calendar', 'foldship' ),
			'timeline'  => __( 'Timeline', 'foldship' ),
			'chart'     => __( 'Chart', 'foldship' ),
			'map'       => __( 'Map', 'foldship' ),
			'form'      => __( 'Form', 'foldship' ),
			'dashboard' => __( 'Dashboard', 'foldship' ),
		);
		return $names[ $layout ] ?? __( 'Database view', 'foldship' );
	}

	/**
	 * @param array<string, mixed>                $snapshot `view`, `records`, and for dashboards `widgets`.
	 * @param array<string, array<string, mixed>> $schema
	 */
	private static function render_view( string $layout, array $snapshot, array $schema, ?API $api ): string {
		$self = new self( $snapshot['view'], $snapshot['records'], empty( $snapshot['properties'] ) ? $schema : $snapshot['properties'] );
		switch ( $layout ) {
			case 'form':
				return $self->form();
			case 'custom':
				return $self->link_to_notion( __( 'View in Notion', 'foldship' ) );
			case 'dashboard':
				return $self->dashboard( $snapshot['widgets'] ?? array(), $schema, $api );
		}
		if ( ! $self->records ) {
			return self::empty_note();
		}
		if ( 'chart' === $layout ) {
			return Database_Chart::render( $self->records, $self->schema, $self->config );
		}

		if ( 'gallery' === $layout || 'board' === $layout ) {
			$self->covers = $self->read_covers( $api );
		}
		$self->prefetch_media();
		$self->links = self::local_links( $self->records );
		switch ( $layout ) {
			case 'calendar':
			case 'timeline':
				return $self->dates( $layout );
			case 'map':
				$place = self::property_name( $self->schema, (string) ( $self->config['map_by'] ?? '' ) );
				$place = '' !== $place ? $place : $self->first_property( array( 'place' ) );
				return Database_Map::render( $self->records, $place, (string) ( $self->config['height'] ?? '' ), fn( array $record ): string => $self->card( $record, array( $place ) ) );
			case 'board':
				return $self->grouped( $self->config['sub_group_by'] ?? null, array( $self, 'board' ) );
			case 'gallery':
				return $self->grouped( $self->config['group_by'] ?? null, array( $self, 'gallery' ) );
			case 'list':
				return $self->grouped( $self->config['group_by'] ?? null, array( $self, 'listing' ) );
			default:
				return $self->grouped( $self->config['group_by'] ?? null, array( $self, 'table' ) );
		}
	}

	// ==================== Properties ====================

	/**
	 * Views write the IDs of properties sometimes encoded, sometimes not.
	 *
	 * @param array<string, array<string, mixed>> $properties
	 */
	public static function property_name( array $properties, string $id ): string {
		foreach ( $properties as $name => $property ) {
			if ( '' !== $id && rawurldecode( (string) ( $property['id'] ?? '' ) ) === rawurldecode( $id ) ) {
				return (string) $name;
			}
		}
		return '';
	}

	/** @param array<int, string> $types The first type that exists wins. */
	private function first_property( array $types ): string {
		foreach ( $types as $type ) {
			foreach ( $this->schema as $name => $property ) {
				if ( ( $property['type'] ?? '' ) === $type ) {
					return (string) $name;
				}
			}
		}
		return '';
	}

	/**
	 * @param array<string, mixed> $record
	 * @param array<int, string>   $except Names of properties that are shown in another way.
	 */
	private function properties( array $record, array $except = array(), int $limit = PHP_INT_MAX, bool $has_names = true ): string {
		$html = '';
		foreach ( array_diff( array_keys( $this->visible ), $except ) as $name ) {
			$property = $record['properties'][ $name ] ?? array();
			$value    = 'title' === ( $property['type'] ?? '' ) ? '' : Property_Formatter::to_html( $property, $this->schema[ $name ] );
			if ( '' !== $value && $limit-- > 0 ) {
				$html .= '<div class="notion-card-property">' . ( $has_names ? '<span class="notion-property-name">' . esc_html( (string) $name ) . '</span> ' : '' ) . $value . '</div>';
			}
		}
		return '' === $html ? '' : '<div class="notion-card-properties">' . $html . '</div>';
	}

	/** @param array<string, mixed> $record */
	private function title( array $record ): string {
		$title = '';
		foreach ( $record['properties'] ?? array() as $property ) {
			if ( 'title' === ( $property['type'] ?? '' ) ) {
				$title = Property_Formatter::to_text( $property );
			}
		}
		$title = '' === $title ? __( 'Untitled', 'foldship' ) : $title;
		$icon  = Content_Converter::icon( $record['icon'] ?? null );
		$html  = '' === $icon ? '' : '<span class="notion-icon">' . $icon . '</span>';
		$local = $this->links[ Database_Config::normalize_hex_id( (string) ( $record['id'] ?? '' ) ) ] ?? '';
		if ( '' !== $local ) {
			return $html . '<a href="' . esc_url( $local ) . '">' . esc_html( $title ) . '</a>';
		}
		$url = (string) ( $record['public_url'] ?? $record['url'] ?? '' );
		return $html . ( '' === $url ? esc_html( $title ) : '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $title ) . '</a>' );
	}

	/**
	 * Title and properties of a row, for calendars, timelines and maps.
	 *
	 * @param array<string, mixed> $record
	 * @param array<int, string>   $except
	 */
	private function card( array $record, array $except = array() ): string {
		return '<div class="notion-card-title">' . $this->title( $record ) . '</div>' . ( $this->has_columns ? $this->properties( $record, $except, PHP_INT_MAX, false ) : '' );
	}

	// ==================== Layouts ====================

	/**
	 * The rows in groups that can be folded, or as they are.
	 *
	 * @param array<string, mixed>|null $config
	 * @param callable                  $layout Renders a list of rows.
	 */
	private function grouped( ?array $config, callable $layout ): string {
		$name = self::property_name( $this->schema, (string) ( $config['property_id'] ?? '' ) );
		if ( null === $config || '' === $name ) {
			return $layout( $this->records );
		}
		$html = '';
		foreach ( Database_Groups::build( $this->records, $name, $this->schema[ $name ], array( 'hide_empty_groups' => true ) + $config ) as $group ) {
			if ( $group['records'] ) {
				$html .= '<details class="notion-group" open><summary>' . self::group_label( $group ) . '</summary>' . $layout( $group['records'] ) . '</details>';
			}
		}
		return $html;
	}

	/** @param array{label: string, color: string, records: array<int, array<string, mixed>>} $group */
	private static function group_label( array $group ): string {
		return '<span class="notion-tag notion-tag-' . esc_attr( $group['color'] ) . '">' . esc_html( $group['label'] ) . '</span> <span class="notion-group-count">' . count( $group['records'] ) . '</span>';
	}

	/** @param array<int, array<string, mixed>> $records */
	private function table( array $records ): string {
		$title_name = $this->first_property( array( 'title' ) );
		$columns    = array_map( 'strval', array_diff( array_keys( $this->visible ), array( $title_name ) ) );
		$align      = fn( string $name ): string => 'number' === ( $this->schema[ $name ]['type'] ?? '' ) ? ' class="notion-table-number"' : '';

		$html = '<div class="notion-table-wrap"><table class="notion-table"><thead><tr><th scope="col">' . esc_html( '' !== $title_name ? $title_name : __( 'Title', 'foldship' ) ) . '</th>';
		foreach ( $columns as $name ) {
			$html .= '<th scope="col"' . $align( $name ) . '>' . esc_html( $name ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $records as $record ) {
			$html .= '<tr><td class="notion-table-title-cell">' . $this->title( $record ) . '</td>';
			foreach ( $columns as $name ) {
				$property = $record['properties'][ $name ] ?? array();
				$value    = Property_Formatter::sort_value( $property, $this->schema[ $name ] );
				$html    .= '<td' . $align( $name ) . ( null === $value ? '' : ' data-sort="' . esc_attr( (string) $value ) . '"' ) . '>' . Property_Formatter::to_html( $property, $this->schema[ $name ] ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/** @param array<int, array<string, mixed>> $records */
	private function gallery( array $records ): string {
		$html = '<div class="notion-gallery-grid' . $this->cover_classes() . '">';
		foreach ( $records as $record ) {
			$html .= '<div class="notion-gallery-item">' . $this->cover( $record, 'notion-gallery-cover' )
				. '<div class="notion-gallery-content"><div class="notion-gallery-title">' . $this->title( $record ) . '</div>'
				. $this->properties( $record, array(), $this->has_columns ? PHP_INT_MAX : self::CARD_PROPERTIES ) . '</div></div>';
		}
		return $html . '</div>';
	}

	/** @param array<int, array<string, mixed>> $records */
	private function board( array $records ): string {
		$config = $this->config['group_by'] ?? array( 'hide_empty_groups' => true );
		$name   = self::property_name( $this->schema, (string) ( $config['property_id'] ?? '' ) );
		$name   = '' !== $name ? $name : $this->first_property( array( 'status', 'select' ) );
		$html   = '<div class="notion-board-columns' . $this->cover_classes() . '">';
		foreach ( Database_Groups::build( $records, $name, $this->schema[ $name ] ?? array(), $config ) as $group ) {
			$html .= '<div class="notion-board-column"><div class="notion-board-header">' . self::group_label( $group ) . '</div><div class="notion-board-items">';
			foreach ( $group['records'] as $record ) {
				$html .= '<div class="notion-board-item">' . $this->cover( $record, 'notion-board-cover' ) . '<div class="notion-board-title">' . $this->title( $record ) . '</div>'
					. ( $this->has_columns ? $this->properties( $record, array( $name ) ) : '' ) . '</div>';
			}
			$html .= '</div></div>';
		}
		return $html . '</div>';
	}

	/** @param array<int, array<string, mixed>> $records */
	private function listing( array $records ): string {
		$html = '<ul class="notion-database-list-items">';
		foreach ( $records as $record ) {
			$html .= '<li><div class="notion-card-title">' . $this->title( $record ) . '</div>' . ( $this->has_columns ? $this->properties( $record, array(), PHP_INT_MAX, false ) : '' ) . '</li>';
		}
		return $html . '</ul>';
	}

	private function dates( string $layout ): string {
		$start = self::property_name( $this->schema, (string) ( $this->config['date_property_id'] ?? '' ) );
		$end   = self::property_name( $this->schema, (string) ( $this->config['end_date_property_id'] ?? '' ) );
		$start = '' !== $start ? $start : $this->first_property( array( 'date', 'created_time' ) );
		$card  = fn( array $record ): string => $this->card( $record, array( $start, $end ) );
		if ( 'timeline' === $layout ) {
			$color = empty( $this->config['color_by'] ) ? '' : $this->first_property( array( 'status', 'select' ) );
			return Database_Calendar::timeline( $this->records, $start, $end, (string) ( $this->config['preference']['zoom_level'] ?? '' ), $color, $card );
		}
		return Database_Calendar::months( $this->records, $start, (bool) ( $this->config['show_weekends'] ?? true ), $card );
	}

	private function form(): string {
		if ( ! empty( $this->config['is_form_closed'] ) ) {
			return '<p class="notion-database-note">' . esc_html__( 'This form is closed', 'foldship' ) . '</p>';
		}
		return $this->link_to_notion( __( 'Fill in the form', 'foldship' ) );
	}

	private function link_to_notion( string $label ): string {
		$url = (string) ( $this->view['url'] ?? '' );
		return '' === $url ? '' : '<p class="notion-database-link"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a></p>';
	}

	/**
	 * @param array<string, mixed>                $widgets Views by ID.
	 * @param array<string, array<string, mixed>> $schema
	 */
	private function dashboard( array $widgets, array $schema, ?API $api ): string {
		$html = '';
		foreach ( $this->config['rows'] ?? array() as $row ) {
			$cells = '';
			foreach ( $row['widgets'] ?? array() as $widget ) {
				$snapshot = $widgets[ $widget['view_id'] ?? '' ] ?? null;
				if ( null !== $snapshot ) {
					$layout = self::layout( $snapshot['view'] );
					$name   = self::view_name( $snapshot['view'] );
					$cells .= '<section class="notion-dashboard-widget notion-database-' . $layout . '" style="flex-grow: ' . max( 1, min( 12, (int) ( $widget['width'] ?? 12 ) ) ) . '">'
						. ( '' === $name ? '' : '<h5 class="notion-dashboard-title">' . esc_html( $name ) . '</h5>' )
						. ( 'dashboard' === $layout ? '' : self::render_view( $layout, $snapshot, $schema, $api ) ) . '</section>';
				}
			}
			$html .= '' === $cells ? '' : '<div class="notion-dashboard-row">' . $cells . '</div>';
		}
		return '' === $html ? self::empty_note() : $html;
	}

	private static function empty_note(): string {
		return '<p class="notion-database-note">' . esc_html__( 'No entries', 'foldship' ) . '</p>';
	}

	// ==================== Pictures ====================

	/**
	 * Addresses of the pictures on the cards, by row.
	 *
	 * @return array<int|string, string>
	 */
	private function read_covers( ?API $api ): array {
		$source   = $this->config['cover'] ?? array();
		$type     = $source['type'] ?? '';
		$property = 'property' === $type ? self::property_name( $this->schema, (string) ( $source['property_id'] ?? '' ) ) : '';
		$covers   = array();
		$missing  = array();
		foreach ( $this->records as $record ) {
			$files = 'property' === $type
				? array_filter( $record['properties'][ $property ]['files'] ?? array(), array( Property_Formatter::class, 'is_image' ) )
				: array( $record['cover'] ?? array() );
			$file  = $files ? reset( $files ) : array();
			$id    = (string) ( $record['id'] ?? '' );
			$url   = (string) ( $file['external']['url'] ?? $file['file']['url'] ?? '' );
			if ( '' !== $url ) {
				$covers[ $id ] = $url;
			}
			$missing[] = $id;
		}
		if ( 'page_content' === $type && null !== $api ) {
			$covers = $api->get_first_images( $missing ) + $covers;
		}
		return $covers;
	}

	private function cover_classes(): string {
		$size = $this->config['cover_size'] ?? '';
		return ( in_array( $size, array( 'small', 'large' ), true ) ? ' is-' . $size : '' ) . ( 'contain' === ( $this->config['cover_aspect'] ?? '' ) ? ' is-contained' : '' );
	}

	/** @param array<string, mixed> $record */
	private function cover( array $record, string $class_name ): string {
		$url = $this->covers[ $record['id'] ?? '' ] ?? '';
		return '' === $url ? '' : '<div class="' . $class_name . '"><img src="' . esc_url( Attachment_Processor::resolve_url( $url, '', '', 'image' ) ) . '" alt="" loading="lazy"></div>';
	}

	/** Load covers and attached files together instead of one per row. */
	private function prefetch_media(): void {
		$files = array();
		foreach ( $this->covers as $url ) {
			$files[] = array(
				'url'  => $url,
				'name' => '',
				'alt'  => '',
				'kind' => 'image',
			);
		}
		foreach ( $this->records as $record ) {
			foreach ( array_intersect_key( $record['properties'] ?? array(), $this->visible ) as $property ) {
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
}
