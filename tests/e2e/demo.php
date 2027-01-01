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

	$stored = array();
	foreach ( (array) glob( "$files/*" ) as $file ) {
		$types = array( 'jpg' => 'image/jpeg', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4' );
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
			if ( 'fleet' === $node['type'] ) {
				$blocks[] = array( 'id' => e2e_demo_fleet( $content['fleet'] ) ) + E2E::block( 'child_database', array( 'title' => $content['fleet']['title'] ) );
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
		'/\{\{(file|page):([^}#]+)(?:#([^}]+))?\}\}/',
		static fn( array $match ): string => 'file' === $match[1]
			? E2E::mock_origin() . "/files/$match[2]?X-Amz-Algorithm=AWS4"
			: 'https://www.notion.so/' . $hex( $ids[ $match[2] ] ) . ( isset( $match[3] ) ? '#' . $hex( $ids[ "$match[2]#$match[3]" ] ) : '' ),
		$json
	);
}

/** The database of the fleet with all its views. Returns its ID. */
function e2e_demo_fleet( array $fleet ): string {
	$id     = 'c0000000-0000-4000-8000-000000000201';
	$source = 'e0000000-0000-4000-8000-000000000201';
	$fields = $fleet['fields'];
	$names  = $fleet['views'];
	$option = static fn( array $option ): array => array( 'id' => md5( $option[0] ), 'name' => $option[0], 'color' => $option[1] );
	$papers = array_combine( array_column( $fleet['papers'], 0 ), array_map( $option, $fleet['papers'] ) );
	$states = array_combine( array_column( $fleet['states'], 0 ), array_map( $option, $fleet['states'] ) );
	$groups = array();
	foreach ( array_values( $states ) as $index => $state ) {
		$groups[] = array( 'name' => array( 'To-do', 'In progress', 'Complete' )[ $index ], 'option_ids' => array( $state['id'] ) );
	}
	$schema = array(
		$fields['name']     => array( 'id' => 'title', 'type' => 'title', 'title' => array() ),
		$fields['state']    => array( 'id' => 's', 'type' => 'status', 'status' => array( 'options' => array_values( $states ), 'groups' => $groups ) ),
		$fields['paper']    => array( 'id' => 'k', 'type' => 'select', 'select' => array( 'options' => array_values( $papers ) ) ),
		$fields['date']     => array( 'id' => 'd', 'type' => 'date', 'date' => array() ),
		$fields['distance'] => array( 'id' => 'n', 'type' => 'number', 'number' => array( 'format' => 'number', 'show_as' => array() ) ),
		$fields['goal']     => array( 'id' => 'p', 'type' => 'number', 'number' => array( 'format' => 'percent' ) ),
		$fields['pond']     => array( 'id' => 'l', 'type' => 'place', 'place' => array() ),
		$fields['photo']    => array( 'id' => 'f', 'type' => 'files', 'files' => array() ),
	);
	$file   = static fn( string $name ): array => array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4" ) );
	$pages  = array();
	foreach ( $fleet['rows'] as $row ) {
		$pages[] = E2E::page(
			E2E::id(),
			$row['name'],
			array(),
			array(
				'parent'     => array( 'type' => 'data_source_id', 'database_id' => $id, 'data_source_id' => $source ),
				'icon'       => array( 'type' => 'emoji', 'emoji' => $row['icon'] ),
				'cover'      => $file( $row['photo'] ),
				'properties' => array(
					$fields['name']     => array( 'id' => 'title', 'type' => 'title', 'title' => E2E::rich( $row['name'] ) ),
					$fields['state']    => array( 'id' => 's', 'type' => 'status', 'status' => $states[ $row['state'] ] ),
					$fields['paper']    => array( 'id' => 'k', 'type' => 'select', 'select' => $papers[ $row['paper'] ] ),
					$fields['date']     => array( 'id' => 'd', 'type' => 'date', 'date' => array( 'start' => $row['start'], 'end' => '' === $row['end'] ? null : $row['end'] ) ),
					$fields['distance'] => array( 'id' => 'n', 'type' => 'number', 'number' => $row['distance'] ),
					$fields['goal']     => array( 'id' => 'p', 'type' => 'number', 'number' => $row['goal'] ),
					$fields['pond']     => array( 'id' => 'l', 'type' => 'place', 'place' => null === $row['pond'] ? null : array( 'name' => $row['pond'][0], 'lat' => $row['pond'][1], 'lon' => $row['pond'][2], 'address' => null ) ),
					$fields['photo']    => array( 'id' => 'f', 'type' => 'files', 'files' => array( array( 'name' => $row['photo'] ) + $file( $row['photo'] ) ) ),
				),
			)
		);
	}
	$show  = static fn( string ...$shown ): array => array_map( static fn( string $property ): array => array( 'property_id' => $property, 'visible' => in_array( $property, $shown, true ) ), array( 'title', 's', 'k', 'd', 'n', 'p', 'l', 'f' ) );
	$by    = static fn( string $type, string $property, array $more = array() ): array => array( 'type' => $type, 'property_id' => $property, 'sort' => array( 'type' => 'ascending' ), 'hide_empty_groups' => false ) + $more;
	$sum   = array( 'aggregator' => 'sum', 'property_id' => 'n' );
	$cover = array( 'type' => 'page_cover' );
	$month = $by( 'date', 'd', array( 'group_by' => 'month' ) );
	$far   = array( array( 'property' => 'n', 'direction' => 'descending' ) );
	$views = array(
		array( 'gallery', 'gallery', array( 'properties' => $show( 'title', 's', 'k' ), 'cover' => $cover ) ),
		array( 'board', 'board', array( 'properties' => $show( 'title', 'k', 'n' ), 'group_by' => $by( 'status', 's', array( 'group_by' => 'option' ) ), 'cover' => $cover ) ),
		array( 'table', 'table', array( 'properties' => $show( 'title', 's', 'k', 'd', 'n', 'p' ) ), $far ),
		array( 'calendar', 'calendar', array( 'properties' => $show( 'title', 's' ), 'date_property_id' => 'd', 'view_range' => 'month', 'show_weekends' => true ) ),
		array( 'timeline', 'timeline', array( 'properties' => $show( 'title', 'k' ), 'date_property_id' => 'd', 'color_by' => true, 'preference' => array( 'zoom_level' => 'month' ) ) ),
		array( 'list', 'list', array( 'properties' => $show( 'title', 's', 'd' ) ) ),
		array( 'chart', 'chart', array( 'chart_type' => 'column', 'x_axis' => $month, 'y_axis' => $sum, 'stack_by' => $by( 'select', 'k' ), 'reference_lines' => array( array( 'value' => 86, 'label' => $names['record'], 'color' => 'red', 'dash_style' => 'dash' ) ) ) ),
		array( 'map', 'map', array( 'properties' => $show( 'title', 'k' ), 'map_by' => 'l', 'height' => 'medium' ) ),
		array( 'form', 'form', array( 'is_form_closed' => false ) ),
		array( 'dashboard', 'dashboard', array( 'rows' => array( array( 'id' => 'r1', 'widgets' => array( array( 'view_id' => 'w1', 'width' => 3 ), array( 'view_id' => 'w2', 'width' => 9 ) ) ), array( 'id' => 'r2', 'widgets' => array( array( 'view_id' => 'w3', 'width' => 6 ), array( 'view_id' => 'w4', 'width' => 6 ) ) ) ) ) ),
		array( 'total', 'chart', array( 'chart_type' => 'number', 'value' => $sum ) ),
		array( 'months', 'chart', array( 'chart_type' => 'line', 'x_axis' => $month, 'y_axis' => $sum, 'cumulative' => true, 'smooth_line' => true, 'height' => 'small' ) ),
		array( 'kinds', 'chart', array( 'chart_type' => 'donut', 'x_axis' => $by( 'select', 'k' ), 'y_axis' => array( 'aggregator' => 'count' ), 'height' => 'small' ) ),
		array( 'average', 'chart', array( 'chart_type' => 'bar', 'x_axis' => $by( 'select', 'k' ), 'y_axis' => array( 'aggregator' => 'average', 'property_id' => 'n' ), 'show_data_labels' => true ) ),
	);
	$items = array();
	foreach ( $views as $index => $view ) {
		$widget  = $index - 9;
		$items[] = array_merge(
			array( 'id' => $widget > 0 ? "w$widget" : E2E::id(), 'object' => 'view', 'name' => $names[ $view[0] ], 'type' => $view[1], 'url' => 'https://www.notion.so/' . $view[1], 'parent' => array( 'type' => 'database_id', 'database_id' => $id ), 'data_source_id' => 'dashboard' === $view[1] ? null : $source, 'sorts' => $view[3] ?? array(), 'configuration' => array( 'type' => $view[1] ) + $view[2] ),
			$widget > 0 ? array( 'dashboard_view_id' => 'dashboard' ) : array()
		);
	}
	E2E::mock(
		'put',
		array(
			'databases' => array( E2E::database( $id, $schema, array( 'title' => E2E::rich( $fleet['title'] ) ) ) ),
			'sources'   => array( array( 'object' => 'data_source', 'id' => $source, 'properties' => $schema ) ),
			'pages'     => $pages,
			'views'     => $items,
		)
	);
	return $id;
}

/**
 * A post that grows, for the film at the top of the README: first a line, then a note, a picture,
 * and a database. Syncs after each step.
 *
 * @param array<string, string> $words The same words that demo.js types on the left.
 * @return array{link: string, boats: string[]}
 */
function e2e_demo_scene( string $language, int $step, array $words ): array {
	$id     = 'f0000000-0000-4000-8000-000000000301';
	$fleet  = e2e_demo_content( $language )['fleet'];
	$text   = static fn( string $content ): array => array( 'rich_text' => E2E::rich( $content ) );
	$blocks = array(
		E2E::block( 'paragraph', $text( $words['text'] ) ),
		E2E::block( 'callout', $text( $words['note'] ) + array( 'icon' => array( 'type' => 'emoji', 'emoji' => '⛵' ), 'color' => 'blue_background' ) ),
		E2E::block( 'image', array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/harbour.jpg?X-Amz-Algorithm=AWS4' ), 'caption' => E2E::rich( $words['image'] ) ) ),
		array( 'id' => 'c0000000-0000-4000-8000-000000000201' ) + E2E::block( 'child_database', array( 'title' => $fleet['title'] ) ),
	);
	E2E::add( E2E::page( $id, $words['title'], array( 'Status' => E2E::select( 'Published' ), 'Type' => E2E::select( 'Post' ), 'Category' => E2E::select( $words['category'] ) ), array( 'last_edited_time' => gmdate( 'c', time() + 60 * $step ) ) ), array_slice( $blocks, 0, $step + 1 ) );
	E2E::sync();
	return array(
		'link'  => (string) get_permalink( E2E::post( $id )->ID ),
		'boats' => array_slice( array_column( $fleet['rows'], 'name' ), 0, 3 ),
	);
}
