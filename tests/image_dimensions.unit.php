<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Domain.php';
require_once __DIR__ . '/php_test_helpers.php';
require_once __DIR__ . '/../src/UserModel.php';
require_once __DIR__ . '/database_test_helpers.php';

use CampusMarketplace\Domain\ValidationError;
use function CampusMarketplace\Domain\validateImage;
use function CampusMarketplace\Model\getPublicProfile;
use function CampusMarketplace\Model\updateProfile;

function pngChunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

function imageData(int $width, int $height): string
{
    $header = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
    $pixels = str_repeat("\0" . str_repeat("\xff\xff\xff", $width), $height);
    $png = "\x89PNG\r\n\x1a\n" . pngChunk('IHDR', $header) . pngChunk('IDAT', gzcompress($pixels)) . pngChunk('IEND', '');
    return 'data:image/png;base64,' . base64_encode($png);
}

$valid = imageData(200, 200);
checkSame($valid, validateImage($valid, 'avatar'), 'A 200 × 200 image should be accepted');
expectException(fn () => validateImage(imageData(199, 200), 'avatar'), ValidationError::class, 'An image narrower than 200 pixels should be rejected');
expectException(fn () => validateImage(imageData(200, 199), 'photos'), ValidationError::class, 'An image shorter than 200 pixels should be rejected');
expectException(fn () => validateImage('data:image/png;base64,AAAA', 'avatar'), ValidationError::class, 'Invalid image bytes should be rejected');
$databaseFile = createTestDatabase(['users' => [['id' => 'usr_photo', 'name' => 'Photo Student', 'email' => 'photo@scu.edu']]]);
try {
    updateProfile($databaseFile, 'usr_photo', ['name' => 'Photo Student', 'avatar' => $valid]);
    checkSame($valid, getPublicProfile($databaseFile, 'usr_photo')['avatar'], 'Uploaded avatar should appear on the public profile');
    expectException(fn () => updateProfile($databaseFile, 'usr_photo', ['name' => 'Photo Student', 'avatar' => imageData(199, 200)]), ValidationError::class, 'Small avatars should be rejected');
    checkSame($valid, getPublicProfile($databaseFile, 'usr_photo')['avatar'], 'A rejected avatar must not overwrite the saved one');
} finally {
    unlink($databaseFile);
}
echo "Image dimensions unit tests passed.\n";
