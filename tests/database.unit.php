<?php
declare(strict_types=1);

// Unit tests for the SQLite persistence layer in src/Store.php and the schema in data/schema.sql.

require_once __DIR__ . '/database_test_helpers.php';
require_once __DIR__ . '/../src/PostModel.php';

use function CampusMarketplace\Model\createPost;
use function CampusMarketplace\Model\listPosts;
use function CampusMarketplace\Persistence\execute;
use function CampusMarketplace\Persistence\insertRow;
use function CampusMarketplace\Persistence\inTransaction;
use function CampusMarketplace\Persistence\openDatabase;
use function CampusMarketplace\Persistence\openSeededDatabase;
use function CampusMarketplace\Persistence\timestamp;

// A brand-new PDO connection simulates restarting the server: nothing is shared in memory.
function reopenWithoutCache(string $databaseFile): PDO
{
    $database = new PDO('sqlite:' . $databaseFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $database->exec('PRAGMA foreign_keys = ON');

    return $database;
}

function expectDatabaseError(callable $action, string $message): void
{
    expectException($action, PDOException::class, $message);
}

$listing = [
    'name' => 'Desk lamp',
    'description' => 'A working lamp for a dorm desk.',
    'photos' => ['assets/desk.svg'],
    'price' => 12,
    'category' => 'Furniture',
    'condition' => 'Good',
    'location' => 'West Hall',
];

// --- Data persists across restarts ---------------------------------------------------------
$dataFile = createTestDatabase(['users' => [['id' => 'usr_owner', 'name' => 'Owner', 'email' => 'owner@scu.edu']]]);
try {
    $created = createPost($dataFile, 'listings', 'usr_owner', $listing);
    $reopened = reopenWithoutCache($dataFile);
    $saved = $reopened->query("SELECT name, price FROM listings WHERE id = '{$created['id']}'")->fetch(PDO::FETCH_ASSOC);
    checkSame(['name' => 'Desk lamp', 'price' => 12.0], $saved, 'A saved listing should still be there after a restart');
    checkSame('assets/desk.svg', $reopened->query('SELECT photo FROM listing_photos')->fetchColumn(), 'Photos should persist too');

    // --- Constraints in the schema reject bad data even if the app's checks are bypassed --
    $database = openDatabase($dataFile);
    $validRow = ['id' => 'lst_direct', 'owner_id' => 'usr_owner', 'name' => 'Lamp', 'description' => 'Works.', 'price' => 5,
        'category' => 'Furniture', 'condition' => 'Good', 'location' => 'West Hall', 'created_at' => timestamp()];
    expectDatabaseError(fn () => insertRow($database, 'listings', [...$validRow, 'owner_id' => 'usr_missing']), 'A listing needs an existing owner');
    expectDatabaseError(fn () => insertRow($database, 'listings', [...$validRow, 'status' => 'lost']), 'An unknown status should be rejected');
    expectDatabaseError(fn () => insertRow($database, 'listings', [...$validRow, 'price' => -1]), 'A negative price should be rejected');
    expectDatabaseError(fn () => insertRow($database, 'listings', [...$validRow, 'category' => 'Cars']), 'An unknown category should be rejected');
    expectDatabaseError(
        fn () => insertRow($database, 'users', ['id' => 'usr_copy', 'name' => 'Copy', 'email' => 'OWNER@scu.edu', 'created_at' => timestamp()]),
        'An email should be unique ignoring case'
    );
    expectException(
        fn () => insertRow($database, 'listings; DROP TABLE users', $validRow),
        RuntimeException::class,
        'A table name outside the schema should be refused'
    );

    // --- Transactions save everything or nothing ---------------------------------------------
    expectException(
        fn () => inTransaction($database, function () use ($database, $validRow) {
            insertRow($database, 'listings', $validRow);
            throw new RuntimeException('Simulated failure after the first insert');
        }),
        RuntimeException::class,
        'A failed transaction should report its error'
    );
    checkSame(0, countRows($dataFile, 'listings', 'id = ?', ['lst_direct']), 'A failed transaction should save nothing');
} finally {
    unlink($dataFile);
}

// --- Sample data loads once, only into a new database ---------------------------------------
$seedFile = sys_get_temp_dir() . '/marketplace_seed_test_' . bin2hex(random_bytes(4)) . '.sqlite';
try {
    $database = openSeededDatabase($seedFile);
    checkSame(4, countRows($seedFile, 'users'), 'A new database should load the sample users');
    checkSame(3, countRows($seedFile, 'listings'), 'A new database should load the sample listings');
    checkSame(3, countRows($seedFile, 'help_posts'), 'A new database should load the moving requests');
    checkSame(6, countRows($seedFile, 'post_estimates'), 'Each new post has an estimate');
    checkSame(6, countRows($seedFile, 'post_map_points'), 'Each new post has a map location');
    checkSame(2, countRows($seedFile, 'messages'), 'A new database should load the sample conversation');
    $verifiedListings = array_values(array_filter(
        listPosts($seedFile, 'listings'),
        fn (array $post): bool => $post['owner']['verified']
    ));
    checkSame(['lst_campus_fridge'], array_column($verifiedListings, 'id'), 'Only the sample refrigerator should show a verified seller');
    checkSame('Hue N.', $verifiedListings[0]['owner']['name'], 'The sample seller should use the regular display name');
    check(str_starts_with($verifiedListings[0]['description'], 'Sample listing.'), 'The fridge description should identify it as a sample listing');
    checkSame('', $database->query("SELECT password_hash FROM users WHERE id = 'usr_hue'")->fetchColumn(), 'The demo seller must remain unable to sign in');

    execute($database, "DELETE FROM listings WHERE id = 'lst_campus_fridge'");
    openSeededDatabase($seedFile);
    checkSame(2, countRows($seedFile, 'listings'), 'Reopening should not reload sample data or undo a deletion');
    checkSame(0, countRows($seedFile, 'listing_photos', 'listing_id = ?', ['lst_campus_fridge']), 'Deleting a listing should cascade to its photos');
    checkSame(
        null,
        reopenWithoutCache($seedFile)->query("SELECT listing_id FROM conversations WHERE id = 'cnv_3001'")->fetchColumn(),
        'Deleting a listing should unlink, not delete, its conversation'
    );
} finally {
    if (is_file($seedFile)) {
        unlink($seedFile);
    }
}

echo "Database unit tests passed.\n";
