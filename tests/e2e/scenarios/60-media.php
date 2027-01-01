<?php
declare(strict_types=1);

/** A small, unique PNG. */
function e2e_png( int $seed ): string {
	$image = imagecreatetruecolor( 600, 400 );
	imagefill( $image, 0, 0, (int) imagecolorallocate( $image, $seed % 255, 90, 160 ) );
	ob_start();
	imagepng( $image );
	return base64_encode( (string) ob_get_clean() );
}

/** @return array<int, string> Names of the files in the media library, without the numbers WordPress adds. */
function e2e_stored_files(): array {
	global $wpdb;
	$names = $wpdb->get_col( "SELECT SUBSTRING_INDEX(meta_value, '/', -1) FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file'" );
	$names = array_map( static fn( string $name ): string => (string) preg_replace( '/^(good|clip|guide|manual|notes|song)-\d+\./', '$1.', $name ), $names );
	sort( $names );
	return $names;
}

E2E::scenario( 'files hosted by Notion are stored locally, once', static function (): void {
	$signed = static fn( string $name, string $signature ): string => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4&X-Amz-Signature=' . $signature;
	$image  = static fn( string $name, string $signature ): array => E2E::block( 'image', array( 'type' => 'file', 'file' => array( 'url' => $signed( $name, $signature ) ), 'caption' => E2E::rich( 'A caption' ) ) );
	$files  = array( 'report.pdf' => array( 'type' => 'application/pdf', 'base64' => base64_encode( "%PDF-1.4\n%%EOF" ) ) );
	for ( $i = 0; $i < 6; $i++ ) {
		$files[ "photo-$i.png" ] = array( 'type' => 'image/png', 'base64' => e2e_png( $i * 40 ) );
	}
	E2E::mock( 'put', array( 'files' => $files ) );
	$blocks = array( $image( 'photo-0.png', 'again' ), E2E::block( 'pdf', array( 'type' => 'file', 'file' => array( 'url' => $signed( 'report.pdf', 'a' ) ) ) ) );
	for ( $i = 0; $i < 6; $i++ ) {
		$blocks[] = $image( "photo-$i.png", "first-$i" );
	}
	$id = E2E::add( E2E::page( E2E::id(), 'Gallery', array( 'Featured Image' => array( 'type' => 'files', 'files' => array( array( 'type' => 'file', 'name' => 'cover', 'file' => array( 'url' => $signed( 'photo-1.png', 'cover' ) ) ) ) ) ) ), $blocks );
	E2E::sync();
	global $wpdb;
	$html = E2E::content( $id );
	E2E::same( 'no expiring address left', 0, preg_match_all( '/X-Amz/', $html ) );
	E2E::same( '7 images shown', 7, preg_match_all( '/<img [^>]*wp-image-\d+/', $html ) );
	E2E::same( '7 files stored', 7, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" ) );
	E2E::check( 'featured image set', has_post_thumbnail( E2E::post( $id )->ID ) );
	E2E::check( 'size prevents layout shift', (bool) preg_match( '/<img (?=[^>]*width="600")[^>]*height="400"/', E2E::rendered( $id ) ), E2E::rendered( $id ) );
	E2E::check( 'WordPress adds responsive sizes', false !== strpos( E2E::rendered( $id ), 'srcset=' ), E2E::rendered( $id ) );
	E2E::check( 'caption shown', false !== strpos( $html, '>A caption</figcaption>' ), $html );

	foreach ( $blocks as $index => $block ) {
		$type                               = $block['type'];
		$blocks[ $index ][ $type ]['file']['url'] = preg_replace( '/Signature=.*/', "Signature=new-$index", $block[ $type ]['file']['url'] );
	}
	E2E::add( E2E::page( $id, 'Gallery', array(), array( 'last_edited_time' => gmdate( 'c' ) ) ), $blocks );
	E2E::sync();
	E2E::same( 'new signatures do not store files again', 7, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" ) );
} );

E2E::scenario( 'images of other websites stay there', static function (): void {
	E2E::mock( 'put', array( 'files' => array( 'other.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 12 ) ), 'mine.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 90 ) ) ) ) );
	$external = array( 'type' => 'external', 'external' => array( 'url' => E2E::mock_origin() . '/files/other.png' ) );
	$hosted   = array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/mine.png?X-Amz-Algorithm=AWS4' ) );
	$text     = E2E::block( 'callout', array( 'rich_text' => E2E::rich( 'Icon' ), 'icon' => $external ) );
	$page     = E2E::page( E2E::id(), 'Both kinds' );
	$id       = E2E::add( $page, array( E2E::block( 'image', $external ), E2E::block( 'image', $hosted ), $text ) );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::same( 'only the image from Notion is stored', array( 'mine.png' ), e2e_stored_files() );
	E2E::same( 'the other one keeps its address', 2, preg_match_all( '#src="[^"]+/files/other\.png"#', $html ) );
	$shown = apply_filters( 'the_content', $html );
	E2E::same( 'and is asked for without telling where', array( 2, 2 ), array( substr_count( $shown, 'referrerpolicy="no-referrer"' ), preg_match_all( '#<img[^>]+referrerpolicy="no-referrer"[^>]+/files/other\.png"#', $shown ) ) );

	$with_cover = E2E::add( E2E::page( E2E::id(), 'Cover', array(), array( 'cover' => $external ) ), array( E2E::p( 'text' ) ) );
	E2E::sync();
	E2E::check( 'a featured image is always a file of WordPress', has_post_thumbnail( E2E::post( $with_cover )->ID ) );

	E2E::set_option( 'store_external_images', 1 );
	E2E::sync();
	E2E::check( 'or all are stored', false === strpos( E2E::content( $id ), '/files/other.png' ), E2E::content( $id ) );
	E2E::same( 'once each', array( 'Cover.png', 'mine.png' ), e2e_stored_files() );
} );

E2E::scenario( 'a failed download is tried again', static function (): void {
	$url = E2E::mock_origin() . '/files/late.png?X-Amz-Algorithm=AWS4&X-Amz-Signature=a';
	$id  = E2E::add( E2E::page( E2E::id(), 'Late image' ), array( E2E::p( 'text' ), E2E::block( 'image', array( 'type' => 'file', 'file' => array( 'url' => $url ) ) ) ) );
	E2E::sync();
	E2E::check( 'text is published anyway', false !== strpos( E2E::content( $id ), 'text' ) );
	E2E::mock( 'put', array( 'files' => array( 'late.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 7 ) ) ) ) );
	E2E::sync();
	E2E::check( 'image arrives with the next sync', (bool) preg_match( '/wp-image-\d+/', E2E::content( $id ) ), E2E::content( $id ) );
} );

E2E::scenario( 'dangerous files are not stored', static function (): void {
	E2E::mock( 'put', array( 'files' => array( 'evil.png' => array( 'type' => 'image/png', 'base64' => base64_encode( '<script>alert(1)</script>' ) ), 'shell.php' => array( 'type' => 'application/pdf', 'base64' => base64_encode( '<?php echo 1;' ) ) ) ) );
	$url = static fn( string $name ): array => array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4' ) );
	$id  = E2E::add( E2E::page( E2E::id(), 'Evil' ), array( E2E::block( 'image', $url( 'evil.png' ) ), E2E::block( 'file', array_merge( $url( 'shell.php' ), array( 'name' => 'shell.php' ) ) ) ) );
	E2E::sync();
	global $wpdb;
	E2E::check( 'page exists', null !== E2E::post( $id ) );
	E2E::same( 'nothing stored', 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" ) );
} );

E2E::scenario( 'SVG images are stored without scripts', static function (): void {
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9" onload="alert(1)"><script>alert(1)</script><path d="M0 0h9v9z"/></svg>';
	E2E::mock( 'put', array( 'files' => array( 'plan.svg' => array( 'type' => 'image/svg+xml', 'base64' => base64_encode( $svg ) ), 'raw' => array( 'type' => 'image/svg+xml', 'base64' => base64_encode( $svg ) ), 'fake.svg' => array( 'type' => 'image/svg+xml', 'base64' => base64_encode( '<script>alert(1)</script>' ) ) ) ) );
	$file = static fn( string $name ): array => array( 'type' => 'file', 'name' => $name, 'file' => array( 'url' => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4' ) );
	$id   = E2E::add( E2E::page( E2E::id(), 'Drawing' ), array( E2E::block( 'image', $file( 'plan.svg' ) ), E2E::block( 'image', $file( 'raw' ) ), E2E::block( 'file', $file( 'plan.svg' ) ), E2E::block( 'image', $file( 'fake.svg' ) ) ) );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::same( 'three files are stored', 3, preg_match_all( '#(?:src|href)="[^"?]*/uploads[^"?]*/([^"/]+\.svg)"#', $html ) );
	E2E::same( 'a file that is no image is not', 1, preg_match_all( '#/files/fake\.svg#', $html ) );
	$stored = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/svg+xml', 'numberposts' => -1 ) );
	E2E::same( 'as images', 3, count( $stored ) );
	foreach ( $stored as $attachment ) {
		$content = (string) file_get_contents( (string) get_attached_file( $attachment->ID ) );
		E2E::check( 'without scripts', false !== strpos( $content, '<path d="M0 0h9v9z"/>' ) && false === strpos( $content, 'alert' ), $content );
	}
	E2E::check( 'other uploads are still checked by WordPress', ! in_array( 'image/svg+xml', get_allowed_mime_types(), true ) );
} );

E2E::scenario( 'an image that cannot be stored stays visible', static function (): void {
	$png = e2e_png( 30 );
	E2E::mock( 'put', array( 'files' => array(
		'good.png'  => array( 'type' => 'image/png', 'base64' => $png ),
		'page.html' => array( 'type' => 'text/html', 'base64' => base64_encode( '<p>no image</p>' ) ),
		'huge.png'  => array( 'type' => 'image/png', 'base64' => $png, 'padding' => 50 * 1024 * 1024 ),
	) ) );
	$image = static fn( string $name ): array => E2E::block( 'image', array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4' ), 'caption' => E2E::rich( 'About ' . $name ) ) );
	$names = array( 'good.png', 'missing.png', 'page.html', 'huge.png' );
	$id    = E2E::add( E2E::page( E2E::id(), 'Images' ), array_map( $image, $names ) );
	E2E::sync();
	global $wpdb;
	$html = E2E::content( $id );
	E2E::same( 'only the good image is stored', array( 'good.png' ), e2e_stored_files() );
	foreach ( $names as $name ) {
		E2E::check( "$name keeps its caption", false !== strpos( $html, ">About $name</figcaption>" ), $html );
	}
	foreach ( array_slice( $names, 1 ) as $name ) {
		E2E::check( "$name links to the original", false !== strpos( $html, '/files/' . $name ), $html );
	}
} );

E2E::scenario( 'documents, sound and video are shared between pages and never deleted', static function (): void {
	$files = array(
		'file'  => array( 'notes.txt', 'text/plain', 'plain notes' ),
		'pdf'   => array( 'guide.pdf', 'application/pdf', "%PDF-1.4\n%%EOF" ),
		'audio' => array( 'song.mp3', 'audio/mpeg', "ID3\x03\x00\x00\x00\x00\x00\x00" . str_repeat( "\xFF\xFB\x90\x00", 200 ) ),
		'video' => array( 'clip.mp4', 'video/mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat( "\x00", 64 ) ),
	);
	$put   = static function ( string $name, string $type, string $data ): void {
		E2E::mock( 'put', array( 'files' => array( $name => array( 'type' => $type, 'base64' => base64_encode( $data ) ) ) ) );
	};
	$block = static fn( string $kind, string $name ): array => E2E::block( $kind, array( 'type' => 'file', 'name' => $name, 'file' => array( 'url' => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4&X-Amz-Signature=" . wp_rand() ), 'caption' => E2E::rich( "About the $kind" ) ) );
	$pages = array( E2E::id(), E2E::id() );
	$save  = static function ( callable $blocks, int $age ) use ( $pages ): void {
		foreach ( $pages as $id ) {
			E2E::add( E2E::page( $id, 'Files', array(), array( 'last_edited_time' => gmdate( 'c', time() - $age ) ) ), $blocks() );
		}
		E2E::sync();
	};

	foreach ( $files as list( $name, $type, $data ) ) {
		$put( $name, $type, $data );
	}
	$all = static fn(): array => array_map( static fn( string $kind ): array => $block( $kind, $files[ $kind ][0] ), array_keys( $files ) );
	$save( $all, 7200 );
	$names = array( 'clip.mp4', 'guide.pdf', 'notes.txt', 'song.mp3' );
	E2E::same( 'each file is stored once for both pages', $names, e2e_stored_files() );
	foreach ( $pages as $index => $id ) {
		$html = E2E::content( $id );
		E2E::check( "page $index uses local files", false === strpos( $html, 'X-Amz' ) && 4 <= substr_count( $html, '/wp-content/uploads' ), $html );
		E2E::same( "page $index keeps all captions", 4, substr_count( $html, 'About the ' ) );
	}

	$put( 'manual.pdf', 'application/pdf', "%PDF-1.4\n% second\n%%EOF" );
	$save( static fn(): array => array( $block( 'pdf', 'manual.pdf' ) ), 3600 );
	E2E::check( 'a replaced file appears', false !== strpos( E2E::content( $pages[0] ), 'manual.pdf' ) );
	$save( static fn(): array => array( E2E::p( 'no files' ) ), 0 );
	E2E::same( 'files no longer used stay in the library', array( 'clip.mp4', 'guide.pdf', 'manual.pdf', 'notes.txt', 'song.mp3' ), e2e_stored_files() );
} );

E2E::scenario( 'fifty images arrive in one go', static function (): void {
	$files  = array();
	$blocks = array();
	for ( $i = 1; $i <= 50; $i++ ) {
		$image = imagecreatetruecolor( 40, 30 );
		imagefill( $image, 0, 0, (int) imagecolorallocate( $image, $i, 2 * $i, 3 * $i ) );
		ob_start();
		imagepng( $image );
		$files[ "n$i.png" ] = array( 'type' => 'image/png', 'base64' => base64_encode( (string) ob_get_clean() ) );
		$blocks[]           = E2E::block( 'image', array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . "/files/n$i.png?X-Amz-Algorithm=AWS4" ), 'caption' => E2E::rich( "Number $i." ) ) );
	}
	E2E::mock( 'put', array( 'files' => $files ) );
	$id = E2E::add( E2E::page( E2E::id(), 'Fifty' ), $blocks );
	E2E::sync();
	preg_match_all( '#wp-image-(\d+)[^>]*>\s*(?:</a>)?\s*<figcaption[^>]*>Number (\d+)\.#', E2E::content( $id ), $found );
	E2E::same( 'in order, each with its caption', range( 1, 50 ), array_map( 'intval', $found[2] ) );
	E2E::same( '50 different files', 50, count( array_unique( $found[1] ) ) );
} );

E2E::scenario( 'a cover from another website is stored locally', static function (): void {
	E2E::mock( 'put', array( 'files' => array( 'cover.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 60 ) ) ) ) );
	$cover = static fn( ?string $url ): array => array( 'Featured Image' => array( 'type' => 'files', 'files' => null === $url ? array() : array( array( 'type' => 'external', 'name' => 'cover', 'external' => array( 'url' => $url ) ) ) ) );
	$url   = E2E::mock_origin() . '/files/cover.png?size=large';
	$id    = E2E::add( E2E::page( E2E::id(), 'Covered', $cover( $url ) ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	$thumbnail = (int) get_post_thumbnail_id( E2E::post( $id )->ID );
	E2E::check( 'the file is local', $thumbnail > 0 && is_file( (string) get_attached_file( $thumbnail ) ) );
	E2E::add( E2E::page( $id, 'Covered', $cover( $url ), array( 'last_edited_time' => gmdate( 'c', time() - 3600 ) ) ), array( E2E::p( 'y' ) ) );
	E2E::sync();
	E2E::same( 'and used again', $thumbnail, (int) get_post_thumbnail_id( E2E::post( $id )->ID ) );
	E2E::add( E2E::page( $id, 'Covered', $cover( null ), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'z' ) ) );
	E2E::sync();
	E2E::check( 'removing it in Notion removes it here', ! has_post_thumbnail( E2E::post( $id )->ID ) );
} );

E2E::scenario( 'the cover of a page is its featured image', static function (): void {
	E2E::mock( 'put', array( 'files' => array( 'a.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 61 ) ), 'b.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 62 ) ), 'c.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 63 ) ) ) ) );
	$id     = E2E::id();
	$minute = 60;
	$sync   = static function ( ?string $cover, array $properties = array() ) use ( $id, &$minute ): string {
		$file = static fn( string $name ): array => array( 'type' => 'file', 'name' => $name, 'file' => array( 'url' => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4&X-Amz-Signature=' . wp_rand() ) );
		$page = array_map( static fn( ?string $name ): array => array( 'type' => 'files', 'files' => null === $name ? array() : array( $file( $name ) ) ), $properties );
		E2E::add( E2E::page( $id, 'Covered', $page, array( 'cover' => null === $cover ? null : $file( $cover ), 'last_edited_time' => gmdate( 'c', time() - --$minute * 60 ) ) ), array( E2E::p( "v$minute" ) ) );
		E2E::sync();
		$thumbnail = (int) get_post_thumbnail_id( E2E::post( $id )->ID );
		return $thumbnail > 0 ? basename( (string) ( get_post_meta( $thumbnail, '_notion_base_url', true ) ?: get_attached_file( $thumbnail ) ), '.png' ) : '';
	};
	E2E::same( 'without a property', 'a', $sync( 'a.png' ) );
	E2E::same( 'it can change', 'b', $sync( 'b.png' ) );
	E2E::same( 'it can be removed', '', $sync( null ) );
	E2E::same( 'the property comes first', 'c', $sync( 'a.png', array( 'Featured Image' => 'c.png' ) ) );
	E2E::same( 'the cover is used when it is emptied', 'a', $sync( 'a.png', array( 'Featured Image' => null ) ) );
	E2E::same( 'both can be empty', '', $sync( null, array( 'Featured Image' => null ) ) );
	$own = wp_insert_attachment( array( 'post_title' => 'own', 'post_mime_type' => 'image/png' ), 'own.png' );
	set_post_thumbnail( E2E::post( $id )->ID, $own );
	E2E::same( 'an image chosen in WordPress stays', array( 'own', 'own' ), array( $sync( 'b.png' ), $sync( null ) ) );
	delete_post_thumbnail( E2E::post( $id )->ID );
	E2E::set_option( 'field_mapping', array_merge( \Foldship\Core\Settings::FIELD_NAMES, array( 'featured_image' => '' ) ) );
	E2E::same( 'covers can be turned off', '', $sync( 'b.png' ) );
} );

E2E::scenario( 'posts without an image get a cover with their title', static function (): void {
	$refused = 0;
	$refuse  = static function () use ( &$refused ): array {
		++$refused;
		return array( 'headers' => array(), 'body' => 'no font', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	};
	add_filter( 'pre_http_request', $refuse );
	E2E::same( 'only the expected file is used as a font', array( '', '', 1, false ), array( \Foldship\Services\Cover_Font::path( 'thai' ), \Foldship\Services\Cover_Font::path( 'thai' ), $refused, is_dir( \Foldship\Services\Cover_Font::folder() ) ) );
	remove_filter( 'pre_http_request', $refuse );
	wp_mkdir_p( \Foldship\Services\Cover_Font::folder() );
	copy( dirname( __DIR__ ) . '/files/NotoSans-Bold.ttf', \Foldship\Services\Cover_Font::folder() . '/NotoSans-Bold.ttf' );
	E2E::mock( 'put', array( 'files' => array( 'own.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 64 ) ) ) ) );
	$minute = 60;
	$sync   = static function ( string $id, string $title, array $properties = array(), ?string $cover = null ) use ( &$minute ): int {
		$file = array( 'type' => 'file', 'name' => 'own.png', 'file' => array( 'url' => E2E::mock_origin() . '/files/own.png?X-Amz-Algorithm=AWS4' ) );
		E2E::add( E2E::page( $id, $title, $properties, array( 'cover' => null === $cover ? null : $file, 'last_edited_time' => gmdate( 'c', time() - --$minute * 60 ) ) ), array( E2E::p( "v$minute" ) ) );
		E2E::sync();
		return (int) get_post_thumbnail_id( E2E::post( $id )->ID );
	};
	$id = E2E::id();
	E2E::same( 'not by default', 0, $sync( $id, 'Paper & boats' ) );
	E2E::set_option( 'cover_images', 1 );
	E2E::sync();
	$first = (int) get_post_thumbnail_id( E2E::post( $id )->ID );
	$path  = (string) get_attached_file( $first );
	E2E::same( 'existing posts get one, too', array( 1200, 630, 'image/png', 'Paper & boats' ), array_merge( array_slice( (array) wp_getimagesize( $path ), 0, 2 ), array( get_post_mime_type( $first ), html_entity_decode( get_post_meta( $first, '_wp_attachment_image_alt', true ) ) ) ) );
	E2E::same( 'an edit of the text keeps it', $first, $sync( $id, 'Paper & boats' ) );
	$second = $sync( $id, 'Paper & ships', array( 'Category' => E2E::multi( 'Guides > Paper' ) ) );
	E2E::same( 'another title makes a new one and removes the old one', array( true, true, null, false ), array( $second > 0, $second !== $first, get_post( $first ), file_exists( $path ) ) );
	$own = $sync( $id, 'Paper & ships', array(), 'own.png' );
	E2E::same( 'the cover in Notion comes first', array( 'own.png', null ), array( basename( (string) get_post_meta( $own, '_notion_base_url', true ) ), get_post( $second ) ) );
	$third = $sync( $id, 'Paper & ships' );
	$mine  = wp_insert_attachment( array( 'post_title' => 'mine', 'post_mime_type' => 'image/png' ), 'mine.png' );
	set_post_thumbnail( E2E::post( $id )->ID, $mine );
	E2E::same( 'an image chosen in WordPress stays', array( true, $mine ), array( $third > 0, $sync( $id, 'Paper & more ships' ) ) );
	$page  = E2E::id();
	$hindi = E2E::id();
	E2E::same( 'pages, and titles that cannot be drawn, get none', array( 0, 0 ), array( $sync( $page, 'A page', array( 'Type' => E2E::select( 'Page' ) ) ), $sync( $hindi, 'हिन्दी' ) ) );
	$other = E2E::id();
	$made  = $sync( $other, 'Another 🚢' );
	E2E::set_option( 'cover_images', 0 );
	E2E::sync();
	E2E::same( 'switching it off removes them', array( true, 0, null ), array( $made > 0, (int) get_post_thumbnail_id( E2E::post( $other )->ID ), get_post( $made ) ) );
	\Foldship\Services\Cover_Font::delete_all();
	E2E::same( 'the fonts can be deleted', false, is_dir( \Foldship\Services\Cover_Font::folder() ) );
} );

E2E::scenario( 'new images are made smaller where the owner wants it', static function (): void {
	$picture = static function ( int $width, int $height, bool $noise, bool $jpeg ): string {
		$image = imagecreatetruecolor( $width, $height );
		mt_srand( $width );
		for ( $i = 0; $i < ( $noise ? 4000 : 0 ); $i++ ) {
			imagefilledellipse( $image, mt_rand( 0, $width ), mt_rand( 0, $height ), 60, 60, mt_rand( 0, 0xFFFFFF ) );
		}
		ob_start();
		$jpeg ? imagejpeg( $image, null, 95 ) : imagepng( $image );
		return base64_encode( (string) ob_get_clean() );
	};
	$files = array(
		'wide.png'  => array( 'type' => 'image/png', 'base64' => $picture( 2400, 1200, true, false ) ),
		'photo.jpg' => array( 'type' => 'image/jpeg', 'base64' => $picture( 900, 600, true, true ) ),
		'later.png' => array( 'type' => 'image/png', 'base64' => $picture( 800, 500, true, false ) ),
		'anim.gif'  => array( 'type' => 'image/gif', 'base64' => 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ),
	);
	E2E::mock( 'put', array( 'files' => $files ) );
	$image = static fn( string $name ): array => E2E::block( 'image', array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4" ) ) );
	$id    = E2E::add( E2E::page( E2E::id(), 'Before' ), array( $image( 'later.png' ) ) );
	E2E::sync();
	E2E::check( 'by default the file stays as it is', (bool) preg_match( '/later[\w-]*\.png/', E2E::content( $id ) ), E2E::content( $id ) );

	E2E::set_option( 'compress_images', 1 );
	$id = E2E::add( E2E::page( E2E::id(), 'After' ), array( $image( 'wide.png' ), $image( 'photo.jpg' ), $image( 'later.png' ), $image( 'anim.gif' ) ) );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::check( 'PNG and JPEG become WebP', (bool) preg_match( '/wide[\w-]*\.webp.*photo[\w-]*\.webp/s', $html ), $html );
	E2E::check( 'stored ones and GIF images stay', (bool) preg_match( '/later[\w-]*\.png.*anim[\w-]*\.gif/s', $html ), $html );
	$sizes = array();
	foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/webp', 'numberposts' => 9 ) ) as $attachment ) {
		$path                              = (string) get_attached_file( $attachment->ID );
		$name                              = explode( '.', basename( $path ) )[0];
		$meta                              = wp_get_attachment_metadata( $attachment->ID );
		$sizes[ strtok( $name, '-' ) ]     = array( $meta['width'], $meta['height'], 'image/webp' === wp_get_image_mime( $path ), array() === glob( dirname( $path ) . "/$name.{png,jpg}", GLOB_BRACE ), 0 === count( array_filter( $meta['sizes'], static fn( array $size ): bool => ! is_file( dirname( $path ) . '/' . $size['file'] ) ) ) );
	}
	ksort( $sizes );
	E2E::same( 'width is limited, and originals are gone', array( 'photo' => array( 900, 600, true, true, true ), 'wide' => array( 1920, 960, true, true, true ) ), $sizes );
	$count = (int) wp_count_attachments()->{'image/webp'};
	E2E::add( E2E::page( $id, 'After', array(), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( $image( 'wide.png' ), E2E::p( 'more' ) ) );
	E2E::sync();
	E2E::same( 'they are not stored again', $count, (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts} WHERE post_mime_type = 'image/webp'" ) );
} );

E2E::scenario( 'new files can be stored outside of the site', static function (): void {
	$url   = static fn( string $name ): array => array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4" ) );
	$files = array( 'far.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 33 ) ), 'refused.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 77 ) ) );
	E2E::mock( 'put', array( 'files' => $files ) );
	E2E::set_option( 'file_store', E2E::mock_origin() . '/store/files' );
	$id = E2E::add( E2E::page( E2E::id(), 'Far', array(), array( 'cover' => $url( 'far.png' ) ) ), array( E2E::block( 'image', $url( 'far.png' ) ), E2E::block( 'image', $url( 'refused.png' ) ) ) );
	E2E::sync();
	$post = E2E::post( $id );
	preg_match( '#src="([^"]+/files/[0-9a-f-]{36}/far[^"/]*\.png)"#', $post->post_content, $match );
	$address = $match[1] ?? '';
	E2E::check( 'the page uses the other address', '' !== $address, $post->post_content );
	E2E::same( 'the image is complete', $files['far.png']['base64'], base64_encode( (string) file_get_contents( $address ) ) );
	$thumbnail = (int) get_post_thumbnail_id( $post );
	E2E::same( 'WordPress uses it, too', array( $address, 600, 400 ), array_slice( (array) wp_get_attachment_image_src( $thumbnail, 'full' ), 0, 3 ) );
	E2E::check( 'it is not on the site', ! file_exists( (string) get_attached_file( $thumbnail ) ) );
	E2E::check( 'a file the store refuses stays on the site', (bool) preg_match( '#/uploads[^"]*/refused[^"]*\.png#', $post->post_content ), $post->post_content );
	E2E::same( 'the size is known to the browser', 1, preg_match( '/<img (?=[^>]*far)[^>]*width="600"/', E2E::rendered( $id ) ) );
	wp_delete_attachment( $thumbnail, true );
	E2E::same( 'deleting it removes the file there', false, @file_get_contents( $address ) );

	E2E::set_option( 'file_store', '' );
	E2E::mock( 'put', array( 'files' => array( 'own.png' => $files['far.png'] ) ) );
	$own = E2E::add( E2E::page( E2E::id(), 'Own' ), array( E2E::block( 'image', $url( 'own.png' ) ) ) );
	E2E::sync_with( "add_filter( 'foldship_store_file', static fn( \$url, \$path ) => 'https://bucket.example.com/' . filesize( \$path ) . '.png', 10, 2 );" );
	E2E::check( 'other code can store files as well', false !== strpos( E2E::content( $own ), 'https://bucket.example.com/' . strlen( base64_decode( $files['far.png']['base64'] ) ) . '.png' ), E2E::content( $own ) );
} );
