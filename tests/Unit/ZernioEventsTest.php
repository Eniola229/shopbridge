<?php

namespace Tests\Unit;

use App\Services\Channels\ZernioEvents;
use PHPUnit\Framework\TestCase;

class ZernioEventsTest extends TestCase
{
    public function test_signature(): void
    {
        $secret = 'whsec_'.base64_encode(str_repeat('k', 32));
        $sig = 'v1,'.base64_encode(hash_hmac('sha256', 'evt_1.1000.{}', str_repeat('k', 32), true));
        $this->assertTrue(ZernioEvents::signed('evt_1', '1000', $sig, '{}', $secret, 1000));
        $this->assertFalse(ZernioEvents::signed('evt_1', '1000', $sig, '{ }', $secret, 1000));
        $this->assertFalse(ZernioEvents::signed('evt_1', '1000', $sig, '{}', $secret, 2000));
        $this->assertFalse(ZernioEvents::signed('evt_1', '1000', $sig, '{}', '', 1000));
    }

    public function test_incoming_message_and_status(): void
    {
        $object = ['id' => 'm1', 'conversationId' => 'c1', 'accountId' => 'a1', 'platform' => 'facebook',
            'direction' => 'incoming', 'message' => 'Hi', 'senderId' => '123', 'senderName' => 'Jane'];
        [$e] = ZernioEvents::parse(['type' => 'message.received', 'data' => ['object' => $object]]);
        $this->assertSame(['messenger', 'a1', 'c1', '123', 'Hi', false], [$e['channel'], $e['account'], $e['conversation'], $e['contact'], $e['text'], $e['echo']]);
        [$s] = ZernioEvents::parse(['type' => 'message.read', 'data' => ['object' => $object]]);
        $this->assertSame(['status', 'read'], [$s['type'], $s['status']]);
    }
}
