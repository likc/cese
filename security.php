<?php
/**
 * security.php - Sistema de Segurança Completo
 * Gerenciamento de sessões, autenticação e banimentos
 */

class SecurityManager {
    private $userId;
    private $sessionsDir;
    private $authsDir;
    private $bansDir;
    private $logsDir;
    
    public function __construct($userId) {
        $this->userId = preg_replace('/[^0-9]/', '', $userId);
        $this->sessionsDir = __DIR__ . '/sessions/';
        $this->authsDir = __DIR__ . '/auths/';
        $this->bansDir = __DIR__ . '/bans/';
        $this->logsDir = __DIR__ . '/logs/';
        
        // Cria diretórios se não existirem
        foreach ([$this->sessionsDir, $this->authsDir, $this->bansDir, $this->logsDir] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
        }
    }
    
    // ==============================================
    // BANIMENTOS
    // ==============================================
    
    /**
     * Verifica se usuário está banido
     * @return mixed false se não banido, array com info se banido
     */
    public function isBanned() {
        $banFile = $this->bansDir . $this->userId . '.json';
        
        if (!file_exists($banFile)) {
            return false;
        }
        
        $data = json_decode(file_get_contents($banFile), true);
        if (!$data) {
            return false;
        }
        
        $expireAt = $data['expire_at'] ?? 0;
        
        // Ban expirou?
        if (time() > $expireAt) {
            @unlink($banFile);
            return false;
        }
        
        return $data; // Retorna info do ban
    }
    
    /**
     * Aplica banimento ao usuário
     * @param int $duration Duração em segundos
     * @param string $reason Motivo do banimento
     * @return bool
     */
    public function applyBan($duration, $reason) {
        $banFile = $this->bansDir . $this->userId . '.json';
        
        $data = [
            'user_id' => $this->userId,
            'reason' => $reason,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'created_at' => time(),
            'expire_at' => time() + $duration
        ];
        
        file_put_contents($banFile, json_encode($data));
        
        // Log
        $this->log('bans', sprintf(
            "User %s banned for %ds. Reason: %s | IP: %s",
            $this->userId,
            $duration,
            $reason,
            $data['ip']
        ));
        
        return true;
    }
    
    /**
     * Remove banimento
     * @return bool
     */
    public function removeBan() {
        $banFile = $this->bansDir . $this->userId . '.json';
        
        if (file_exists($banFile)) {
            return @unlink($banFile);
        }
        
        return true;
    }
    
    // ==============================================
    // AUTENTICAÇÃO
    // ==============================================
    
    /**
     * Cria autenticação para o usuário
     * @param string $ip IP do usuário
     * @param string $platformUserId ID do usuário na plataforma
     * @return bool
     */
    public function createAuth($ip, $platformUserId) {
        $authFile = $this->authsDir . $this->userId . '.json';
        
        $data = [
            'user_id' => $this->userId,
            'platform_user_id' => $platformUserId,
            'ip' => $ip,
            'created_at' => time(),
            'expire_at' => time() + 7200, // 2 horas
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];
        
        file_put_contents($authFile, json_encode($data));
        
        $this->log('auth', "Auth created for user $this->userId from IP: $ip");
        
        return true;
    }
    
    /**
     * Verifica autenticação e IP
     * @param string $ip IP atual do usuário
     * @return mixed false se expirado, 'IP_CHANGED' se IP mudou, 'BANNED' se banido, array com dados se OK
     */
    public function checkAuth($ip) {
        // Primeiro verifica banimento
        if ($this->isBanned()) {
            return 'BANNED';
        }
        
        $authFile = $this->authsDir . $this->userId . '.json';
        
        if (!file_exists($authFile)) {
            return false; // Não autenticado
        }
        
        $data = json_decode(file_get_contents($authFile), true);
        if (!$data) {
            return false;
        }
        
        // Verifica se expirou (2 horas)
        if (time() > $data['expire_at']) {
            @unlink($authFile);
            $this->log('auth', "Auth expired for user $this->userId");
            return false;
        }
        
        // Verifica IP
        if ($data['ip'] !== $ip) {
            $this->log('ip_changes', sprintf(
                "IP Changed - User: %s | Old: %s | New: %s | Type: SUSPICIOUS",
                $this->userId,
                $data['ip'],
                $ip
            ));
            return 'IP_CHANGED';
        }
        
        // Tudo OK - retorna dados da auth
        return $data;
    }
    
    /**
     * Retorna tempo restante de autenticação em segundos
     * @return int
     */
    public function getAuthTimeRemaining() {
        $authFile = $this->authsDir . $this->userId . '.json';
        
        if (!file_exists($authFile)) {
            return 0;
        }
        
        $data = json_decode(file_get_contents($authFile), true);
        if (!$data) {
            return 0;
        }
        
        $remaining = $data['expire_at'] - time();
        return max(0, $remaining);
    }
    
    /**
     * Remove autenticação
     * @return bool
     */
    public function removeAuth() {
        $authFile = $this->authsDir . $this->userId . '.json';
        
        if (file_exists($authFile)) {
            return @unlink($authFile);
        }
        
        return true;
    }
    
    // ==============================================
    // SESSÕES DE VÍDEO
    // ==============================================
    
    /**
     * Cria sessão de vídeo
     * @param string $token Token único da sessão
     * @param string $videoUrl URL do vídeo (pode ser proxy)
     * @param array $extraData Dados extras (content_type, content_id, etc)
     * @return bool
     */
    public function createSession($token, $videoUrl, $extraData = []) {
        $sessionFile = $this->sessionsDir . $this->userId . '.json';
        
        $data = array_merge([
            'user_id' => $this->userId,
            'session_token' => $token,
            'video_url' => $videoUrl,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'created_at' => time(),
            'expire_at' => time() + 14400, // 4 horas
            'session_auth_verified' => true,
            'compromised' => false
        ], $extraData);
        
        file_put_contents($sessionFile, json_encode($data));
        
        $this->log('sessions', "Session created for user $this->userId");
        
        return true;
    }
    
    /**
     * Valida sessão de vídeo
     * @param string $token Token da sessão
     * @return mixed false se inválida, 'SHARED_IP' se comprometida, array com dados se OK
     */
    public function validateSession($token) {
        $sessionFile = $this->sessionsDir . $this->userId . '.json';
        
        if (!file_exists($sessionFile)) {
            return false;
        }
        
        $data = json_decode(file_get_contents($sessionFile), true);
        if (!$data) {
            return false;
        }
        
        // Verifica se token bate
        if (!isset($data['session_token']) || $data['session_token'] !== $token) {
            return false;
        }
        
        // Verifica se expirou
        if (isset($data['expire_at']) && time() > $data['expire_at']) {
            @unlink($sessionFile);
            $this->log('sessions', "Session expired for user $this->userId");
            return false;
        }
        
        // Verifica se foi comprometida
        if (isset($data['compromised']) && $data['compromised'] === true) {
            return 'SHARED_IP';
        }
        
        return $data;
    }
    
    /**
     * Marca sessão como comprometida (compartilhamento detectado)
     * @param string $token Token da sessão
     * @return bool
     */
    public function compromiseSession($token) {
        $sessionFile = $this->sessionsDir . $this->userId . '.json';
        
        if (!file_exists($sessionFile)) {
            return false;
        }
        
        $data = json_decode(file_get_contents($sessionFile), true);
        if (!$data) {
            return false;
        }
        
        $data['compromised'] = true;
        $data['compromised_at'] = time();
        
        file_put_contents($sessionFile, json_encode($data));
        
        $this->log('sessions', "Session compromised for user $this->userId - IP sharing detected");
        
        return true;
    }
    
    /**
     * Verifica se sessão está comprometida
     * @param string $token Token da sessão
     * @return bool
     */
    public function isSessionCompromised($token) {
        $sessionFile = $this->sessionsDir . $this->userId . '.json';
        
        if (!file_exists($sessionFile)) {
            return false;
        }
        
        $data = json_decode(file_get_contents($sessionFile), true);
        if (!$data) {
            return false;
        }
        
        return isset($data['compromised']) && $data['compromised'] === true;
    }
    
    /**
     * Remove sessão
     * @return bool
     */
    public function removeSession() {
        $sessionFile = $this->sessionsDir . $this->userId . '.json';
        
        if (file_exists($sessionFile)) {
            return @unlink($sessionFile);
        }
        
        return true;
    }
    
    // ==============================================
    // CRIPTOGRAFIA (OPCIONAL)
    // ==============================================
    
    /**
     * Criptografa payload (URL do vídeo)
     * @param string $data Dados a criptografar
     * @param string $token Token usado como chave
     * @return string Base64 do dado criptografado
     */
    public function encryptPayload($data, $token) {
        $encrypted = '';
        for ($i = 0; $i < strlen($data); $i++) {
            $encrypted .= chr(ord($data[$i]) ^ ord($token[$i % strlen($token)]));
        }
        return base64_encode($encrypted);
    }
    
    /**
     * Descriptografa payload
     * @param string $encryptedBase64 Dado criptografado em base64
     * @param string $token Token usado como chave
     * @return string Dado original
     */
    public function decryptPayload($encryptedBase64, $token) {
        $encrypted = base64_decode($encryptedBase64);
        $decrypted = '';
        for ($i = 0; $i < strlen($encrypted); $i++) {
            $decrypted .= chr(ord($encrypted[$i]) ^ ord($token[$i % strlen($token)]));
        }
        return $decrypted;
    }
    
    // ==============================================
    // LOGS
    // ==============================================
    
    /**
     * Registra evento em log
     * @param string $type Tipo do log (bans, auth, sessions, etc)
     * @param string $message Mensagem
     * @return bool
     */
    private function log($type, $message) {
        $logFile = $this->logsDir . $type . '.log';
        
        $entry = sprintf(
            "[%s] %s\n",
            date('Y-m-d H:i:s'),
            $message
        );
        
        return @file_put_contents($logFile, $entry, FILE_APPEND) !== false;
    }
    
    // ==============================================
    // LIMPEZA
    // ==============================================
    
    /**
     * Limpa sessões expiradas do usuário
     * @return bool
     */
    public function cleanExpiredSessions() {
        $sessionFile = $this->sessionsDir . $this->userId . '.json';
        
        if (!file_exists($sessionFile)) {
            return true;
        }
        
        $data = json_decode(file_get_contents($sessionFile), true);
        if (!$data) {
            return true;
        }
        
        if (isset($data['expire_at']) && time() > $data['expire_at']) {
            return @unlink($sessionFile);
        }
        
        return true;
    }
    
    /**
     * Limpa autenticações expiradas do usuário
     * @return bool
     */
    public function cleanExpiredAuth() {
        $authFile = $this->authsDir . $this->userId . '.json';
        
        if (!file_exists($authFile)) {
            return true;
        }
        
        $data = json_decode(file_get_contents($authFile), true);
        if (!$data) {
            return true;
        }
        
        if (time() > $data['expire_at']) {
            return @unlink($authFile);
        }
        
        return true;
    }
    
    /**
     * Limpa banimentos expirados do usuário
     * @return bool
     */
    public function cleanExpiredBan() {
        $banFile = $this->bansDir . $this->userId . '.json';
        
        if (!file_exists($banFile)) {
            return true;
        }
        
        $data = json_decode(file_get_contents($banFile), true);
        if (!$data) {
            return true;
        }
        
        if (time() > $data['expire_at']) {
            return @unlink($banFile);
        }
        
        return true;
    }
    
    /**
     * Limpa tudo do usuário (logout completo)
     * @return bool
     */
    public function cleanAll() {
        $this->removeSession();
        $this->removeAuth();
        // Não remove ban - ban persiste
        
        $this->log('cleanup', "All data cleaned for user $this->userId");
        
        return true;
    }
}
