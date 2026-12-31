<?php
/**
 * Database_Config 多数据库配置测试
 *
 * 验证 P1-01：主数据库 + 附加数据库的合并、去重与表单文本解析。
 *
 * @since 2.0.0
 */

use NTWP\Services\Database_Config;

class DatabaseConfigTest extends \PHPUnit\Framework\TestCase {

    /**
     * 仅配置主数据库时，返回仅含主库的列表。
     */
    public function test_returns_primary_database_only(): void {
        $options = [ 'notion_database_id' => 'abc123' ];
        $dbs = Database_Config::get_configured_databases( $options );

        $this->assertCount( 1, $dbs );
        $this->assertSame( 'abc123', $dbs[0]['id'] );
        $this->assertArrayHasKey( 'field_mapping', $dbs[0] );
    }

    /**
     * 主库与附加库合并，且主库优先去重。
     */
    public function test_merges_and_dedupes_additional_databases(): void {
        $options = [
            'notion_database_id' => 'primary',
            'notion_databases'   => [
                [ 'id' => 'extra1', 'name' => 'Blog' ],
                [ 'id' => 'primary', 'name' => 'Dup' ], // 应与主库去重
                'extra2',
            ],
        ];

        $dbs = Database_Config::get_configured_databases( $options );

        $ids = array_column( $dbs, 'id' );
        $this->assertSame( [ 'primary', 'extra1', 'extra2' ], $ids );
    }

    /**
     * 无任何配置时返回空数组。
     */
    public function test_returns_empty_when_nothing_configured(): void {
        $this->assertSame( [], Database_Config::get_configured_databases( [] ) );
        $this->assertSame( [], Database_Config::get_configured_databases( [ 'notion_database_id' => '   ' ] ) );
    }

    /**
     * 解析表单文本：支持纯 ID 与 “名称|ID”，忽略空行。
     *
     * 注意：parse_database_list() 现在会做源头 32 位十六进制校验，
     * 因此这里必须使用合法的 Notion 数据库 ID（此前用 aaaa1111 之类假 ID）。
     */
    public function test_parse_database_list(): void {
        $raw = "Blog|aaaaaaaa1111aaaa1111aaaa1111aaaa\nbbbbbbbb2222bbbb2222bbbb2222bbbb\n\n  \nDocs|cccccccc3333cccc3333cccc3333cccc";
        $dbs = Database_Config::parse_database_list( $raw );

        $this->assertSame( 'aaaaaaaa1111aaaa1111aaaa1111aaaa', $dbs[0]['id'] );
        $this->assertSame( 'Blog', $dbs[0]['name'] );
        $this->assertSame( 'bbbbbbbb2222bbbb2222bbbb2222bbbb', $dbs[1]['id'] );
        $this->assertSame( '', $dbs[1]['name'] );
        $this->assertSame( 'cccccccc3333cccc3333cccc3333cccc', $dbs[2]['id'] );
        $this->assertSame( 'Docs', $dbs[2]['name'] );
        $this->assertCount( 3, $dbs );
    }

    /**
     * 连字符形式的 UUID 应被去除连字符并转小写后接受。
     */
    public function test_parse_database_list_normalizes_hyphenated_id(): void {
        $dbs = Database_Config::parse_database_list( 'AAAAAAAA-1111-AAAA-1111-AAAA1111AAAA' );

        $this->assertCount( 1, $dbs );
        $this->assertSame( 'aaaaaaaa1111aaaa1111aaaa1111aaaa', $dbs[0]['id'] );
    }

    /**
     * 非法 ID 必须在解析阶段就抛异常，不能流到选项里。
     */
    public function test_parse_database_list_rejects_invalid_id(): void {
        $this->expectException( \InvalidArgumentException::class );

        Database_Config::parse_database_list( "Blog|aaaaaaaa1111aaaa1111aaaa1111aaaa\nBAD_ID" );
    }

    public function test_parse_database_list_accepts_notion_links(): void {
        $dbs = Database_Config::parse_database_list( 'Blog|https://www.notion.so/team/Blog-aaaaaaaa1111aaaa1111aaaa1111aaaa?v=bbbbbbbb2222bbbb2222bbbb2222bbbb' );

        $this->assertSame( [ [ 'id' => 'aaaaaaaa1111aaaa1111aaaa1111aaaa', 'name' => 'Blog' ] ], $dbs );
    }

    public function test_finds_a_configured_database_across_uuid_formats(): void {
        $options = [
            'notion_database_id' => 'a42a62ed9b514b989deaea6d091bc508',
            'notion_databases'   => [ [ 'id' => '11111111-2222-3333-4444-555555555555' ] ],
        ];

        $this->assertSame( 'a42a62ed9b514b989deaea6d091bc508', Database_Config::find_configured_database( 'A42A62ED-9B51-4B98-9DEA-EA6D091BC508', $options )['id'] ?? null );
        $this->assertSame( '11111111-2222-3333-4444-555555555555', Database_Config::find_configured_database( '11111111222233334444555555555555', $options )['id'] ?? null );
        $this->assertNull( Database_Config::find_configured_database( '99999999999999999999999999999999', $options ) );
    }

    public function test_sync_progress_is_kept_per_database_and_apart_from_the_settings(): void {
        $settings = [ 'notion_database_id' => 'primary' ];
        $GLOBALS['__wp_options'] = [ 'notion_to_wordpress_options' => $settings ];

        Database_Config::update_sync_state( 'AAAAAAAA-1111-AAAA-1111-AAAA1111AAAA', [ 'cursor' => 'one', 'round' => 3 ] );
        Database_Config::update_sync_state( 'bbbbbbbb2222bbbb2222bbbb2222bbbb', [ 'cursor' => 'two' ] );
        Database_Config::update_sync_state( 'aaaaaaaa1111aaaa1111aaaa1111aaaa', [ 'cursor' => 'three' ] );

        $first = Database_Config::get_sync_state( 'aaaaaaaa1111aaaa1111aaaa1111aaaa' );
        $this->assertSame( 'three', $first['cursor'] );
        $this->assertSame( 3, $first['round'] );
        $this->assertSame( 'two', Database_Config::get_sync_state( 'bbbbbbbb-2222-bbbb-2222-bbbb2222bbbb' )['cursor'] );
        $this->assertSame( '', Database_Config::get_sync_state( 'never-synced' )['cursor'] );
        $this->assertSame( $settings, $GLOBALS['__wp_options']['notion_to_wordpress_options'] );
    }

    public function test_changing_one_setting_keeps_the_others(): void {
        $GLOBALS['__wp_options'] = [ 'notion_to_wordpress_options' => [ 'a' => 1, 'b' => 2 ] ];

        Database_Config::update_options( [ 'b' => 3 ] );

        $this->assertSame( [ 'a' => 1, 'b' => 3 ], $GLOBALS['__wp_options']['notion_to_wordpress_options'] );
    }
}
