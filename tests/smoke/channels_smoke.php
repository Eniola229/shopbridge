<?php
// Checks the parts that need no framework: php tests/smoke/channels_smoke.php
require __DIR__.'/../../app/Services/Channels/MetaEvents.php';
require __DIR__.'/../../app/Services/Channels/Realtime.php';

use App\Services\Channels\MetaEvents;
use App\Services\Channels\Realtime;

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail) {
    echo ($ok ? 'pass ' : 'FAIL ').$name."\n";
    $fail += $ok ? 0 : 1;
};

$raw = '{"object":"page"}';
$check('good signature accepted', MetaEvents::signed('sha256='.hash_hmac('sha256', $raw, 's1'), $raw, [null, 's1']));
$check('wrong signature refused', ! MetaEvents::signed('sha256=00', $raw, ['s1']));
$check('no secret refuses all', ! MetaEvents::signed('sha256='.hash_hmac('sha256', $raw, ''), $raw, [null, '']));

$wa = MetaEvents::parse(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
    'metadata' => ['phone_number_id' => '111'],
    'contacts' => [['wa_id' => '234800', 'profile' => ['name' => 'Ada']]],
    'messages' => [['from' => '234800', 'id' => 'wamid.1', 'timestamp' => '1700000000', 'type' => 'image', 'image' => ['id' => 'm1', 'caption' => 'Got this?']]],
    'statuses' => [['id' => 'wamid.0', 'status' => 'delivered']],
]]]]]]);
$check('whatsapp picture with caption', $wa[0]['kind'] === 'image' && $wa[0]['text'] === 'Got this?' && $wa[0]['media']['id'] === 'm1' && $wa[0]['name'] === 'Ada' && $wa[0]['account'] === '111');
$check('whatsapp status', $wa[1]['type'] === 'status' && $wa[1]['status'] === 'delivered');

$hidden = MetaEvents::parse(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
    'metadata' => ['phone_number_id' => '111'], 'messages' => [['from_user_id' => 'NG.abc', 'id' => 'w2', 'type' => 'text', 'text' => ['body' => 'Hi']]],
]]]]]]);
$check('whatsapp hidden number uses user ID', $hidden[0]['contact'] === 'NG.abc' && $hidden[0]['phone'] === null);

$ms = MetaEvents::parse(['object' => 'page', 'entry' => [['id' => 'P1', 'messaging' => [
    ['sender' => ['id' => 'U1'], 'recipient' => ['id' => 'P1'], 'timestamp' => 1700000000000, 'message' => ['mid' => 'a', 'text' => 'Hello']],
    ['sender' => ['id' => 'P1'], 'recipient' => ['id' => 'U1'], 'message' => ['mid' => 'b', 'is_echo' => true, 'text' => 'Yes']],
    ['sender' => ['id' => 'U1'], 'read' => ['watermark' => 1700000001000]],
    ['sender' => ['id' => 'U1'], 'message' => ['mid' => 'c', 'attachments' => [['type' => 'image', 'payload' => ['url' => 'https://x/1']], ['type' => 'video', 'payload' => ['url' => 'https://x/2']]]]],
]]]]);
$check('messenger text', $ms[0]['channel'] === 'messenger' && $ms[0]['contact'] === 'U1' && $ms[0]['at'] === 1700000000);
$check('messenger echo keeps the customer as contact', $ms[1]['echo'] && $ms[1]['contact'] === 'U1');
$check('messenger read watermark', $ms[2]['type'] === 'read' && $ms[2]['until'] === 1700000001);
$check('two attachments give two messages', count($ms) === 5 && $ms[3]['id'] === 'c' && $ms[4]['id'] === 'c:1');
$check('instagram object', MetaEvents::parse(['object' => 'instagram', 'entry' => [['id' => 'I', 'messaging' => [['sender' => ['id' => 'u'], 'message' => ['mid' => 'z', 'text' => 'x']]]]]])[0]['channel'] === 'instagram');
$check('unknown payload ignored', MetaEvents::parse(['object' => 'other']) === []);
$check('socket auth format', Realtime::auth('1.2', 'private-inbox.a', 'k', 's') === 'k:'.hash_hmac('sha256', '1.2:private-inbox.a', 's'));

exit($fail ? 1 : 0);
