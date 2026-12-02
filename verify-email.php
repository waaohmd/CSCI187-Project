<?php
declare(strict_types=1);

require_once __DIR__ . '/src/EmailVerification.php';

use function CampusMarketplace\Model\confirmEmail;
use function CampusMarketplace\Persistence\openDatabase;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$submitted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$message = '';
if ($submitted) {
    $token = $_POST['token'] ?? '';
    try {
        if (!getenv('MARKETPLACE_POSTGRES_DSN')) {
            throw new RuntimeException('Postgres connection is not configured.');
        }
        if (is_string($token) && confirmEmail(openDatabase(''), $token, time())) {
            $message = 'Your email is verified. Your profile now shows the SCU email verified badge.';
        } else {
            http_response_code(400);
            $message = 'This verification link is invalid, expired, or already used. Sign in again if you need a new link.';
        }
    } catch (Throwable) {
        http_response_code(503);
        $message = 'Email verification is temporarily unavailable. Try opening the link again later.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Verify email | Campus Marketplace</title>
  <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
  <main class="empty-state">
    <h1>Verify your email</h1>
    <?php if ($submitted): ?>
      <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
    <?php else: ?>
      <p id="verification-instructions">Open the full verification link from your email to continue.</p>
      <form method="post" id="verify-email" hidden>
        <input type="hidden" name="token">
        <button class="button primary" type="submit">Verify email</button>
      </form>
      <noscript><p>Enable JavaScript and reopen the verification link.</p></noscript>
      <script src="assets/verify-email.js" defer></script>
    <?php endif; ?>
    <p><a href="./">Return to Campus Marketplace</a></p>
  </main>
</body>
</html>
