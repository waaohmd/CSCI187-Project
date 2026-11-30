<?php
declare(strict_types=1);

require_once __DIR__ . '/src/GoogleIdentity.php';

use function CampusMarketplace\Model\signInGoogleUser;
use function CampusMarketplace\Model\googleAuthorizationParameters;
use function CampusMarketplace\Persistence\openSeededDatabase;

const GOOGLE_REDIRECT_URI = 'http://localhost:8081/google-auth.php';
const APP_ORIGIN = 'http://localhost:8081';

session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

function finishAuth(string $message, bool $success = false): never
{
    header('Content-Type: text/html; charset=utf-8');
    $payload = json_encode(['type' => 'google-auth', 'success' => $success, 'message' => $message], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo '<!doctype html><title>Google sign-in</title><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<script>if(window.opener){window.opener.postMessage(' . $payload . ', ' . json_encode(APP_ORIGIN) . ');window.close();}</script>';
    exit;
}

function googleRequest(string $url, array $headers, ?array $form = null): array
{
    if (!extension_loaded('curl')) {
        throw new RuntimeException('PHP cURL extension is required for Google sign-in.');
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false]);
    if ($form !== null) {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $data = is_string($body) ? json_decode($body, true) : null;
    if ($status !== 200 || !is_array($data)) {
        throw new RuntimeException('Google sign-in failed. Please try again.');
    }
    return $data;
}

try {
    $clientId = getenv('GOOGLE_CLIENT_ID') ?: '';
    $clientSecret = getenv('GOOGLE_CLIENT_SECRET') ?: '';
    if ($clientId === '' || $clientSecret === '') {
        throw new RuntimeException('Google sign-in is not configured. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET.');
    }

    if (!isset($_GET['state'])) {
        $state = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $_SESSION['google_oauth'] = ['state' => $state, 'verifier' => $verifier, 'created' => time()];
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = http_build_query(googleAuthorizationParameters($clientId, GOOGLE_REDIRECT_URI, $state, $challenge));
        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $query);
        exit;
    }

    $pending = $_SESSION['google_oauth'] ?? null;
    unset($_SESSION['google_oauth']);
    if (!is_array($pending) || !is_string($_GET['state']) || !hash_equals($pending['state'], $_GET['state']) ||
        time() - $pending['created'] > 600 || !isset($_GET['code']) || !is_string($_GET['code'])) {
        throw new RuntimeException('Sign-in was cancelled or expired. Please try again.');
    }
    $tokens = googleRequest('https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], [
        'code' => $_GET['code'], 'client_id' => $clientId, 'client_secret' => $clientSecret,
        'redirect_uri' => GOOGLE_REDIRECT_URI, 'grant_type' => 'authorization_code', 'code_verifier' => $pending['verifier'],
    ]);
    if (!isset($tokens['access_token']) || !is_string($tokens['access_token'])) {
        throw new RuntimeException('Google did not return an access token.');
    }
    $profile = googleRequest('https://openidconnect.googleapis.com/v1/userinfo', ['Authorization: Bearer ' . $tokens['access_token']]);
    $databaseFile = getenv('MARKETPLACE_DATABASE') ?: __DIR__ . '/data/marketplace.sqlite';
    openSeededDatabase($databaseFile);
    $account = signInGoogleUser($databaseFile, $profile);
    session_regenerate_id(true);
    $_SESSION['user_id'] = $account['id'];
    finishAuth('Signed in successfully.', true);
} catch (Throwable $error) {
    finishAuth($error->getMessage());
}
