<?php
declare(strict_types=1);

/**
 * Puts the sample content (demo-content.php) into the mock of Notion, for the pictures in the
 * documentation. See demo.js.
 *
 * The site is not connected yet, because the recording begins with that.
 *
 * @param string $language "en" or "zh".
 * @param string $files    The folder that demo-files.js has filled.
 * @return array<string, mixed> What demo.js types and opens: IDs by name.
 */
function e2e_demo( string $language, string $files ): array {
	$is_english = 'en' === $language;
	$say        = static fn( string $english, string $chinese ): string => $is_english ? $english : $chinese;
	$content    = e2e_demo_content( $language );
	E2E::reset(
		array(
			'notion_api_key'         => '',
			'databases'              => array(),
			'plugin_language'        => $is_english ? 'en_US' : 'zh_CN',
			'embedded_database_tabs' => 1,
			'webhook_signature_verification' => 1,
		)
	);
	wp_update_user( array( 'ID' => 1, 'display_name' => $say( 'Robin', '小舟' ) ) );
	update_option( 'WPLANG', $say( '', 'zh_CN' ) );
	update_option( 'blogname', $content['name'] );
	update_option( 'date_format', $say( 'F j, Y', 'Y 年 n 月 j 日' ) );

	// Wikipedia limits the requests of an address, and an empty preview would stay for an hour.
	preg_match_all( '#https://\w+\.wikipedia\.org/[^"]+#', (string) json_encode( $content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $bookmarks );
	foreach ( $bookmarks[0] as $bookmark ) {
		for ( $try = 1; '' === Foldship\Services\Link_Preview::get( $bookmark )['title']; ++$try ) {
			if ( 12 === $try ) {
				throw new RuntimeException( "No preview of $bookmark" );
			}
			delete_transient( 'foldship_link_' . md5( $bookmark ) );
			sleep( 10 );
		}
	}

	$stored = array();
	foreach ( (array) glob( "$files/*" ) as $file ) {
		$types = array( 'jpg' => 'image/jpeg', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'mp3' => 'audio/mpeg', 'csv' => 'text/csv', 'html' => 'text/html' );
		$stored[ basename( $file ) ] = array( 'type' => $types[ pathinfo( $file, PATHINFO_EXTENSION ) ], 'base64' => base64_encode( (string) file_get_contents( $file ) ) );
	}
	$options = static fn( string ...$names ): array => array( 'type' => 'select', 'select' => array( 'options' => array_map( static fn( string $name ): array => array( 'name' => $name ), $names ) ) );
	$schema  = array( 'Title' => array( 'type' => 'title' ), 'Status' => $options( 'Published', 'Draft', 'Private' ), 'Type' => $options( 'Post', 'Page' ), 'Date' => array( 'type' => 'date' ), 'Category' => array( 'type' => 'select' ), 'Tags' => array( 'type' => 'multi_select' ), 'Summary' => array( 'type' => 'rich_text' ), 'Slug' => array( 'type' => 'rich_text' ), 'Password' => array( 'type' => 'rich_text' ), 'Sticky' => array( 'type' => 'checkbox' ) );
	E2E::mock( 'put', array( 'files' => $stored, 'databases' => array( E2E::database( E2E::DB, $schema, array( 'title' => E2E::rich( $content['name'] ), 'icon' => array( 'type' => 'emoji', 'emoji' => '⛵' ) ) ) ) ) );

	$ids   = array();
	$pages = array();
	$emoji = static fn( string $icon ): ?array => '' === $icon ? null : array( 'type' => 'emoji', 'emoji' => $icon );
	$cover = static fn( string $name ): ?array => '' === $name ? null : array( 'type' => 'file', 'file' => array( 'url' => "{{file:$name}}" ) );
	$words = static fn( string $value ): array => array( 'type' => 'rich_text', 'rich_text' => '' === $value ? array() : E2E::rich( $value ) );
	$turn  = static function ( array $nodes, string $page ) use ( &$turn, &$ids, &$pages, $content ): array {
		$blocks = array();
		foreach ( $nodes as $node ) {
			if ( in_array( $node['type'], array( 'fleet', 'linked', 'form', 'crew' ), true ) ) {
				array_push( $blocks, ...( 'e2e_demo_' . $node['type'] )( $content, $node['data'] ) );
				continue;
			}
			$is_page = 'child_page' === $node['type'];
			$block   = E2E::block( $node['type'], $node['data'], $is_page ? array() : $turn( $node['children'], $page ) );
			if ( '' !== $node['key'] ) {
				$ids[ $is_page ? $node['key'] : "$page#{$node['key']}" ] = $block['id'];
			}
			if ( $is_page ) {
				$pages[] = array( array( 'id' => $block['id'], 'parent' => array( 'type' => 'page_id', 'page_id' => $ids[ $page ] ), 'created_time' => '2026-01-05T08:00:00.000Z', 'last_edited_time' => gmdate( 'c', time() - 7200 ), 'url' => 'https://www.notion.so/' . str_replace( '-', '', $block['id'] ), 'properties' => array( 'title' => array( 'type' => 'title', 'title' => E2E::rich( $node['data']['title'] ) ) ) ), $turn( $node['children'], $node['key'] ) );
			}
			$blocks[] = $block;
		}
		return $blocks;
	};
	foreach ( $content['pages'] as $page ) {
		$id                  = E2E::id();
		$ids[ $page['key'] ] = $id;
		$pages[]             = array(
			E2E::page(
				$id,
				$page['title'],
				array(
					'Status'   => E2E::select( $page['status'] ),
					'Type'     => E2E::select( $page['type'] ),
					'Date'     => array( 'type' => 'date', 'date' => array( 'start' => gmdate( 'Y-m-d', time() - $page['days'] * DAY_IN_SECONDS ), 'end' => null ) ),
					'Category' => E2E::select( $page['category'] ),
					'Tags'     => E2E::multi( ...$page['tags'] ),
					'Summary'  => $words( $page['summary'] ),
					'Slug'     => $words( $page['slug'] ),
					'Password' => $words( $page['password'] ),
					'Sticky'   => array( 'type' => 'checkbox', 'checkbox' => $page['sticky'] ),
				),
				array( 'icon' => $emoji( $page['icon'] ), 'cover' => $cover( $page['cover'] ), 'last_edited_time' => gmdate( 'c', time() - 7200 - $page['days'] * DAY_IN_SECONDS ) )
			),
			$turn( $page['blocks'], $page['key'] ),
		);
	}
	$resolve = static fn( array $value ): array => (array) json_decode( e2e_demo_resolve( (string) json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $ids ), true );
	foreach ( $pages as list( $page, $blocks ) ) {
		E2E::add( $resolve( $page ), $resolve( $blocks ) );
	}
	return array(
		'key' => 'ntn_' . str_repeat( 'paperboat', 5 ),
		'ids' => $ids,
	);
}

/**
 * Replaces the placeholders with addresses of the mock.
 *
 * @param array<string, string> $ids
 */
function e2e_demo_resolve( string $json, array $ids ): string {
	$hex = static fn( string $id ): string => str_replace( '-', '', $id );
	return (string) preg_replace_callback(
		'/\{\{(file|page|id):([^}#]+)(?:#([^}]+))?\}\}/',
		static function ( array $match ) use ( $ids, $hex ): string {
			if ( 'file' === $match[1] ) {
				return E2E::mock_origin() . "/files/$match[2]?X-Amz-Algorithm=AWS4";
			}
			$block = isset( $match[3] ) ? $ids[ "$match[2]#$match[3]" ] : '';
			return 'id' === $match[1]
				? ( '' === $block ? $ids[ $match[2] ] : $block )
				: 'https://www.notion.so/' . $hex( $ids[ $match[2] ] ) . ( '' === $block ? '' : '#' . $hex( $block ) );
		},
		$json
	);
}

/** A fixed ID, so that the sample databases can refer to each other. */
function e2e_demo_id( string $kind, int $number ): string {
	return sprintf( '%s0000000-0000-4000-8000-%012d', $kind, $number );
}

/**
 * The fields of a database as Notion describes them.
 *
 * @param array<string, string>        $names Names by key.
 * @param array<string, array<mixed>>  $types Type and more by the same keys. The key is the ID of the property, too.
 * @return array<string, array<string, mixed>>
 */
function e2e_demo_schema( array $names, array $types ): array {
	$schema = array();
	foreach ( $types as $key => list( $type, $more ) ) {
		$schema[ $names[ $key ] ] = array( 'id' => 'title' === $type ? 'title' : $key, 'type' => $type, $type => $more );
	}
	return $schema;
}

/** Options of a select, by name. */
function e2e_demo_options( array $options ): array {
	$list = array();
	foreach ( $options as list( $name, $color ) ) {
		$list[ $name ] = array( 'id' => md5( $name ), 'name' => $name, 'color' => $color );
	}
	return $list;
}

/** Which properties a view shows. */
function e2e_demo_columns( array $keys, string ...$shown ): array {
	return array_map( static fn( string $key ): array => array( 'property_id' => 'name' === $key ? 'title' : $key, 'visible' => in_array( $key, $shown, true ) ), $keys );
}

function e2e_demo_file( string $name ): array {
	return array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4" ) );
}

/** A row of a database. Each value is the type of the property and its content. */
function e2e_demo_row( string $id, string $source, string $icon, string $photo, array $names, array $values ): array {
	$properties = array();
	foreach ( $values as $key => list( $type, $value ) ) {
		$properties[ $names[ $key ] ] = array( 'id' => 'title' === $type ? 'title' : $key, 'type' => $type, $type => $value );
	}
	return E2E::page(
		$id,
		$values['name'][1][0]['plain_text'],
		array(),
		array(
			'parent'     => array( 'type' => 'data_source_id', 'data_source_id' => $source ),
			'icon'       => array( 'type' => 'emoji', 'emoji' => $icon ),
			'cover'      => e2e_demo_file( $photo ),
			'properties' => $properties,
		)
	);
}

/**
 * Puts a database on a page.
 *
 * @param array<int, array<string, mixed>> $views
 * @param array<string, mixed>             $more  Further properties of the database.
 * @return array<string, mixed> Its block.
 */
function e2e_demo_place( string $id, string $title, string $source, array $views, array $more = array() ): array {
	foreach ( $views as &$view ) {
		$view += array( 'id' => E2E::id(), 'object' => 'view', 'url' => 'https://www.notion.so/' . $view['type'], 'parent' => array( 'type' => 'database_id', 'database_id' => $id ), 'data_source_id' => 'dashboard' === $view['type'] ? null : $source );
	}
	E2E::mock( 'put', array( 'views' => $views, 'databases' => array( E2E::database( $id, array(), $more + array( 'title' => E2E::rich( $title ) ) ) ) ) );
	return array( 'id' => $id ) + E2E::block( 'child_database', array( 'title' => $title ) );
}

/** The database of the fleet with all its views. */
function e2e_demo_fleet( array $content ): array {
	$fleet  = $content['fleet'];
	$source = e2e_demo_id( 'e', 201 );
	$names  = $fleet['fields'];
	$papers = e2e_demo_options( $fleet['papers'] );
	$states = e2e_demo_options( $fleet['states'] );
	$groups = array();
	foreach ( array_values( $states ) as $index => $state ) {
		$groups[] = array( 'name' => array( 'To-do', 'In progress', 'Complete' )[ $index ], 'option_ids' => array( $state['id'] ) );
	}
	$schema = e2e_demo_schema(
		$names,
		array(
			'name'     => array( 'title', array() ),
			'state'    => array( 'status', array( 'options' => array_values( $states ), 'groups' => $groups ) ),
			'paper'    => array( 'select', array( 'options' => array_values( $papers ) ) ),
			'date'     => array( 'date', array() ),
			'distance' => array( 'number', array( 'format' => 'number' ) ),
			'goal'     => array( 'number', array( 'format' => 'percent' ) ),
			'pond'     => array( 'place', array() ),
			'photo'    => array( 'files', array() ),
		)
	);
	$pages  = array();
	foreach ( $fleet['rows'] as $index => $row ) {
		$pages[] = e2e_demo_row(
			e2e_demo_id( 'b', 201 + $index ),
			$source,
			$row['icon'],
			$row['photo'],
			$names,
			array(
				'name'     => array( 'title', E2E::rich( $row['name'] ) ),
				'state'    => array( 'status', $states[ $row['state'] ] ),
				'paper'    => array( 'select', $papers[ $row['paper'] ] ),
				'date'     => array( 'date', array( 'start' => $row['start'], 'end' => '' === $row['end'] ? null : $row['end'] ) ),
				'distance' => array( 'number', $row['distance'] ),
				'goal'     => array( 'number', $row['goal'] ),
				'pond'     => array( 'place', null === $row['pond'] ? null : array( 'name' => $row['pond'][0], 'lat' => $row['pond'][1], 'lon' => $row['pond'][2], 'address' => null ) ),
				'photo'    => array( 'files', array( array( 'name' => $row['photo'] ) + e2e_demo_file( $row['photo'] ) ) ),
			)
		);
	}
	E2E::mock( 'put', array( 'sources' => array( array( 'object' => 'data_source', 'id' => $source, 'properties' => $schema ) ), 'pages' => $pages ) );
	return array( e2e_demo_place( e2e_demo_id( 'c', 201 ), $fleet['title'], $source, e2e_demo_views( $fleet ), array( 'properties' => $schema ) ) );
}

/**
 * The views of the fleet, and the widgets of its dashboard.
 *
 * @param string $only The name of a single view.
 * @return array<int, array<string, mixed>>
 */
function e2e_demo_views( array $fleet, string $only = '' ): array {
	$names = $fleet['views'];
	$show  = static fn( string ...$shown ): array => e2e_demo_columns( array_keys( $fleet['fields'] ), ...$shown );
	$by    = static fn( string $type, string $property, array $more = array() ): array => array( 'type' => $type, 'property_id' => $property, 'sort' => array( 'type' => 'ascending' ), 'hide_empty_groups' => false ) + $more;
	$sum   = array( 'aggregator' => 'sum', 'property_id' => 'distance' );
	$cover = array( 'type' => 'page_cover' );
	$month = $by( 'date', 'date', array( 'group_by' => 'month' ) );
	$views = array(
		'gallery'   => array( 'gallery', array( 'properties' => $show( 'name', 'state', 'paper' ), 'cover' => $cover ) ),
		'board'     => array( 'board', array( 'properties' => $show( 'name', 'paper', 'distance' ), 'group_by' => $by( 'status', 'state', array( 'group_by' => 'option' ) ), 'cover' => $cover ) ),
		'table'     => array( 'table', array( 'properties' => $show( 'name', 'state', 'paper', 'date', 'distance', 'goal' ) ) ),
		'calendar'  => array( 'calendar', array( 'properties' => $show( 'name', 'state' ), 'date_property_id' => 'date', 'view_range' => 'month', 'show_weekends' => true ) ),
		'timeline'  => array( 'timeline', array( 'properties' => $show( 'name', 'paper' ), 'date_property_id' => 'date', 'color_by' => true, 'preference' => array( 'zoom_level' => 'month' ) ) ),
		'list'      => array( 'list', array( 'properties' => $show( 'name', 'state', 'date' ) ) ),
		'chart'     => array( 'chart', array( 'chart_type' => 'column', 'x_axis' => $month, 'y_axis' => $sum, 'stack_by' => $by( 'select', 'paper' ), 'reference_lines' => array( array( 'value' => 86, 'label' => $names['record'], 'color' => 'red', 'dash_style' => 'dash' ) ) ) ),
		'map'       => array( 'map', array( 'properties' => $show( 'name', 'paper' ), 'map_by' => 'pond', 'height' => 'medium' ) ),
		'form'      => array( 'form', array( 'is_form_closed' => false ) ),
		'dashboard' => array( 'dashboard', array( 'rows' => array( array( 'id' => 'r1', 'widgets' => array( array( 'view_id' => 'w0', 'width' => 3 ), array( 'view_id' => 'w1', 'width' => 9 ) ) ), array( 'id' => 'r2', 'widgets' => array( array( 'view_id' => 'w2', 'width' => 6 ), array( 'view_id' => 'w3', 'width' => 6 ) ) ) ) ) ),
	);
	$items = array();
	foreach ( '' === $only ? $views : array( $only => $views[ $only ] ) as $key => list( $type, $configuration ) ) {
		$items[] = array( 'name' => $names[ $key ], 'type' => $type, 'sorts' => 'table' === $key ? array( array( 'property' => 'distance', 'direction' => 'descending' ) ) : array(), 'configuration' => array( 'type' => $type ) + $configuration );
	}
	if ( '' === $only ) {
		foreach ( array(
			'total'   => array( 'chart_type' => 'number', 'value' => $sum ),
			'months'  => array( 'chart_type' => 'line', 'x_axis' => $month, 'y_axis' => $sum, 'cumulative' => true, 'smooth_line' => true, 'height' => 'small' ),
			'kinds'   => array( 'chart_type' => 'donut', 'x_axis' => $by( 'select', 'paper' ), 'y_axis' => array( 'aggregator' => 'count' ), 'height' => 'small' ),
			'average' => array( 'chart_type' => 'bar', 'x_axis' => $by( 'select', 'paper' ), 'y_axis' => array( 'aggregator' => 'average', 'property_id' => 'distance' ), 'show_data_labels' => true ),
		) as $key => $configuration ) {
			$items[] = array( 'id' => 'w' . ( count( $items ) - count( $views ) ), 'name' => $names[ $key ], 'type' => 'chart', 'dashboard_view_id' => 'dashboard', 'configuration' => array( 'type' => 'chart' ) + $configuration );
		}
	}
	return $items;
}

/** One view of the fleet, on another page. */
function e2e_demo_linked( array $content, array $data ): array {
	$source = e2e_demo_id( 'e', 201 );
	return array( e2e_demo_place( E2E::id(), $data['title'], $source, e2e_demo_views( $content['fleet'], $data['view'] ), array( 'data_sources' => array( array( 'id' => $source, 'name' => $content['fleet']['title'] ) ), 'show_data_source_title' => false, '__linked' => true ) ) );
}

/** A database that only shows its form. */
function e2e_demo_form( array $content ): array {
	return array( e2e_demo_place( e2e_demo_id( 'c', 203 ), $content['form']['title'], e2e_demo_id( 'e', 203 ), array( array( 'name' => $content['form']['title'], 'type' => 'form', 'configuration' => array( 'type' => 'form', 'is_form_closed' => false ) ) ) ) );
}

/** The crew, with one property of each type, in two tables that fit on a page. */
function e2e_demo_crew( array $content ): array {
	$crew   = $content['crew'];
	$source = e2e_demo_id( 'e', 202 );
	$names  = $crew['fields'];
	$ranks  = e2e_demo_options( $crew['ranks'] );
	$skills = e2e_demo_options( $crew['skills'] );
	$boats  = $content['fleet']['rows'];
	$schema = e2e_demo_schema(
		$names,
		array(
			'name'    => array( 'title', array() ),
			'rank'    => array( 'select', array( 'options' => array_values( $ranks ) ) ),
			'skills'  => array( 'multi_select', array( 'options' => array_values( $skills ) ) ),
			'joined'  => array( 'date', array() ),
			'swims'   => array( 'checkbox', array() ),
			'raisins' => array( 'number', array( 'format' => 'number' ) ),
			'note'    => array( 'rich_text', array() ),
			'photo'   => array( 'files', array() ),
			'number'  => array( 'unique_id', array( 'prefix' => 'CREW' ) ),
			'boat'    => array( 'relation', array( 'data_source_id' => e2e_demo_id( 'e', 201 ) ) ),
			'metres'  => array( 'rollup', array( 'function' => 'sum' ) ),
			'year'    => array( 'formula', array( 'expression' => '' ) ),
			'mail'    => array( 'email', array() ),
			'phone'   => array( 'phone_number', array() ),
			'site'    => array( 'url', array() ),
			'edited'  => array( 'last_edited_time', array() ),
		)
	);
	$pages  = array();
	foreach ( $crew['rows'] as $index => $row ) {
		$boat    = (int) array_search( $row['boat'], array_column( $boats, 'name' ), true );
		$pages[] = e2e_demo_row(
			e2e_demo_id( 'a', 201 + $index ),
			$source,
			$row['icon'],
			$row['photo'],
			$names,
			array(
				'name'    => array( 'title', E2E::rich( $row['name'] ) ),
				'rank'    => array( 'select', $ranks[ $row['rank'] ] ),
				'skills'  => array( 'multi_select', array_map( static fn( string $skill ): array => $skills[ $skill ], $row['skills'] ) ),
				'joined'  => array( 'date', array( 'start' => $row['joined'], 'end' => null ) ),
				'swims'   => array( 'checkbox', $row['swims'] ),
				'raisins' => array( 'number', $row['raisins'] ),
				'note'    => array( 'rich_text', e2e_demo_text( $crew['note'] ) ),
				'photo'   => array( 'files', array( array( 'name' => $row['photo'] ) + e2e_demo_file( $row['photo'] ) ) ),
				'number'  => array( 'unique_id', array( 'prefix' => 'CREW', 'number' => $index + 1 ) ),
				'boat'    => array( 'relation', array( array( 'id' => e2e_demo_id( 'b', 201 + $boat ) ) ) ),
				'metres'  => array( 'rollup', array( 'type' => 'number', 'number' => $boats[ $boat ]['distance'], 'function' => 'sum' ) ),
				'year'    => array( 'formula', array( 'type' => 'number', 'number' => 52 * $row['raisins'] ) ),
				'mail'    => array( 'email', $row['mail'] ),
				'phone'   => array( 'phone_number', $row['phone'] ),
				'site'    => array( 'url', $row['site'] ),
				'edited'  => array( 'last_edited_time', '2026-12-24T08:00:00.000Z' ),
			)
		);
	}
	E2E::mock( 'put', array( 'sources' => array( array( 'object' => 'data_source', 'id' => $source, 'properties' => $schema ) ), 'pages' => $pages ) );
	$table = static fn( string ...$shown ): array => array( array( 'name' => $crew['title'], 'type' => 'table', 'configuration' => array( 'type' => 'table', 'properties' => e2e_demo_columns( array_keys( $names ), ...$shown ) ) ) );
	return array(
		e2e_demo_place( e2e_demo_id( 'c', 202 ), $crew['title'], $source, $table( 'name', 'rank', 'skills', 'joined', 'swims', 'raisins', 'note', 'photo' ), array( 'properties' => $schema ) ),
		e2e_demo_place( E2E::id(), $crew['more'], $source, $table( 'name', 'number', 'boat', 'metres', 'year', 'mail', 'phone', 'site', 'edited' ), array( 'data_sources' => array( array( 'id' => $source, 'name' => $crew['title'] ) ), 'show_data_source_title' => false, '__linked' => true ) ),
	);
}
