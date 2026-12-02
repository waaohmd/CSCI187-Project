<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Domain.php';
require_once __DIR__ . '/php_test_helpers.php';

use CampusMarketplace\Domain\ConflictError;
use CampusMarketplace\Domain\OwnershipError;
use CampusMarketplace\Domain\ValidationError;
use function CampusMarketplace\Domain\assertCanCompleteReservation;
use function CampusMarketplace\Domain\assertCanRateSeller;
use function CampusMarketplace\Domain\assertCanReserveListing;

$listing = ['owner_id' => 'seller', 'status' => 'available'];
assertCanReserveListing($listing, 'buyer', false);
expectException(fn () => assertCanReserveListing($listing, 'seller', false), ValidationError::class, 'A seller cannot reserve their own listing');
expectException(fn () => assertCanReserveListing($listing, 'buyer', true), ConflictError::class, 'A reserved item cannot be reserved again');
expectException(fn () => assertCanReserveListing([...$listing, 'status' => 'sold'], 'buyer', false), ConflictError::class, 'A sold item cannot be reserved');

$reservation = ['seller_id' => 'seller', 'buyer_id' => 'buyer', 'status' => 'active'];
assertCanCompleteReservation($reservation, 'seller');
expectException(fn () => assertCanCompleteReservation($reservation, 'buyer'), OwnershipError::class, 'Only the seller completes a transaction');
expectException(fn () => assertCanCompleteReservation([...$reservation, 'status' => 'cancelled'], 'seller'), ConflictError::class, 'A cancelled reservation cannot be completed');
expectException(fn () => assertCanRateSeller($reservation, 'buyer'), ConflictError::class, 'A buyer cannot rate before completion');
$completed = [...$reservation, 'status' => 'completed'];
assertCanRateSeller($completed, 'buyer');
expectException(fn () => assertCanRateSeller($completed, 'seller'), OwnershipError::class, 'Only the buyer can rate the seller');
echo "Reservation rules unit tests passed.\n";
