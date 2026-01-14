<?php
// BLINDAGEM
ob_start();

try {
    if (file_exists(__DIR__ . '/config.php')) require_once __DIR__ . '/config.php';
    if (file_exists(__DIR__ . '/database.php')) require_once __DIR__ . '/database.php';
    if (file_exists(__DIR__ . '/auth.php')) require_once __DIR__ . '/auth.php';
} catch (Exception $e) {}

ob_end_clean();
header('Content-Type: application/json');

// ===== CONFIG =====
if (!defined('TMDB_API_KEY')) define('TMDB_API_KEY', '');
define('TMDB_BASE_URL', 'https://api.themoviedb.org/3');
define('TMDB_IMAGE_BASE', 'https://image.tmdb.org/t/p/w500');

$TMDB_ENABLED = !empty(TMDB_API_KEY);

if (!defined('REAL_IP')) {
    define('REAL_IP', '89.187.173.212');
    define('PORT', 80);
}

// ===== FILTRO DE CONTEÚDO ADULTO =====
$ADULT_CATEGORIES = [
    '1001520', // VOD REBAL1
    'xxx',
    'adult',
    '+18',
    'adulto',
    'adultos',
    'porn',
    'porno'
];

$ADULT_KEYWORDS = [
    'XXX ',
    'xxx ',
    '[XXX]',
    '(XXX)',
    'PORN',
    'PORNO',
    'ADULT',
    '+18',
    '18+',
];

function isAdultContent($item) {
    global $ADULT_CATEGORIES, $ADULT_KEYWORDS;
    
    if (isset($item['category_id'])) {
        $catId = strtolower((string)$item['category_id']);
        foreach ($ADULT_CATEGORIES as $adultCat) {
            if (stripos($catId, strtolower($adultCat)) !== false) {
                return true;
            }
        }
    }
    
    $name = $item['name'] ?? '';
    foreach ($ADULT_KEYWORDS as $keyword) {
        if (stripos($name, $keyword) === 0 || stripos($name, $keyword) !== false) {
            return true;
        }
    }
    
    return false;
}

// Cache
$action = $_GET['action'] ?? 'status';
$CACHE_DIR = __DIR__ . '/cache';
$MOVIES_CACHE = $CACHE_DIR . '/movies.json';
$SERIES_CACHE = $CACHE_DIR . '/series.json';
$CATEGORIES_CACHE = $CACHE_DIR . '/categories.json'; // ← NOVO!
$CACHE_INFO = $CACHE_DIR . '/cache_info.json';

if (!is_dir($CACHE_DIR)) @mkdir($CACHE_DIR, 0755, true);

// ===== GERA CREDENCIAIS =====
function getAutoCredentials() {
    if (session_status() === PHP_SESSION_NONE) @session_start();
    
    if (!empty($_SESSION['iptv_username']) && !empty($_SESSION['iptv_password'])) {
        return [
            'server' => $_SESSION['iptv_server'] ?? REAL_IP,
            'port' => $_SESSION['iptv_port'] ?? PORT,
            'username' => $_SESSION['iptv_username'],
            'password' => $_SESSION['iptv_password']
        ];
    }
    
    if (function_exists('generateTest') && function_exists('getServices')) {
        $services = getServices();
        $serviceIndex = 4;
        $selectedService = $services[$serviceIndex] ?? $services[4];
        
        $testResult = generateTest($selectedService['url']);
        
        if ($testResult['success']) {
            return [
                'server' => $testResult['server'],
                'port' => $testResult['port'],
                'username' => $testResult['username'],
                'password' => $testResult['password']
            ];
        }
    }
    
    return null;
}

// ===== FUNÇÕES TMDB =====
function searchTMDB($movieName, $year = null) {
    global $TMDB_ENABLED;
    if (!$TMDB_ENABLED) return null;
    
    $cleanName = preg_replace('/\[.*?\]|\(.*?\)/', '', $movieName);
    $cleanName = trim($cleanName);
    
    $url = TMDB_BASE_URL . '/search/movie?api_key=' . TMDB_API_KEY . '&query=' . urlencode($cleanName) . '&language=pt-BR';
    if ($year) $url .= '&year=' . $year;
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200 && $response) {
        $data = json_decode($response, true);
        if (isset($data['results'][0])) {
            $movie = $data['results'][0];
            return [
                'tmdb_id' => $movie['id'],
                'poster_path' => $movie['poster_path'] ? TMDB_IMAGE_BASE . $movie['poster_path'] : null,
                'backdrop_path' => $movie['backdrop_path'] ? TMDB_IMAGE_BASE . $movie['backdrop_path'] : null,
                'overview' => $movie['overview'] ?? null,
                'vote_average' => $movie['vote_average'] ?? null
            ];
        }
    }
    return null;
}

// ===== FUNÇÕES API =====
function fetchFromAPI($action, $server, $port, $username, $password) {
    $url = "http://{$server}:{$port}/player_api.php?username={$username}&password={$password}&action={$action}";
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ["User-Agent: Mozilla/5.0"]
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200 && $response) {
        return json_decode($response, true);
    }
    return null;
}

// ===== PROCESSAR CATEGORIAS =====
function processCategories($categories) {
    if (!is_array($categories)) return [];
    
    $processed = [];
    $filtered = 0;
    
    foreach ($categories as $cat) {
        $id = $cat['category_id'] ?? null;
        $name = $cat['category_name'] ?? null;
        
        if (!$id || !$name) continue;
        
        // Filtra categorias adultas
        $item = ['category_id' => $id, 'name' => $name];
        if (isAdultContent($item)) {
            $filtered++;
            continue;
        }
        
        // Cria mapeamento: ID -> Nome
        $processed[$id] = $name;
    }
    
    if ($filtered > 0) {
        error_log("CACHE: Filtradas {$filtered} categorias adultas");
    }
    
    return $processed;
}

function processMovies($movies, $fetchCovers = false, $categoryMap = []) {
    global $TMDB_ENABLED;
    if (!is_array($movies)) return [];
    
    $processed = [];
    $filtered = 0;
    
    foreach ($movies as $movie) {
        $id = $movie['stream_id'] ?? $movie['num'] ?? null;
        if (!$id) continue;
        
        $name = $movie['name'] ?? $movie['title'] ?? 'Sem título';
        $year = $movie['year'] ?? null;
        $catId = $movie['category_id'] ?? null;
        
        $item = [
            'id' => $id,
            'name' => $name,
            'container' => $movie['container_extension'] ?? 'mp4',
            'rating' => $movie['rating'] ?? null,
            'year' => $year,
            'category_id' => $catId,
            'category_name' => $categoryMap[$catId] ?? null, // ← NOVO!
            'added' => $movie['added'] ?? null
        ];
        
        if (isAdultContent($item)) {
            $filtered++;
            continue;
        }
        
        if (!empty($movie['cover'])) $item['cover'] = $movie['cover'];
        elseif (!empty($movie['stream_icon'])) $item['cover'] = $movie['stream_icon'];
        
        if ($fetchCovers && $TMDB_ENABLED && empty($item['cover'])) {
            $tmdbData = searchTMDB($name, $year);
            if ($tmdbData && $tmdbData['poster_path']) {
                $item['cover'] = $tmdbData['poster_path'];
                $item['backdrop'] = $tmdbData['backdrop_path'];
                $item['tmdb_id'] = $tmdbData['tmdb_id'];
                $item['overview'] = $tmdbData['overview'];
                $item['tmdb_rating'] = $tmdbData['vote_average'];
            }
            usleep(25000);
        }
        
        $processed[] = $item;
    }
    
    if ($filtered > 0) {
        error_log("CACHE: Filtrados {$filtered} conteúdos adultos");
    }
    
    return $processed;
}

function processSeries($series, $categoryMap = []) {
    if (!is_array($series)) return [];
    
    $processed = [];
    $filtered = 0;
    
    foreach ($series as $serie) {
        $id = $serie['series_id'] ?? null;
        if (!$id) continue;
        
        $catId = $serie['category_id'] ?? null;
        
        $item = [
            'id' => $id,
            'name' => $serie['name'] ?? $serie['title'] ?? 'Sem título',
            'cover' => $serie['cover'] ?? null,
            'rating' => $serie['rating'] ?? null,
            'year' => $serie['year'] ?? null,
            'category_id' => $catId,
            'category_name' => $categoryMap[$catId] ?? null, // ← NOVO!
            'last_modified' => $serie['last_modified'] ?? null
        ];
        
        if (isAdultContent($item)) {
            $filtered++;
            continue;
        }
        
        $processed[] = $item;
    }
    
    if ($filtered > 0) {
        error_log("CACHE: Filtradas {$filtered} séries adultas");
    }
    
    return $processed;
}

// ===== ROTEAMENTO =====
try {
    switch ($action) {
        case 'status':
            $info = [
                'movies' => [
                    'exists' => file_exists($MOVIES_CACHE),
                    'size' => file_exists($MOVIES_CACHE) ? filesize($MOVIES_CACHE) : 0,
                    'count' => 0,
                    'updated' => null
                ],
                'series' => [
                    'exists' => file_exists($SERIES_CACHE),
                    'size' => file_exists($SERIES_CACHE) ? filesize($SERIES_CACHE) : 0,
                    'count' => 0,
                    'updated' => null
                ],
                'categories' => [
                    'exists' => file_exists($CATEGORIES_CACHE),
                    'size' => file_exists($CATEGORIES_CACHE) ? filesize($CATEGORIES_CACHE) : 0,
                    'count' => 0,
                    'updated' => null
                ],
                'tmdb_configured' => $TMDB_ENABLED,
                'adult_filter' => 'enabled'
            ];
            
            if (file_exists($CACHE_INFO)) {
                $cache_info = json_decode(file_get_contents($CACHE_INFO), true);
                if ($cache_info) {
                    $info['movies'] = array_merge($info['movies'], $cache_info['movies'] ?? []);
                    $info['series'] = array_merge($info['series'], $cache_info['series'] ?? []);
                    $info['categories'] = array_merge($info['categories'], $cache_info['categories'] ?? []);
                }
            }
            
            echo json_encode($info);
            break;
            
        case 'update':
            $creds = getAutoCredentials();
            
            if (!$creds) {
                echo json_encode([
                    'success' => false,
                    'errors' => ['Não foi possível obter credenciais']
                ]);
                break;
            }
            
            $type = $_GET['type'] ?? 'all';
            $fetchCovers = isset($_GET['fetch_covers']) && $_GET['fetch_covers'] === '1';
            $result = ['success' => true, 'updated' => [], 'errors' => []];
            
            // ===== BUSCA CATEGORIAS PRIMEIRO =====
            $categoryMap = [];
            if ($type === 'all' || $type === 'categories') {
                $categories = fetchFromAPI('get_vod_categories', $creds['server'], $creds['port'], $creds['username'], $creds['password']);
                
                if ($categories && is_array($categories)) {
                    $categoryMap = processCategories($categories);
                    file_put_contents($CATEGORIES_CACHE, json_encode($categoryMap, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                    $result['updated'][] = 'categories';
                    $result['categories_count'] = count($categoryMap);
                } else {
                    $result['errors'][] = 'Falha ao buscar categorias';
                }
            } else {
                // Carrega categorias existentes
                if (file_exists($CATEGORIES_CACHE)) {
                    $categoryMap = json_decode(file_get_contents($CATEGORIES_CACHE), true) ?? [];
                }
            }
            
            // ===== BUSCA FILMES (com nomes de categorias) =====
            if ($type === 'all' || $type === 'movies') {
                $movies = fetchFromAPI('get_vod_streams', $creds['server'], $creds['port'], $creds['username'], $creds['password']);
                
                if ($movies && is_array($movies)) {
                    $totalBefore = count($movies);
                    $processed = processMovies($movies, $fetchCovers, $categoryMap);
                    $totalAfter = count($processed);
                    
                    file_put_contents($MOVIES_CACHE, json_encode($processed, JSON_UNESCAPED_UNICODE));
                    $result['updated'][] = 'movies';
                    $result['movies_count'] = $totalAfter;
                    $result['movies_filtered'] = $totalBefore - $totalAfter;
                    
                    if ($fetchCovers) {
                        $withCovers = count(array_filter($processed, fn($m) => !empty($m['cover'])));
                        $result['movies_with_covers'] = $withCovers;
                    }
                } else {
                    $result['errors'][] = 'Falha ao buscar filmes';
                }
            }
            
            // ===== BUSCA SÉRIES (com nomes de categorias) =====
            if ($type === 'all' || $type === 'series') {
                $series = fetchFromAPI('get_series', $creds['server'], $creds['port'], $creds['username'], $creds['password']);
                
                if ($series && is_array($series)) {
                    $totalBefore = count($series);
                    $processed = processSeries($series, $categoryMap);
                    $totalAfter = count($processed);
                    
                    file_put_contents($SERIES_CACHE, json_encode($processed, JSON_UNESCAPED_UNICODE));
                    $result['updated'][] = 'series';
                    $result['series_count'] = $totalAfter;
                    $result['series_filtered'] = $totalBefore - $totalAfter;
                } else {
                    $result['errors'][] = 'Falha ao buscar séries';
                }
            }
            
            // ===== ATUALIZA INFO =====
            $cache_info = [];
            if (file_exists($MOVIES_CACHE)) {
                $movies_data = json_decode(file_get_contents($MOVIES_CACHE), true);
                $cache_info['movies'] = ['count' => count($movies_data ?? []), 'updated' => date('Y-m-d H:i:s')];
            }
            if (file_exists($SERIES_CACHE)) {
                $series_data = json_decode(file_get_contents($SERIES_CACHE), true);
                $cache_info['series'] = ['count' => count($series_data ?? []), 'updated' => date('Y-m-d H:i:s')];
            }
            if (file_exists($CATEGORIES_CACHE)) {
                $categories_data = json_decode(file_get_contents($CATEGORIES_CACHE), true);
                $cache_info['categories'] = ['count' => count($categories_data ?? []), 'updated' => date('Y-m-d H:i:s')];
            }
            file_put_contents($CACHE_INFO, json_encode($cache_info));
            
            $result['success'] = count($result['updated']) > 0;
            echo json_encode($result);
            break;
            
        case 'get':
            $type = $_GET['type'] ?? 'movies';
            $search = $_GET['search'] ?? '';
            
            if ($type === 'categories') {
                $file = $CATEGORIES_CACHE;
            } else {
                $file = $type === 'movies' ? $MOVIES_CACHE : $SERIES_CACHE;
            }
            
            if (!file_exists($file)) {
                echo json_encode(['error' => 'Cache vazio']);
                exit;
            }
            
            $data = json_decode(file_get_contents($file), true);
            
            if ($search && $type !== 'categories') {
                $data = array_filter($data, fn($item) => stripos($item['name'], $search) !== false);
                $data = array_values($data);
            }
            
            echo json_encode($data);
            break;
            
        case 'clear':
            $cleared = [];
            if (file_exists($MOVIES_CACHE)) { unlink($MOVIES_CACHE); $cleared[] = 'movies'; }
            if (file_exists($SERIES_CACHE)) { unlink($SERIES_CACHE); $cleared[] = 'series'; }
            if (file_exists($CATEGORIES_CACHE)) { unlink($CATEGORIES_CACHE); $cleared[] = 'categories'; }
            if (file_exists($CACHE_INFO)) { unlink($CACHE_INFO); $cleared[] = 'info'; }
            
            echo json_encode(['success' => true, 'cleared' => $cleared]);
            break;
            
        default:
            echo json_encode(['error' => 'Ação inválida']);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>