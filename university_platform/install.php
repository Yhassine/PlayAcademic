<?php
// install.php - Instalação e configuração do banco de dados

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

$action = $_POST['action'] ?? '';

if ($action === 'install') {
    $host = $_POST['host'] ?? 'localhost';
    $dbname = $_POST['dbname'] ?? 'university_exchange_platform';
    $username = $_POST['username'] ?? 'root';
    $password = $_POST['password'] ?? '';

    try {
        // Conecta ao MySQL sem especificar banco
        $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $username, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Cria o banco de dados
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `$dbname`");

        // Cria tabela de usuários
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                email VARCHAR(100) UNIQUE NOT NULL,
                university VARCHAR(150) NOT NULL,
                language VARCHAR(10) NOT NULL DEFAULT 'pt',
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Cria tabela de salas
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS rooms (
                id INT AUTO_INCREMENT PRIMARY KEY,
                room_code VARCHAR(20) UNIQUE NOT NULL,
                name VARCHAR(100) NOT NULL,
                host_id INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                is_active BOOLEAN DEFAULT TRUE,
                FOREIGN KEY (host_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX idx_room_code (room_code),
                INDEX idx_host_id (host_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Cria tabela de participantes
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS room_participants (
                id INT AUTO_INCREMENT PRIMARY KEY,
                room_id INT NOT NULL,
                user_id INT NOT NULL,
                joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                is_online BOOLEAN DEFAULT TRUE,
                camera_enabled BOOLEAN DEFAULT TRUE,
                mic_enabled BOOLEAN DEFAULT TRUE,
                FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                UNIQUE KEY unique_room_user (room_id, user_id),
                INDEX idx_room_id (room_id),
                INDEX idx_user_id (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Cria tabela de mensagens
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                room_id INT NOT NULL,
                user_id INT NOT NULL,
                message TEXT NOT NULL,
                original_language VARCHAR(10) NOT NULL DEFAULT 'pt',
                sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX idx_room_id (room_id),
                INDEX idx_sent_at (sent_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Insere usuários de exemplo
        $defaultPassword = password_hash('123456', PASSWORD_DEFAULT);
        
        $pdo->exec("
            INSERT IGNORE INTO users (name, email, university, language, password_hash) VALUES
            ('João Silva', 'joao@teste.com', 'Universidade de São Paulo (USP)', 'pt', '$defaultPassword'),
            ('Maria Santos', 'maria@teste.com', 'Universidade Federal do Rio de Janeiro (UFRJ)', 'pt', '$defaultPassword'),
            ('John Smith', 'john@test.com', 'Harvard University', 'en', '$defaultPassword'),
            ('Pierre Dubois', 'pierre@test.com', 'Sorbonne Université', 'fr', '$defaultPassword'),
            ('Ana García', 'ana@test.com', 'Universidad Complutense de Madrid', 'es', '$defaultPassword')
        ");

        // Salva configuração do banco
        $config = "<?php
\$db_config = [
    'host' => '$host',
    'dbname' => '$dbname',
    'username' => '$username',
    'password' => '$password'
];
?>";
        
        file_put_contents('config.php', $config);

        echo json_encode([
            'success' => true, 
            'message' => 'Sistema instalado com sucesso!',
            'database' => $dbname,
            'test_users' => [
                'joao@teste.com - Senha: 123456',
                'maria@teste.com - Senha: 123456', 
                'john@test.com - Senha: 123456',
                'pierre@test.com - Senha: 123456',
                'ana@test.com - Senha: 123456'
            ]
        ]);

    } catch(PDOException $e) {
        echo json_encode([
            'success' => false, 
            'message' => 'Erro ao instalar: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Ação inválida']);
}
?>