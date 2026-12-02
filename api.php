<?php
declare(strict_types=1);

require_once __DIR__ . '/src/PostModel.php';
require_once __DIR__ . '/src/UserModel.php';
require_once __DIR__ . '/src/ConversationModel.php';
require_once __DIR__ . '/src/EmailVerification.php';
require_once __DIR__ . '/src/ReservationModel.php';

use CampusMarketplace\Domain\AuthenticationError;
use CampusMarketplace\Domain\ConflictError;
use CampusMarketplace\Domain\NotFoundError;
use CampusMarketplace\Domain\OwnershipError;
use CampusMarketplace\Domain\ValidationError;
use function CampusMarketplace\Model\authenticateUser;
use function CampusMarketplace\Model\closeHelpPost;
use function CampusMarketplace\Model\createPost;
use function CampusMarketplace\Model\findAccount;
use function CampusMarketplace\Model\getConversation;
use function CampusMarketplace\Model\getPublicProfile;
use function CampusMarketplace\Model\isKnownResource;
use function CampusMarketplace\Model\listConversations;
use function CampusMarketplace\Model\listPosts;
use function CampusMarketplace\Model\registerUser;
use function CampusMarketplace\Model\rateMover;
use function CampusMarketplace\Model\listReservations;
use function CampusMarketplace\Model\reserveListing;
use function CampusMarketplace\Model\cancelReservation;
use function CampusMarketplace\Model\completeReservation;
use function CampusMarketplace\Model\rateSeller;
use function CampusMarketplace\Model\removePost;
use function CampusMarketplace\Model\respondToPost;
use function CampusMarketplace\Model\sellListing;
use function CampusMarketplace\Model\sendAccountVerification;
use function CampusMarketplace\Model\sendMessage;
use function CampusMarketplace\Model\updateMeetingLocations;
use function CampusMarketplace\Model\updatePost;
use function CampusMarketplace\Model\updateProfile;
use function CampusMarketplace\Persistence\openDatabase;

const DATABASE_FILE = '';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function requestBody(): array
{
    $rawBody = file_get_contents('php://input');
    $data = json_decode($rawBody ?: '{}', true);
    if (!is_array($data)) {
        respond(400, ['error' => 'Request body must be valid JSON.']);
    }

    return $data;
}

function signedInUserId(): string
{
    $userId = (string) ($_SESSION['user_id'] ?? '');
    if ($userId === '') {
        throw new AuthenticationError('Sign in to continue.');
    }

    return $userId;
}

function startSession(array $account): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $account['id'];
    session_write_close();
}

function routeAuth(string $method, string $action): never
{
    if ($method === 'GET') {
        $userId = (string) ($_SESSION['user_id'] ?? '');
        respond(200, ['data' => $userId === '' ? null : findAccount(DATABASE_FILE, $userId)]);
    }
    if ($method !== 'POST') {
        respond(405, ['error' => 'Method not allowed.']);
    }
    if ($action === 'register') {
        $account = registerUser(DATABASE_FILE, requestBody());
        startSession($account);
        $account['verification_email'] = sendAccountVerification(openDatabase(DATABASE_FILE), $account);
        respond(201, ['data' => $account]);
    }
    if ($action === 'login') {
        $account = authenticateUser(DATABASE_FILE, requestBody());
        startSession($account);
        $account['verification_email'] = sendAccountVerification(openDatabase(DATABASE_FILE), $account);
        respond(200, ['data' => $account]);
    }
    if ($action === 'resend-verification') {
        $account = findAccount(DATABASE_FILE, signedInUserId());
        $account['verification_email'] = sendAccountVerification(openDatabase(DATABASE_FILE), $account);
        respond(200, ['data' => $account]);
    }
    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        respond(200, ['data' => null]);
    }
    respond(404, ['error' => 'Unknown action.']);
}

function routeProfile(string $method, string $userId): never
{
    if ($method === 'GET') {
        respond(200, ['data' => getPublicProfile(DATABASE_FILE, $userId)]);
    }
    if ($method === 'PUT') {
        respond(200, ['data' => updateProfile(DATABASE_FILE, signedInUserId(), requestBody())]);
    }
    respond(405, ['error' => 'Method not allowed.']);
}

function routeConversations(string $method, string $conversationId, string $action): never
{
    $userId = signedInUserId();
    if ($method === 'GET' && $conversationId === '') {
        respond(200, ['data' => listConversations(DATABASE_FILE, $userId)]);
    }
    if ($method === 'GET') {
        respond(200, ['data' => getConversation(DATABASE_FILE, $userId, $conversationId)]);
    }
    if ($method === 'POST' && $conversationId === '') {
        respond(201, ['data' => respondToPost(DATABASE_FILE, $userId, requestBody())]);
    }
    if ($method === 'POST' && $action === 'message') {
        respond(201, ['data' => sendMessage(DATABASE_FILE, $userId, $conversationId, requestBody())]);
    }
    if ($method === 'POST' && $action === 'rate') {
        respond(201, ['data' => rateMover(DATABASE_FILE, $userId, $conversationId, requestBody())]);
    }
    if ($method === 'PUT' && $conversationId !== '') {
        respond(200, ['data' => updateMeetingLocations(DATABASE_FILE, $userId, $conversationId, requestBody())]);
    }
    respond(405, ['error' => 'Method not allowed.']);
}

function routePosts(string $method, string $resource, string $postId, string $action): never
{
    if ($method === 'GET') {
        respond(200, ['data' => listPosts(DATABASE_FILE, $resource)]);
    }
    if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
        respond(405, ['error' => 'Method not allowed.']);
    }

    $userId = signedInUserId();
    if ($method === 'POST' && $postId !== '' && $resource === 'listings' && $action === 'sell') {
        respond(200, ['data' => sellListing(DATABASE_FILE, $userId, $postId)]);
    }
    if ($method === 'POST' && $postId !== '' && $resource === 'help' && $action === 'close') {
        respond(200, ['data' => closeHelpPost(DATABASE_FILE, $userId, $postId)]);
    }
    if ($method === 'POST') {
        respond(201, ['data' => createPost(DATABASE_FILE, $resource, $userId, requestBody())]);
    }
    if ($postId === '') {
        respond(400, ['error' => 'A post ID is required.']);
    }
    if ($method === 'PUT') {
        respond(200, ['data' => updatePost(DATABASE_FILE, $resource, $userId, $postId, requestBody())]);
    }
    respond(200, ['data' => removePost(DATABASE_FILE, $resource, $userId, $postId)]);
}

function routeReservations(string $method, string $id, string $action): never
{
    $userId = signedInUserId();
    if ($method === 'GET' && $id === '') respond(200, ['data' => listReservations(DATABASE_FILE, $userId)]);
    if ($method === 'POST' && $id === '' && $action === '') {
        $data = requestBody();
        respond(201, ['data' => reserveListing(DATABASE_FILE, $userId, (string) ($data['listing_id'] ?? ''))]);
    }
    if ($method === 'POST' && $id !== '' && $action === 'cancel') respond(200, ['data' => cancelReservation(DATABASE_FILE, $userId, $id)]);
    if ($method === 'POST' && $id !== '' && $action === 'complete') respond(200, ['data' => completeReservation(DATABASE_FILE, $userId, $id)]);
    if ($method === 'POST' && $id !== '' && $action === 'rate') respond(201, ['data' => rateSeller(DATABASE_FILE, $userId, $id, requestBody())]);
    respond(405, ['error' => 'Method not allowed.']);
}

function routeRequest(string $method, string $resource, string $recordId, string $action): never
{
    if ($resource === 'auth') {
        routeAuth($method, $action);
    }
    if ($resource === 'profile') {
        routeProfile($method, $recordId);
    }
    if ($resource === 'conversations') {
        routeConversations($method, $recordId, $action);
    }
    if ($resource === 'reservations') routeReservations($method, $recordId, $action);
    if (isKnownResource($resource)) {
        routePosts($method, $resource, $recordId, $action);
    }
    respond(404, ['error' => 'Unknown resource.']);
}

session_set_cookie_params([
    'path' => '/',
    'httponly' => true,
    'secure' => getenv('MARKETPLACE_SECURE_COOKIES') === '1',
    'samesite' => 'Strict',
]);
session_start();

try {
    if (!getenv('MARKETPLACE_POSTGRES_DSN')) {
        respond(503, ['error' => 'The marketplace database is not configured.']);
    }
    openDatabase(DATABASE_FILE);
    routeRequest(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        (string) ($_GET['resource'] ?? ''),
        trim((string) ($_GET['id'] ?? '')),
        trim((string) ($_GET['action'] ?? ''))
    );
} catch (ValidationError $error) {
    respond(422, ['error' => $error->getMessage(), 'field' => $error->field]);
} catch (AuthenticationError $error) {
    respond(401, ['error' => $error->getMessage()]);
} catch (OwnershipError $error) {
    respond(403, ['error' => $error->getMessage()]);
} catch (NotFoundError $error) {
    respond(404, ['error' => $error->getMessage()]);
} catch (ConflictError $error) {
    respond(409, ['error' => $error->getMessage()]);
} catch (PDOException $error) {
    error_log($error->getMessage());
    respond(500, ['error' => 'The database could not complete the request.']);
} catch (\RuntimeException $error) {
    respond(500, ['error' => $error->getMessage()]);
}
