<?php
declare(strict_types=1);

// Author: Abhinav Raghavendra

require_once __DIR__ . '/../src/PostModel.php';
require_once __DIR__ . '/database_test_helpers.php';

use CampusMarketplace\Domain\OwnershipError;
use CampusMarketplace\Domain\NotFoundError;
use CampusMarketplace\Domain\ValidationError;
use CampusMarketplace\Domain\ConflictError;
use function CampusMarketplace\Model\closeHelpPost;
use function CampusMarketplace\Model\createPost;
use function CampusMarketplace\Model\isKnownResource;
use function CampusMarketplace\Model\listPosts;
use function CampusMarketplace\Model\removePost;
use function CampusMarketplace\Model\sellListing;
use function CampusMarketplace\Model\updatePost;

$validListing = [
    'name' => 'Desk lamp',
    'description' => 'A working lamp for a dorm desk.',
    'photos' => [],
    'price' => 12,
    'category' => 'Other',
    'category_detail' => 'Lighting',
    'condition' => 'Good',
    'location' => 'West Hall',
];
$validHelpPost = [
    'title' => 'Move a mini-fridge',
    'type' => 'Delivery',
    'from_location' => 'West Hall',
    'to_location' => 'East Hall',
    'date' => '2026-11-05',
    'time' => '14:30',
    'offer' => 15,
    'details' => 'Please help carry a mini-fridge across campus.',
];
$userId = 'usr_current';
$users = [
    ['id' => $userId, 'name' => 'Current Student', 'email' => 'current@scu.edu'],
    ['id' => 'usr_other', 'name' => 'Other Student', 'email' => 'other@example.com'],
];
// The owned listing is newer, so newest-first order is: created, owned, other.
$ownedListing = [...$validListing, 'id' => 'lst_owned', 'owner_id' => $userId, 'status' => 'available', 'photos' => ['assets/desk.svg'], 'created_at' => '2026-10-02T12:00:00Z'];
$otherListing = [...$validListing, 'id' => 'lst_other', 'owner_id' => 'usr_other', 'status' => 'available', 'created_at' => '2026-10-01T12:00:00Z'];
$otherHelpPost = [...$validHelpPost, 'id' => 'hlp_other', 'owner_id' => 'usr_other', 'status' => 'open'];

$dataFile = createTestDatabase(['users' => $users, 'listings' => [$ownedListing, $otherListing], 'help_posts' => [$otherHelpPost]]);

try {

    check(isKnownResource('listings'), 'Listings should be a known resource');
    check(isKnownResource('help'), 'Help should be a known resource');
    check(!isKnownResource('users'), 'Other resources should be unknown');

    $createdListing = createPost($dataFile, 'listings', $userId, $validListing);
    checkSame($userId, $createdListing['owner_id'], 'A new listing should belong to the signed-in user');
    checkSame(true, $createdListing['owner']['verified'], 'A listing should show its owner verification');
    checkSame(
        [$createdListing['id'], 'lst_owned', 'lst_other'],
        array_column(listPosts($dataFile, 'listings'), 'id'),
        'A new listing should be added first without replacing existing listings'
    );
    check(str_starts_with($createdListing['id'], 'lst_'), 'A listing ID should use the listing prefix');

    $listedOwners = array_column(array_column(listPosts($dataFile, 'listings'), 'owner'), 'name');
    checkSame(['Current Student', 'Current Student', 'Other Student'], $listedOwners, 'Listings should include seller details');
    checkSame(false, listPosts($dataFile, 'listings')[2]['owner']['verified'], 'A non-SCU seller should not be verified');
    check(!array_key_exists('email', listPosts($dataFile, 'listings')[0]['owner']), 'Listings should not expose seller email');

    $createdHelpPost = createPost($dataFile, 'help', $userId, $validHelpPost);
    checkSame('open', $createdHelpPost['status'], 'A new help post should be open');
    check(str_starts_with($createdHelpPost['id'], 'hlp_'), 'A help post ID should use the help prefix');
    checkSame(2, count(listPosts($dataFile, 'help')), 'A new help post should be saved');

    expectException(
        fn () => createPost($dataFile, 'listings', $userId, [...$validListing, 'name' => '']),
        ValidationError::class,
        'An invalid listing should be rejected'
    );
    checkSame(3, count(listPosts($dataFile, 'listings')), 'An invalid listing should not be saved');

    $updatedListing = updatePost($dataFile, 'listings', $userId, 'lst_owned', [...$validListing, 'name' => 'Updated lamp']);
    checkSame('Updated lamp', $updatedListing['name'], 'Editing should change the post');
    checkSame('lst_owned', $updatedListing['id'], 'Editing should keep the post ID');
    checkSame($userId, $updatedListing['owner_id'], 'Editing should keep the post owner');
    checkSame(3, count(listPosts($dataFile, 'listings')), 'Editing should not add a listing');

    $soldListing = sellListing($dataFile, $userId, 'lst_owned');
    checkSame('sold', $soldListing['status'], 'Selling should mark the listing as sold');
    expectException(fn () => sellListing($dataFile, $userId, 'lst_owned'), ConflictError::class, 'A listing cannot be sold twice');
    $editedSoldListing = updatePost($dataFile, 'listings', $userId, 'lst_owned', [...$validListing, 'status' => 'available']);
    checkSame('sold', $editedSoldListing['status'], 'Editing cannot restore a sold listing');

    $closedHelpPost = closeHelpPost($dataFile, $userId, $createdHelpPost['id']);
    checkSame('closed', $closedHelpPost['status'], 'Closing should mark the help post as closed');
    $editedHelpPost = updatePost($dataFile, 'help', $userId, $createdHelpPost['id'], $validHelpPost);
    checkSame('closed', $editedHelpPost['status'], 'Editing should keep a help post closed');

    $protectedActions = [
        fn () => updatePost($dataFile, 'listings', $userId, 'lst_other', $validListing),
        fn () => sellListing($dataFile, $userId, 'lst_other'),
        fn () => removePost($dataFile, 'listings', $userId, 'lst_other'),
        fn () => closeHelpPost($dataFile, $userId, 'hlp_other'),
    ];
    foreach ($protectedActions as $protectedAction) {
        expectException($protectedAction, OwnershipError::class, 'Another student\'s post should be protected');
    }

    $missingPostActions = [
        fn () => updatePost($dataFile, 'listings', $userId, 'lst_missing', $validListing),
        fn () => sellListing($dataFile, $userId, 'lst_missing'),
        fn () => removePost($dataFile, 'listings', $userId, 'lst_missing'),
        fn () => closeHelpPost($dataFile, $userId, 'hlp_missing'),
    ];
    foreach ($missingPostActions as $missingPostAction) {
        expectException($missingPostAction, NotFoundError::class, 'A missing post should be reported');
    }

    // Photos live in their own table and must come back in the order they were added.
    $photos = ['assets/chair.svg', 'assets/desk.svg'];
    $photoListing = createPost($dataFile, 'listings', $userId, [...$validListing, 'photos' => $photos]);
    checkSame($photos, $photoListing['photos'], 'A listing should keep its photos in order');
    $withoutPhotoField = $validListing;
    unset($withoutPhotoField['photos']);
    $keptPhotos = updatePost($dataFile, 'listings', $userId, $photoListing['id'], [...$withoutPhotoField, 'name' => 'Renamed lamp']);
    checkSame($photos, $keptPhotos['photos'], 'Editing without a photos field should keep the photos');
    $replacedPhotos = updatePost($dataFile, 'listings', $userId, $photoListing['id'], [...$validListing, 'photos' => ['assets/desk.svg']]);
    checkSame(['assets/desk.svg'], $replacedPhotos['photos'], 'Editing with photos should replace them');
    removePost($dataFile, 'listings', $userId, $photoListing['id']);
    checkSame(0, countRows($dataFile, 'listing_photos', 'listing_id = ?', [$photoListing['id']]), 'Removing a listing should remove its photos');

    $removedListing = removePost($dataFile, 'listings', $userId, 'lst_owned');
    checkSame('lst_owned', $removedListing['id'], 'Removing should return the removed post');
    checkSame(
        [$createdListing['id'], 'lst_other'],
        array_column(listPosts($dataFile, 'listings'), 'id'),
        'Removing should delete only the requested post'
    );
} finally {
    unlink($dataFile);
}

echo "Post model unit tests passed.\n";
