<?php
/**
 * Which files may be downloaded, and how they are identified and named.
 */

declare(strict_types=1);

use Foldship\Services\Attachment_Processor;
use PHPUnit\Framework\TestCase;

final class AttachmentProcessorTest extends TestCase {
	protected function setUp(): void {
		Attachment_Processor::reset();
	}

	public function test_external_file_is_never_downloaded(): void {
		$url = 'https://downloads.example/manual.pdf';

		$this->assertSame( $url, Attachment_Processor::resolve_url( $url, 'Manual.pdf', '', 'pdf' ) );
		$this->assertSame( 0, Attachment_Processor::failure_count() );
	}

	public function test_untrusted_signed_url_is_never_downloaded(): void {
		$url = 'https://attacker.example/payload.pdf?X-Amz-Algorithm=AWS4-HMAC-SHA256';

		$this->assertSame( $url, Attachment_Processor::resolve_url( $url, 'Payload.pdf', '', 'pdf' ) );
	}

	public function test_an_unsafe_image_address_stays_external(): void {
		// Refused before any request is made.
		$url = 'https://prod-files-secure.s3.amazonaws.com.localhost/image.png?X-Amz-Signature=one';

		$this->assertSame( $url, Attachment_Processor::resolve_url( $url, '', '', 'image' ) );
		$this->assertSame( 0, Attachment_Processor::failure_count(), 'It is not a file hosted by Notion' );
	}

	public function test_expiring_links_are_recognized_by_a_trusted_host(): void {
		$this->assertTrue( Attachment_Processor::is_notion_temp_url( 'https://prod-files-secure.s3.us-west-2.amazonaws.com/image.png?X-Amz-Signature=one' ) );
		$this->assertTrue( Attachment_Processor::is_notion_temp_url( 'https://secure.notion-static.com/image.png' ) );
		$this->assertTrue( Attachment_Processor::is_notion_temp_url( 'https://file.notionusercontent.com/f/image.png' ) );
		$this->assertTrue( Attachment_Processor::is_notion_temp_url( 'https://file.notion.so/f/f/image.png' ) );
		$this->assertTrue( Attachment_Processor::is_notion_temp_url( 'https://s3.us-west-2.amazonaws.com/secure.notion-static.com/a/image.png?X-Amz-Signature=one' ) );
		$this->assertFalse( Attachment_Processor::is_notion_temp_url( 'https://s3.us-west-2.amazonaws.com/another-bucket/image.png?X-Amz-Signature=one' ) );
		$this->assertFalse( Attachment_Processor::is_notion_temp_url( 'https://prod-files-secure.s3.amazonaws.com@attacker.example/image.png' ) );
		$this->assertFalse( Attachment_Processor::is_notion_temp_url( 'https://notion.so.attacker.example/image.png' ) );
		$this->assertFalse( Attachment_Processor::is_notion_temp_url( 'https://notion-static.com.attacker.example/image.png' ) );
		$this->assertFalse( Attachment_Processor::is_notion_temp_url( 'https://attacker.example/image.png?X-Amz-Algorithm=AWS4-HMAC-SHA256' ) );
	}

	public function test_svg_images_of_other_websites_stay_there(): void {
		$this->assertFalse( foldship_call( Attachment_Processor::class, 'is_storable', 'https://badges.example/build.svg?branch=main', 'image' ) );
		$this->assertTrue( foldship_call( Attachment_Processor::class, 'is_storable', 'https://www.notion.so/icons/pizza_blue.svg', 'image' ) );
		$this->assertTrue( foldship_call( Attachment_Processor::class, 'is_storable', 'https://file.notionusercontent.com/f/drawing.svg', 'image' ) );
	}

	public function test_only_public_https_addresses_are_downloaded(): void {
		foreach ( array( 'http://8.8.8.8/file.pdf', 'https://127.0.0.1/file.pdf', 'https://10.0.0.1/file.pdf', 'https://169.254.169.254/latest/meta-data/', 'https://localhost/image.png', 'https://[::1]/image.png', 'file:///etc/passwd' ) as $url ) {
			$this->assertFalse( Attachment_Processor::is_safe_download_url( $url ), $url );
		}
		$this->assertTrue( Attachment_Processor::is_safe_download_url( 'https://8.8.8.8/file.pdf' ) );
	}

	public function test_new_signatures_identify_the_same_file(): void {
		$url = 'https://prod-files-secure.s3.us-west-2.amazonaws.com/a/image.png?X-Amz-Signature=';

		$this->assertSame( foldship_call( Attachment_Processor::class, 'hash', $url . 'one', 'image' ), foldship_call( Attachment_Processor::class, 'hash', $url . 'two', 'image' ) );
		$this->assertNotSame( foldship_call( Attachment_Processor::class, 'hash', $url . 'one', 'image' ), foldship_call( Attachment_Processor::class, 'hash', $url . 'one', 'file' ) );
	}

	public function test_the_query_of_an_external_image_belongs_to_its_identity(): void {
		$this->assertNotSame(
			foldship_call( Attachment_Processor::class, 'hash', 'https://images.example/resize?image=1', 'image' ),
			foldship_call( Attachment_Processor::class, 'hash', 'https://images.example/resize?image=2', 'image' )
		);
	}

	public function test_file_name_has_an_allowed_extension(): void {
		$mimes = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'pdf'          => 'application/pdf',
		);

		$this->assertSame( 'Quarterly-Report.pdf', foldship_call( Attachment_Processor::class, 'build_filename', 'Quarterly Report.php', 'https://example.test/payload.php', 'application/pdf', $mimes ) );
		$this->assertSame( 'photo.jpeg', foldship_call( Attachment_Processor::class, 'build_filename', '', 'https://example.test/photo.jpeg', '', $mimes ) );
		$this->assertSame( 'image.jpg', foldship_call( Attachment_Processor::class, 'build_filename', '', 'https://example.test/image', 'image/jpeg', $mimes ) );
	}
}
