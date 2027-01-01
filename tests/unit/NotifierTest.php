<?php
declare(strict_types=1);

use Foldship\Handlers\Notifier;
use PHPUnit\Framework\TestCase;

final class NotifierTest extends TestCase {

	public function test_every_service_gets_the_format_it_wants(): void {
		$message = array(
			'event' => 'published',
			'text'  => 'Cats & <dogs> @everyone',
		);
		$this->assertSame( array( 'text' => 'Cats &amp; &lt;dogs&gt; @everyone' ), Notifier::payload( 'https://hooks.slack.com/services/x', $message ) );
		$this->assertSame( array( 'parse' => array() ), Notifier::payload( 'https://discord.com/api/webhooks/x', $message )['allowed_mentions'] );
		$this->assertSame( array( 'text' => $message['text'] ), Notifier::payload( 'https://open.feishu.cn/open-apis/bot/v2/hook/x', $message )['content'] );
		$this->assertSame( array( 'content' => $message['text'] ), Notifier::payload( 'https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=x', $message )['text'] );
		$this->assertSame( array( 'content' => $message['text'] ), Notifier::payload( 'https://oapi.dingtalk.com/robot/send?access_token=x', $message )['text'] );
		$this->assertSame( $message['text'], Notifier::payload( 'https://api.telegram.org/bot1:x/sendMessage?chat_id=1', $message )['text'] );
		$this->assertSame( $message, Notifier::payload( 'https://discord.com.example.test/x', $message ) );
	}
}
