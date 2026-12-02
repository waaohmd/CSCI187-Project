<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/ConversationModel.php';
require_once __DIR__ . '/../src/UserModel.php';
require_once __DIR__ . '/database_test_helpers.php';

use CampusMarketplace\Domain\ConflictError;
use CampusMarketplace\Domain\OwnershipError;
use CampusMarketplace\Domain\ValidationError;
use function CampusMarketplace\Model\rateMover;
use function CampusMarketplace\Model\getPublicProfile;
use function CampusMarketplace\Model\createPost;
use function CampusMarketplace\Model\closeHelpPost;
use function CampusMarketplace\Model\respondToPost;

$file = createTestDatabase(['users' => [
    ['id' => 'customer', 'name' => 'Customer', 'email' => 'customer@scu.edu'],
    ['id' => 'mover', 'name' => 'Mover', 'email' => 'mover@scu.edu'],
    ['id' => 'stranger', 'name' => 'Stranger', 'email' => 'stranger@scu.edu'],
]]);
try {
    $post = createPost($file, 'help', 'customer', ['title' => 'Move', 'type' => 'Delivery', 'from_location' => 'A', 'to_location' => 'B', 'date' => '2027-01-01', 'time' => '12:00', 'offer' => 10, 'details' => 'Help', 'weight_lb' => '40.5', 'duration_minutes' => '30']);
    checkSame(40.5, (float) $post['weight_lb'], 'The post saves weight');
    checkSame(30, (int) $post['duration_minutes'], 'The post saves duration');
    $conversation = respondToPost($file, 'mover', ['post_type' => 'help', 'post_id' => $post['id'], 'body' => 'I can help']);
    $id = $conversation['id'];
    expectException(fn () => rateMover($file, 'customer', $id, ['stars' => 5]), ValidationError::class, 'Open work cannot be rated');
    closeHelpPost($file, 'customer', $post['id']);
    expectException(fn () => rateMover($file, 'mover', $id, ['stars' => 5]), OwnershipError::class, 'Mover cannot rate themselves');
    expectException(fn () => rateMover($file, 'stranger', $id, ['stars' => 5]), OwnershipError::class, 'Stranger cannot rate');
    expectException(fn () => rateMover($file, 'customer', $id, ['stars' => 6]), ValidationError::class, 'Rating cannot exceed five');
    $rated = rateMover($file, 'customer', $id, ['stars' => 4]);
    checkSame(4, $rated['mover_rating'], 'Customer can rate a responder');
    expectException(fn () => rateMover($file, 'customer', $id, ['stars' => 5]), ConflictError::class, 'A conversation cannot be rated twice');
    $profile = getPublicProfile($file, 'mover');
    checkSame(4.0, $profile['mover_rating'], 'The profile displays average mover rating');
    checkSame(1, $profile['mover_rating_count'], 'The profile displays the rating count');
} finally { unlink($file); }
echo "Mover rating unit tests passed.\n";
