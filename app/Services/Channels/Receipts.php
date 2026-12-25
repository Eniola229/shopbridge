<?php

namespace App\Services\Channels;

use App\Models\Booking;
use App\Models\Conversation;

/** Sends a booking receipt on the channel the customer is chatting from. */
class Receipts
{
    public function __construct(private Outbox $outbox)
    {
    }

    /** @return ?string why it could not be sent, or null */
    public function booking(Booking $b, ?string $userId): ?string
    {
        $conversation = $b->conversation_id ? Conversation::find($b->conversation_id) : null;
        if (! $conversation) {
            return null;
        }
        $lines = [
            'Booking '.$b->reference.': '.$b->status,
            $b->item->name,
            $b->localStart()->format('j M Y H:i').' ('.$b->item->timezone.')',
            'Quantity: '.$b->quantity,
            'Amount: '.($b->amount_minor ? $b->currency.' '.number_format($b->amount_minor / 100, 2).' ('.str_replace('_', ' ', $b->payment_status).')' : 'free'),
        ];
        try {
            $this->outbox->send($conversation, 'user', $userId, implode("\n", $lines));
        } catch (ChannelException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
