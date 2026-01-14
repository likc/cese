<?php
/**
 * watch_DEBUG.php - Versão de Debug para Identificar Problemas
 * Use temporariamente para ver onde está o erro
 */

// ATIVA DEBUG
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/watch_debug.log');

echo "<!-- DEBUG 1: Script iniciou -->\n";

require_once 'config.php';
echo "<!-- DEBUG 2: config.php carregado -->\n";

require_once 'database.php';
echo "<!-- DEBUG 3: database.php carregado -->\n";

require_once 'auth.php';
echo "<!-- DEBUG 4: auth.php carregado -->\n";

require_once 'security.php';
echo "<!-- DEBUG 5: security.php carregado -->\n";

// Verifica se está logado ANTES de chamar requireLogin
echo "<!-- DEBUG 6: Verificando login -->\n";
echo "<!-- Session ID: " . session_id() . " -->\n";
echo "<!-- Is Logged In: " . (isLoggedIn() ? 'SIM' : 'NAO') . " -->\n";

if (isset($_SESSION['user_id'])) {
    echo "<!-- User ID na sessão: " . $_SESSION['user_id'] . " -->\n";
} else {
    echo "<!-- PROBLEMA: Não há user_id na sessão! -->\n";
}

// Agora chama requireLogin
requireLogin('login.php');
echo "<!-- DEBUG 7: requireLogin passou -->\n";

$contentType = $_GET['type'] ?? 'movie';
$contentId = $_GET['id'] ?? null;
$contentName = $_GET['name'] ?? 'Conteúdo';

echo "<!-- DEBUG 8: Parâmetros capturados -->\n";
echo "<!-- Type: $contentType, ID: $contentId, Name: $contentName -->\n";

if (!$contentId) {
    echo "<!-- ERRO: contentId está vazio! -->\n";
    die('Conteúdo inválido');
}

$userId = getCurrentUserId();
echo "<!-- DEBUG 9: User ID: $userId -->\n";

if (!$userId) {
    echo "<!-- ERRO: getCurrentUserId() retornou NULL! -->\n";
    die('Erro ao obter ID do usuário');
}

$creditsNeeded = (int)getSetting('credits_per_view', 1);
echo "<!-- DEBUG 10: Créditos necessários: $creditsNeeded -->\n";

// Verifica créditos do usuário
$userCredits = getUserCredits($userId);
echo "<!-- DEBUG 11: Créditos do usuário: $userCredits -->\n";

// Validações de crédito
if (!hasCredits($userId, $creditsNeeded)) {
    echo "<!-- PROBLEMA: Usuário sem créditos suficientes! -->\n";
    echo "<!-- Necessário: $creditsNeeded, Possui: $userCredits -->\n";
    header('Location: index.php?error=no_credits');
    exit;
}

echo "<!-- DEBUG 12: Créditos OK -->\n";

// Sistema de segurança
$sec = new SecurityManager($userId);
$current_ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

echo "<!-- DEBUG 13: SecurityManager criado, IP: $current_ip -->\n";

// 1. Verifica banimento
$banned = $sec->isBanned();
if ($banned) {
    echo "<!-- PROBLEMA: Usuário está BANIDO! -->\n";
    echo "<!-- Info do ban: " . print_r($banned, true) . " -->\n";
    die('❌ Acesso bloqueado. Você foi banido por violar as regras.');
}

echo "<!-- DEBUG 14: Não está banido -->\n";

// 2. Verifica autenticação (2 horas)
$authCheck = $sec->checkAuth($current_ip);
echo "<!-- DEBUG 15: checkAuth retornou: " . (is_array($authCheck) ? 'ARRAY_OK' : $authCheck) . " -->\n";

if ($authCheck === false) {
    echo "<!-- PROBLEMA: Autenticação EXPIROU ou NÃO EXISTE! -->\n";
    header('Location: login.php?error=session_expired');
    exit;
}

if ($authCheck === 'IP_CHANGED') {
    echo "<!-- PROBLEMA: IP mudou! -->\n";
    header('Location: login.php?error=ip_changed');
    exit;
}

echo "<!-- DEBUG 16: Autenticação OK -->\n";

// 3. Cria sessão de vídeo segura
$sessionToken = bin2hex(random_bytes(32));
$videoUrl = "proxy_hls.php?action={$contentType}&id={$contentId}";

echo "<!-- DEBUG 17: Token criado, URL: $videoUrl -->\n";

// Salva sessão
$sessionData = [
    'user_id' => $userId,
    'platform_user_id' => $userId,
    'session_token' => $sessionToken,
    'video_url' => $videoUrl,
    'content_type' => $contentType,
    'content_id' => $contentId,
    'ip' => $current_ip,
    'created_at' => time(),
    'expire_at' => time() + 14400, // 4 horas
    'session_auth_verified' => true
];

$sessionFile = __DIR__ . '/sessions/' . preg_replace('/[^0-9]/', '', $userId) . '.json';
if (!is_dir(__DIR__ . '/sessions')) {
    mkdir(__DIR__ . '/sessions', 0777, true);
    echo "<!-- DEBUG 18: Diretório sessions/ criado -->\n";
}

$saved = file_put_contents($sessionFile, json_encode($sessionData));
if ($saved === false) {
    echo "<!-- ERRO: Não conseguiu salvar arquivo de sessão! -->\n";
    die('Erro ao criar sessão de vídeo');
}

echo "<!-- DEBUG 19: Sessão salva em: $sessionFile -->\n";

// Remove créditos APENAS se conseguiu criar a sessão
$removed = removeCredits($userId, $creditsNeeded, "Assistiu: $contentName");
if (!$removed) {
    echo "<!-- ERRO: Não conseguiu remover créditos! -->\n";
    die('Erro ao processar pagamento.');
}

echo "<!-- DEBUG 20: Créditos removidos -->\n";

logAccess($userId, $contentType, $contentId, $contentName, $creditsNeeded, ['method' => 'secure_proxy']);

echo "<!-- DEBUG 21: Acesso registrado -->\n";

// Configuração para JavaScript
$jsConfig = [
    'u' => $userId,
    't' => $sessionToken,
    'videoUrl' => $videoUrl
];

echo "<!-- DEBUG 22: TUDO OK! Vai renderizar player -->\n";
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($contentName); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            background: #000; 
            color: #fff; 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            overflow-x: hidden;
        }
        
        .debug-info {
            position: fixed;
            top: 0;
            right: 0;
            background: rgba(0,0,0,0.9);
            color: #0f0;
            padding: 20px;
            max-width: 400px;
            max-height: 100vh;
            overflow-y: auto;
            font-family: monospace;
            font-size: 12px;
            z-index: 9999;
            border-left: 3px solid #0f0;
        }
        
        .debug-info h3 {
            color: #0ff;
            margin-bottom: 10px;
        }
        
        .debug-info pre {
            background: #111;
            padding: 5px;
            border-radius: 3px;
            overflow-x: auto;
        }
        
        .header { 
            background: #1a1a1a; 
            padding: 15px 30px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center;
            border-bottom: 2px solid #e50914;
        }
        .header h1 { font-size: 20px; color: #e50914; }
        
        .btn { 
            padding: 10px 20px; 
            background: #e50914; 
            color: white; 
            text-decoration: none; 
            border-radius: 5px; 
            font-weight: 500;
            transition: all 0.3s;
        }
        .btn:hover { background: #f40612; transform: translateY(-2px); }
        
        .player-container { 
            width: 100%; 
            max-width: 1200px; 
            margin: 30px auto; 
            padding: 0 20px; 
        }
        
        .video-wrapper { 
            position: relative; 
            padding-bottom: 56.25%; 
            height: 0; 
            overflow: hidden; 
            background: #000; 
            border-radius: 8px;
            box-shadow: 0 8px 32px rgba(229, 9, 20, 0.3);
        }
        
        .video-wrapper video { 
            position: absolute; 
            top: 0; 
            left: 0; 
            width: 100%; 
            height: 100%;
            border-radius: 8px;
        }
        
        .status { 
            background: #2a2a2a; 
            padding: 10px 15px; 
            border-radius: 5px; 
            font-size: 14px; 
            margin-top: 10px;
            text-align: center;
            transition: all 0.3s;
        }
        .status.loading { color: #fbbf24; border-left: 3px solid #fbbf24; }
        .status.ready { color: #10b981; border-left: 3px solid #10b981; }
        .status.error { color: #ef4444; border-left: 3px solid #ef4444; }
    </style>
</head>
<body>
    
    <!-- DEBUG INFO PANEL -->
    <div class="debug-info">
        <h3>🔍 DEBUG INFO</h3>
        <pre>User ID: <?php echo $userId; ?></pre>
        <pre>Créditos: <?php echo $userCredits; ?> / <?php echo $creditsNeeded; ?></pre>
        <pre>Content ID: <?php echo $contentId; ?></pre>
        <pre>Type: <?php echo $contentType; ?></pre>
        <pre>IP: <?php echo $current_ip; ?></pre>
        <pre>Session Token: <?php echo substr($sessionToken, 0, 16); ?>...</pre>
        <pre>Video URL: <?php echo $videoUrl; ?></pre>
        <pre>Session File: <?php echo basename($sessionFile); ?></pre>
        <pre>Banned: <?php echo $banned ? 'SIM' : 'NAO'; ?></pre>
        <pre>Auth Status: <?php echo is_array($authCheck) ? 'OK' : $authCheck; ?></pre>
        <hr>
        <small>Veja o código-fonte (Ctrl+U) para mais debug info</small>
    </div>
    
    <div class="header">
        <h1>🎬 <?php echo htmlspecialchars($contentName); ?></h1>
        <a href="index.php" class="btn">← Voltar</a>
    </div>
    
    <div class="player-container">
        <div class="video-wrapper">
            <video id="video-player" 
                   controls 
                   preload="auto"
                   controlsList="nodownload"></video>
        </div>
        
        <div class="status loading" id="status">⏳ Carregando...</div>
    </div>
    
    <script>
        const config = <?php echo json_encode($jsConfig); ?>;
        console.log('DEBUG: Config carregada', config);
        
        const player = document.getElementById('video-player');
        const status = document.getElementById('status');
        
        player.src = config.videoUrl + '&u=' + config.u + '&t=' + config.t;
        console.log('DEBUG: Video SRC:', player.src);
        
        player.addEventListener('loadstart', () => {
            status.innerHTML = '⏳ Carregando...';
            status.className = 'status loading';
            console.log('DEBUG: Video loadstart');
        });
        
        player.addEventListener('canplay', () => {
            status.innerHTML = '✅ Pronto';
            status.className = 'status ready';
            console.log('DEBUG: Video canplay');
        });
        
        player.addEventListener('error', (e) => {
            const err = player.error;
            console.error('DEBUG: Video error', err);
            status.innerHTML = '❌ Erro: ' + (err ? err.code : 'unknown');
            status.className = 'status error';
        });
        
        // Tenta play
        player.play().catch(e => {
            console.log('DEBUG: Autoplay bloqueado', e);
            status.innerHTML = '⏸ Clique em Play';
        });
    </script>
    
</body>
</html>
