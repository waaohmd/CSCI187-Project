<?php
declare(strict_types=1);

namespace CampusMarketplace\Model;

require_once __DIR__ . '/Domain.php';
require_once __DIR__ . '/Store.php';

use CampusMarketplace\Domain\NotFoundError;
use PDO;
use function CampusMarketplace\Domain\assertPostOwned;
use function CampusMarketplace\Domain\publicUser;
use function CampusMarketplace\Domain\validateHelpPost;
use function CampusMarketplace\Domain\validateListing;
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

/** Add the photos array to listings. Help posts have no photos. */
function withPhotos(PDO $database, string $resource, array $posts): array
{
    if ($resource !== 'listings') {
        return $posts;
    }

    $photos = photosByListing($database, array_column($posts, 'id'));

    return array_map(fn (array $post) => [...$post, 'photos' => $photos[$post['id']] ?? []], $posts);
}

function saveListingPhotos(PDO $database, string $listingId, array $photos): void
{
    execute($database, 'DELETE FROM listing_photos WHERE listing_id = ?', [$listingId]);
    foreach (array_values($photos) as $position => $photo) {
        insertRow($database, 'listing_photos', ['listing_id' => $listingId, 'position' => $position, 'photo' => $photo]);
    }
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
    foreach (fetchAll($database, "SELECT * FROM users WHERE id IN ($placeholders)", $ownerIds) as $user) {
        $owners[$user['id']] = publicUser($user);
    }

    return array_map(fn (array $post) => [...$post, 'owner' => $owners[$post['owner_id']] ?? null], $posts);
}

function findPost(PDO $database, string $resource, string $postId): ?array
{
    $table = RESOURCE_TABLES[$resource];
    $post = fetchOne($database, "SELECT * FROM $table WHERE id = ?", [$postId]);

    return $post === null ? null : withPhotos($database, $resource, [$post])[0];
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
    $posts = fetchAll($database, "SELECT * FROM $table ORDER BY created_at DESC, rowid DESC");

    return withOwners($database, withPhotos($database, $resource, $posts));
}

function createPost(string $databaseFile, string $resource, string $userId, array $data): array
{
    $database = openDatabase($databaseFile);
    $post = validatedPost($resource, $data);
    $postId = newId(RESOURCE_ID_PREFIXES[$resource]);

    inTransaction($database, function () use ($database, $resource, $post, $postId, $userId) {
        insertRow($database, RESOURCE_TABLES[$resource], [
            'id' => $postId,
            'owner_id' => $userId,
            ...postColumns($post),
            'created_at' => timestamp(),
        ]);
        if ($resource === 'listings') {
            saveListingPhotos($database, $postId, $post['photos']);
        }
    });

    return postView($database, $resource, $postId);
}

function updatePost(string $databaseFile, string $resource, string $userId, string $postId, array $data): array
{
    $database = openDatabase($databaseFile);
    $existingPost = ownedPost($database, $resource, $postId, $userId, 'Post not found.');
    $post = validatedPost($resource, $data, $existingPost);

    inTransaction($database, function () use ($database, $resource, $post, $postId) {
        updateRow($database, RESOURCE_TABLES[$resource], $postId, [...postColumns($post), 'updated_at' => timestamp()]);
        if ($resource === 'listings') {
            saveListingPhotos($database, $postId, $post['photos']);
        }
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
    return setPostStatus($databaseFile, 'listings', $userId, $listingId, 'sold', 'Listing not found.');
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
    execute($database, 'DELETE FROM ' . RESOURCE_TABLES[$resource] . ' WHERE id = ?', [$postId]);

    return $post;
}
