<?php
/**
 * Configuração do Banco de Dados e Funções Principais
 * 
 * ATENÇÃO: Senhas em PLAINTEXT conforme solicitado
 */

// ========================================
// CONFIGURAÇÕES DO BANCO DE DADOS
// ========================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'minec761_cine');
define('DB_USER', 'minec761_cine');
define('DB_PASS', 'csx19aqf1srx');
define('DB_CHARSET', 'utf8mb4');

// ========================================
// CONEXÃO PDO
// ========================================
function getDB() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log("Erro de conexão: " . $e->getMessage());
            die("Erro de conexão com banco de dados. Verifique as configurações em database.php");
        }
    }
    
    return $pdo;
}

// ========================================
// FUNÇÕES DE CONFIGURAÇÕES
// ========================================

function getSetting($key, $default = null) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch();
        return $result ? $result['setting_value'] : $default;
    } catch (PDOException $e) {
        return $default;
    }
}

function setSetting($key, $value, $description = null) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO settings (setting_key, setting_value, description) 
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE setting_value = ?, description = COALESCE(?, description)
        ");
        return $stmt->execute([$key, $value, $description, $value, $description]);
    } catch (PDOException $e) {
        error_log("Erro ao salvar configuração: " . $e->getMessage());
        return false;
    }
}

function getAllSettings() {
    try {
        $db = getDB();
        $stmt = $db->query("SELECT * FROM settings ORDER BY setting_key");
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// ========================================
// FUNÇÕES DE USUÁRIOS
// ========================================

function getUserById($userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Erro ao buscar usuário: " . $e->getMessage());
        return false;
    }
}

function getUserByEmail($email) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Erro ao buscar usuário: " . $e->getMessage());
        return false;
    }
}

/**
 * Cria novo usuário
 * SENHA EM PLAINTEXT - SEM HASH
 */
function createUser($email, $password, $name = null, $initialCredits = null) {
    try {
        $db = getDB();
        
        // Usa créditos configurados se não especificado
        if ($initialCredits === null) {
            $initialCredits = (int)getSetting('initial_credits', 10);
        }
        
        // IMPORTANTE: password é armazenado em PLAINTEXT (sem hash)
        $stmt = $db->prepare("
            INSERT INTO users (email, password, name, credits, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$email, $password, $name, $initialCredits]);
        
        $userId = $db->lastInsertId();
        
        // Registra créditos iniciais se houver tabela de transações
        if ($initialCredits > 0) {
            try {
                addCreditTransaction($userId, $initialCredits, 'add', 'Créditos iniciais ao criar conta');
            } catch (Exception $e) {
                // Ignora se tabela não existir
            }
        }
        
        return $userId;
    } catch (PDOException $e) {
        error_log("Erro ao criar usuário: " . $e->getMessage());
        return false;
    }
}

/**
 * Autentica usuário
 * COMPARAÇÃO DIRETA - PLAINTEXT (SEM password_verify)
 */
function authenticateUser($email, $password) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND is_active = 1");
        $stmt->execute([$email]);
        
        $user = $stmt->fetch();
        
        // Comparação direta da senha em plaintext
        if ($user && $user['password'] === $password) {
            // Atualiza último login
            updateLastLogin($user['id']);
            return $user;
        }
        
        return false;
    } catch (PDOException $e) {
        error_log("Erro na autenticação: " . $e->getMessage());
        return false;
    }
}

/**
 * Atualiza último login
 */
function updateLastLogin($userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("UPDATE users SET last_login = NOW(), last_ip = ? WHERE id = ?");
        $stmt->execute([$_SERVER['REMOTE_ADDR'] ?? 'unknown', $userId]);
        return true;
    } catch (PDOException $e) {
        error_log("Erro ao atualizar login: " . $e->getMessage());
        return false;
    }
}

/**
 * Atualiza senha do usuário
 * SENHA EM PLAINTEXT - SEM HASH
 */
function updateUserPassword($userId, $newPassword) {
    try {
        $db = getDB();
        $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$newPassword, $userId]);
        return true;
    } catch (PDOException $e) {
        error_log("Erro ao atualizar senha: " . $e->getMessage());
        return false;
    }
}

function updateUser($userId, $data) {
    try {
        $db = getDB();
        
        $allowed = ['email', 'name', 'password', 'credits', 'is_admin', 'is_active'];
        $updates = [];
        $values = [];
        
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                $updates[] = "$key = ?";
                $values[] = $value;
            }
        }
        
        if (empty($updates)) return false;
        
        $values[] = $userId;
        $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
        
        $stmt = $db->prepare($sql);
        return $stmt->execute($values);
    } catch (PDOException $e) {
        error_log("Erro ao atualizar usuário: " . $e->getMessage());
        return false;
    }
}

function deleteUser($userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
        return $stmt->execute([$userId]);
    } catch (PDOException $e) {
        error_log("Erro ao deletar usuário: " . $e->getMessage());
        return false;
    }
}

function getAllUsers($search = null, $orderBy = 'created_at', $order = 'DESC', $limit = null, $offset = 0) {
    try {
        $db = getDB();
        
        $sql = "SELECT * FROM users WHERE 1=1";
        $params = [];
        
        if ($search) {
            $sql .= " AND (email LIKE ? OR name LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $allowedOrders = ['id', 'email', 'name', 'credits', 'created_at', 'last_login'];
        if (!in_array($orderBy, $allowedOrders)) $orderBy = 'created_at';
        
        $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';
        $sql .= " ORDER BY $orderBy $order";
        
        if ($limit) {
            $sql .= " LIMIT ? OFFSET ?";
            $params[] = (int)$limit;
            $params[] = (int)$offset;
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Erro ao listar usuários: " . $e->getMessage());
        return [];
    }
}

function countUsers($search = null) {
    try {
        $db = getDB();
        
        $sql = "SELECT COUNT(*) FROM users WHERE 1=1";
        $params = [];
        
        if ($search) {
            $sql .= " AND (email LIKE ? OR name LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

// ========================================
// FUNÇÕES DE CRÉDITOS
// ========================================

function getUserCredits($userId) {
    $user = getUserById($userId);
    return $user ? (int)$user['credits'] : 0;
}

function addCredits($userId, $amount, $adminId = null, $description = null) {
    try {
        $db = getDB();
        $db->beginTransaction();
        
        // Atualiza créditos do usuário
        $stmt = $db->prepare("UPDATE users SET credits = credits + ? WHERE id = ?");
        $stmt->execute([$amount, $userId]);
        
        // Registra transação se a tabela existir
        try {
            addCreditTransaction($userId, $amount, 'admin', $description ?? 'Créditos adicionados manualmente', $adminId);
        } catch (Exception $e) {
            // Ignora se tabela não existir
        }
        
        $db->commit();
        return true;
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Erro ao adicionar créditos: " . $e->getMessage());
        return false;
    }
}

function removeCredits($userId, $amount, $description = null) {
    try {
        // Verifica se tem créditos suficientes
        $currentCredits = getUserCredits($userId);
        if ($currentCredits < $amount) {
            return false;
        }
        
        $db = getDB();
        $db->beginTransaction();
        
        // Remove créditos
        $stmt = $db->prepare("UPDATE users SET credits = credits - ? WHERE id = ?");
        $stmt->execute([$amount, $userId]);
        
        // Registra transação se a tabela existir
        try {
            addCreditTransaction($userId, -$amount, 'remove', $description ?? 'Créditos removidos');
        } catch (Exception $e) {
            // Ignora se tabela não existir
        }
        
        $db->commit();
        return true;
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Erro ao remover créditos: " . $e->getMessage());
        return false;
    }
}

function addCreditTransaction($userId, $amount, $type, $description = null, $adminId = null) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO credit_transactions (user_id, amount, type, description, admin_id, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        return $stmt->execute([$userId, $amount, $type, $description, $adminId]);
    } catch (PDOException $e) {
        // Silenciosamente ignora se a tabela não existir
        return false;
    }
}

function getUserTransactions($userId, $limit = 50) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT * FROM credit_transactions 
            WHERE user_id = ? 
            ORDER BY created_at DESC 
            LIMIT ?
        ");
        $stmt->execute([$userId, $limit]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// ========================================
// FUNÇÕES DE LOGS DE ACESSO
// ========================================

function logAccess($userId, $contentType, $contentId, $contentName, $creditsUsed, $testData = null) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            INSERT INTO access_logs 
            (user_id, content_type, content_id, content_name, credits_used, 
             test_username, test_password, test_server, ip_address, user_agent, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        return $stmt->execute([
            $userId,
            $contentType,
            $contentId,
            $contentName,
            $creditsUsed,
            $testData['username'] ?? null,
            $testData['password'] ?? null,
            $testData['server'] ?? null,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (PDOException $e) {
        error_log("Erro ao registrar acesso: " . $e->getMessage());
        return false;
    }
}

function getUserAccessLogs($userId, $limit = 50) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT * FROM access_logs 
            WHERE user_id = ? 
            ORDER BY created_at DESC 
            LIMIT ?
        ");
        $stmt->execute([$userId, $limit]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function getAllAccessLogs($limit = 100, $offset = 0) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT al.*, u.email, u.name 
            FROM access_logs al
            JOIN users u ON al.user_id = u.id
            ORDER BY al.created_at DESC 
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$limit, $offset]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// ========================================
// FUNÇÕES DE ESTATÍSTICAS
// ========================================

function getStats() {
    try {
        $db = getDB();
        $stats = [];
        
        // Total de usuários
        $stmt = $db->query("SELECT COUNT(*) FROM users");
        $stats['total_users'] = $stmt->fetchColumn();
        
        // Usuários ativos (logaram nos últimos 30 dias)
        $stmt = $db->query("SELECT COUNT(*) FROM users WHERE last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $stats['active_users'] = $stmt->fetchColumn();
        
        // Total de créditos em circulação
        $stmt = $db->query("SELECT SUM(credits) FROM users");
        $stats['total_credits'] = $stmt->fetchColumn() ?? 0;
        
        // Estatísticas de access_logs (se a tabela existir)
        try {
            $stmt = $db->query("SELECT COUNT(*) FROM access_logs");
            $stats['total_views'] = $stmt->fetchColumn();
            
            $stmt = $db->query("SELECT COUNT(*) FROM access_logs WHERE DATE(created_at) = CURDATE()");
            $stats['views_today'] = $stmt->fetchColumn();
            
            $stmt = $db->query("SELECT SUM(credits_used) FROM access_logs WHERE DATE(created_at) = CURDATE()");
            $stats['credits_spent_today'] = $stmt->fetchColumn() ?? 0;
        } catch (PDOException $e) {
            $stats['total_views'] = 0;
            $stats['views_today'] = 0;
            $stats['credits_spent_today'] = 0;
        }
        
        // Novos usuários hoje
        $stmt = $db->query("SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()");
        $stats['new_users_today'] = $stmt->fetchColumn();
        
        // Conteúdo mais assistido
        try {
            $stmt = $db->query("
                SELECT content_name, content_type, COUNT(*) as views
                FROM access_logs
                GROUP BY content_id, content_name, content_type
                ORDER BY views DESC
                LIMIT 10
            ");
            $stats['top_content'] = $stmt->fetchAll();
        } catch (PDOException $e) {
            $stats['top_content'] = [];
        }
        
        return $stats;
    } catch (PDOException $e) {
        error_log("Erro ao buscar estatísticas: " . $e->getMessage());
        return [];
    }
}

function getRevenueStats() {
    try {
        $db = getDB();
        $creditPrice = (float)getSetting('credit_price', 1.00);
        
        // Créditos comprados (transações de compra)
        $stmt = $db->query("
            SELECT 
                DATE(created_at) as date,
                SUM(amount) as credits
            FROM credit_transactions
            WHERE type = 'purchase'
            GROUP BY DATE(created_at)
            ORDER BY date DESC
            LIMIT 30
        ");
        
        $revenue = [];
        foreach ($stmt->fetchAll() as $row) {
            $revenue[] = [
                'date' => $row['date'],
                'credits' => $row['credits'],
                'revenue' => $row['credits'] * $creditPrice
            ];
        }
        
        return $revenue;
    } catch (PDOException $e) {
        return [];
    }
}

// ========================================
// FUNÇÕES DE VALIDAÇÃO
// ========================================

function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function isStrongPassword($password) {
    // Mínimo 6 caracteres
    return strlen($password) >= 6;
}

?>