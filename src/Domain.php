<?php
declare(strict_types=1);

namespace CampusMarketplace\Domain;

use RuntimeException;

const MAX_PHOTOS = 4;
const MIN_IMAGE_DIMENSION = 200;
const SCU_EMAIL_SUFFIX = '@scu.edu';
const MIN_PASSWORD_LENGTH = 8;
const MAX_PASSWORD_LENGTH = 72;
const LISTING_CATEGORIES = ['Furniture', 'Appliances', 'Electronics', 'Clothing', 'School supplies', 'Other'];
const LISTING_CONDITIONS = ['Like new', 'Good', 'Fair', 'Well loved'];
const HELP_TYPES = ['Delivery', 'Moving & lifting', 'Hauling', 'Driving'];

final class ValidationError extends RuntimeException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}

final class OwnershipError extends RuntimeException
{
}

final class NotFoundError extends RuntimeException
{
}

final class AuthenticationError extends RuntimeException
{
}

final class ConflictError extends RuntimeException
{
}

function requiredText(array $data, string $key, int $maximumLength, string $label): string
{
    $value = trim((string) ($data[$key] ?? ''));
    if ($value === '') {
        throw new ValidationError($key, "$label is required.");
    }

    $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    if ($length > $maximumLength) {
        throw new ValidationError($key, "$label is too long.");
    }

    return $value;
}

function optionalText(array $data, string $key, int $maximumLength, string $label): string
{
    return trim((string) ($data[$key] ?? '')) === '' ? '' : requiredText($data, $key, $maximumLength, $label);
}

function moneyValue(array $data, string $key, float $minimum, float $maximum, string $label): float
{
    $value = filter_var($data[$key] ?? null, FILTER_VALIDATE_FLOAT);
    if ($value === false || $value < $minimum || $value > $maximum) {
        throw new ValidationError($key, "$label is invalid.");
    }

    return round((float) $value, 2);
}

function allowedValue(array $data, string $key, array $allowedValues, string $label): string
{
    $value = (string) ($data[$key] ?? '');
    if (!in_array($value, $allowedValues, true)) {
        throw new ValidationError($key, "$label is invalid.");
    }

    return $value;
}

function validateEstimates(array $data, string $resource): array
{
    $weight = $data['weight_lb'] ?? null;
    $duration = $data['duration_minutes'] ?? null;
    if ($weight !== null && $weight !== '') {
        $weight = filter_var($weight, FILTER_VALIDATE_FLOAT);
        if ($weight === false || !is_finite((float) $weight) || $weight <= 0 || $weight > 10000) throw new ValidationError('weight_lb', 'Enter a valid estimated weight.');
    } else $weight = null;
    if ($resource === 'help' && $duration !== null && $duration !== '') {
        $duration = filter_var($duration, FILTER_VALIDATE_INT);
        if ($duration === false || $duration < 1 || $duration > 10080) throw new ValidationError('duration_minutes', 'Enter a valid estimated time.');
    } else $duration = null;
    return ['weight_lb' => $weight, 'duration_minutes' => $duration];
}

function validatedPhotos(array $data): array
{
    $photos = $data['photos'] ?? [];
    if (!is_array($photos) || count($photos) > MAX_PHOTOS) {
        throw new ValidationError('photos', 'Add no more than four photos.');
    }

    foreach ($photos as $photo) {
        $isSupportedPhoto = is_string($photo)
            && strlen($photo) <= 1_500_000
            && preg_match('#^(data:image/(jpeg|png|webp);base64,|assets/)#', $photo) === 1;
        if (!$isSupportedPhoto) {
            throw new ValidationError('photos', 'A photo is invalid or too large.');
        }
        if (str_starts_with($photo, 'data:')) {
            validateImage($photo, 'photos');
        }
    }

    return array_values($photos);
}

function validateImage(string $image, string $field): string
{
    if (strlen($image) > 1_500_000 || !preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $image, $matches)) {
        throw new ValidationError($field, 'Use a JPEG, PNG, or WebP image up to 1 MB.');
    }
    $bytes = base64_decode($matches[2], true);
    $info = $bytes === false ? false : @getimagesizefromstring($bytes);
    if ($info === false || ($info['mime'] ?? '') !== 'image/' . $matches[1] || strlen($bytes) > 1024 * 1024) {
        throw new ValidationError($field, 'The image is invalid or too large.');
    }
    if ($info[0] < MIN_IMAGE_DIMENSION || $info[1] < MIN_IMAGE_DIMENSION) {
        throw new ValidationError($field, 'Images must be at least 200 × 200 pixels.');
    }
    return $image;
}

function validateListing(array $data, ?array $existingListing = null): array
{
    $photos = array_key_exists('photos', $data)
        ? validatedPhotos($data)
        : ($existingListing['photos'] ?? []);
    $category = allowedValue($data, 'category', LISTING_CATEGORIES, 'Category');
    // "Other" needs the seller's own category name; every other category ignores it.
    $categoryDetail = $category === 'Other'
        ? requiredText($data, 'category_detail', 40, 'Category name')
        : '';

    return [
        'name' => requiredText($data, 'name', 80, 'Item name'),
        'description' => requiredText($data, 'description', 800, 'Description'),
        'photos' => $photos,
        'price' => moneyValue($data, 'price', 0, 100000, 'Price'),
        'category' => $category,
        'category_detail' => $categoryDetail,
        'condition' => allowedValue($data, 'condition', LISTING_CONDITIONS, 'Condition'),
        'location' => requiredText($data, 'location', 100, 'Pickup location'),
        'status' => $existingListing['status'] ?? 'available',
    ];
}

function validateHelpPost(array $data, ?array $existingHelpPost = null): array
{
    $date = requiredText($data, 'date', 10, 'Date');
    $time = requiredText($data, 'time', 5, 'Time');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new ValidationError('date', 'Date is invalid.');
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
        throw new ValidationError('time', 'Time is invalid.');
    }

    return [
        'title' => requiredText($data, 'title', 100, 'Title'),
        'photos' => array_key_exists('photos', $data) ? validatedHelpPhotos($data) : ($existingHelpPost['photos'] ?? []),
        'type' => allowedValue($data, 'type', HELP_TYPES, 'Help type'),
        'from_location' => requiredText($data, 'from_location', 120, 'From location'),
        'to_location' => requiredText($data, 'to_location', 120, 'To location'),
        'date' => $date,
        'time' => $time,
        'offer' => moneyValue($data, 'offer', 1, 10000, 'Cash offer'),
        'details' => requiredText($data, 'details', 600, 'Details'),
        'status' => $existingHelpPost['status'] ?? 'open',
    ];
}

function validatedHelpPhotos(array $data): array
{
    $photos = validatedPhotos($data);
    if (count($photos) > 1) {
        throw new ValidationError('photos', 'Add only one item photo.');
    }
    return $photos;
}

function isScuEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && str_ends_with(strtolower($email), SCU_EMAIL_SUFFIX);
}

function normalizedEmail(array $data): string
{
    return strtolower(trim((string) ($data['email'] ?? '')));
}

function validateProfile(array $data): array
{
    return [
        'name' => requiredText($data, 'name', 80, 'Name'),
        'residence' => optionalText($data, 'residence', 100, 'Residence'),
        'bio' => optionalText($data, 'bio', 300, 'Bio'),
    ];
}

function validateRegistration(array $data): array
{
    $email = normalizedEmail($data);
    if (!isScuEmail($email)) {
        throw new ValidationError('email', 'Use your @scu.edu email address.');
    }

    $password = (string) ($data['password'] ?? '');
    if (strlen($password) < MIN_PASSWORD_LENGTH || strlen($password) > MAX_PASSWORD_LENGTH) {
        throw new ValidationError('password', 'Password must be 8 to 72 characters.');
    }

    return [...validateProfile($data), 'email' => $email, 'password' => $password];
}

function validateMessageBody(array $data): string
{
    return requiredText($data, 'body', 1000, 'Message');
}

function validateMeetingLocations(array $data): array
{
    return [
        'pickup_location' => optionalText($data, 'pickup_location', 120, 'Pickup location'),
        'dropoff_location' => optionalText($data, 'dropoff_location', 120, 'Drop-off location'),
    ];
}

function publicUser(array $user): array
{
    return [
        'id' => $user['id'],
        'name' => $user['name'],
        'residence' => $user['residence'] ?? '',
        'bio' => $user['bio'] ?? '',
        'avatar' => $user['avatar'] ?? '',
        'verified' => isset($user['email_verified_at']),
    ];
}

function assertPostOwned(array $post, string $userId): void
{
    if (($post['owner_id'] ?? '') !== $userId) {
        throw new OwnershipError('You can only change your own posts.');
    }
}

function assertCanRespond(array $post, string $userId): void
{
    if (($post['owner_id'] ?? '') === $userId) {
        throw new ValidationError('post_id', 'You cannot respond to your own post.');
    }
    if (($post['status'] ?? '') === 'sold') {
        throw new ConflictError('This listing has already been sold.');
    }
    if (($post['status'] ?? '') === 'closed') {
        throw new ConflictError('This help post is closed.');
    }
}

function assertConversationParticipant(array $conversation, string $userId): void
{
    if (!in_array($userId, [$conversation['owner_id'], $conversation['responder_id']], true)) {
        throw new OwnershipError('You are not part of this conversation.');
    }
}

function assertCanReserveListing(array $listing, string $buyerId, bool $reserved): void
{
    if (($listing['owner_id'] ?? '') === $buyerId) throw new ValidationError('listing_id', 'You cannot reserve your own listing.');
    if (($listing['status'] ?? '') !== 'available') throw new ConflictError('This listing is no longer available.');
    if ($reserved) throw new ConflictError('This listing is already reserved.');
}

function assertCanCompleteReservation(array $reservation, string $userId): void
{
    if (($reservation['seller_id'] ?? '') !== $userId) throw new OwnershipError('Only the seller can complete the transaction.');
    if (($reservation['status'] ?? '') !== 'active') throw new ConflictError('This reservation is no longer active.');
}

function assertCanRateSeller(array $reservation, string $userId): void
{
    if (($reservation['buyer_id'] ?? '') !== $userId) throw new OwnershipError('Only the buyer can rate the seller.');
    if (($reservation['status'] ?? '') !== 'completed') throw new ConflictError('The seller must complete the transaction first.');
}

function findPostIndex(array $posts, string $postId): int
{
    foreach ($posts as $index => $post) {
        if (($post['id'] ?? '') === $postId) {
            return $index;
        }
    }

    return -1;
}

function findRecord(array $records, string $recordId): ?array
{
    $recordIndex = findPostIndex($records, $recordId);

    return $recordIndex < 0 ? null : $records[$recordIndex];
}
