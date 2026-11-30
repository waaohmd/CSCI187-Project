<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Store.php';
require_once __DIR__ . '/php_test_helpers.php';

use function CampusMarketplace\Persistence\insertRow;
use function CampusMarketplace\Persistence\openDatabase;

// Columns a test does not care about get these values, so fixtures only list what they check.
const FIXTURE_DEFAULTS = [
    'users' => [
        'password_hash' => '',
        'residence' => '',
        'bio' => '',
        'created_at' => '2026-10-01T12:00:00Z',
    ],
    'listings' => [
        'description' => 'A sample listing used by the tests.',
        'price' => 10,
        'category' => 'Furniture',
        'category_detail' => '',
        'condition' => 'Good',
        'location' => 'West Hall',
        'status' => 'available',
        'created_at' => '2026-10-01T12:00:00Z',
    ],
    'help_posts' => [
        'type' => 'Delivery',
        'from_location' => 'West Hall',
        'to_location' => 'East Hall',
        'date' => '2026-12-15',
        'time' => '14:30',
        'offer' => 15,
        'details' => 'A sample help post used by the tests.',
        'status' => 'open',
        'created_at' => '2026-10-01T12:00:00Z',
    ],
];

/**
 * Create a temporary SQLite database with the real schema and the given rows.
 * Tables are filled in the order given, so list users before the posts they own.
 */
function createTestDatabase(array $tables = []): string
{
    $databaseFile = tempnam(sys_get_temp_dir(), 'marketplace_test_');
    check($databaseFile !== false, 'A temporary database file should be created');
    $database = openDatabase($databaseFile);

    foreach ($tables as $table => $rows) {
        foreach ($rows as $row) {
            $photos = $row['photos'] ?? [];
            unset($row['photos']);
            insertRow($database, $table, [...(FIXTURE_DEFAULTS[$table] ?? []), ...$row]);
            foreach (array_values($photos) as $position => $photo) {
                insertRow($database, 'listing_photos', ['listing_id' => $row['id'], 'position' => $position, 'photo' => $photo]);
            }
        }
    }

    return $databaseFile;
}

function countRows(string $databaseFile, string $table, string $condition = '1', array $parameters = []): int
{
    $statement = openDatabase($databaseFile)->prepare("SELECT COUNT(*) FROM $table WHERE $condition");
    $statement->execute($parameters);

    return (int) $statement->fetchColumn();
}
