<?php
/**
 * verify_secure.php - Verificação de Sessão em Tempo Real
 * Usado pelo JavaScript para validar continuamente a sessão
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once 'security.php';

// Parâmetros
$user_id = $_GET['u'] ?? '';
$token = $_GET['t'] ?? '';

if (!$user_id || !$token) {
    echo json_encode(['status' => 'error', 'message' => 'Missing params']);
    exit;
}

$sec = new SecurityManager($user_id);
$current_ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

// 1. Verifica banimento
if ($sec->isBanned()) {
    echo json_encode(['status' => 'die', 'reason' => 'banned']);
    exit;
}

// 2. Verifica se sessão foi comprometida (compartilhamento)
if (method_exists($sec, 'isSessionCompromised')) {
    if ($sec->isSessionCompromised($token)) {
        echo json_encode(['status' => 'die', 'reason' => 'session_compromised']);
        exit;
    }
}

// 3. Verifica autenticação (2h) e IP
$authCheck = $sec->checkAuth($current_ip);

if ($authCheck === false) {
    echo json_encode(['status' => 'die', 'reason' => 'auth_expired']);
    exit;
}

if ($authCheck === 'IP_CHANGED') {
    echo json_encode(['status' => 'die', 'reason' => 'ip_changed']);
    exit;
}

if ($authCheck === 'BANNED') {
    echo json_encode(['status' => 'die', 'reason' => 'banned']);
    exit;
}

// 4. Verifica sessão de vídeo (token)
$file = __DIR__ . '/sessions/' . preg_replace('/[^0-9]/', '', $user_id) . '.json';

if (file_exists($file)) {
    $data = json_decode(file_get_contents($file), true);
    
    // Verifica se está comprometida
    if (isset($data['compromised']) && $data['compromised'] === true) {
        echo json_encode(['status' => 'die', 'reason' => 'session_shared']);
        exit;
    }
    
    // Verifica se token bate
    if (isset($data['session_token']) && $data['session_token'] === $token) {
        echo json_encode([
            'status' => 'ok',
            'auth_remaining' => method_exists($sec, 'getAuthTimeRemaining') ? $sec->getAuthTimeRemaining() : 7200
        ]);
    } else {
        echo json_encode(['status' => 'die', 'reason' => 'token_mismatch']);
    }
} else {
    echo json_encode(['status' => 'die', 'reason' => 'no_session']);
}
