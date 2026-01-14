<?php
/**
 * proxy_hls_secure.php - Proxy HLS com Proteções Anti-Burla
 * Sistema completo de validação e segurança
 */

// 1. LIMPEZA DE BUFFER
while (ob_get_level()) ob_end_clean();

// 2. OTIMIZAÇÕES
ignore_user_abort(true);
set_time_limit(0);
@ini_set('zlib.output_compression', 'Off');
@ini_set('implicit_flush', 1);
@ini_set('output_buffering', 'Off');
@gc_disable();

require_once 'config.php';
require_once 'database.php';
require_once 'security.php';

// ==============================================
// 📋 CAPTURA DE PARÂMETROS
// ==============================================
$action = $_GET['action'] ?? '';
$contentId = $_GET['id'] ?? '';
$userId = $_GET['u'] ?? '';
$sessionToken = $_GET['t'] ?? '';

// ==============================================
// 🛡️ VALIDAÇÕES DE SEGURANÇA
// ==============================================

// 1. Verifica parâmetros básicos
if (empty($action) || empty($contentId)) {
    http_response_code(400);
    exit;
}

// 2. Verifica autenticação
if (empty($userId) || empty($sessionToken)) {
    http_response_code(401);
    exit;
}

// 3. Sistema de segurança
$sec = new SecurityManager($userId);
$current_ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

// 4. Verifica banimento (prioridade máxima)
if ($sec->isBanned()) {
    http_response_code(403);
    exit;
}

// 5. Valida sessão de vídeo
$session = $sec->validateSession($sessionToken);
if (!$session || $session === 'SHARED_IP') {
    http_response_code(403);
    exit;
}

// 6. CRÍTICO: Verifica se sessão foi autenticada
if (!isset($session['session_auth_verified']) || $session['session_auth_verified'] !== true) {
    http_response_code(403);
    exit;
}

// 7. Verifica autenticação global (2h) e IP
$authCheck = $sec->checkAuth($current_ip);
if ($authCheck === false) {
    http_response_code(401);
    exit;
}

if ($authCheck === 'IP_CHANGED') {
    http_response_code(401);
    exit;
}

if ($authCheck === 'BANNED') {
    http_response_code(403);
    exit;
}

// 8. Rate Limiting (anti-abuso)
$rate_limit_file = __DIR__ . '/rate_limits.json';
$ip = $current_ip;
$max_requests = 100;
$time_window = 60;

if (file_exists($rate_limit_file)) {
    $rates = json_decode(file_get_contents($rate_limit_file), true) ?: [];
} else {
    $rates = [];
}

$now = time();
$rates[$ip] = array_filter($rates[$ip] ?? [], fn($t) => ($now - $t) < $time_window);

if (count($rates[$ip]) >= $max_requests) {
    http_response_code(429);
    exit;
}

$rates[$ip][] = $now;
file_put_contents($rate_limit_file, json_encode($rates));

// 9. User-Agent validation (anti-bot)
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$bot_patterns = ['bot', 'spider', 'crawler', 'scraper', 'curl', 'wget', 'python', 'java'];

foreach ($bot_patterns as $pattern) {
    if (stripos($user_agent, $pattern) !== false) {
        // Aplica ban automático
        $sec->applyBan(3600, "Bot detectado: $pattern");
        http_response_code(403);
        exit;
    }
}

// ==============================================
// 🎬 BUSCA URL REAL DO CONTEÚDO
// ==============================================
$realUrl = '';

if ($action === 'movie') {
    // Busca URL do filme
    $stmt = $pdo->prepare("SELECT stream_url FROM cached_movies WHERE stream_id = ? LIMIT 1");
    $stmt->execute([$contentId]);
    $movie = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($movie) {
        $realUrl = $movie['stream_url'];
    }
} 
elseif ($action === 'episode') {
    // Busca URL do episódio
    $stmt = $pdo->prepare("SELECT stream_url FROM cached_episodes WHERE stream_id = ? LIMIT 1");
    $stmt->execute([$contentId]);
    $episode = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($episode) {
        $realUrl = $episode['stream_url'];
    }
}

// Valida URL
if (empty($realUrl)) {
    http_response_code(404);
    exit;
}

// ==============================================
// 🌐 HEADERS DE RESPOSTA
// ==============================================
$host = $_SERVER['HTTP_HOST'] ?? 'cine-room.site';

// CORS
header('Access-Control-Allow-Origin: https://' . $host);
header('Access-Control-Allow-Credentials: true');

// Content Type
header('Content-Type: video/mp4');
header('X-Content-Type-Options: nosniff');

// Range Support (para seek no player)
header('Accept-Ranges: bytes');

// Connection
header('Connection: keep-alive');
header('Keep-Alive: timeout=5, max=100');

// Cache Control
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Proxy headers
header('Content-Encoding: identity');
header('X-Accel-Buffering: no');

// Security headers
header('X-Frame-Options: SAMEORIGIN');
header('X-XSS-Protection: 1; mode=block');

// ==============================================
// 📦 PRE-FLIGHT: Pega tamanho do arquivo
// ==============================================
$ch = curl_init($realUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, true);
curl_setopt($ch, CURLOPT_NOBODY, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');

$headers_response = curl_exec($ch);
$content_length = 0;

if (preg_match('/Content-Length:\s*(\d+)/i', $headers_response, $match)) {
    $content_length = (int)$match[1];
}
curl_close($ch);

// ==============================================
// 🎯 GERENCIAMENTO DE RANGE (SEEK)
// ==============================================
$range_start = 0;
$range_end = $content_length > 0 ? $content_length - 1 : 0;
$is_range = false;

if (isset($_SERVER['HTTP_RANGE']) && $content_length > 0) {
    $is_range = true;
    
    if (preg_match('/bytes=(\d+)-(\d*)/', $_SERVER['HTTP_RANGE'], $matches)) {
        $range_start = (int)$matches[1];
        
        if (!empty($matches[2])) {
            $range_end = (int)$matches[2];
        }
    }
    
    header('HTTP/1.1 206 Partial Content');
    header("Content-Range: bytes {$range_start}-{$range_end}/{$content_length}");
    header('Content-Length: ' . ($range_end - $range_start + 1));
} else {
    if ($content_length > 0) {
        header('Content-Length: ' . $content_length);
    }
}

// ==============================================
// 🚀 STREAMING REAL (TUNNEL/PROXY)
// ==============================================
$ch = curl_init($realUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
curl_setopt($ch, CURLOPT_HEADER, false);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
curl_setopt($ch, CURLOPT_BUFFERSIZE, 256 * 1024); // Buffer de 256KB

// Se for Range Request
if ($is_range) {
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Range: bytes={$range_start}-{$range_end}"]);
}

// Write Function: Envia os dados diretamente ao cliente
curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($curl, $data) use ($sec, $userId, $sessionToken) {
    // Verificação periódica durante stream
    static $lastCheck = 0;
    $now = time();
    
    // A cada 5 segundos, verifica se usuário ainda está autorizado
    if (($now - $lastCheck) >= 5) {
        // Verifica se foi banido durante stream
        if ($sec->isBanned()) {
            return 0; // Para o stream
        }
        
        // Verifica se sessão ainda é válida
        $session = $sec->validateSession($sessionToken);
        if (!$session || $session === 'SHARED_IP') {
            return 0; // Para o stream
        }
        
        $lastCheck = $now;
    }
    
    // Envia chunk
    echo $data;
    
    if (ob_get_level() > 0) {
        ob_flush();
    }
    flush();
    
    return strlen($data);
});

// Executa o stream
curl_exec($ch);

// Log de erros
if (curl_errno($ch)) {
    error_log("Stream Error [User: $userId, Content: $contentId]: " . curl_error($ch));
}

curl_close($ch);

// ==============================================
// 🧹 AUTO-LIMPEZA (1% de chance)
// ==============================================
if (rand(1, 100) === 1) {
    $sessionsDir = __DIR__ . '/sessions/';
    if (is_dir($sessionsDir)) {
        $files = glob($sessionsDir . '*.json');
        $currentTime = time();
        $sessionExpiration = 14400; // 4 horas
        
        foreach ($files as $file) {
            $content = @file_get_contents($file);
            if (!$content) continue;
            
            $data = json_decode($content, true);
            if (!$data || !isset($data['created_at'])) continue;
            
            $age = $currentTime - $data['created_at'];
            
            if ($age > $sessionExpiration) {
                @unlink($file);
            }
        }
    }
}

exit;