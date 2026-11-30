<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/GoogleIdentity.php';
require_once __DIR__ . '/database_test_helpers.php';

use CampusMarketplace\Domain\AuthenticationError;
use CampusMarketplace\Domain\ConflictError;
use function CampusMarketplace\Model\signInGoogleUser;
use function CampusMarketplace\Model\validateGoogleProfile;
use function CampusMarketplace\Model\googleAuthorizationParameters;

$parameters = googleAuthorizationParameters('test-client', 'http://localhost:8081/google-auth.php', 'test-state', 'test-challenge');
checkSame('select_account', $parameters['prompt'], 'Each sign-in should ask the user to choose a Google account');
checkSame('test-state', $parameters['state'], 'The authorization request should preserve its CSRF state');
checkSame('test-challenge', $parameters['code_challenge'], 'The authorization request should preserve its PKCE challenge');

$profile = ['sub' => 'google-123', 'email' => 'student@scu.edu', 'email_verified' => true, 'hd' => 'scu.edu', 'name' => 'Student'];
foreach ([
    ['email_verified' => false], ['hd' => 'example.com'], ['hd' => ''],
    ['email' => 'student@example.com'], ['sub' => ''], ['name' => ''],
] as $invalid) {
    expectException(fn () => validateGoogleProfile([...$profile, ...$invalid]), AuthenticationError::class, 'Invalid Google identity should be rejected');
}

$file = createTestDatabase(['users' => [['id' => 'usr_legacy', 'name' => 'Legacy', 'email' => 'legacy@scu.edu']]]);
try {
    $account = signInGoogleUser($file, $profile);
    checkSame(true, $account['verified'], 'Google account should be verified');
    checkSame($account['id'], signInGoogleUser($file, $profile)['id'], 'The same Google subject should sign in to the same account');
    checkSame(1, countRows($file, 'google_identities'), 'Repeated sign-in should not create another identity');
    expectException(fn () => signInGoogleUser($file, [...$profile, 'email' => 'other@scu.edu']), AuthenticationError::class, 'An email change should not silently relink the account');
    expectException(fn () => signInGoogleUser($file, [...$profile, 'sub' => 'another', 'email' => 'legacy@scu.edu']), ConflictError::class, 'A legacy email should not be silently linked');
} finally {
    unlink($file);
}
echo "Google identity unit tests passed.\n";
