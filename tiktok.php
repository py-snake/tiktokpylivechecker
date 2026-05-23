<?php
/**
 * TikTok Live Status API
 *
 * Endpoints (?action=...):
 *   status          GET  user=USERNAME                          public, rate limited
 *   list_users      GET  token=MASTER                          watched users + status, used by Python
 *   add_user        GET  user=USERNAME&token=TOKEN             requires user token
 *   remove_user     GET  user=USERNAME&token=TOKEN             requires user token
 *   update_status   GET  user=USERNAME&live=0|1&error=...&token=MASTER   used by Python poller
 *   create_token    GET  token=MASTER                          generates a new user token
 *   delete_token    GET  del_token=TOKEN&token=MASTER
 *   list_tokens     GET  token=MASTER
 */

require_once __DIR__ . '/config.php';

define('DB_FILE',             __DIR__ . '/tiktok_db.json');
define('STALE_THRESHOLD',     120);  // seconds before user status is considered stale
define('HEARTBEAT_THRESHOLD', 60);   // seconds before Python is considered unavailable
define('RATE_LIMIT_MAX',      15);
define('RATE_LIMIT_WINDOW',   30);
define('TOKEN_LENGTH',        32);

header('Content-Type: application/json');

// --- Database helpers (single-file locking, no extra lock file) ---

$_db_handle = null;

function db_load(): array {
    global $_db_handle;
    $_db_handle = fopen(DB_FILE, 'c+');
    flock($_db_handle, LOCK_EX);

    $size = fstat($_db_handle)['size'];
    if (!$size) {
        return ['users' => [], 'tokens' => [], 'rate_limits' => [], 'python' => ['last_seen' => 0]];
    }
    $data = json_decode(fread($_db_handle, $size), true);
    return $data ?: ['users' => [], 'tokens' => [], 'rate_limits' => [], 'python' => ['last_seen' => 0]];
}

function db_save(array $data): void {
    global $_db_handle;
    $json = json_encode($data, JSON_PRETTY_PRINT);
    ftruncate($_db_handle, 0);
    rewind($_db_handle);
    fwrite($_db_handle, $json);
}

function db_unlock(): void {
    global $_db_handle;
    if ($_db_handle) {
        flock($_db_handle, LOCK_UN);
        fclose($_db_handle);
        $_db_handle = null;
    }
}

// always release the lock, even after exit() inside respond()
register_shutdown_function('db_unlock');

// --- Rate limiting ---

function check_rate_limit(array &$db): bool {
    $ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $now = time();

    // remove expired IP entries
    foreach ($db['rate_limits'] as $stored_ip => $entry) {
        if ($now - $entry['window_start'] >= RATE_LIMIT_WINDOW) {
            unset($db['rate_limits'][$stored_ip]);
        }
    }

    if (!isset($db['rate_limits'][$ip])) {
        $db['rate_limits'][$ip] = ['count' => 1, 'window_start' => $now];
        return true;
    }

    $entry = &$db['rate_limits'][$ip];
    if ($now - $entry['window_start'] >= RATE_LIMIT_WINDOW) {
        $entry = ['count' => 1, 'window_start' => $now];
        return true;
    }

    if ($entry['count'] >= RATE_LIMIT_MAX) {
        return false;
    }

    $entry['count']++;
    return true;
}

// --- Token generation ---

function generate_token(): string {
    $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
    $token = '';
    $bytes = random_bytes(TOKEN_LENGTH);
    for ($i = 0; $i < TOKEN_LENGTH; $i++) {
        $token .= $chars[ord($bytes[$i]) % 36];
    }
    return $token;
}

// --- Python heartbeat status ---

function python_status(array $db): array {
    $last_seen = $db['python']['last_seen'] ?? 0;
    $age       = time() - $last_seen;
    return [
        'status'               => $age <= HEARTBEAT_THRESHOLD ? 'available' : 'unavailable',
        'last_seen'            => $last_seen,
        'last_seen_seconds_ago'=> $last_seen === 0 ? null : $age,
    ];
}

// --- Auth ---

function is_master(string $token): bool {
    return hash_equals(MASTER_TOKEN, $token);
}

function is_user_token(array $db, string $token): bool {
    return isset($db['tokens'][$token]);
}

// --- Response helpers ---

function respond(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

function error(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['error' => $msg], JSON_PRETTY_PRINT);
    exit;
}

// =====================================================================
// Routing
// =====================================================================

$action = $_GET['action'] ?? '';
$token  = $_GET['token']  ?? '';

$db = db_load();

// --- status ---
if ($action === 'status') {
    if (!check_rate_limit($db)) {
        db_save($db);
        respond(['live' => false, 'error' => 'Rate limit exceeded'], 429);
    }
    db_save($db);

    $user = strtolower(ltrim(trim($_GET['user'] ?? ''), '@'));
    if ($user === '') error('Missing user parameter');

    if (!isset($db['users'][$user])) {
        respond(['live' => false, 'error' => null]);
    }

    $entry = $db['users'][$user];
    $age   = time() - ($entry['updated_at'] ?? 0);

    if ($age > STALE_THRESHOLD) {
        respond(['live' => false, 'error' => 'Timeout - TikTok API nem valaszol']);
    }

    respond(['live' => (bool)$entry['live'], 'error' => $entry['error'] ?? null]);
}

// --- list_users ---
if ($action === 'list_users') {
    if (!is_master($token) && !is_user_token($db, $token)) error('Unauthorized', 401);

    $users = [];
    foreach ($db['users'] as $name => $entry) {
        $ts = $entry['updated_at'] ?? 0;
        $dt = new DateTime('@' . $ts);
        $dt->setTimezone(new DateTimeZone('Europe/Budapest'));
        $entry['updated_at']         = $ts;
        $entry['updated_at_display'] = $ts === 0 ? 'soha' : $dt->format('YmdHis');
        $users[$name] = $entry;
    }

    respond(['python' => python_status($db), 'users' => (object)$users]);
}

// --- add_user ---
if ($action === 'add_user') {
    if (!is_master($token) && !is_user_token($db, $token)) error('Unauthorized', 401);

    $user = strtolower(ltrim(trim($_GET['user'] ?? ''), '@'));
    if ($user === '') error('Missing user parameter');

    if (!isset($db['users'][$user])) {
        $db['users'][$user] = ['live' => false, 'error' => null, 'updated_at' => 0];
        db_save($db);
    }

    respond(['ok' => true, 'user' => $user]);
}

// --- remove_user ---
if ($action === 'remove_user') {
    if (!is_master($token) && !is_user_token($db, $token)) error('Unauthorized', 401);

    $user = strtolower(ltrim(trim($_GET['user'] ?? ''), '@'));
    if ($user === '') error('Missing user parameter');

    unset($db['users'][$user]);
    db_save($db);

    respond(['ok' => true, 'user' => $user]);
}

// --- update_status (Python használja) ---
if ($action === 'update_status') {
    if (!is_master($token)) error('Unauthorized', 401);

    $user = strtolower(ltrim(trim($_GET['user'] ?? ''), '@'));
    if ($user === '') error('Missing user parameter');

    $live  = filter_var($_GET['live'] ?? '0', FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    $err   = ($_GET['error'] ?? '') !== '' ? $_GET['error'] : null;

    if (!isset($db['users'][$user])) error('User not in watch list', 404);

    $db['users'][$user] = [
        'live'       => (bool)$live,
        'error'      => $err,
        'updated_at' => time(),
    ];
    $db['python']['last_seen'] = time();
    db_save($db);

    respond(['ok' => true]);
}

// --- create_token ---
if ($action === 'create_token') {
    if (!is_master($token)) error('Unauthorized', 401);

    $new_token = generate_token();
    $db['tokens'][$new_token] = ['created_at' => time()];
    db_save($db);

    respond(['ok' => true, 'token' => $new_token]);
}

// --- delete_token ---
if ($action === 'delete_token') {
    if (!is_master($token)) error('Unauthorized', 401);

    $del = trim($_GET['del_token'] ?? '');
    if ($del === '') error('Missing del_token parameter');

    if (!isset($db['tokens'][$del])) error('Token not found', 404);

    unset($db['tokens'][$del]);
    db_save($db);

    respond(['ok' => true]);
}

// --- list_tokens ---
if ($action === 'list_tokens') {
    if (!is_master($token)) error('Unauthorized', 401);
    respond(['tokens' => $db['tokens']]);
}

// --- heartbeat (Python calls this to signal it is alive) ---
if ($action === 'heartbeat') {
    if (!is_master($token)) error('Unauthorized', 401);
    $db['python']['last_seen'] = time();
    db_save($db);
    respond(['ok' => true]);
}

// --- health (public) ---
if ($action === 'health') {
    respond(['python' => python_status($db)]);
}

// --- unknown action ---
error('Unknown action', 404);