<?php
declare(strict_types=1);

namespace CampusMarketplace\Model;

require_once __DIR__ . '/Domain.php';
require_once __DIR__ . '/Store.php';

use CampusMarketplace\Domain\AuthenticationError;
use CampusMarketplace\Domain\ConflictError;
use CampusMarketplace\Domain\NotFoundError;
use PDO;
use PDOException;
use function CampusMarketplace\Domain\normalizedEmail;
use function CampusMarketplace\Domain\publicUser;
use function CampusMarketplace\Domain\validateProfile;
use function CampusMarketplace\Domain\validateRegistration;
use function CampusMarketplace\Domain\validateImage;
use function CampusMarketplace\Persistence\execute;
use function CampusMarketplace\Persistence\fetchOne;
use function CampusMarketplace\Persistence\insertRow;
use function CampusMarketplace\Persistence\inTransaction;
use function CampusMarketplace\Persistence\isUniqueViolation;
use function CampusMarketplace\Persistence\newId;
use function CampusMarketplace\Persistence\openDatabase;
use function CampusMarketplace\Persistence\timestamp;
use function CampusMarketplace\Persistence\updateRow;

function accountView(array $user): array
{
    return [...publicUser($user), 'email' => $user['email']];
}

function findUser(PDO $database, string $userId): ?array
{
    return fetchOne($database, 'SELECT users.*, email_verifications.email_verified_at, COALESCE((SELECT image FROM user_avatars WHERE user_avatars.user_id = users.id), \'\') AS avatar FROM users LEFT JOIN email_verifications ON email_verifications.user_id = users.id WHERE id = ?', [$userId]);
}

function findUserByEmail(PDO $database, string $email): ?array
{
    return fetchOne($database, 'SELECT users.*, email_verifications.email_verified_at FROM users LEFT JOIN email_verifications ON email_verifications.user_id = users.id WHERE email = ?', [$email]);
}

function registerUser(string $databaseFile, array $data): array
{
    $database = openDatabase($databaseFile);
    $registration = validateRegistration($data);
    $user = [
        'id' => newId('usr_'),
        'name' => $registration['name'],
        'email' => $registration['email'],
        'password_hash' => password_hash($registration['password'], PASSWORD_DEFAULT),
        'residence' => $registration['residence'],
        'bio' => $registration['bio'],
        'created_at' => timestamp(),
    ];

    try {
        insertRow($database, 'users', $user);
    } catch (PDOException $error) {
        // The UNIQUE email column also stops two sign-ups that arrive at the same moment.
        if (isUniqueViolation($error)) {
            throw new ConflictError('An account with this email already exists.');
        }
        throw $error;
    }

    return accountView($user);
}

function authenticateUser(string $databaseFile, array $data): array
{
    $user = findUserByEmail(openDatabase($databaseFile), normalizedEmail($data));
    $password = (string) ($data['password'] ?? '');
    if ($user === null || !password_verify($password, $user['password_hash'])) {
        throw new AuthenticationError('Email or password is incorrect.');
    }

    return accountView($user);
}

function findAccount(string $databaseFile, string $userId): ?array
{
    $user = findUser(openDatabase($databaseFile), $userId);

    return $user === null ? null : accountView($user);
}

function getPublicProfile(string $databaseFile, string $userId): array
{
    $database = openDatabase($databaseFile);
    $user = findUser($database, $userId);
    if ($user === null) {
        throw new NotFoundError('User not found.');
    }

    $rating = fetchOne($database, 'SELECT AVG(stars) AS average, COUNT(*) AS count FROM mover_ratings WHERE mover_id = ?', [$userId]);
    $sellerRating = fetchOne($database, 'SELECT AVG(stars) AS average, COUNT(*) AS count FROM seller_ratings WHERE seller_id = ?', [$userId]);
    return [...publicUser($user), 'mover_rating' => $rating['average'] === null ? null : (float) $rating['average'], 'mover_rating_count' => (int) $rating['count'], 'seller_rating' => $sellerRating['average'] === null ? null : (float) $sellerRating['average'], 'seller_rating_count' => (int) $sellerRating['count']];
}

function updateProfile(string $databaseFile, string $userId, array $data): array
{
    $database = openDatabase($databaseFile);
    if (findUser($database, $userId) === null) {
        throw new NotFoundError('User not found.');
    }

    $profile = validateProfile($data);
    $avatar = isset($data['avatar']) && $data['avatar'] !== '' ? validateImage((string) $data['avatar'], 'avatar') : null;
    inTransaction($database, function () use ($database, $userId, $profile, $avatar): void {
        updateRow($database, 'users', $userId, [...$profile, 'updated_at' => timestamp()]);
        if ($avatar !== null) {
            execute($database, 'INSERT INTO user_avatars (user_id, image) VALUES (?, ?) ON CONFLICT(user_id) DO UPDATE SET image = excluded.image', [$userId, $avatar]);
        }
    });

    return accountView(findUser($database, $userId));
}
