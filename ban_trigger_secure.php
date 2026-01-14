<?php
/**
 * ban_trigger_secure.php - Sistema de Banimento Automático
 * Recebe triggers do JavaScript quando detecta tentativas de burla
 */

header('Content-Type: application/json');
header('Connection: close');

require_once 'security.php';

// CONFIGURAÇÃO: Tempo de banimento em segundos
$BAN_DURATION_SECONDS = 600; // 10 minutos (ajuste conforme necessário)

// Captura parâmetros
$u = $_POST['u'] ?? $_GET['u'] ?? '';
$r = $_POST['r'] ?? $_GET['r'] ?? 'JS Trigger';

if (empty($u)) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing user_id']);
    exit;
}

// Responde IMEDIATAMENTE ao cliente
echo json_encode(['status' => 'banned', 'duration' => $BAN_DURATION_SECONDS]);

// Fecha conexão (cliente não espera processamento)
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}

// Aplica ban em background
try {
    $sec = new SecurityManager($u);
    $sec->applyBan($BAN_DURATION_SECONDS, $r);
    
    // Log adicional
    $logFile = __DIR__ . '/logs/security_bans.log';
    if (!is_dir(__DIR__ . '/logs')) {
        mkdir(__DIR__ . '/logs', 0777, true);
    }
    
    $logEntry = sprintf(
        "[%s] User %s banned for %d seconds. Reason: %s | IP: %s\n",
        date('Y-m-d H:i:s'),
        $u,
        $BAN_DURATION_SECONDS,
        $r,
        $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    );
    
    file_put_contents($logFile, $logEntry, FILE_APPEND);
    
} catch (Exception $e) {
    error_log("Ban Error: " . $e->getMessage());
}
