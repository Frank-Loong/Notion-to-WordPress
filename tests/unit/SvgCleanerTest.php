<?php
declare(strict_types=1);

use Foldship\Utils\Svg_Cleaner;
use PHPUnit\Framework\TestCase;

final class SvgCleanerTest extends TestCase {
	private function clean( string $content, string $attributes = '' ): string {
		return Svg_Cleaner::clean( '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:x="http://www.inkscape.org/" viewBox="0 0 9 9"' . $attributes . '>' . $content . '</svg>' );
	}

	/** @dataProvider drawings */
	public function test_keeps_what_draws_something( string $content ): void {
		$this->assertStringContainsString( $content, $this->clean( $content ) );
	}

	/** @return array<int, array{0: string}> */
	public function drawings(): array {
		return array(
			array( '<path fill="url(#a)" d="M0 0L9 9"/>' ),
			array( '<defs><linearGradient id="a"><stop offset="0" stop-color="#fff"/></linearGradient></defs>' ),
			array( '<style>.a{fill:url("#a");font:12px sans-serif}</style><text class="a" xml:space="preserve">中文  &lt;b&gt;</text>' ),
			array( '<use xlink:href="#a"/><use href="#a"/>' ),
			array( '<image href="data:image/png;base64,AAAA" width="1"/>' ),
			array( '<filter id="f"><feGaussianBlur stdDeviation="2"/></filter>' ),
		);
	}

	/** @dataProvider dangers */
	public function test_removes_what_runs_or_loads_something( string $content, string $attributes = '' ): void {
		$clean = $this->clean( '<rect width="9"/>' . $content, $attributes );

		$this->assertStringContainsString( '<rect width="9"/>', $clean );
		$this->assertDoesNotMatchRegularExpression( '/script|alert|onload|foreign|iframe|evil|animate|<!--|<\?xml-/i', $clean );
	}

	/** @return array<int, array<int, string>> */
	public function dangers(): array {
		return array(
			array( '<script>alert(1)</script>' ),
			array( '<g><script xlink:href="https://evil.example/a.js"/></g>' ),
			array( '', ' onload="alert(1)"' ),
			array( '<path OnClick="alert(1)"/>' ),
			array( '<a href="javascript:alert(1)"/>' ),
			array( '<a xlink:href=" java&#10;script:alert(1)"/>' ),
			array( '<a><animate attributeName="href" values="javascript:alert(1)"/></a>' ),
			array( '<set attributeName="onload" to="alert(1)"/>' ),
			array( '<foreignObject><iframe xmlns="http://www.w3.org/1999/xhtml" src="javascript:alert(1)"/></foreignObject>' ),
			array( '<x:script>alert(1)</x:script>' ),
			array( '<use href="https://evil.example/a.svg#b"/>' ),
			array( '<image href="data:image/svg+xml;base64,evil"/>' ),
			array( '<style>@import "https://evil.example/a.css";</style>' ),
			array( '<rect style="fill:url( \'https://evil.example/a\')"/>' ),
			array( '<!-- alert --><?xml-stylesheet href="https://evil.example/a.xsl"?>' ),
		);
	}

	/** @dataProvider others */
	public function test_refuses_everything_else( string $source ): void {
		$this->assertSame( '', Svg_Cleaner::clean( $source ) );
	}

	/** @return array<string, array{0: string}> */
	public function others(): array {
		return array(
			'empty'         => array( '' ),
			'HTML'          => array( '<html><script>alert(1)</script></html>' ),
			'broken'        => array( '<svg xmlns="http://www.w3.org/2000/svg"><path></svg>' ),
			'no namespace'  => array( '<svg><path/></svg>' ),
			'entities'      => array( '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>' ),
			'UTF-16 entity' => array( mb_convert_encoding( '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE svg [<!ENTITY x "y">]><svg xmlns="http://www.w3.org/2000/svg"/>', 'UTF-16', 'UTF-8' ) ),
		);
	}
}
