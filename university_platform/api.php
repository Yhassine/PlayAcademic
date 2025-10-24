<?php
// api.php - API principal da plataforma

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Carrega configuração do banco
if (!file_exists('config.php')) {
    die(json_encode(['success' => false, 'message' => 'Sistema não configurado. Execute a instalação primeiro.']));
}

require_once 'config.php';

try {
    $pdo = new PDO(
        "mysql:host={$db_config['host']};dbname={$db_config['dbname']};charset=utf8mb4", 
        $db_config['username'], 
        $db_config['password']
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die(json_encode(['success' => false, 'message' => 'Erro de conexão: ' . $e->getMessage()]));
}

// Funções utilitárias
function generateRoomCode() {
    return strtoupper(substr(md5(uniqid()), 0, 8));
}

function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Processamento das ações
$action = $_POST['action'] ?? '';

switch($action) {
    
    // REGISTRO DE USUÁRIO
    case 'register':
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $university = trim($_POST['university'] ?? '');
        $language = $_POST['language'] ?? 'pt';
        $password = $_POST['password'] ?? '';
        
        if (empty($name) || empty($email) || empty($university) || empty($password)) {
            echo json_encode(['success' => false, 'message' => 'Todos os campos são obrigatórios']);
            break;
        }
        
        // Verifica se email já existe
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Email já cadastrado']);
            break;
        }
        
        // Insere novo usuário
        $stmt = $pdo->prepare("
            INSERT INTO users (name, email, university, language, password_hash) 
            VALUES (?, ?, ?, ?, ?)
        ");
        
        try {
            $stmt->execute([$name, $email, $university, $language, hashPassword($password)]);
            echo json_encode(['success' => true, 'message' => 'Usuário registrado com sucesso']);
        } catch(PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Erro ao registrar: ' . $e->getMessage()]);
        }
        break;
    
    // LOGIN DE USUÁRIO
    case 'login':
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($email) || empty($password)) {
            echo json_encode(['success' => false, 'message' => 'Email e senha são obrigatórios']);
            break;
        }
        
        // Busca usuário por email
        $stmt = $pdo->prepare("
            SELECT id, name, university, language, password_hash 
            FROM users 
            WHERE email = ?
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && verifyPassword($password, $user['password_hash'])) {
            unset($user['password_hash']);
            echo json_encode(['success' => true, 'user' => $user]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Email ou senha incorretos']);
        }
        break;
    
    // CRIAR SALA
    case 'create_room':
        $name = trim($_POST['name'] ?? '');
        $user_id = $_POST['user_id'] ?? '';
        
        if (empty($name) || empty($user_id)) {
            echo json_encode(['success' => false, 'message' => 'Nome da sala e usuário são obrigatórios']);
            break;
        }
        
        $room_code = generateRoomCode();
        
        // Cria nova sala
        $stmt = $pdo->prepare("
            INSERT INTO rooms (room_code, name, host_id) 
            VALUES (?, ?, ?)
        ");
        
        try {
            $stmt->execute([$room_code, $name, $user_id]);
            $room_id = $pdo->lastInsertId();
            
            // Adiciona criador como participante
            $stmt = $pdo->prepare("
                INSERT INTO room_participants (room_id, user_id) 
                VALUES (?, ?)
            ");
            $stmt->execute([$room_id, $user_id]);
            
            echo json_encode([
                'success' => true, 
                'room' => [
                    'id' => $room_id,
                    'name' => $name,
                    'room_code' => $room_code
                ]
            ]);
        } catch(PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Erro ao criar sala: ' . $e->getMessage()]);
        }
        break;
    
    // ENTRAR EM SALA
    case 'join_room':
        $room_code = trim($_POST['room_code'] ?? '');
        $user_id = $_POST['user_id'] ?? '';
        
        if (empty($room_code) || empty($user_id)) {
            echo json_encode(['success' => false, 'message' => 'Código da sala e usuário são obrigatórios']);
            break;
        }
        
        // Busca sala pelo código
        $stmt = $pdo->prepare("
            SELECT r.*, u.name as host_name 
            FROM rooms r 
            JOIN users u ON r.host_id = u.id 
            WHERE r.room_code = ? AND r.is_active = TRUE
        ");
        $stmt->execute([$room_code]);
        $room = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$room) {
            echo json_encode(['success' => false, 'message' => 'Sala não encontrada']);
            break;
        }
        
        // Adiciona usuário como participante
        $stmt = $pdo->prepare("
            INSERT INTO room_participants (room_id, user_id) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE 
                is_online = TRUE, 
                joined_at = CURRENT_TIMESTAMP
        ");
        
        try {
            $stmt->execute([$room['id'], $user_id]);
            echo json_encode(['success' => true, 'room' => $room]);
        } catch(PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Erro ao entrar na sala: ' . $e->getMessage()]);
        }
        break;
    
    // SAIR DA SALA
    case 'leave_room':
        $room_id = $_POST['room_id'] ?? '';
        $user_id = $_POST['user_id'] ?? '';
        
        $stmt = $pdo->prepare("
            UPDATE room_participants 
            SET is_online = FALSE 
            WHERE room_id = ? AND user_id = ?
        ");
        $stmt->execute([$room_id, $user_id]);
        echo json_encode(['success' => true, 'message' => 'Saiu da sala']);
        break;
    
    // ATUALIZAR STATUS
    case 'update_status':
        $room_id = $_POST['room_id'] ?? '';
        $user_id = $_POST['user_id'] ?? '';
        $camera_enabled = $_POST['camera_enabled'] ?? 1;
        $mic_enabled = $_POST['mic_enabled'] ?? 1;
        
        $stmt = $pdo->prepare("
            UPDATE room_participants 
            SET camera_enabled = ?, mic_enabled = ? 
            WHERE room_id = ? AND user_id = ?
        ");
        $stmt->execute([$camera_enabled, $mic_enabled, $room_id, $user_id]);
        echo json_encode(['success' => true, 'message' => 'Status atualizado']);
        break;
    
    // ENVIAR MENSAGEM
    case 'send_message':
        $room_id = $_POST['room_id'] ?? '';
        $user_id = $_POST['user_id'] ?? '';
        $message = trim($_POST['message'] ?? '');
        $language = $_POST['language'] ?? 'pt';
        
        if (empty($room_id) || empty($user_id) || empty($message)) {
            echo json_encode(['success' => false, 'message' => 'Campos obrigatórios']);
            break;
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO messages (room_id, user_id, message, original_language) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$room_id, $user_id, $message, $language]);
        echo json_encode(['success' => true, 'message' => 'Mensagem enviada']);
        break;
    
    // BUSCAR MENSAGENS
    case 'get_messages':
        $room_id = $_POST['room_id'] ?? '';
        
        $stmt = $pdo->prepare("
            SELECT m.*, u.name, u.university, u.language 
            FROM messages m 
            JOIN users u ON m.user_id = u.id 
            WHERE m.room_id = ? 
            ORDER BY m.sent_at ASC 
            LIMIT 100
        ");
        $stmt->execute([$room_id]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'messages' => $messages]);
        break;
    
    // BUSCAR PARTICIPANTES
    case 'get_participants':
        $room_id = $_POST['room_id'] ?? '';
        
        $stmt = $pdo->prepare("
            SELECT rp.*, u.name, u.university, u.language 
            FROM room_participants rp 
            JOIN users u ON rp.user_id = u.id 
            WHERE rp.room_id = ? AND rp.is_online = TRUE
            ORDER BY rp.joined_at ASC
        ");
        $stmt->execute([$room_id]);
        $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'participants' => $participants]);
        break;
    
    default:
        echo json_encode(['success' => false, 'message' => 'Ação não reconhecida']);
        break;
}
?>