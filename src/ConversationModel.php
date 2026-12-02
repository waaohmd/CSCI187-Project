<?php
declare(strict_types=1);

namespace CampusMarketplace\Model;

require_once __DIR__ . '/Domain.php';
require_once __DIR__ . '/Store.php';
require_once __DIR__ . '/PostModel.php';

use CampusMarketplace\Domain\NotFoundError;
use CampusMarketplace\Domain\ValidationError;
use PDO;
use function CampusMarketplace\Domain\assertCanRespond;
use function CampusMarketplace\Domain\assertConversationParticipant;
use function CampusMarketplace\Domain\publicUser;
use function CampusMarketplace\Domain\validateMeetingLocations;
use function CampusMarketplace\Domain\validateMessageBody;
use function CampusMarketplace\Persistence\fetchAll;
use function CampusMarketplace\Persistence\fetchOne;
use function CampusMarketplace\Persistence\insertRow;
use function CampusMarketplace\Persistence\inTransaction;
use function CampusMarketplace\Persistence\newId;
use function CampusMarketplace\Persistence\openDatabase;
use function CampusMarketplace\Persistence\timestamp;
use function CampusMarketplace\Persistence\updateRow;

// Maps each conversation post_type to the API resource and the conversations column that links to it.
const POST_TYPE_RESOURCES = ['listing' => 'listings', 'help' => 'help'];
const POST_TYPE_COLUMNS = ['listing' => 'listing_id', 'help' => 'help_post_id'];

function respondedPost(PDO $database, array $data): array
{
    $postType = (string) ($data['post_type'] ?? '');
    if (!array_key_exists($postType, POST_TYPE_RESOURCES)) {
        throw new ValidationError('post_type', 'Post type is invalid.');
    }

    $post = findPost($database, POST_TYPE_RESOURCES[$postType], (string) ($data['post_id'] ?? ''));
    if ($post === null) {
        throw new NotFoundError('Post not found.');
    }

    return $post;
}

function newConversation(array $post, string $postType, string $userId, array $locations): array
{
    $isListing = $postType === 'listing';
    $now = timestamp();

    return [
        'id' => newId('cnv_'),
        'post_type' => $postType,
        'listing_id' => $isListing ? $post['id'] : null,
        'help_post_id' => $isListing ? null : $post['id'],
        'post_title' => $isListing ? $post['name'] : $post['title'],
        'owner_id' => $post['owner_id'],
        'responder_id' => $userId,
        'pickup_location' => $locations['pickup_location'] ?: ($isListing ? $post['location'] : $post['from_location']),
        'dropoff_location' => $locations['dropoff_location'] ?: ($isListing ? '' : $post['to_location']),
        'created_at' => $now,
        'updated_at' => $now,
    ];
}

function findResponderConversation(PDO $database, array $post, string $postType, string $userId): ?array
{
    $postColumn = POST_TYPE_COLUMNS[$postType];

    return fetchOne(
        $database,
        "SELECT * FROM conversations WHERE $postColumn = ? AND responder_id = ?",
        [$post['id'], $userId]
    );
}

function appendMessage(PDO $database, string $conversationId, string $senderId, string $body): void
{
    $sentAt = timestamp();
    insertRow($database, 'messages', [
        'id' => newId('msg_'),
        'conversation_id' => $conversationId,
        'sender_id' => $senderId,
        'body' => $body,
        'created_at' => $sentAt,
    ]);
    updateRow($database, 'conversations', $conversationId, ['updated_at' => $sentAt]);
}

function conversationView(PDO $database, array $conversation, string $userId): array
{
    $otherUserId = $conversation['owner_id'] === $userId ? $conversation['responder_id'] : $conversation['owner_id'];
    $otherUser = fetchOne($database, "SELECT users.*, email_verifications.email_verified_at, COALESCE((SELECT image FROM user_avatars WHERE user_avatars.user_id = users.id), '') AS avatar FROM users LEFT JOIN email_verifications ON email_verifications.user_id = users.id WHERE id = ?", [$otherUserId]);
    $tieBreaker = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'id' : 'rowid';
    $messages = fetchAll(
        $database,
        "SELECT * FROM messages WHERE conversation_id = ? ORDER BY created_at, $tieBreaker",
        [$conversation['id']]
    );

    // post_id is null once the post has been removed; post_title still names it.
    $postId = $conversation['listing_id'] ?? $conversation['help_post_id'];
    $rating = fetchOne($database, 'SELECT stars FROM mover_ratings WHERE conversation_id = ?', [$conversation['id']]);
    $helpPost = $conversation['help_post_id'] ? fetchOne($database, 'SELECT status FROM help_posts WHERE id = ?', [$conversation['help_post_id']]) : null;
    unset($conversation['listing_id'], $conversation['help_post_id']);

    return [
        ...$conversation,
        'post_id' => $postId,
        'mover_rating' => $rating === null ? null : (int) $rating['stars'],
        'can_rate_mover' => $conversation['post_type'] === 'help' && $conversation['owner_id'] === $userId && ($helpPost['status'] ?? '') === 'closed' && $rating === null,
        'other_user' => $otherUser === null ? null : publicUser($otherUser),
        'messages' => $messages,
    ];
}

function rateMover(string $databaseFile, string $userId, string $conversationId, array $data): array
{
    $database = openDatabase($databaseFile);
    $conversation = participantConversation($database, $conversationId, $userId);
    if ($conversation['post_type'] !== 'help' || $conversation['owner_id'] !== $userId) {
        throw new \CampusMarketplace\Domain\OwnershipError('Only the customer can rate a mover.');
    }
    $post = $conversation['help_post_id'] ? findPost($database, 'help', $conversation['help_post_id']) : null;
    if ($post === null || $post['status'] !== 'closed') throw new ValidationError('rating', 'Close the help request before rating the mover.');
    $stars = filter_var($data['stars'] ?? null, FILTER_VALIDATE_INT);
    if ($stars === false || $stars < 1 || $stars > 5) throw new ValidationError('stars', 'Choose one to five stars.');
    if (fetchOne($database, 'SELECT stars FROM mover_ratings WHERE conversation_id = ?', [$conversationId]) !== null) {
        throw new \CampusMarketplace\Domain\ConflictError('This mover has already been rated for this conversation.');
    }
    insertRow($database, 'mover_ratings', ['conversation_id' => $conversationId, 'customer_id' => $userId, 'mover_id' => $conversation['responder_id'], 'stars' => $stars, 'created_at' => timestamp()]);
    return freshConversationView($database, $conversationId, $userId);
}

function participantConversation(PDO $database, string $conversationId, string $userId): array
{
    $conversation = fetchOne($database, 'SELECT * FROM conversations WHERE id = ?', [$conversationId]);
    if ($conversation === null) {
        throw new NotFoundError('Conversation not found.');
    }
    assertConversationParticipant($conversation, $userId);

    return $conversation;
}

function freshConversationView(PDO $database, string $conversationId, string $userId): array
{
    return conversationView($database, participantConversation($database, $conversationId, $userId), $userId);
}

function listConversations(string $databaseFile, string $userId): array
{
    $database = openDatabase($databaseFile);
    $tieBreaker = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'id' : 'rowid';
    $conversations = fetchAll(
        $database,
        "SELECT * FROM conversations WHERE owner_id = ? OR responder_id = ? ORDER BY updated_at DESC, $tieBreaker DESC",
        [$userId, $userId]
    );

    return array_map(fn (array $conversation) => conversationView($database, $conversation, $userId), $conversations);
}

function getConversation(string $databaseFile, string $userId, string $conversationId): array
{
    return freshConversationView(openDatabase($databaseFile), $conversationId, $userId);
}

function respondToPost(string $databaseFile, string $userId, array $data): array
{
    $database = openDatabase($databaseFile);
    $post = respondedPost($database, $data);
    assertCanRespond($post, $userId);
    $body = validateMessageBody($data);
    $locations = validateMeetingLocations($data);
    $postType = (string) $data['post_type'];

    // Creating the conversation and its first message must succeed or fail together.
    $conversationId = inTransaction($database, function () use ($database, $post, $postType, $userId, $locations, $body) {
        $conversation = findResponderConversation($database, $post, $postType, $userId);
        if ($conversation === null) {
            $conversation = newConversation($post, $postType, $userId, $locations);
            insertRow($database, 'conversations', $conversation);
        }
        appendMessage($database, $conversation['id'], $userId, $body);

        return $conversation['id'];
    });

    return freshConversationView($database, $conversationId, $userId);
}

function sendMessage(string $databaseFile, string $userId, string $conversationId, array $data): array
{
    $database = openDatabase($databaseFile);
    participantConversation($database, $conversationId, $userId);
    $body = validateMessageBody($data);
    inTransaction($database, fn () => appendMessage($database, $conversationId, $userId, $body));

    return freshConversationView($database, $conversationId, $userId);
}

function updateMeetingLocations(string $databaseFile, string $userId, string $conversationId, array $data): array
{
    $database = openDatabase($databaseFile);
    $conversation = participantConversation($database, $conversationId, $userId);
    if ($conversation['owner_id'] !== $userId) {
        throw new \CampusMarketplace\Domain\OwnershipError('Only the post owner can change these locations.');
    }
    updateRow($database, 'conversations', $conversationId, [...validateMeetingLocations($data), 'updated_at' => timestamp()]);

    return freshConversationView($database, $conversationId, $userId);
}
