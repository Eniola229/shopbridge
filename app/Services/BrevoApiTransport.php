<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through Brevo's HTTPS API (POST /v3/smtp/email).
 * Shared hosts often block SMTP, so this needs outbound HTTPS only.
 */
class BrevoApiTransport extends AbstractTransport
{
    public function __construct(private readonly ?string $apiKey)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (! $this->apiKey) {
            throw new TransportException('BREVO_API_KEY is empty. Add it to .env.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $from = $email->getFrom()[0] ?? null;

        $address = fn (Address $a) => array_filter(['email' => $a->getAddress(), 'name' => $a->getName() ?: null]);

        $payload = [
            'sender' => $address($from),
            'to' => array_map($address, $email->getTo()),
            'subject' => $email->getSubject(),
            'htmlContent' => $email->getHtmlBody() ?: nl2br(e((string) $email->getTextBody())),
        ];

        if ($email->getTextBody()) {
            $payload['textContent'] = $email->getTextBody();
        }

        if ($email->getReplyTo()) {
            $payload['replyTo'] = $address($email->getReplyTo()[0]);
        }

        // Without these, mail apps show no one-click unsubscribe button.
        foreach (['List-Unsubscribe', 'List-Unsubscribe-Post'] as $name) {
            if ($header = $email->getHeaders()->get($name)) {
                $payload['headers'][$name] = $header->getBodyAsString();
            }
        }

        $response = Http::withHeaders(['api-key' => $this->apiKey, 'accept' => 'application/json'])
            ->timeout(15)
            ->post('https://api.brevo.com/v3/smtp/email', $payload);

        if ($response->successful() && $response->json('messageId')) {
            $message->setMessageId((string) $response->json('messageId'));
        }

        if ($response->failed()) {
            throw new TransportException('Brevo did not accept the email (HTTP '.$response->status().'): '.$response->body());
        }
    }

    public function __toString(): string
    {
        return 'brevo+api';
    }
}
