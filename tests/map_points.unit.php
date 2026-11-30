<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/PostModel.php';
require_once __DIR__ . '/database_test_helpers.php';

use CampusMarketplace\Domain\OwnershipError;
use CampusMarketplace\Domain\ValidationError;
use function CampusMarketplace\Model\createPost;
use function CampusMarketplace\Model\findPost;
use function CampusMarketplace\Model\updatePost;
use function CampusMarketplace\Model\validatedMapPoints;
use function CampusMarketplace\Persistence\openDatabase;

$pins = ['pickup_lat' => 37.3481965, 'pickup_lng' => -121.9356542, 'dropoff_lat' => null, 'dropoff_lng' => null];
expectException(fn () => validatedMapPoints([...$pins, 'pickup_lat' => 91], 'listings'), ValidationError::class, 'Invalid latitude must be rejected');
expectException(fn () => validatedMapPoints($pins, 'help'), ValidationError::class, 'Help needs both map pins');

$file = createTestDatabase(['users' => [
    ['id' => 'owner', 'name' => 'Owner', 'email' => 'owner@scu.edu'],
    ['id' => 'other', 'name' => 'Other', 'email' => 'other@scu.edu'],
]]);
try {
    $listing = ['name' => 'Desk', 'description' => 'Desk', 'photos' => [], 'price' => 10, 'category' => 'Furniture', 'condition' => 'Good', 'location' => 'Cowell Health Center', 'map_points' => $pins];
    $created = createPost($file, 'listings', 'owner', $listing);
    checkSame(37.3481965, (float) $created['map_points']['pickup_lat'], 'New listing should save its pickup pin');
    expectException(fn () => updatePost($file, 'listings', 'other', $created['id'], [...$listing, 'map_points' => [...$pins, 'pickup_lat' => 1]]), OwnershipError::class, 'Nonowners cannot change saved pins');
    checkSame(37.3481965, (float) findPost(openDatabase($file), 'listings', $created['id'])['map_points']['pickup_lat'], 'A refused edit must not change the pin');
    $withoutPins = $listing;
    unset($withoutPins['map_points']);
    $updated = updatePost($file, 'listings', 'owner', $created['id'], $withoutPins);
    checkSame(37.3481965, (float) $updated['map_points']['pickup_lat'], 'An unchanged location retains its pin');
    $updated = updatePost($file, 'listings', 'owner', $created['id'], [...$withoutPins, 'location' => 'Changed location']);
    checkSame(null, $updated['map_points'], 'Changing a written location without a new pin clears the old pin');

    $helpPins = [...$pins, 'dropoff_lat' => 37.34917, 'dropoff_lng' => -121.93524];
    $help = ['title' => 'Move a chair', 'type' => 'Delivery', 'from_location' => 'Cowell Health Center', 'to_location' => 'Leavey Event Center', 'date' => '2027-01-01', 'time' => '12:00', 'offer' => 10, 'details' => 'Move a chair.', 'map_points' => $helpPins];
    $createdHelp = createPost($file, 'help', 'owner', [...$help, 'photos' => ['assets/no-photo.svg']]);
    checkSame(37.34917, (float) $createdHelp['map_points']['dropoff_lat'], 'A help post should save its drop-off pin');
    checkSame(['assets/no-photo.svg'], $createdHelp['photos'], 'A new help post should save its photo');
    expectException(fn () => updatePost($file, 'help', 'other', $createdHelp['id'], [...$help, 'to_location' => 'Elsewhere']), OwnershipError::class, 'Nonowners cannot change a help post location');
    checkSame('Leavey Event Center', findPost(openDatabase($file), 'help', $createdHelp['id'])['to_location'], 'A refused edit must not change the drop-off');
    $withPhoto = updatePost($file, 'help', 'owner', $createdHelp['id'], [...$help, 'photos' => ['assets/no-photo.svg']]);
    checkSame(['assets/no-photo.svg'], $withPhoto['photos'], 'A help photo should be saved');
    $preserved = updatePost($file, 'help', 'owner', $createdHelp['id'], $help);
    checkSame(['assets/no-photo.svg'], $preserved['photos'], 'An edit without photos should preserve the help photo');
    expectException(fn () => updatePost($file, 'help', 'other', $createdHelp['id'], [...$help, 'photos' => []]), OwnershipError::class, 'Other users cannot remove the photo');
    expectException(fn () => updatePost($file, 'help', 'owner', $createdHelp['id'], [...$help, 'photos' => ['assets/a', 'assets/b']]), ValidationError::class, 'Only one help photo is allowed');
    $removed = updatePost($file, 'help', 'owner', $createdHelp['id'], [...$help, 'photos' => []]);
    checkSame([], $removed['photos'], 'The owner can remove the help photo');
} finally {
    unlink($file);
}
echo "Map point unit tests passed.\n";
