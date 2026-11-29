<?php

declare(strict_types=1);

final class MailRelayException extends RuntimeException
{
}

function sendEmailThroughGoogleRelay(
    string $recipient,
    string $subject,
    string $htmlBody,
    string $plainBody,
    string $senderName = 'CMO Information System'
): void {
    $relayUrl = trim((string) (getenv('GMAIL_RELAY_URL') ?: ''));
    $relayKey = trim((string) (getenv('GMAIL_RELAY_KEY') ?: ''));

    $urlParts = $relayUrl !== '' ? parse_url($relayUrl) : false;
    if (
        !is_array($urlParts) ||
        ($urlParts['scheme'] ?? '') !== 'https' ||
        ($urlParts['host'] ?? '') !== 'script.google.com' ||
        isset($urlParts['user']) ||
        isset($urlParts['pass']) ||
        isset($urlParts['port']) ||
        !str_contains((string) ($urlParts['path'] ?? ''), '/macros/s/') ||
        !str_ends_with((string) ($urlParts['path'] ?? ''), '/exec') ||
        strlen($relayKey) < 32
    ) {
        throw new MailRelayException('GMAIL_RELAY_URL or GMAIL_RELAY_KEY is missing or invalid.');
    }

    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        throw new MailRelayException('The email recipient is invalid.');
    }

    $payload = json_encode([
        'key' => $relayKey,
        'to' => $recipient,
        'subject' => $subject,
        'html' => $htmlBody,
        'text' => $plainBody,
        'senderName' => $senderName,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!is_string($payload)) {
        throw new MailRelayException('Unable to encode the email request.');
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content' => $payload,
            'timeout' => 25,
            'ignore_errors' => true,
            'follow_location' => 1,
            'max_redirects' => 5,
            'protocol_version' => 1.1,
        ],
    ]);

    $response = @file_get_contents($relayUrl, false, $context);
    $statusCode = 0;
    foreach (($http_response_header ?? []) as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $matches)) {
            $statusCode = (int) $matches[1];
        }
    }

    if (!is_string($response) || $statusCode < 200 || $statusCode >= 300) {
        throw new MailRelayException('The Google email relay did not return a successful response (HTTP ' . $statusCode . ').');
    }

    $result = json_decode($response, true);
    if (!is_array($result) || ($result['ok'] ?? false) !== true) {
        $reason = is_array($result) && is_string($result['error'] ?? null)
            ? $result['error']
            : 'invalid_response';
        $safeReasons = ['key_not_configured', 'unauthorized', 'invalid_request', 'daily_quota_exceeded', 'send_failed', 'invalid_response'];
        if (!in_array($reason, $safeReasons, true)) {
            $reason = 'unknown';
        }
        throw new MailRelayException('The Google email relay rejected the email request (reason: ' . $reason . ').');
    }
}
