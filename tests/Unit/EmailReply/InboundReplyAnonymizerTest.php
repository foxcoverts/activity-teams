<?php

declare(strict_types=1);

namespace Tests\Unit\EmailReply;

use App\Support\EmailReply\InboundReplyAnonymizer;
use PHPUnit\Framework\TestCase;

final class InboundReplyAnonymizerTest extends TestCase
{
    public function test_scrubs_live_forwardemail_payload_secrets(): void
    {
        $path = dirname(__DIR__, 3).'/email-comment-payload.json';

        if (! is_file($path)) {
            $this->markTestSkipped('Live payload already removed; scrubbed fixture remains in Fixtures.');
        }

        $payload = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $scrubbed = (new InboundReplyAnonymizer)->scrubPayload($payload);
        $encoded = json_encode($scrubbed, JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('lisatyleroliver@gmail.com', $encoded);
        $this->assertStringNotContainsString('climbfoxcoverts.co.uk', $encoded);
        $this->assertStringNotContainsString('01m89tfgtwbk68r5pdagyhae2p', $encoded);
        $this->assertStringNotContainsString('00efb1769608f88726713a08a02833c1ddf02be41140244e9cd0cd4084e21182', $encoded);
        $this->assertStringNotContainsString('Lisa Dean', $encoded);
        $this->assertArrayNotHasKey('dkim', $scrubbed);
        $this->assertArrayHasKey('text', $scrubbed);
    }

    public function test_scrubbed_fixture_payload_has_no_live_host(): void
    {
        $path = dirname(__DIR__, 2).'/Fixtures/InboundReplies/gmail-plain-decline-with-quote/payload.json';
        $encoded = (string) file_get_contents($path);

        $this->assertStringNotContainsString('climbfoxcoverts.co.uk', $encoded);
        $this->assertStringNotContainsString('lisatyleroliver@gmail.com', $encoded);
        $this->assertStringContainsString('example.test', $encoded);
    }
}
