<?php

namespace App\Services\Channels;

use App\Jobs\SendChatMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The only way a message is queued to a customer: platform rules are checked here. */
class Outbox
{
    public function __construct(private Realtime $realtime)
    {
    }

    /** @return bool true when the reply must carry Meta's human agent tag */
    public function window(Conversation $to, bool $human): bool
    {
        $driver = Channels::driver($to->channel);
        $hours = $driver->windowHours();
        if ($hours === null || $to->last_inbound_at?->gt(now()->subHours($hours))) {
            return false;
        }
        if ($human && in_array($to->channel, ['messenger', 'instagram'], true) && config('channels.zernio.human_agent') && $to->last_inbound_at?->gt(now()->subDays(7))) {
            return true;
        }
        throw new ChannelException('The '.$hours.'-hour reply window has closed. You can write again after the customer sends a message.');
    }

    /** @return list<Message> */
    public function send(Conversation $to, string $sender, ?string $userId, ?string $text, ?Upload $file = null, ?string $token = null): array
    {
        $text = trim((string) $text);
        $connection = $to->channelConnection()->withoutGlobalScope('business')->firstOrFail();
        if ($connection->status === 'disconnected') {
            throw new ChannelException('This channel is disconnected. Connect it again to reply.');
        }
        if ($why = Channels::block($connection)) {
            throw new ChannelException($why);
        }
        if ($text === '' && ! $file) {
            throw new ChannelException('Write a message or choose a file.');
        }
        $this->window($to, $sender === 'user');
        $driver = Channels::driver($to->channel);
        if (strlen($text) > $driver->textLimit()) {
            throw new ChannelException('That is too long for '.Channels::NAMES[$to->channel].' ('.$driver->textLimit().' characters at most).');
        }
        if ($file) {
            $max = $driver->attachments()[$file->mime] ?? null;
            if ($max === null || $file->size > $max) {
                throw new ChannelException(Channels::NAMES[$to->channel].($max === null ? ' cannot send this type of file.' : ' accepts this type up to '.intdiv($max, 1048576).' MB.'));
            }
        }

        // WhatsApp puts a caption on the file; the others need the words as a second message.
        $parts = [];
        if ($file) {
            $captioned = $to->channel === 'whatsapp';
            $parts[] = ['type' => ChatMedia::kind($file->mime), 'body' => $captioned && $text !== '' ? $text : null, 'media_key' => $file->r2_key,
                'media_private' => $file->purpose === 'chat', 'media_mime' => $file->mime, 'media_name' => $file->name ?: basename($file->r2_key)];
            if (! $captioned && $text !== '') {
                $parts[] = ['type' => 'text', 'body' => $text];
            }
        } else {
            $parts[] = ['type' => 'text', 'body' => $text];
        }

        return DB::transaction(function () use ($parts, $to, $sender, $userId, $token) {
            $made = [];
            foreach ($parts as $n => $part) {
                $clientToken = $token ? substr($token, 0, 36).'-'.$n : null;
                if ($clientToken && ($old = Message::withoutGlobalScope('business')->where('conversation_id', $to->id)->where('client_token', $clientToken)->first())) {
                    $made[] = $old; // the same click sent twice
                    continue;
                }
                $m = new Message($part + ['conversation_id' => $to->id, 'direction' => 'out', 'sender' => $sender, 'user_id' => $userId, 'status' => 'queued', 'client_token' => $clientToken]);
                $m->business_id = $to->business_id;
                $m->save();
                SendChatMessage::dispatch($m->id)->afterCommit();
                $made[] = $m;
            }
            $to->update(['preview' => Str::limit($parts[0]['body'] ?? ucfirst($parts[0]['type']), 120), 'last_message_at' => now()]);
            $this->realtime->changed($to->business_id, $to->id);

            return $made;
        });
    }

    /** An approved WhatsApp template: the one thing that may be sent after the reply window closes. */
    public function sendTemplate(Conversation $to, string $userId, string $name, string $language, array $values, ?string $token = null): Message
    {
        $connection = $to->channelConnection()->withoutGlobalScope('business')->firstOrFail();
        if ($to->channel !== 'whatsapp') {
            throw new ChannelException('Templates are for WhatsApp only.');
        }
        if ($connection->status === 'disconnected') {
            throw new ChannelException('This channel is disconnected. Connect it again to reply.');
        }
        if ($why = Channels::block($connection)) {
            throw new ChannelException($why);
        }
        $template = collect(app(Templates::class)->approved($connection))->first(fn ($t) => $t['name'] === $name && $t['language'] === $language);
        if (! $template) {
            throw new ChannelException('That template is not approved for this number.');
        }
        if (strtoupper($template['category'] ?? '') === 'MARKETING' && $to->customer?->marketing_opt_out_at) {
            throw new ChannelException('This customer has opted out of marketing messages.');
        }
        $built = Templates::build($template, $values);

        return DB::transaction(function () use ($to, $userId, $name, $language, $built, $token) {
            $clientToken = $token ? substr($token, 0, 36).'-t' : null;
            if ($clientToken && ($old = Message::withoutGlobalScope('business')->where('conversation_id', $to->id)->where('client_token', $clientToken)->first())) {
                return $old;
            }
            $m = new Message(['conversation_id' => $to->id, 'direction' => 'out', 'sender' => 'user', 'user_id' => $userId, 'type' => 'text',
                'body' => mb_substr($built['text'], 0, 10000), 'status' => 'queued', 'client_token' => $clientToken,
                'template' => ['name' => $name, 'language' => $language, 'components' => $built['components']]]);
            $m->business_id = $to->business_id;
            $m->save();
            SendChatMessage::dispatch($m->id)->afterCommit();
            $to->update(['preview' => Str::limit($built['text'], 120), 'last_message_at' => now()]);
            $this->realtime->changed($to->business_id, $to->id);

            return $m;
        });
    }

    /** A note in the thread that only the team sees. */
    public function note(Conversation $c, string $text): void
    {
        $m = new Message(['conversation_id' => $c->id, 'direction' => 'out', 'sender' => 'system', 'type' => 'system', 'body' => $text, 'status' => 'sent']);
        $m->business_id = $c->business_id;
        $m->save();
        $this->realtime->changed($c->business_id, $c->id);
    }
}
