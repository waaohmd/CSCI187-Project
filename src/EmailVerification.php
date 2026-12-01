<?php
declare(strict_types=1);

namespace CampusMarketplace\Model;

require_once __DIR__ . '/Store.php';

use PDO;
use Throwable;
use function CampusMarketplace\Persistence\execute;

const VERIFICATION_COOLDOWN_SECONDS = 900;
const VERIFICATION_LIFETIME_SECONDS = 86400;

function sendVerification(PDO $database, array $account, callable $send, int $now): string
{
    if ($account['verified']) {
        return 'verified';
    }

    $token = bin2hex(random_bytes(32));
    $claimed = execute(
        $database,
        'INSERT INTO email_verifications (user_id, token_hash, sent_at, expires_at)
         VALUES (?, ?, ?, ?)
         ON CONFLICT (user_id) DO UPDATE SET
             token_hash = excluded.token_hash, sent_at = excluded.sent_at, expires_at = excluded.expires_at
         WHERE email_verifications.email_verified_at IS NULL AND email_verifications.sent_at <= ?',
        [$account['id'], hash('sha256', $token), $now, $now + VERIFICATION_LIFETIME_SECONDS, $now - VERIFICATION_COOLDOWN_SECONDS]
    );
    if ($claimed === 0) {
        return 'recent';
    }

    return $send($account['email'], $token) ? 'sent' : 'unavailable';
}

function confirmEmail(PDO $database, string $token, int $now): bool
{
    if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
        return false;
    }

    return execute(
        $database,
        'UPDATE email_verifications SET email_verified_at = ?, token_hash = NULL
         WHERE token_hash = ? AND expires_at > ? AND email_verified_at IS NULL',
        [$now, hash('sha256', $token), $now]
    ) === 1;
}

function verificationEmailPayload(string $from, string $recipient, string $verificationLink): array
{
    return [
        'sender' => ['email' => $from, 'name' => 'Campus Marketplace'],
        'to' => [['email' => $recipient]],
        'subject' => 'Verify your Campus Marketplace email',
        'textContent' => "Open this link to verify your Campus Marketplace email address:\n\n$verificationLink\n\nThe link expires in 24 hours. If you did not request it, you can ignore this email.",
    ];
}

function sendAccountVerification(PDO $database, array $account): string
{
    if ($account['verified']) {
        return 'verified';
    }
    $appUrl = rtrim(getenv('MARKETPLACE_PUBLIC_URL') ?: '', '/');
    $from = getenv('MARKETPLACE_EMAIL_FROM') ?: '';
    $apiKey = getenv('BREVO_API_KEY') ?: '';
    if (!preg_match('~\Ahttps://[a-z0-9.-]+\z~i', $appUrl) || !filter_var($from, FILTER_VALIDATE_EMAIL) || $apiKey === '') {
        return 'unavailable';
    }

    try {
        return sendVerification($database, $account, function (string $email, string $token) use ($appUrl, $from, $apiKey): bool {
            $link = $appUrl . '/verify-email.php#' . $token;
            $request = curl_init('https://api.brevo.com/v3/smtp/email');
            curl_setopt_array($request, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_HTTPHEADER => ['api-key: ' . $apiKey, 'Content-Type: application/json'],
                CURLOPT_POSTFIELDS => json_encode(verificationEmailPayload($from, $email, $link), JSON_THROW_ON_ERROR),
            ]);
            curl_exec($request);
            $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
            if ($status < 200 || $status >= 300) {
                error_log('Verification email delivery failed (HTTP ' . $status . ').');
                return false;
            }
            return true;
        }, time());
    } catch (Throwable) {
        error_log('Unable to send the marketplace verification email.');
        return 'unavailable';
    }
}
