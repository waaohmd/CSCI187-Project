<?php
declare(strict_types=1);

namespace CampusMarketplace\Model;

require_once __DIR__ . '/Domain.php';
require_once __DIR__ . '/Store.php';

use CampusMarketplace\Domain\NotFoundError;
use CampusMarketplace\Domain\ConflictError;
use CampusMarketplace\Domain\ValidationError;
use PDO;
use function CampusMarketplace\Domain\assertPostOwned;
use function CampusMarketplace\Domain\publicUser;
use function CampusMarketplace\Domain\validateHelpPost;
use function CampusMarketplace\Domain\validateListing;
use function CampusMarketplace\Domain\validateEstimates;
use function CampusMarketplace\Persistence\execute;
use function CampusMarketplace\Persistence\fetchAll;
use function CampusMarketplace\Persistence\fetchOne;
use function CampusMarketplace\Persistence\insertRow;
use function CampusMarketplace\Persistence\inTransaction;
use function CampusMarketplace\Persistence\newId;
use function CampusMarketplace\Persistence\openDatabase;
use function CampusMarketplace\Persistence\timestamp;
use function CampusMarketplace\Persistence\updateRow;

// Maps each API resource to its table. Table names below always come from this list.
const RESOURCE_TABLES = ['listings' => 'listings', 'help' => 'help_posts'];
const RESOURCE_ID_PREFIXES = ['listings' => 'lst_', 'help' => 'hlp_'];

function isKnownResource(string $resource): bool
{
    return array_key_exists($resource, RESOURCE_TABLES);
}

function validatedPost(string $resource, array $data, ?array $existingPost = null): array
{
    return $resource === 'listings'
        ? validateListing($data, $existingPost)
        : validateHelpPost($data, $existingPost);
}

/** Return photos for each listing ID, in display order. */
function photosByListing(PDO $database, array $listingIds): array
{
    if ($listingIds === []) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($listingIds), '?'));
    $photos = array_fill_keys($listingIds, []);
    $rows = fetchAll(
        $database,
        "SELECT listing_id, photo FROM listing_photos WHERE listing_id IN ($placeholders) ORDER BY listing_id, position",
        $listingIds
    );
    foreach ($rows as $row) {
        $photos[$row['listing_id']][] = $row['photo'];
    }

    return $photos;
}

/** Add photos to listings and help posts. */
function withPhotos(PDO $database, string $resource, array $posts): array
{
    if ($resource === 'help') {
        return array_map(function (array $post) use ($database): array {
            $row = fetchOne($database, 'SELECT photo FROM help_post_photos WHERE help_post_id = ?', [$post['id']]);
            return [...$post, 'photos' => $row === null ? [] : [$row['photo']]];
        }, $posts);
    }

    $photos = photosByListing($database, array_column($posts, 'id'));

    return array_map(fn (array $post) => [...$post, 'photos' => $photos[$post['id']] ?? []], $posts);
}

function withMapPoints(PDO $database, string $resource, array $posts): array
{
    foreach ($posts as &$post) {
        $post['map_points'] = fetchOne($database, 'SELECT pickup_lat, pickup_lng, dropoff_lat, dropoff_lng FROM post_map_points WHERE post_id = ? AND post_type = ?', [$post['id'], $resource]);
        if ($resource === 'listings') $post['reserved'] = fetchOne($database, "SELECT id FROM reservations WHERE listing_id = ? AND status = 'active'", [$post['id']]) !== null;
        $estimate = fetchOne($database, 'SELECT weight_lb, duration_minutes FROM post_estimates WHERE post_id = ? AND post_type = ?', [$post['id'], $resource]);
        $post = [...$post, 'weight_lb' => $estimate['weight_lb'] ?? null, 'duration_minutes' => $estimate['duration_minutes'] ?? null];
    }
    return $posts;
}

function validatedMapPoints(mixed $points, string $resource): ?array
{
    if ($points === null) return null;
    if (!is_array($points)) throw new ValidationError('map_points', 'Choose valid map pins.');
    $result = [];
    foreach (['pickup_lat' => 90, 'pickup_lng' => 180, 'dropoff_lat' => 90, 'dropoff_lng' => 180] as $field => $limit) {
        $raw = $points[$field] ?? null;
        if ($raw === null || $raw === '') { $result[$field] = null; continue; }
        $value = filter_var($raw, FILTER_VALIDATE_FLOAT);
        if ($value === false || !is_finite((float) $value) || abs((float) $value) > $limit) {
            throw new ValidationError('map_points', 'Choose valid map coordinates.');
        }
        $result[$field] = (float) $value;
    }
    if ($result['pickup_lat'] === null || $result['pickup_lng'] === null ||
        (($result['dropoff_lat'] === null) !== ($result['dropoff_lng'] === null)) ||
        ($resource === 'help' && $result['dropoff_lat'] === null)) {
        throw new ValidationError('map_points', 'Choose the pickup and, for moving help, the drop-off pin.');
    }
    if ($resource === 'listings') {
        $result['dropoff_lat'] = null;
        $result['dropoff_lng'] = null;
    }
    return $result;
}

function saveMapPoints(PDO $database, string $resource, string $postId, ?array $points): void
{
    execute($database, 'DELETE FROM post_map_points WHERE post_id = ? AND post_type = ?', [$postId, $resource]);
    if ($points !== null) insertRow($database, 'post_map_points', ['post_id' => $postId, 'post_type' => $resource, ...$points]);
}

function saveEstimates(PDO $database, string $resource, string $postId, array $estimates): void
{
    execute($database, 'DELETE FROM post_estimates WHERE post_id = ? AND post_type = ?', [$postId, $resource]);
    insertRow($database, 'post_estimates', ['post_id' => $postId, 'post_type' => $resource, ...$estimates]);
}

function saveListingPhotos(PDO $database, string $listingId, array $photos): void
{
    execute($database, 'DELETE FROM listing_photos WHERE listing_id = ?', [$listingId]);
    foreach (array_values($photos) as $position => $photo) {
        insertRow($database, 'listing_photos', ['listing_id' => $listingId, 'position' => $position, 'photo' => $photo]);
    }
}

function saveHelpPhoto(PDO $database, string $postId, array $photos): void
{
    execute($database, 'DELETE FROM help_post_photos WHERE help_post_id = ?', [$postId]);
    if ($photos !== []) insertRow($database, 'help_post_photos', ['help_post_id' => $postId, 'photo' => $photos[0]]);
}

/** Add each post's owner as a public profile, without the owner's email. */
function withOwners(PDO $database, array $posts): array
{
    $ownerIds = array_values(array_unique(array_column($posts, 'owner_id')));
    if ($ownerIds === []) {
        return $posts;
    }

    $placeholders = implode(', ', array_fill(0, count($ownerIds), '?'));
    $owners = [];
    foreach (fetchAll($database, "SELECT users.*, email_verifications.email_verified_at, COALESCE((SELECT image FROM user_avatars WHERE user_avatars.user_id = users.id), '') AS avatar FROM users LEFT JOIN email_verifications ON email_verifications.user_id = users.id WHERE id IN ($placeholders)", $ownerIds) as $user) {
        $rating = fetchOne($database, 'SELECT AVG(stars) AS average, COUNT(*) AS count FROM seller_ratings WHERE seller_id = ?', [$user['id']]);
        $owners[$user['id']] = [...publicUser($user), 'seller_rating' => $rating['average'] === null ? null : (float) $rating['average'], 'seller_rating_count' => (int) $rating['count']];
    }

    return array_map(fn (array $post) => [...$post, 'owner' => $owners[$post['owner_id']] ?? null], $posts);
}

function findPost(PDO $database, string $resource, string $postId): ?array
{
    $table = RESOURCE_TABLES[$resource];
    $post = fetchOne($database, "SELECT * FROM $table WHERE id = ?", [$postId]);

    return $post === null ? null : withMapPoints($database, $resource, withPhotos($database, $resource, [$post]))[0];
}

function postView(PDO $database, string $resource, string $postId): array
{
    return withOwners($database, [findPost($database, $resource, $postId)])[0];
}

function ownedPost(PDO $database, string $resource, string $postId, string $userId, string $notFoundMessage): array
{
    $post = findPost($database, $resource, $postId);
    if ($post === null) {
        throw new NotFoundError($notFoundMessage);
    }
    assertPostOwned($post, $userId);

    return $post;
}

/** The table columns of a validated post. Listing photos live in listing_photos instead. */
function postColumns(array $validatedPost): array
{
    $columns = $validatedPost;
    unset($columns['photos']);

    return $columns;
}

function listPosts(string $databaseFile, string $resource): array
{
    $database = openDatabase($databaseFile);
    $table = RESOURCE_TABLES[$resource];
    $tieBreaker = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'id' : 'rowid';
    $posts = fetchAll($database, "SELECT * FROM $table ORDER BY created_at DESC, $tieBreaker DESC");

    return withOwners($database, withMapPoints($database, $resource, withPhotos($database, $resource, $posts)));
}

function createPost(string $databaseFile, string $resource, string $userId, array $data): array
{
    $database = openDatabase($databaseFile);
    $post = validatedPost($resource, $data);
    $mapPoints = validatedMapPoints($data['map_points'] ?? null, $resource);
    $estimates = validateEstimates($data, $resource);
    $postId = newId(RESOURCE_ID_PREFIXES[$resource]);

    inTransaction($database, function () use ($database, $resource, $post, $postId, $userId, $mapPoints, $estimates) {
        insertRow($database, RESOURCE_TABLES[$resource], [
            'id' => $postId,
            'owner_id' => $userId,
            ...postColumns($post),
            'created_at' => timestamp(),
        ]);
        if ($resource === 'listings') {
            saveListingPhotos($database, $postId, $post['photos']);
        } else {
            saveHelpPhoto($database, $postId, $post['photos']);
        }
        saveMapPoints($database, $resource, $postId, $mapPoints);
        saveEstimates($database, $resource, $postId, $estimates);
    });

    return postView($database, $resource, $postId);
}

function updatePost(string $databaseFile, string $resource, string $userId, string $postId, array $data): array
{
    $database = openDatabase($databaseFile);
    $existingPost = ownedPost($database, $resource, $postId, $userId, 'Post not found.');
    $post = validatedPost($resource, $data, $existingPost);
    $estimates = validateEstimates([...$existingPost, ...$data], $resource);
    $hasMapPoints = array_key_exists('map_points', $data);
    $mapPoints = $hasMapPoints ? validatedMapPoints($data['map_points'], $resource) : ($existingPost['map_points'] ?? null);
    if (!$hasMapPoints && (($resource === 'listings' && $post['location'] !== $existingPost['location']) ||
        ($resource === 'help' && ($post['from_location'] !== $existingPost['from_location'] || $post['to_location'] !== $existingPost['to_location'])))) {
        $mapPoints = null;
    }

    inTransaction($database, function () use ($database, $resource, $post, $postId, $mapPoints, $estimates) {
        updateRow($database, RESOURCE_TABLES[$resource], $postId, [...postColumns($post), 'updated_at' => timestamp()]);
        if ($resource === 'listings') {
            saveListingPhotos($database, $postId, $post['photos']);
        } else {
            saveHelpPhoto($database, $postId, $post['photos']);
        }
        saveMapPoints($database, $resource, $postId, $mapPoints);
        saveEstimates($database, $resource, $postId, $estimates);
    });

    return postView($database, $resource, $postId);
}

function setPostStatus(string $databaseFile, string $resource, string $userId, string $postId, string $status, string $notFoundMessage): array
{
    $database = openDatabase($databaseFile);
    ownedPost($database, $resource, $postId, $userId, $notFoundMessage);
    updateRow($database, RESOURCE_TABLES[$resource], $postId, ['status' => $status, 'updated_at' => timestamp()]);

    return postView($database, $resource, $postId);
}

function sellListing(string $databaseFile, string $userId, string $listingId): array
{
    $database = openDatabase($databaseFile);
    ownedPost($database, 'listings', $listingId, $userId, 'Listing not found.');
    inTransaction($database, function () use ($database, $listingId): void {
        if (execute($database, "UPDATE listings SET status = status WHERE id = ? AND status = 'available'", [$listingId]) !== 1) throw new ConflictError('This listing is already sold.');
        if (fetchOne($database, "SELECT id FROM reservations WHERE listing_id = ? AND status = 'active'", [$listingId])) throw new ConflictError('Complete or cancel the reservation instead.');
        execute($database, "UPDATE listings SET status = 'sold', updated_at = ? WHERE id = ?", [timestamp(), $listingId]);
    });
    return postView($database, 'listings', $listingId);
}

function closeHelpPost(string $databaseFile, string $userId, string $helpPostId): array
{
    return setPostStatus($databaseFile, 'help', $userId, $helpPostId, 'closed', 'Help post not found.');
}

function removePost(string $databaseFile, string $resource, string $userId, string $postId): array
{
    $database = openDatabase($databaseFile);
    $post = ownedPost($database, $resource, $postId, $userId, 'Post not found.');
    // Photos are removed by ON DELETE CASCADE; conversations keep their post_title (ON DELETE SET NULL).
    inTransaction($database, function () use ($database, $resource, $postId): void {
        if ($resource === 'listings') {
            execute($database, 'UPDATE listings SET status = status WHERE id = ?', [$postId]);
            if (fetchOne($database, "SELECT id FROM reservations WHERE listing_id = ? AND status = 'active'", [$postId])) throw new ConflictError('Cancel the reservation before removing this listing.');
        }
        saveMapPoints($database, $resource, $postId, null);
        execute($database, 'DELETE FROM post_estimates WHERE post_id = ? AND post_type = ?', [$postId, $resource]);
        execute($database, 'DELETE FROM ' . RESOURCE_TABLES[$resource] . ' WHERE id = ?', [$postId]);
    });

    return $post;
}
