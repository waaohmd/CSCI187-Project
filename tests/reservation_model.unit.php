<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ReservationModel.php';
require_once __DIR__ . '/../src/UserModel.php';
require_once __DIR__ . '/database_test_helpers.php';

use CampusMarketplace\Domain\ConflictError;
use CampusMarketplace\Domain\OwnershipError;
use CampusMarketplace\Domain\ValidationError;
use function CampusMarketplace\Model\cancelReservation;
use function CampusMarketplace\Model\completeReservation;
use function CampusMarketplace\Model\createPost;
use function CampusMarketplace\Model\findPost;
use function CampusMarketplace\Model\getPublicProfile;
use function CampusMarketplace\Model\listReservations;
use function CampusMarketplace\Model\rateSeller;
use function CampusMarketplace\Model\removePost;
use function CampusMarketplace\Model\reserveListing;
use function CampusMarketplace\Model\sellListing;
use function CampusMarketplace\Persistence\openDatabase;

$file = createTestDatabase(['users' => [
    ['id' => 'seller', 'name' => 'Seller', 'email' => 'seller@scu.edu'],
    ['id' => 'buyer', 'name' => 'Buyer', 'email' => 'buyer@scu.edu'],
    ['id' => 'other', 'name' => 'Other', 'email' => 'other@scu.edu'],
]]);
try {
    $item = createPost($file, 'listings', 'seller', ['name' => 'Desk', 'description' => 'Desk', 'price' => 15, 'category' => 'Furniture', 'condition' => 'Good', 'location' => 'Campus']);
    $listingId = $item['id'];
    expectException(fn () => reserveListing($file, 'seller', $listingId), ValidationError::class, 'A seller cannot reserve their own listing');
    $reservation = reserveListing($file, 'buyer', $listingId);
    $id = $reservation['id'];
    checkSame(true, findPost(openDatabase($file), 'listings', $listingId)['reserved'], 'The listing shows as reserved');
    checkSame(1, count(listReservations($file, 'seller')), 'Seller can see the reservation');
    expectException(fn () => reserveListing($file, 'other', $listingId), ConflictError::class, 'A second buyer cannot reserve the same item');
    expectException(fn () => sellListing($file, 'seller', $listingId), ConflictError::class, 'A reservation cannot bypass completion');
    expectException(fn () => removePost($file, 'listings', 'seller', $listingId), ConflictError::class, 'A reserved listing cannot be removed');
    expectException(fn () => rateSeller($file, 'buyer', $id, ['stars' => 5]), ConflictError::class, 'A buyer cannot rate before completion');
    expectException(fn () => completeReservation($file, 'buyer', $id), OwnershipError::class, 'Only the seller can complete');
    expectException(fn () => cancelReservation($file, 'other', $id), OwnershipError::class, 'An unrelated user cannot cancel');
    completeReservation($file, 'seller', $id);
    checkSame('sold', findPost(openDatabase($file), 'listings', $listingId)['status'], 'Seller completion marks the item sold');
    expectException(fn () => reserveListing($file, 'other', $listingId), ConflictError::class, 'A sold item cannot be reserved');
    expectException(fn () => rateSeller($file, 'seller', $id, ['stars' => 5]), OwnershipError::class, 'The seller cannot rate themselves');
    expectException(fn () => rateSeller($file, 'buyer', $id, ['stars' => 6]), ValidationError::class, 'Stars must be at most five');
    rateSeller($file, 'buyer', $id, ['stars' => 4]);
    expectException(fn () => rateSeller($file, 'buyer', $id, ['stars' => 5]), ConflictError::class, 'Each transaction can be rated once');
    checkSame(4.0, getPublicProfile($file, 'seller')['seller_rating'], 'Seller profile displays actual buyer ratings');
    $reopened = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $persisted = $reopened->query("SELECT r.status, s.stars FROM reservations r JOIN seller_ratings s ON s.reservation_id = r.id WHERE r.id = '" . $id . "'")->fetch(PDO::FETCH_ASSOC);
    checkSame(['status' => 'completed', 'stars' => 4], $persisted, 'Completion and rating persist after reconnecting');
    $reopened = null;
    removePost($file, 'listings', 'seller', $listingId);
    checkSame(4.0, getPublicProfile($file, 'seller')['seller_rating'], 'Rating remains after the sold listing is removed');

    $second = createPost($file, 'listings', 'seller', ['name' => 'Chair', 'description' => 'Chair', 'price' => 10, 'category' => 'Furniture', 'condition' => 'Good', 'location' => 'Campus']);
    $cancelled = reserveListing($file, 'buyer', $second['id']);
    cancelReservation($file, 'buyer', $cancelled['id']);
    checkSame(false, findPost(openDatabase($file), 'listings', $second['id'])['reserved'], 'Cancellation releases the listing');
    reserveListing($file, 'other', $second['id']);
} finally { unlink($file); }
echo "Reservation model unit tests passed.\n";
