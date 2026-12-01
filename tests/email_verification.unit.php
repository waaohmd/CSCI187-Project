<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/EmailVerification.php';
require_once __DIR__ . '/../src/UserModel.php';
require_once __DIR__ . '/database_test_helpers.php';

use function CampusMarketplace\Model\authenticateUser;
use function CampusMarketplace\Model\confirmEmail;
use function CampusMarketplace\Model\getPublicProfile;
use function CampusMarketplace\Model\registerUser;
use function CampusMarketplace\Model\sendVerification;
use function CampusMarketplace\Model\verificationEmailPayload;
use function CampusMarketplace\Persistence\fetchOne;
use function CampusMarketplace\Persistence\openDatabase;

use const CampusMarketplace\Model\VERIFICATION_COOLDOWN_SECONDS;
use const CampusMarketplace\Model\VERIFICATION_LIFETIME_SECONDS;

$file = createTestDatabase();
$database = openDatabase($file);
try {
    $credentials = ['name' => 'Test Student', 'email' => 'student@scu.edu', 'password' => 'test-password'];
    $account = registerUser($file, $credentials);
    checkSame(false, $account['verified'], 'Registration alone does not verify an inbox');
    checkSame($account['id'], authenticateUser($file, $credentials)['id'], 'Unverified users can sign in');
    $user = fetchOne($database, 'SELECT password_hash FROM users WHERE id = ?', [$account['id']]);
    check(password_verify($credentials['password'], $user['password_hash']), 'Only a password hash is stored');

    $tokens = [];
    $send = function (string $recipient, string $token) use (&$tokens, $account): bool {
        checkSame($account['email'], $recipient, 'The token goes to the account email');
        $tokens[] = $token;
        return true;
    };
    $now = 1800000000;
    checkSame('sent', sendVerification($database, $account, $send, $now), 'A sign-in can send a link');
    checkSame('recent', sendVerification($database, $account, $send, $now + 1), 'Rapid sign-ins do not send more links');
    $row = fetchOne($database, 'SELECT token_hash FROM email_verifications WHERE user_id = ?', [$account['id']]);
    checkSame(hash('sha256', $tokens[0]), $row['token_hash'], 'Only the token hash is stored');
    checkSame(false, confirmEmail($database, str_repeat('f', 64), $now), 'An unknown token cannot verify an account');
    checkSame(false, confirmEmail($database, $tokens[0], $now + VERIFICATION_LIFETIME_SECONDS), 'An expired token is rejected');

    $resendAt = $now + VERIFICATION_COOLDOWN_SECONDS;
    checkSame('sent', sendVerification($database, $account, $send, $resendAt), 'A new link can be sent after the cooldown');
    checkSame(false, confirmEmail($database, $tokens[0], $resendAt), 'A replacement link invalidates the previous link');
    checkSame(true, confirmEmail($database, $tokens[1], $resendAt), 'A valid link verifies the inbox');
    checkSame(false, confirmEmail($database, $tokens[1], $resendAt), 'The link is single-use');
    checkSame(true, getPublicProfile($file, $account['id'])['verified'], 'The verified badge is visible in public profile data');
    $verifiedAccount = authenticateUser($file, $credentials);
    checkSame(true, $verifiedAccount['verified'], 'Verification persists across sign-ins');
    checkSame('verified', sendVerification($database, $verifiedAccount, $send, $resendAt), 'Verified accounts receive no more messages');
    checkSame(2, count($tokens), 'Only two messages were sent');
    $link = 'https://marketplace.example/verify-email.php#' . $tokens[1];
    $email = verificationEmailPayload('marketplace@example.com', $account['email'], $link);
    checkSame(['email' => 'marketplace@example.com', 'name' => 'Campus Marketplace'], $email['sender'], 'Brevo receives the verified sender');
    checkSame([['email' => $account['email']]], $email['to'], 'Brevo receives only the intended recipient');
    check(str_contains($email['textContent'], "\n$link\n"), 'The email contains the full verification link');
} finally {
    unset($database);
    @unlink($file);
}

echo "Email verification unit tests passed.\n";
