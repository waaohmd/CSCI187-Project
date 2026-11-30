<?php
declare(strict_types=1);

namespace CampusMarketplace\Model;

require_once __DIR__ . '/UserModel.php';

use CampusMarketplace\Domain\AuthenticationError;
use CampusMarketplace\Domain\ConflictError;
use function CampusMarketplace\Persistence\fetchOne;
use function CampusMarketplace\Persistence\inTransaction;
use function CampusMarketplace\Persistence\insertRow;
use function CampusMarketplace\Persistence\newId;
use function CampusMarketplace\Persistence\openDatabase;
use function CampusMarketplace\Persistence\timestamp;

function googleAuthorizationParameters(string $clientId, string $redirectUri, string $state, string $challenge): array
{
    return [
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'hd' => 'scu.edu',
        'prompt' => 'select_account',
    ];
}

/** This function accepts only profile data fetched directly from Google's userinfo endpoint. */
function validateGoogleProfile(array $profile): array
{
    $sub = $profile['sub'] ?? null;
    $email = strtolower(trim((string) ($profile['email'] ?? '')));
    $name = trim((string) ($profile['name'] ?? ''));
    if (!is_string($sub) || $sub === '' || strlen($sub) > 255 ||
        ($profile['email_verified'] ?? false) !== true ||
        strtolower((string) ($profile['hd'] ?? '')) !== 'scu.edu' ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@scu.edu') ||
        $name === '' || strlen($name) > 80) {
        throw new AuthenticationError('Sign in with a verified SCU Google account.');
    }
    return ['sub' => $sub, 'email' => $email, 'name' => $name];
}

function signInGoogleUser(string $databaseFile, array $profile): array
{
    $profile = validateGoogleProfile($profile);
    $database = openDatabase($databaseFile);
    return inTransaction($database, function () use ($database, $profile): array {
        $identity = fetchOne($database, 'SELECT user_id FROM google_identities WHERE google_sub = ?', [$profile['sub']]);
        if ($identity !== null) {
            $user = findUser($database, $identity['user_id']);
            if ($user === null || strcasecmp($user['email'], $profile['email']) !== 0) {
                throw new AuthenticationError('Google account email changed; contact support.');
            }
            return accountView($user);
        }
        if (findUserByEmail($database, $profile['email']) !== null) {
            throw new ConflictError('An account already uses this email. Contact support to migrate it.');
        }
        $userId = newId('usr_');
        insertRow($database, 'users', [
            'id' => $userId, 'name' => $profile['name'], 'email' => $profile['email'],
            'password_hash' => '', 'residence' => '', 'bio' => '', 'created_at' => timestamp(),
        ]);
        insertRow($database, 'google_identities', ['google_sub' => $profile['sub'], 'user_id' => $userId]);
        return accountView(findUser($database, $userId));
    });
}
