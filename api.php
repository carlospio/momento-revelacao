<?php
declare(strict_types=1);

/**
 * API — votos e comentários em MySQL.
 * Copie config.sample.php para config.local.php e preencha (config.local.php não vai para o Git).
 * "Já votou" continua na sessão PHP (cookie), não no banco.
 */

session_start();

header('Content-Type: application/json; charset=utf-8');

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function app_config(): array
{
    $local = __DIR__ . '/config.local.php';
    if (is_file($local)) {
        $c = require $local;
        if (is_array($c) && isset($c['db'])) {
            return $c;
        }
    }
    if (is_file(__DIR__ . '/config.sample.php')) {
        return require __DIR__ . '/config.sample.php';
    }
    json_out(['ok' => false, 'error' => 'missing_config'], 500);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = app_config()['db'];
    $host = (string) $cfg['host'];
    $port = (string) ($cfg['port'] ?? '3306');
    $name = (string) $cfg['name'];
    $charset = (string) ($cfg['charset'] ?? 'utf8mb4');

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $name, $charset);

    $pdo = new PDO($dsn, (string) $cfg['user'], (string) $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS votes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            choice ENUM('boy','girl') NOT NULL,
            created_at INT UNSIGNED NOT NULL,
            KEY idx_choice (choice)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            message VARCHAR(500) NOT NULL,
            created_at INT UNSIGNED NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    return $pdo;
}

function counts(PDO $pdo): array
{
    $boy = 0;
    $girl = 0;
    $stmt = $pdo->query("SELECT choice, COUNT(*) AS c FROM votes GROUP BY choice");
    foreach ($stmt->fetchAll() as $row) {
        if ($row['choice'] === 'boy') {
            $boy = (int) $row['c'];
        }
        if ($row['choice'] === 'girl') {
            $girl = (int) $row['c'];
        }
    }
    return ['boy' => $boy, 'girl' => $girl];
}

/** @return list<array{id:int,name:string,message:string,created_at:int}> */
function fetch_comments(PDO $pdo, int $limit = 80): array
{
    $stmt = $pdo->prepare(
        'SELECT id, name, message, created_at FROM comments ORDER BY id DESC LIMIT :lim'
    );
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'message' => (string) $row['message'],
            'created_at' => (int) $row['created_at'],
        ];
    }
    return $out;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = db();
} catch (Throwable $e) {
    json_out(['ok' => false, 'error' => 'db_connect'], 500);
}

if ($method === 'GET') {
    if (($_GET['action'] ?? '') !== 'stats') {
        json_out(['ok' => false, 'error' => 'bad_request'], 400);
    }
    try {
        json_out([
            'ok' => true,
            'counts' => counts($pdo),
            'alreadyVoted' => !empty($_SESSION['vote_done']),
            'comments' => fetch_comments($pdo),
        ]);
    } catch (Throwable $e) {
        json_out(['ok' => false, 'error' => 'server'], 500);
    }
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}

$raw = file_get_contents('php://input');
$in = json_decode($raw, true);
if (!is_array($in)) {
    json_out(['ok' => false, 'error' => 'json'], 400);
}

$action = $in['action'] ?? '';

if ($action === 'vote') {
    if (!empty($_SESSION['vote_done'])) {
        json_out([
            'ok' => false,
            'error' => 'already_voted',
            'counts' => counts($pdo),
            'alreadyVoted' => true,
        ], 409);
    }

    $choice = $in['choice'] ?? '';
    if (!in_array($choice, ['boy', 'girl'], true)) {
        json_out(['ok' => false, 'error' => 'invalid_choice'], 400);
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO votes (choice, created_at) VALUES (?, ?)');
        $stmt->execute([$choice, time()]);
    } catch (Throwable $e) {
        json_out(['ok' => false, 'error' => 'server'], 500);
    }
    $_SESSION['vote_done'] = true;

    json_out([
        'ok' => true,
        'counts' => counts($pdo),
        'alreadyVoted' => true,
    ]);
}

if ($action === 'comment') {
    $name = trim((string) ($in['name'] ?? ''));
    $message = trim((string) ($in['message'] ?? ''));

    if ($name === '' || mb_strlen($name) > 80) {
        json_out(['ok' => false, 'error' => 'invalid_name'], 400);
    }
    if (mb_strlen($message) > 500) {
        json_out(['ok' => false, 'error' => 'invalid_message'], 400);
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO comments (name, message, created_at) VALUES (?, ?, ?)');
        $stmt->execute([$name, $message, time()]);
    } catch (Throwable $e) {
        json_out(['ok' => false, 'error' => 'server'], 500);
    }

    json_out([
        'ok' => true,
        'comments' => fetch_comments($pdo),
    ]);
}

json_out(['ok' => false, 'error' => 'unknown_action'], 400);
