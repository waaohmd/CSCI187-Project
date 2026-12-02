<?php
declare(strict_types=1);

namespace CampusMarketplace\Model;

require_once __DIR__ . '/PostModel.php';

use CampusMarketplace\Domain\ConflictError;
use CampusMarketplace\Domain\NotFoundError;
use CampusMarketplace\Domain\OwnershipError;
use CampusMarketplace\Domain\ValidationError;
use PDO;
use PDOException;
use function CampusMarketplace\Persistence\execute;
use function CampusMarketplace\Persistence\fetchAll;
use function CampusMarketplace\Persistence\fetchOne;
use function CampusMarketplace\Persistence\inTransaction;
use function CampusMarketplace\Persistence\insertRow;
use function CampusMarketplace\Persistence\isUniqueViolation;
use function CampusMarketplace\Persistence\newId;
use function CampusMarketplace\Persistence\openDatabase;
use function CampusMarketplace\Persistence\timestamp;

function reservationForParticipant(PDO $database, string $reservationId, string $userId): array
{
    $reservation = fetchOne($database, 'SELECT * FROM reservations WHERE id = ?', [$reservationId]);
    if ($reservation === null) throw new NotFoundError('Reservation not found.');
    if (!in_array($userId, [$reservation['buyer_id'], $reservation['seller_id']], true)) throw new OwnershipError('You are not part of this reservation.');
    return $reservation;
}

function listReservations(string $databaseFile, string $userId): array
{
    return fetchAll(openDatabase($databaseFile), 'SELECT r.*, buyer.name AS buyer_name, seller.name AS seller_name, sr.stars AS seller_rating FROM reservations r JOIN users buyer ON buyer.id = r.buyer_id JOIN users seller ON seller.id = r.seller_id LEFT JOIN seller_ratings sr ON sr.reservation_id = r.id WHERE r.buyer_id = ? OR r.seller_id = ? ORDER BY r.created_at DESC, r.id DESC', [$userId, $userId]);
}

function reserveListing(string $databaseFile, string $buyerId, string $listingId): array
{
    $database = openDatabase($databaseFile);
    try {
        $reservationId = inTransaction($database, function () use ($database, $buyerId, $listingId): string {
            $listing = fetchOne($database, 'SELECT * FROM listings WHERE id = ?', [$listingId]);
            if ($listing === null) throw new NotFoundError('Listing not found.');
            if ($listing['owner_id'] === $buyerId) throw new ValidationError('listing_id', 'You cannot reserve your own listing.');
            // Lock the listing before checking status and competing reservations.
            $locked = execute($database, "UPDATE listings SET status = status WHERE id = ? AND status = 'available'", [$listingId]);
            if ($locked !== 1) throw new ConflictError('This listing is no longer available.');
            if (fetchOne($database, "SELECT id FROM reservations WHERE listing_id = ? AND status = 'active'", [$listingId])) throw new ConflictError('This listing is already reserved.');
            $id = newId('rsv_');
            $now = timestamp();
            insertRow($database, 'reservations', ['id' => $id, 'listing_id' => $listingId, 'listing_name' => $listing['name'], 'seller_id' => $listing['owner_id'], 'buyer_id' => $buyerId, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            return $id;
        });
    } catch (PDOException $error) {
        if (isUniqueViolation($error)) throw new ConflictError('This listing is already reserved.');
        throw $error;
    }
    return reservationForParticipant($database, $reservationId, $buyerId);
}

function cancelReservation(string $databaseFile, string $userId, string $reservationId): array
{
    $database = openDatabase($databaseFile);
    reservationForParticipant($database, $reservationId, $userId);
    $changed = execute($database, "UPDATE reservations SET status = 'cancelled', updated_at = ? WHERE id = ? AND status = 'active'", [timestamp(), $reservationId]);
    if ($changed !== 1) throw new ConflictError('This reservation is no longer active.');
    return reservationForParticipant($database, $reservationId, $userId);
}

function completeReservation(string $databaseFile, string $sellerId, string $reservationId): array
{
    $database = openDatabase($databaseFile);
    inTransaction($database, function () use ($database, $sellerId, $reservationId): void {
        $reservation = reservationForParticipant($database, $reservationId, $sellerId);
        if ($reservation['seller_id'] !== $sellerId) throw new OwnershipError('Only the seller can complete the transaction.');
        $listingId = $reservation['listing_id'];
        if ($listingId === null || execute($database, "UPDATE listings SET status = status WHERE id = ? AND status = 'available'", [$listingId]) !== 1) throw new ConflictError('The listing is no longer available.');
        if (execute($database, "UPDATE reservations SET status = 'completed', updated_at = ? WHERE id = ? AND status = 'active'", [timestamp(), $reservationId]) !== 1) throw new ConflictError('This reservation is no longer active.');
        if (execute($database, "UPDATE listings SET status = 'sold', updated_at = ? WHERE id = ? AND status = 'available'", [timestamp(), $listingId]) !== 1) throw new ConflictError('The listing is no longer available.');
    });
    return reservationForParticipant($database, $reservationId, $sellerId);
}

function rateSeller(string $databaseFile, string $buyerId, string $reservationId, array $data): array
{
    $database = openDatabase($databaseFile);
    $reservation = reservationForParticipant($database, $reservationId, $buyerId);
    if ($reservation['buyer_id'] !== $buyerId) throw new OwnershipError('Only the buyer can rate the seller.');
    if ($reservation['status'] !== 'completed') throw new ConflictError('The seller must complete the transaction first.');
    $stars = filter_var($data['stars'] ?? null, FILTER_VALIDATE_INT);
    if ($stars === false || $stars < 1 || $stars > 5) throw new ValidationError('stars', 'Choose one to five stars.');
    try {
        insertRow($database, 'seller_ratings', ['reservation_id' => $reservationId, 'seller_id' => $reservation['seller_id'], 'buyer_id' => $buyerId, 'stars' => $stars, 'created_at' => timestamp()]);
    } catch (PDOException $error) {
        if (isUniqueViolation($error)) throw new ConflictError('You have already rated this seller for this transaction.');
        throw $error;
    }
    return reservationForParticipant($database, $reservationId, $buyerId);
}
