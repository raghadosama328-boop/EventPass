<?php

// JSON Response
header('Content-Type: application/json; charset=utf-8');

// Secure Session Configuration
$isSecure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isSecure,
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

// CSRF token is tied to the current session and sent with every JSON response.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Include Required Classes
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Event.php';
require_once __DIR__ . '/../classes/Registration.php';

// JSON Output Function
function out($data, $status = 200)
{
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['csrf_token'])) {
        $data['csrf_token'] = $_SESSION['csrf_token'];
    }

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

// Read JSON Request Body
function body()
{
    $raw = file_get_contents('php://input');

    if (empty($raw)) {
        return [];
    }

    $data = json_decode($raw, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        out([
            'success' => false,
            'message' => 'Invalid request data.'
        ], 400);
    }

    return $data;
}

try {

    // Database Connection
    $db = (new Database())->connect();

    // Initialize Classes
    $auth = new Auth($db);
    $users = new User($db);
    $events = new Event($db);
    $regs = new Registration($db);

    // Get Action and Request Data
    $action = $_GET['action'] ?? '';
    $data = body();

    // Require a valid CSRF token for every state-changing request.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submittedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!$submittedToken || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
            out([
                'success' => false,
                'message' => 'Your session security token is invalid. Refresh the page and try again.'
            ], 403);
        }
    }

    // Current Logged-in User
    $user = $auth->currentUser();

    // Authentication Check
    $login = function () use ($user) {

        if (!$user) {
            out([
                'success' => false,
                'message' => 'Please log in.'
            ], 401);
        }

        return $user;
    };

    // Admin Authorization Check
    $admin = function () use ($user, $login) {

        $current = $login();

        if ($current['role'] !== 'admin') {
            out([
                'success' => false,
                'message' => 'Admin access only.'
            ], 403);
        }

        return $current;
    };

    // Handle API Actions
    switch ($action) {

        // REGISTER
        case 'register':

            $name = trim($data['name'] ?? '');
            $email = trim($data['email'] ?? '');
            $password = $data['password'] ?? '';

            if ($name === '' || $email === '' || $password === '') {
                out([
                    'success' => false,
                    'message' => 'All fields are required.'
                ], 400);
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                out([
                    'success' => false,
                    'message' => 'Invalid email address.'
                ], 400);
            }

            $result = $auth->register($name, $email, $password);

            out([
                'success' => true,
                'user' => $result
            ]);

        // LOGIN
        case 'login':

            $email = trim($data['email'] ?? '');
            $password = $data['password'] ?? '';

            if ($email === '' || $password === '') {
                out([
                    'success' => false,
                    'message' => 'Email and password are required.'
                ], 400);
            }

            $result = $auth->login($email, $password);

            out([
                'success' => true,
                'user' => $result
            ]);

        // CURRENT USER
        case 'me':

            out([
                'success' => true,
                'user' => $user
            ]);

        // LOGOUT
        case 'logout':

            $auth->logout();

            out([
                'success' => true
            ]);

        // ALL EVENTS
        case 'events':

            $login();

            out([
                'success' => true,
                'events' => $events->all(
                    trim($_GET['search'] ?? ''),
                    trim($_GET['category'] ?? ''),
                    $_GET['date'] ?? ''
                )
            ]);

        // USER DASHBOARD
        case 'dashboard':

            $current = $login();

            out([
                'success' => true,
                'dashboard' => $regs->dashboard(
                    (int) $current['user_id']
                )
            ]);

        // USER PASSES
        case 'passes':

            $current = $login();

            out([
                'success' => true,
                'passes' => $regs->passes(
                    (int) $current['user_id']
                )
            ]);

        // REGISTER FOR EVENT
        case 'event_register':

            $current = $login();

            $eventId = (int) ($data['event_id'] ?? 0);

            if ($eventId <= 0) {
                out([
                    'success' => false,
                    'message' => 'Invalid event ID.'
                ], 400);
            }

            $code = $regs->register(
                (int) $current['user_id'],
                $eventId
            );

            out([
                'success' => true,
                'pass_code' => $code
            ]);

        // CANCEL REGISTRATION
        case 'cancel':

            $current = $login();

            $registrationId = (int) (
                $data['registration_id'] ?? 0
            );

            if ($registrationId <= 0) {
                out([
                    'success' => false,
                    'message' => 'Invalid registration ID.'
                ], 400);
            }

            $regs->cancel(
                (int) $current['user_id'],
                $registrationId
            );

            out([
                'success' => true
            ]);

        // UPDATE PROFILE
        case 'profile':

            $current = $login();

            $users->updateProfile(
                (int) $current['user_id'],
                trim($data['name'] ?? ''),
                $data['password'] ?? ''
            );

            out([
                'success' => true
            ]);

        // ADMIN EVENTS
        case 'admin_events':

            $admin();

            out([
                'success' => true,
                'events' => $events->all()
            ]);

        // SAVE EVENT
        case 'save_event':

            $admin();

            $events->save($data);

            out([
                'success' => true
            ]);

        // DELETE EVENT
        case 'delete_event':

            $admin();

            $eventId = (int) ($data['event_id'] ?? 0);

            if ($eventId <= 0) {
                out([
                    'success' => false,
                    'message' => 'Invalid event ID.'
                ], 400);
            }

            $events->delete($eventId);

            out([
                'success' => true
            ]);

        // CHECK-IN
        case 'checkin':

            $admin();

            $code = trim($data['pass_code'] ?? '');

            if ($code === '') {
                out([
                    'success' => false,
                    'message' => 'Pass code is required.'
                ], 400);
            }

            $regs->checkin($code);

            out([
                'success' => true
            ]);

        // ADMIN USERS
        case 'admin_users':

            $admin();

            out([
                'success' => true,
                'users' => $users->all(),
                'stats' => $events->stats()
            ]);

        // UPDATE USER
        case 'update_user':

            $adminUser = $admin();

            $userId = (int) ($data['user_id'] ?? 0);

            if ($userId <= 0) {
                out([
                    'success' => false,
                    'message' => 'Invalid user ID.'
                ], 400);
            }

            if ($userId === (int)$adminUser['user_id']) {
                out([
                    'success' => false,
                    'message' => 'You cannot change your own administrator role or status.'
                ], 400);
            }

            $users->update(
                $userId,
                $data['field'] ?? '',
                $data['value'] ?? ''
            );

            out([
                'success' => true
            ]);

        // DELETE USER
        case 'delete_user':

            $adminUser = $admin();

            $userId = (int) ($data['user_id'] ?? 0);

            if ($userId <= 0) {
                out([
                    'success' => false,
                    'message' => 'Invalid user ID.'
                ], 400);
            }

            if ($userId === (int)$adminUser['user_id']) {
                out([
                    'success' => false,
                    'message' => 'You cannot delete your own administrator account.'
                ], 400);
            }

            $users->delete($userId);

            out([
                'success' => true
            ]);

        // UNKNOWN ACTION
        default:

            out([
                'success' => false,
                'message' => 'Unknown action.'
            ], 404);
    }

} catch (InvalidArgumentException $e) {

    out([
        'success' => false,
        'message' => $e->getMessage()
    ], 400);

} catch (Exception $e) {

    out([
        'success' => false,
        'message' => $e->getMessage()
    ], 400);

} catch (Throwable $e) {

    error_log($e->getMessage());

    out([
        'success' => false,
        'message' => 'An internal server error occurred.'
    ], 500);
}
