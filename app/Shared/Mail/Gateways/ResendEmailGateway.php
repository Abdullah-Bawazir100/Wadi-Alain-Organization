<?php

namespace App\Shared\Mail\Gateways;

use App\Shared\Mail\Contracts\EmailGatewayInterface;
use App\Shared\Mail\DTOs\EmailDispatchResultDTO;
use App\Shared\Mail\DTOs\EmailPayloadDTO;
use App\Shared\Mail\Exceptions\EmailDeliveryFailedException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;
use Throwable;

class ResendEmailGateway implements EmailGatewayInterface
{
    public function __construct(
        private readonly HttpFactory $http,
    ) {}

    public function send(EmailPayloadDTO $payload): EmailDispatchResultDTO
    {
        $apiKey = trim((string) (config('email_service.resend.api_key') ?? config('services.resend.key') ?? ''));
        $endpoint = trim((string) config('email_service.resend.endpoint', 'https://api.resend.com/emails'));
        $timeout = max(3, (int) config('email_service.resend.timeout_seconds', 10));
        $fromAddress = trim((string) (config('email_service.from.address') ?? config('mail.from.address') ?? ''));
        $fromName = trim((string) (config('email_service.from.name') ?? config('mail.from.name') ?? ''));

        if ($apiKey === '' || $fromAddress === '' || $endpoint === '') {
            Log::error('Resend email gateway is not configured properly.', [
                'has_api_key' => $apiKey !== '',
                'has_from_address' => $fromAddress !== '',
            ]);

            throw new EmailDeliveryFailedException('خدمة إرسال البريد الإلكتروني غير مهيأة بشكل كامل.');
        }

        $body = [
            'from' => $this->formatSender($fromAddress, $fromName),
            'to' => [$payload->toEmail],
            'subject' => $payload->subject,
            'html' => $payload->htmlBody,
        ];

        if ($payload->textBody !== null && trim($payload->textBody) !== '') {
            $body['text'] = $payload->textBody;
        }

        if ($payload->replyToEmail !== null && trim($payload->replyToEmail) !== '') {
            $body['reply_to'] = trim($payload->replyToEmail);
        }

        $formattedTags = $this->formatTags($payload->tags);

        if ($formattedTags !== []) {
            $body['tags'] = $formattedTags;
        }

        try {
            $response = $this->http
                ->withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->post($endpoint, $body);
        } catch (Throwable $exception) {
            Log::error('Resend HTTP request threw an exception.', [
                'recipient_email' => $payload->toEmail,
                'subject' => $payload->subject,
                'error' => $exception->getMessage(),
            ]);

            throw new EmailDeliveryFailedException(previous: $exception);
        }

        if ($response->failed()) {
            Log::error('Resend API rejected email delivery.', [
                'status' => $response->status(),
                'recipient_email' => $payload->toEmail,
                'subject' => $payload->subject,
                'error_name' => $response->json('name'),
                'error_message' => $response->json('message'),
            ]);

            throw new EmailDeliveryFailedException;
        }

        $messageId = $response->json('id');

        return new EmailDispatchResultDTO(
            provider: 'resend',
            messageId: is_string($messageId) && $messageId !== '' ? $messageId : null,
            sentAt: CarbonImmutable::now(),
        );
    }

    private function formatSender(string $address, string $name): string
    {
        $cleanName = trim(str_replace(["\r", "\n", '<', '>', '"'], '', $name));

        return $cleanName !== '' ? "{$cleanName} <{$address}>" : $address;
    }

    /**
     * @param  array<string, string>  $tags
     * @return list<array{name: string, value: string}>
     */
    private function formatTags(array $tags): array
    {
        $formatted = [];

        foreach ($tags as $key => $value) {
            $cleanKey = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $key) ?? '';
            $cleanValue = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $value) ?? '';

            if ($cleanKey !== '' && $cleanValue !== '') {
                $formatted[] = [
                    'name' => substr($cleanKey, 0, 256),
                    'value' => substr($cleanValue, 0, 256),
                ];
            }
        }

        return $formatted;
    }
}
