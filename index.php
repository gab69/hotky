<?php
// ============================================================
// PÁGINA WEB DE SERVICIOS - VERSIÓN PROFESIONAL CORREGIDA
// ============================================================
// INSTRUCCIONES:
// 1. Crear carpeta "uploads" con permisos 755 (o 775 si el
//    servidor no puede escribir con 755)
// 2. Crear base de datos "servicios_db" en MySQL
// 3. Copiar este archivo como index.php
// 4. Abrir en navegador: http://localhost/tu-carpeta/index.php
// ============================================================

// ==================== ZONA HORARIA PERÚ ====================
date_default_timezone_set('America/Lima');

session_start();

// ==================== CONFIGURACIÓN ====================
define('DB_HOST', 'localhost');
define('DB_NAME', 'servicios_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('BASE_URL', '');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_URL', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/uploads/');
define('SITE_NAME', 'Milky Services');
define('ITEMS_PER_PAGE', 10);

// ==================== FUNCIONES BD ====================
function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        } catch(PDOException $e) {
            die("Error de conexión a la base de datos. Por favor, verifica la configuración.");
        }
    }
    return $pdo;
}

// ==================== INSTALACIÓN AUTOMÁTICA ====================
// CORREGIDO: ya NO se hace DROP TABLE en cada carga de página.
// Antes esto borraba "servicios" e "imagenes_servicio" en cada
// request (incluso justo después de publicar), por eso los
// anuncios "desaparecían". Ahora solo se crean las tablas si
// no existen, sin tocar los datos ya guardados.
function instalarBD() {
    try {
        $pdo = new PDO("mysql:host=" . DB_HOST, DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $pdo->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME);
        $pdo->exec("USE " . DB_NAME);
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS usuarios (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nombre VARCHAR(100) NOT NULL,
                email VARCHAR(100) UNIQUE NOT NULL,
                telefono VARCHAR(20),
                password_hash VARCHAR(255) NOT NULL,
                avatar VARCHAR(255),
                fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_email (email)
            )
        ");
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS servicios (
                id INT AUTO_INCREMENT PRIMARY KEY,
                usuario_id INT NOT NULL,
                titulo VARCHAR(200) NOT NULL,
                descripcion TEXT NOT NULL,
                precio DECIMAL(10,2) NOT NULL,
                moneda VARCHAR(3) DEFAULT 'PEN',
                imagen_principal VARCHAR(255),
                departamento VARCHAR(100) NOT NULL,
                provincia VARCHAR(100) NOT NULL,
                distrito VARCHAR(100) NOT NULL,
                tiempo_publicacion VARCHAR(50) NOT NULL,
                destacado BOOLEAN DEFAULT FALSE,
                visitas INT DEFAULT 0,
                fecha_publicacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                fecha_expiracion DATETIME,
                FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
                INDEX idx_usuario (usuario_id),
                INDEX idx_fecha (fecha_publicacion DESC)
            )
        ");
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS imagenes_servicio (
                id INT AUTO_INCREMENT PRIMARY KEY,
                servicio_id INT NOT NULL,
                imagen_url VARCHAR(255) NOT NULL,
                orden INT DEFAULT 0,
                FOREIGN KEY (servicio_id) REFERENCES servicios(id) ON DELETE CASCADE,
                INDEX idx_servicio (servicio_id)
            )
        ");
        
        return true;
    } catch(PDOException $e) {
        die("Error en la instalación: " . $e->getMessage());
    }
}

// ==================== FUNCIONES DE UTILIDAD ====================
function sanitize($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function formatPrice($price, $currency = 'PEN') {
    $symbols = ['PEN' => 'S/', 'USD' => '$', 'EUR' => '€', 'GBP' => '£'];
    $symbol = $symbols[$currency] ?? 'S/';
    return $symbol . ' ' . number_format($price, 2);
}

function timeAgo($timestamp) {
    $diff = time() - strtotime($timestamp);
    if ($diff < 60) return 'Hace ' . $diff . ' segundos';
    if ($diff < 3600) return 'Hace ' . floor($diff/60) . ' minutos';
    if ($diff < 86400) return 'Hace ' . floor($diff/3600) . ' horas';
    if ($diff < 604800) return 'Hace ' . floor($diff/86400) . ' días';
    return date('d/m/Y', strtotime($timestamp));
}

function getTiempoPublicacionOptions() {
    return [
        '1 dia' => '1 dia',
        '2 dias' => '2 dias',
        '3 dias' => '3 dias',
        '4 dias' => '4 dias',
        '5 dias' => '5 dias',
        '6 dias' => '6 dias',
        '1 semana' => '1 semana'
    ];
}

function calcularFechaExpiracion($tiempo) {
    $ahora = time();
    switch($tiempo) {
        case '1 dia': $segundos = 86400; break;
        case '2 dias': $segundos = 172800; break;
        case '3 dias': $segundos = 259200; break;
        case '4 dias': $segundos = 345600; break;
        case '5 dias': $segundos = 432000; break;
        case '6 dias': $segundos = 518400; break;
        case '1 semana': $segundos = 604800; break;
        default: $segundos = 604800; break;
    }
    return date('Y-m-d H:i:s', $ahora + $segundos);
}

function getDepartamentos() {
    return [
        'Amazonas', 'Áncash', 'Apurímac', 'Arequipa', 'Ayacucho', 'Cajamarca',
        'Callao', 'Cusco', 'Huancavelica', 'Huánuco', 'Ica', 'Junín',
        'La Libertad', 'Lambayeque', 'Lima', 'Loreto', 'Madre de Dios',
        'Moquegua', 'Pasco', 'Piura', 'Puno', 'San Martín',
        'Tacna', 'Tumbes', 'Ucayali'
    ];
}

function getProvinciasPorDepartamento($departamento) {
    $provincias = [
        'Lima' => ['Lima', 'Barranca', 'Cajatambo', 'Canta', 'Cañete', 'Huaral', 'Huarochirí', 'Huaura', 'Oyón', 'Yauyos'],
        'Callao' => ['Callao'],
        'Arequipa' => ['Arequipa', 'Camaná', 'Caravelí', 'Castilla', 'Caylloma', 'Condesuyos', 'Islay', 'La Unión'],
        'Cusco' => ['Cusco', 'Acomayo', 'Anta', 'Calca', 'Canas', 'Canchis', 'Chumbivilcas', 'Espinar', 'La Convención', 'Paruro', 'Paucartambo', 'Quispicanchi', 'Urubamba'],
        'La Libertad' => ['Trujillo', 'Ascope', 'Bolívar', 'Chepén', 'Gran Chimú', 'Julcán', 'Otuzco', 'Pacasmayo', 'Pataz', 'Sánchez Carrión', 'Santiago de Chuco', 'Virú'],
        'Lambayeque' => ['Chiclayo', 'Ferreñafe', 'Lambayeque'],
        'Piura' => ['Piura', 'Ayabaca', 'Huancabamba', 'Morropón', 'Paita', 'Sullana', 'Talara', 'Sechura'],
        'Cajamarca' => ['Cajamarca', 'Cajabamba', 'Celendín', 'Chota', 'Contumazá', 'Cutervo', 'Hualgayoc', 'Jaén', 'San Ignacio', 'San Marcos', 'San Miguel', 'San Pablo', 'Santa Cruz'],
        'Ica' => ['Ica', 'Chincha', 'Nazca', 'Palpa', 'Pisco'],
        'Junín' => ['Huancayo', 'Chanchamayo', 'Chupaca', 'Concepción', 'Jauja', 'Junín', 'Satipo', 'Tarma', 'Yauli'],
        'San Martín' => ['Moyobamba', 'Bellavista', 'El Dorado', 'Huallaga', 'Lamas', 'Mariscal Cáceres', 'Picota', 'Rioja', 'San Martín', 'Tocache'],
        'Ucayali' => ['Coronel Portillo', 'Atalaya', 'Padre Abad', 'Purus']
    ];
    return $provincias[$departamento] ?? [];
}

function getDistritosPorProvincia($departamento, $provincia) {
    $distritos = [
        'Lima' => [
            'Lima' => ['Miraflores', 'San Isidro', 'San Borja', 'Surco', 'La Molina', 'Magdalena', 'Pueblo Libre', 'San Miguel', 'Jesus Maria', 'Lince', 'Breña', 'Rimac', 'Cercado de Lima', 'San Juan de Lurigancho', 'Ate', 'Santa Anita', 'Los Olivos', 'Independencia', 'Comas', 'Carabayllo', 'Puente Piedra', 'Villa El Salvador', 'Villa Maria del Triunfo', 'San Juan de Miraflores', 'Barranco', 'Chorrillos'],
            'Barranca' => ['Barranca', 'Paramonga', 'Pativilca', 'Supe', 'Supe Puerto'],
            'Cañete' => ['San Vicente de Cañete', 'Asia', 'Calango', 'Cerro Azul', 'Chilca', 'Coayllo', 'Imperial', 'Lunahuaná', 'Mala', 'Nuevo Imperial', 'Pacarán', 'Quilmaná', 'San Antonio', 'San Luis', 'Santa Cruz de Flores', 'Zúñiga']
        ],
        'Callao' => [
            'Callao' => ['Callao', 'Bellavista', 'Carmen de la Legua', 'La Perla', 'La Punta', 'Ventanilla', 'Mi Perú']
        ],
        'Arequipa' => [
            'Arequipa' => ['Arequipa', 'Alto Selva Alegre', 'Cayma', 'Cerro Colorado', 'Characato', 'Chiguata', 'Jacobo Hunter', 'José Luis Bustamante', 'La Joya', 'Mariano Melgar', 'Miraflores', 'Mollebaya', 'Paucarpata', 'Pocsi', 'Polobaya', 'Quequeña', 'Sabandía', 'Sachaca', 'San Juan de Siguas', 'San Juan de Tarucani', 'Santa Isabel de Siguas', 'Santa Rita de Siguas', 'Socabaya', 'Tiabaya', 'Uchumayo', 'Vitor', 'Yanahuara', 'Yarabamba', 'Yura']
        ],
        'Cusco' => [
            'Cusco' => ['Cusco', 'San Jerónimo', 'San Sebastián', 'Santiago', 'Saylla', 'Wanchaq']
        ],
        'La Libertad' => [
            'Trujillo' => ['Trujillo', 'El Porvenir', 'Florencia de Mora', 'Huanchaco', 'La Esperanza', 'Laredo', 'Moche', 'Poroto', 'Salaverry', 'Simbal', 'Víctor Larco Herrera']
        ],
        'Lambayeque' => [
            'Chiclayo' => ['Chiclayo', 'Chongoyape', 'Eten', 'Eten Puerto', 'José Leonardo Ortiz', 'La Victoria', 'Lagunas', 'Monsefú', 'Nueva Arica', 'Oyotún', 'Picsi', 'Pimentel', 'Reque', 'Santa Rosa', 'Saña', 'Cayalti', 'Patapo', 'Pomalca', 'Pucalá', 'Tumán']
        ],
        'Piura' => [
            'Piura' => ['Piura', 'Castilla', 'Catacaos', 'Cura Mori', 'El Tallán', 'La Arena', 'La Unión', 'Las Lomas', 'Tambo Grande', 'Vea']
        ],
        'Cajamarca' => [
            'Cajamarca' => ['Cajamarca', 'Asunción', 'Chetilla', 'Cospán', 'Encañada', 'Jesús', 'Llacanora', 'Los Baños del Inca', 'Magdalena', 'Matará', 'Namora', 'San Juan de Cutervo', 'San Marcos']
        ],
        'Ica' => [
            'Ica' => ['Ica', 'La Tinguiña', 'Los Aquijes', 'Ocucaje', 'Pachacutec', 'Parcona', 'Pueblo Nuevo', 'Salas', 'San José de los Molinos', 'San Juan Bautista', 'Santiago', 'Subtanjalla', 'Tate', 'Yauca del Rosario']
        ],
        'Junín' => [
            'Huancayo' => ['Huancayo', 'Carhuacallanga', 'Chacapampa', 'Chicche', 'Chilca', 'Chongos Alto', 'Chupuro', 'Colca', 'Cullhuas', 'El Tambo', 'Huacrapuquio', 'Hualhuas', 'Huancan', 'Huasicancha', 'Huayucachi', 'Ingenio', 'Pariahuanca', 'Pilcomayo', 'Pucara', 'Quichuay', 'Quilcas', 'San Agustín', 'San Jerónimo de Tunan', 'San Pedro de Saño', 'Santo Domingo de Acobamba', 'Sapallanga', 'Sicaya', 'Viques']
        ],
        'San Martín' => [
            'Moyobamba' => ['Moyobamba', 'Calzada', 'Habana', 'Jepelacio', 'Soritor', 'Yantaló']
        ],
        'Ucayali' => [
            'Coronel Portillo' => ['Callería', 'Campoverde', 'Iparía', 'Manantay', 'Masisea', 'Nueva Requena', 'Yarinacocha']
        ]
    ];
    return $distritos[$departamento][$provincia] ?? [];
}

// ==================== MODELOS ====================

class User {
    public static function create($nombre, $email, $telefono, $password) {
        $pdo = getDB();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, email, telefono, password_hash) VALUES (?, ?, ?, ?)");
        return $stmt->execute([$nombre, $email, $telefono, $hash]);
    }
    
    public static function findByEmail($email) {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->fetch();
    }
    
    public static function findById($id) {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
    
    public static function update($id, $data) {
        $pdo = getDB();
        $sql = "UPDATE usuarios SET nombre=?, telefono=?";
        $params = [$data['nombre'], $data['telefono']];
        
        if (isset($data['avatar'])) {
            $sql .= ", avatar=?";
            $params[] = $data['avatar'];
        }
        
        $sql .= " WHERE id=?";
        $params[] = $id;
        
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    }
    
    public static function updatePassword($id, $password) {
        $pdo = getDB();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ?");
        return $stmt->execute([$hash, $id]);
    }
    
    public static function updateEmail($id, $email) {
        $pdo = getDB();
        $stmt = $pdo->prepare("UPDATE usuarios SET email = ? WHERE id = ?");
        return $stmt->execute([$email, $id]);
    }
    
    public static function getStats($id) {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT 
                (SELECT COUNT(*) FROM servicios WHERE usuario_id = ?) as total_servicios
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
}

class Servicio {
    public static function create($data) {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            INSERT INTO servicios (usuario_id, titulo, descripcion, precio, imagen_principal, departamento, provincia, distrito, tiempo_publicacion, fecha_expiracion) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        return $stmt->execute([
            $data['usuario_id'], 
            $data['titulo'],
            $data['descripcion'], 
            $data['precio'], 
            $data['imagen_principal'],
            $data['departamento'],
            $data['provincia'],
            $data['distrito'],
            $data['tiempo_publicacion'],
            $data['fecha_expiracion']
        ]);
    }
    
    public static function addImage($servicio_id, $imagen_url, $orden = 0) {
        $pdo = getDB();
        $stmt = $pdo->prepare("INSERT INTO imagenes_servicio (servicio_id, imagen_url, orden) VALUES (?, ?, ?)");
        return $stmt->execute([$servicio_id, $imagen_url, $orden]);
    }
    
    public static function getImages($servicio_id) {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM imagenes_servicio WHERE servicio_id = ? ORDER BY orden ASC");
        $stmt->execute([$servicio_id]);
        return $stmt->fetchAll();
    }
    
    public static function getAll($limit = 10, $offset = 0, $buscar = null) {
        $pdo = getDB();
        $sql = "
            SELECT s.*, u.nombre as vendedor, u.avatar, u.telefono as vendedor_telefono,
                   (SELECT COUNT(*) FROM imagenes_servicio WHERE servicio_id = s.id) as imagenes_count
            FROM servicios s 
            JOIN usuarios u ON s.usuario_id = u.id 
            WHERE (s.fecha_expiracion IS NULL OR s.fecha_expiracion > NOW())
        ";
        $params = [];
        
        if ($buscar) {
            $sql .= " AND (s.titulo LIKE ? OR s.descripcion LIKE ? OR s.departamento LIKE ? OR s.provincia LIKE ? OR s.distrito LIKE ? OR u.nombre LIKE ?)";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
        }
        
        $sql .= " ORDER BY s.destacado DESC, s.fecha_publicacion DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    public static function countAll($buscar = null) {
        $pdo = getDB();
        $sql = "SELECT COUNT(*) FROM servicios s JOIN usuarios u ON s.usuario_id = u.id WHERE (s.fecha_expiracion IS NULL OR s.fecha_expiracion > NOW())";
        $params = [];
        
        if ($buscar) {
            $sql .= " AND (s.titulo LIKE ? OR s.descripcion LIKE ? OR s.departamento LIKE ? OR s.provincia LIKE ? OR s.distrito LIKE ? OR u.nombre LIKE ?)";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
            $params[] = "%$buscar%";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }
    
    public static function findById($id) {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT s.*, u.nombre as vendedor, u.telefono as vendedor_telefono, u.email, u.avatar,
                   (SELECT COUNT(*) FROM imagenes_servicio WHERE servicio_id = s.id) as imagenes_count
            FROM servicios s 
            JOIN usuarios u ON s.usuario_id = u.id 
            WHERE s.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
    
    public static function incrementVisits($id) {
        $pdo = getDB();
        $stmt = $pdo->prepare("UPDATE servicios SET visitas = visitas + 1 WHERE id = ?");
        return $stmt->execute([$id]);
    }
    
    public static function getByUser($usuario_id) {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT s.*
            FROM servicios s 
            WHERE s.usuario_id = ? 
            ORDER BY s.fecha_publicacion DESC
        ");
        $stmt->execute([$usuario_id]);
        return $stmt->fetchAll();
    }
    
    public static function update($id, $data) {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            UPDATE servicios 
            SET titulo=?, descripcion=?, precio=?, imagen_principal=?, departamento=?, provincia=?, distrito=?, tiempo_publicacion=?, fecha_expiracion=? 
            WHERE id=? AND usuario_id=?
        ");
        return $stmt->execute([
            $data['titulo'], 
            $data['descripcion'], 
            $data['precio'],
            $data['imagen_principal'],
            $data['departamento'],
            $data['provincia'],
            $data['distrito'],
            $data['tiempo_publicacion'],
            $data['fecha_expiracion'],
            $id, 
            $data['usuario_id']
        ]);
    }
    
    public static function delete($id, $usuario_id) {
        $pdo = getDB();
        $stmt = $pdo->prepare("DELETE FROM servicios WHERE id = ? AND usuario_id = ?");
        return $stmt->execute([$id, $usuario_id]);
    }
    
    public static function getRecientes($limit = 4, $excluir_id = null) {
        $pdo = getDB();
        $sql = "
            SELECT s.*, u.nombre as vendedor
            FROM servicios s 
            JOIN usuarios u ON s.usuario_id = u.id 
            WHERE (s.fecha_expiracion IS NULL OR s.fecha_expiracion > NOW())
        ";
        $params = [];
        
        if ($excluir_id) {
            $sql .= " AND s.id != ?";
            $params[] = $excluir_id;
        }
        
        $sql .= " ORDER BY s.fecha_publicacion DESC LIMIT ?";
        $params[] = $limit;
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    public static function getDestacados($limit = 4) {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT s.*, u.nombre as vendedor
            FROM servicios s 
            JOIN usuarios u ON s.usuario_id = u.id 
            WHERE s.destacado = TRUE AND (s.fecha_expiracion IS NULL OR s.fecha_expiracion > NOW())
            ORDER BY s.fecha_publicacion DESC 
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }
}

// ==================== FUNCIONES DE VISTA ====================

function url($action = '', $params = []) {
    $url = $_SERVER['SCRIPT_NAME'];
    if ($action) {
        $url .= '?action=' . $action;
        foreach ($params as $key => $value) {
            $url .= '&' . $key . '=' . urlencode($value);
        }
    }
    return $url;
}

function redirect($action = '', $params = []) {
    header('Location: ' . url($action, $params));
    exit;
}

function mostrarHeader($titulo = 'Inicio') {
    $userName = $_SESSION['user_name'] ?? null;
    $userAvatar = $_SESSION['user_avatar'] ?? null;
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="description" content="Encuentra y contrata servicios profesionales en Perú">
        <title><?= sanitize($titulo) ?> - <?= SITE_NAME ?></title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
        <style>
            :root {
                --primary-color: #e8437a;
                --primary-dark: #c9356a;
                --primary-light: #fce4ec;
                --primary-gradient: linear-gradient(135deg, #e8437a 0%, #c9356a 50%, #a8255a 100%);
                --primary-soft: #f8e1ec;
                --secondary-color: #2d3436;
                --gray-bg: #f5f7fa;
                --shadow-sm: 0 2px 8px rgba(232, 67, 122, 0.10);
                --shadow-md: 0 4px 16px rgba(232, 67, 122, 0.15);
                --shadow-lg: 0 8px 32px rgba(232, 67, 122, 0.20);
                --border-radius: 14px;
                --card-radius: 12px;
            }
            
            * { box-sizing: border-box; }
            
            body {
                background: var(--gray-bg);
                font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
                color: var(--secondary-color);
                line-height: 1.5;
            }
            
            /* ===== NAVBAR ===== */
            .navbar {
                background: white !important;
                box-shadow: var(--shadow-sm);
                padding: 0.5rem 0;
            }
            
            .navbar-brand {
                font-weight: 800;
                background: var(--primary-gradient);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                font-size: 1.4rem;
                letter-spacing: -0.5px;
            }
            
            .navbar-brand i {
                font-size: 1.6rem;
                background: var(--primary-gradient);
                color: white;
                padding: 5px 8px;
                border-radius: 10px;
                margin-right: 8px;
                -webkit-text-fill-color: white;
            }
            
            .nav-link {
                font-weight: 500;
                color: var(--secondary-color) !important;
                transition: color 0.2s;
                padding: 0.4rem 0.75rem;
                font-size: 0.9rem;
            }
            
            .nav-link:hover {
                color: var(--primary-color) !important;
            }
            
            .btn-primary-custom {
                background: var(--primary-gradient);
                border: none;
                color: white;
                font-weight: 600;
                padding: 0.4rem 1.2rem;
                border-radius: 50px;
                transition: all 0.3s;
                font-size: 0.9rem;
                box-shadow: 0 2px 12px rgba(232, 67, 122, 0.30);
            }
            
            .btn-primary-custom:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 20px rgba(232, 67, 122, 0.40);
                color: white;
            }
            
            .btn-outline-primary-custom {
                border: 2px solid var(--primary-color);
                color: var(--primary-color);
                font-weight: 600;
                padding: 0.4rem 1.2rem;
                border-radius: 50px;
                transition: all 0.3s;
                font-size: 0.9rem;
                background: transparent;
            }
            
            .btn-outline-primary-custom:hover {
                background: var(--primary-gradient);
                color: white;
                transform: translateY(-2px);
                box-shadow: var(--shadow-md);
                border-color: transparent;
            }
            
            .avatar-circle {
                width: 34px;
                height: 34px;
                border-radius: 50%;
                object-fit: cover;
                border: 2px solid var(--primary-light);
            }
            
            .avatar-large {
                width: 100px;
                height: 100px;
                border-radius: 50%;
                object-fit: cover;
                border: 3px solid white;
                box-shadow: var(--shadow-sm);
            }
            
            /* ===== SEARCH BAR ===== */
            .search-bar-fixed {
                position: sticky;
                top: 68px;
                z-index: 999;
                background: white;
                padding: 0.75rem 0;
                box-shadow: var(--shadow-sm);
                margin-bottom: 1.5rem;
                border-bottom: 1px solid rgba(232, 67, 122, 0.08);
            }
            
            .search-bar-fixed .input-group {
                max-width: 650px;
                margin: 0 auto;
            }
            
            .search-bar-fixed .form-control {
                border-radius: 50px 0 0 50px;
                padding: 0.5rem 1.2rem;
                border: 2px solid #e9ecef;
                font-size: 0.9rem;
                transition: border-color 0.3s;
            }
            
            .search-bar-fixed .form-control:focus {
                border-color: var(--primary-color);
                box-shadow: 0 0 0 3px rgba(232, 67, 122, 0.15);
            }
            
            .search-bar-fixed .btn {
                border-radius: 0 50px 50px 0;
                padding: 0.5rem 1.2rem;
            }
            
            .search-hint {
                font-size: 0.75rem;
                color: #6c757d;
                text-align: center;
                margin-top: 0.3rem;
            }
            
            .search-hint i {
                color: var(--primary-color);
            }
            
            /* ===== TARJETAS DE SERVICIOS - 40% IMAGEN / 60% TEXTO ===== */
            .services-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 1.25rem;
            }
            
            .service-card {
                background: white;
                border-radius: var(--card-radius);
                overflow: hidden;
                box-shadow: var(--shadow-sm);
                transition: all 0.3s ease;
                border: 1px solid rgba(232, 67, 122, 0.06);
                display: flex;
                flex-direction: row;
                height: 220px;
            }
            
            .service-card:hover {
                box-shadow: var(--shadow-md);
                transform: translateY(-3px);
                border-color: rgba(232, 67, 122, 0.15);
            }
            
            /* 40% IMAGEN */
            .service-card .card-img-col {
                width: 40%;
                min-width: 40%;
                height: 100%;
                flex-shrink: 0;
                position: relative;
                overflow: hidden;
                background: #f1f3f5;
            }
            
            .service-card .card-img-col img {
                width: 100%;
                height: 100%;
                object-fit: cover;
                transition: transform 0.4s ease;
            }
            
            .service-card:hover .card-img-col img {
                transform: scale(1.03);
            }
            
            .service-card .card-img-col .img-placeholder {
                display: flex;
                align-items: center;
                justify-content: center;
                height: 100%;
                color: #adb5bd;
                font-size: 3rem;
                background: #f8f9fa;
            }
            
            /* 60% TEXTO */
            .service-card .card-body-col {
                width: 60%;
                padding: 0.75rem 1rem;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                overflow: hidden;
            }
            
            .service-card .card-body-col .card-title {
                font-size: 0.95rem;
                font-weight: 600;
                margin-bottom: 0.1rem;
                color: var(--secondary-color);
                display: -webkit-box;
                -webkit-line-clamp: 1;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }
            
            .service-card .card-body-col .card-title a {
                color: inherit;
                text-decoration: none;
            }
            
            .service-card .card-body-col .card-title a:hover {
                color: var(--primary-color);
            }
            
            .service-card .card-body-col .price-tag {
                font-size: 1.1rem;
                font-weight: 700;
                background: var(--primary-gradient);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                margin-bottom: 0.1rem;
            }
            
            .service-card .card-body-col .descripcion-corta {
                font-size: 0.8rem;
                color: #6c757d;
                display: -webkit-box;
                -webkit-line-clamp: 4;
                -webkit-box-orient: vertical;
                overflow: hidden;
                margin-bottom: 0.25rem;
                line-height: 1.4;
                flex: 1;
            }
            
            .service-card .card-body-col .service-meta {
                font-size: 0.7rem;
                color: #6c757d;
                display: flex;
                align-items: center;
                gap: 0.4rem;
                flex-wrap: wrap;
                margin-top: 0.2rem;
            }
            
            .service-card .card-body-col .service-meta .badge-expiracion {
                background: #fff3cd;
                color: #856404;
                padding: 1px 10px;
                border-radius: 50px;
                font-weight: 500;
                font-size: 0.6rem;
            }
            
            .service-card .card-body-col .service-meta .meta-item {
                display: flex;
                align-items: center;
                gap: 2px;
            }
            
            .service-card .card-body-col .service-footer {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-top: 0.3rem;
                padding-top: 0.3rem;
                border-top: 1px solid #f1f3f5;
            }
            
            .service-card .card-body-col .service-footer .action-buttons {
                display: flex;
                gap: 6px;
                width: 100%;
                justify-content: flex-end;
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-action {
                padding: 6px 14px;
                border-radius: 50px;
                border: none;
                font-size: 0.75rem;
                font-weight: 600;
                transition: all 0.2s;
                text-decoration: none;
                display: inline-flex;
                align-items: center;
                gap: 4px;
                cursor: pointer;
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-action i {
                font-size: 0.85rem;
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-action:hover {
                transform: scale(1.05);
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-whatsapp {
                background: #25D366;
                color: white;
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-whatsapp:hover {
                background: #1da851;
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-phone {
                background: #4CAF50;
                color: white;
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-phone:hover {
                background: #388E3C;
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-detail {
                background: var(--primary-gradient);
                color: white;
            }
            
            .service-card .card-body-col .service-footer .action-buttons .btn-detail:hover {
                box-shadow: 0 2px 12px rgba(232, 67, 122, 0.30);
            }
            
            .service-card .badge-destacado {
                position: absolute;
                top: 8px;
                left: 8px;
                background: var(--primary-gradient);
                color: white;
                font-size: 0.6rem;
                font-weight: 700;
                padding: 2px 10px;
                border-radius: 50px;
                z-index: 2;
                box-shadow: 0 2px 8px rgba(232, 67, 122, 0.30);
            }
            
            .service-card .badge-imagenes {
                position: absolute;
                bottom: 8px;
                right: 8px;
                background: rgba(0,0,0,0.6);
                color: white;
                font-size: 0.6rem;
                padding: 2px 10px;
                border-radius: 50px;
                z-index: 2;
                backdrop-filter: blur(4px);
            }
            
            /* ===== CARRUSEL EN TARJETA ===== */
            .card-carousel {
                width: 100%;
                height: 100%;
                position: relative;
            }
            
            .card-carousel .carousel-inner {
                height: 100%;
            }
            
            .card-carousel .carousel-item {
                height: 100%;
            }
            
            .card-carousel .carousel-item img {
                width: 100%;
                height: 100%;
                object-fit: cover;
            }
            
            .card-carousel .carousel-control-prev,
            .card-carousel .carousel-control-next {
                width: 22px;
                height: 22px;
                background: rgba(0,0,0,0.5);
                border-radius: 50%;
                top: 50%;
                transform: translateY(-50%);
                opacity: 0.6;
                transition: all 0.3s;
                z-index: 3;
            }
            
            .card-carousel .carousel-control-prev {
                left: 3px;
            }
            
            .card-carousel .carousel-control-next {
                right: 3px;
            }
            
            .card-carousel .carousel-control-prev:hover,
            .card-carousel .carousel-control-next:hover {
                opacity: 1;
                background: var(--primary-color);
            }
            
            .card-carousel .carousel-control-prev-icon,
            .card-carousel .carousel-control-next-icon {
                width: 10px;
                height: 10px;
            }
            
            .card-carousel .carousel-indicators {
                bottom: 3px;
                margin: 0;
                z-index: 3;
            }
            
            .card-carousel .carousel-indicators button {
                width: 4px;
                height: 4px;
                border-radius: 50%;
                background: rgba(255,255,255,0.5);
                border: none;
                margin: 0 2px;
                padding: 0;
            }
            
            .card-carousel .carousel-indicators button.active {
                background: white;
                width: 10px;
                border-radius: 4px;
            }
            
            /* ===== RESPONSIVE ===== */
            @media (max-width: 768px) {
                .services-grid {
                    grid-template-columns: 1fr;
                }
                
                .service-card {
                    height: 200px;
                }
                
                .search-bar-fixed {
                    top: 62px;
                }
                
                .navbar-brand {
                    font-size: 1.2rem;
                }
                
                .service-card .card-body-col .service-footer .action-buttons .btn-action {
                    padding: 4px 10px;
                    font-size: 0.65rem;
                }
            }
            
            @media (max-width: 576px) {
                .service-card {
                    height: 180px;
                }
                
                .service-card .card-body-col .card-title {
                    font-size: 0.85rem;
                }
                
                .service-card .card-body-col .price-tag {
                    font-size: 0.95rem;
                }
                
                .service-card .card-body-col .descripcion-corta {
                    font-size: 0.7rem;
                    -webkit-line-clamp: 3;
                }
            }
            
            @media (min-width: 769px) and (max-width: 992px) {
                .services-grid {
                    grid-template-columns: 1fr 1fr;
                }
            }
            
            /* ===== OTROS ===== */
            .stats-card {
                background: white;
                padding: 1.2rem;
                border-radius: var(--border-radius);
                text-align: center;
                box-shadow: var(--shadow-sm);
                transition: all 0.3s;
                border: 1px solid rgba(232, 67, 122, 0.06);
            }
            
            .stats-card:hover {
                transform: translateY(-3px);
                box-shadow: var(--shadow-md);
            }
            
            .stats-number {
                font-size: 2rem;
                font-weight: 800;
                background: var(--primary-gradient);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                line-height: 1;
            }
            
            .stats-label {
                color: #6c757d;
                font-size: 0.85rem;
                margin-top: 0.3rem;
            }
            
            .sidebar-menu .list-group-item {
                border: none;
                border-radius: 8px;
                margin-bottom: 3px;
                font-weight: 500;
                padding: 0.6rem 1rem;
                transition: all 0.2s;
                font-size: 0.9rem;
            }
            
            .sidebar-menu .list-group-item:hover {
                background: var(--primary-soft);
                color: var(--primary-color);
            }
            
            .sidebar-menu .list-group-item.active {
                background: var(--primary-gradient);
                color: white;
            }
            
            .sidebar-menu .list-group-item i {
                width: 22px;
            }
            
            .toast-container {
                position: fixed;
                top: 80px;
                right: 20px;
                z-index: 9999;
            }
            
            .toast-custom {
                background: white;
                border-radius: var(--border-radius);
                box-shadow: var(--shadow-lg);
                padding: 0.75rem 1.2rem;
                margin-bottom: 0.5rem;
                min-width: 280px;
                animation: slideIn 0.3s ease;
            }
            
            @keyframes slideIn {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(10px); }
                to { opacity: 1; transform: translateY(0); }
            }
            
            .animate-fade {
                animation: fadeIn 0.4s ease forwards;
            }
            
            .toast-custom.success { border-left: 4px solid #28a745; }
            .toast-custom.error { border-left: 4px solid #dc3545; }
            .toast-custom.info { border-left: 4px solid #17a2b8; }
            
            ::-webkit-scrollbar {
                width: 6px;
                height: 6px;
            }
            
            ::-webkit-scrollbar-track {
                background: #f1f1f1;
                border-radius: 10px;
            }
            
            ::-webkit-scrollbar-thumb {
                background: var(--primary-color);
                border-radius: 10px;
            }
            
            ::-webkit-scrollbar-thumb:hover {
                background: var(--primary-dark);
            }
            
            .carousel-item {
                transition: transform 1.5s ease-in-out !important;
            }
            
            .carousel-fade .carousel-item {
                transition: opacity 1.5s ease-in-out !important;
            }
            
            .badge-rosado {
                background: var(--primary-gradient);
                color: white;
                padding: 2px 12px;
                border-radius: 50px;
                font-size: 0.7rem;
                font-weight: 600;
            }
            
            .section-title {
                font-weight: 700;
                color: var(--secondary-color);
                margin-bottom: 0.5rem;
            }
            
            .section-title i {
                color: var(--primary-color);
            }
            
            .text-rosado {
                color: var(--primary-color);
            }
            
            .bg-rosado-soft {
                background: var(--primary-soft);
            }
            
            /* Inputs con estilo mejorado */
            .form-control, .form-select {
                border-radius: 10px !important;
                border: 2px solid #e9ecef !important;
                transition: border-color 0.3s, box-shadow 0.3s !important;
                padding: 0.6rem 1rem !important;
            }
            
            .form-control:focus, .form-select:focus {
                border-color: var(--primary-color) !important;
                box-shadow: 0 0 0 3px rgba(232, 67, 122, 0.15) !important;
            }
            
            .input-group-text {
                background: var(--primary-soft) !important;
                color: var(--primary-color) !important;
                border: 2px solid #e9ecef !important;
                border-right: none !important;
                border-radius: 10px 0 0 10px !important;
                font-weight: 600 !important;
            }
            
            .input-group .form-control {
                border-radius: 0 10px 10px 0 !important;
                border-left: none !important;
            }
        </style>
    </head>
    <body>
        <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top">
            <div class="container">
                <a class="navbar-brand" href="<?= url() ?>">
                    <i class="bi bi-tools"></i> <?= SITE_NAME ?>
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarNav">
                    <ul class="navbar-nav ms-auto align-items-center gap-2">
                        <?php if ($userName): ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" 
                                   id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                                    <?php if ($userAvatar): ?>
                                        <img src="<?= $userAvatar ?>" class="avatar-circle me-1" alt="Avatar">
                                    <?php else: ?>
                                        <i class="bi bi-person-circle fs-4 me-1"></i>
                                    <?php endif; ?>
                                    <span class="d-none d-sm-inline"><?= sanitize($userName) ?></span>
                                </a>
                                <ul class="dropdown-menu dropdown-menu-end shadow">
                                    <li><a class="dropdown-item" href="<?= url('dashboard') ?>">
                                        <i class="bi bi-speedometer2"></i> Panel
                                    </a></li>
                                    <li><a class="dropdown-item" href="<?= url('perfil') ?>">
                                        <i class="bi bi-person"></i> Mi perfil
                                    </a></li>
                                    <li><a class="dropdown-item" href="<?= url('mis-servicios') ?>">
                                        <i class="bi bi-list-ul"></i> Mis servicios
                                    </a></li>
                                    <li><a class="dropdown-item" href="<?= url('configuracion') ?>">
                                        <i class="bi bi-gear"></i> Configuración
                                    </a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item text-danger" href="<?= url('logout') ?>">
                                        <i class="bi bi-box-arrow-right"></i> Cerrar sesión
                                    </a></li>
                                </ul>
                            </li>
                            <li class="nav-item">
                                <a href="<?= url('publicar') ?>" class="btn btn-primary-custom">
                                    <i class="bi bi-plus-circle"></i> Publicar
                                </a>
                            </li>
                        <?php else: ?>
                            <li class="nav-item">
                                <a class="nav-link" href="<?= url('login') ?>">
                                    <i class="bi bi-box-arrow-in-right fs-5"></i>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="btn btn-primary-custom" href="<?= url('register') ?>">Registrarse</a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </nav>
        
        <main>
    <?php
}

function mostrarFooter() {
    ?>
        </main>
        
        <footer class="bg-white mt-5 py-4 border-top">
            <div class="container">
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <h6 class="fw-bold" style="background: var(--primary-gradient); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
                            <i class="bi bi-tools" style="-webkit-text-fill-color: var(--primary-color);"></i> <?= SITE_NAME ?>
                        </h6>
                        <p class="text-muted small">Encuentra y contrata servicios profesionales en todo Perú.</p>
                        <div class="d-flex gap-3">
                            <a href="#" class="text-muted"><i class="bi bi-facebook fs-5"></i></a>
                            <a href="#" class="text-muted"><i class="bi bi-instagram fs-5"></i></a>
                            <a href="#" class="text-muted"><i class="bi bi-twitter fs-5"></i></a>
                            <a href="#" class="text-muted"><i class="bi bi-youtube fs-5"></i></a>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <h6 class="fw-bold">Enlaces rápidos</h6>
                        <ul class="list-unstyled small">
                            <li><a href="<?= url() ?>" class="text-decoration-none text-muted">Inicio</a></li>
                            <li><a href="<?= url('publicar') ?>" class="text-decoration-none text-muted">Publicar servicio</a></li>
                            <li><a href="#" class="text-decoration-none text-muted">Términos y condiciones</a></li>
                            <li><a href="#" class="text-decoration-none text-muted">Política de privacidad</a></li>
                        </ul>
                    </div>
                    <div class="col-md-4 mb-3">
                        <h6 class="fw-bold">Contacto</h6>
                        <p class="text-muted small">
                            <i class="bi bi-envelope"></i> info@milky.com<br>
                            <i class="bi bi-phone"></i> +51 999 999 999<br>
                            <i class="bi bi-clock"></i> Lunes a Viernes 9:00 - 18:00
                        </p>
                    </div>
                </div>
                <hr>
                <p class="text-center text-muted small mb-0">
                    &copy; <?= date('Y') ?> <?= SITE_NAME ?> - Todos los derechos reservados
                </p>
            </div>
        </footer>
        
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Auto-carrusel solo en el detalle
                var detalleCarousel = document.getElementById('carouselDetalle');
                if (detalleCarousel) {
                    new bootstrap.Carousel(detalleCarousel, {
                        interval: 2500,
                        wrap: true,
                        ride: 'carousel'
                    });
                }
                
                // Carruseles de tarjetas sin auto-cambio
                document.querySelectorAll('.card-carousel').forEach(function(carousel) {
                    new bootstrap.Carousel(carousel, {
                        interval: false,
                        wrap: true,
                        ride: false
                    });
                });
            });
            
            function eliminarServicio(id) {
                if (confirm('¿Estás seguro de eliminar este servicio? Esta acción no se puede deshacer.')) {
                    window.location.href = '<?= url('eliminar-servicio') ?>&id=' + id;
                }
            }
            
            // Función para cargar provincias según departamento
            function cargarProvincias() {
                var departamento = document.getElementById('departamento').value;
                var provinciaSelect = document.getElementById('provincia');
                var distritoSelect = document.getElementById('distrito');
                
                // Limpiar selects
                provinciaSelect.innerHTML = '<option value="">Selecciona provincia</option>';
                distritoSelect.innerHTML = '<option value="">Selecciona distrito</option>';
                
                if (departamento) {
                    fetch('?action=get_provincias&departamento=' + encodeURIComponent(departamento))
                        .then(response => response.json())
                        .then(data => {
                            data.forEach(function(provincia) {
                                var option = document.createElement('option');
                                option.value = provincia;
                                option.textContent = provincia;
                                provinciaSelect.appendChild(option);
                            });
                        });
                }
            }
            
            // Función para cargar distritos según provincia
            function cargarDistritos() {
                var departamento = document.getElementById('departamento').value;
                var provincia = document.getElementById('provincia').value;
                var distritoSelect = document.getElementById('distrito');
                
                distritoSelect.innerHTML = '<option value="">Selecciona distrito</option>';
                
                if (departamento && provincia) {
                    fetch('?action=get_distritos&departamento=' + encodeURIComponent(departamento) + '&provincia=' + encodeURIComponent(provincia))
                        .then(response => response.json())
                        .then(data => {
                            data.forEach(function(distrito) {
                                var option = document.createElement('option');
                                option.value = distrito;
                                option.textContent = distrito;
                                distritoSelect.appendChild(option);
                            });
                        });
                }
            }
            
            document.querySelectorAll('[data-confirm]').forEach(el => {
                el.addEventListener('click', function(e) {
                    if (!confirm(this.dataset.confirm)) {
                        e.preventDefault();
                    }
                });
            });
        </script>
    </body>
    </html>
    <?php
}

function mostrarAlertas() {
    $toasts = [];
    
    if (isset($_SESSION['error'])) {
        $toasts[] = ['type' => 'error', 'message' => $_SESSION['error']];
        unset($_SESSION['error']);
    }
    if (isset($_SESSION['success'])) {
        $toasts[] = ['type' => 'success', 'message' => $_SESSION['success']];
        unset($_SESSION['success']);
    }
    if (isset($_SESSION['info'])) {
        $toasts[] = ['type' => 'info', 'message' => $_SESSION['info']];
        unset($_SESSION['info']);
    }
    
    if (empty($toasts)) return;
    ?>
    <div class="toast-container">
        <?php foreach ($toasts as $toast): ?>
            <div class="toast-custom <?= $toast['type'] ?> animate-fade" style="cursor: pointer;" onclick="this.remove()">
                <div class="d-flex align-items-center">
                    <i class="bi bi-<?= $toast['type'] === 'success' ? 'check-circle' : ($toast['type'] === 'error' ? 'exclamation-circle' : 'info-circle') ?> 
                       fs-5 me-2 <?= $toast['type'] === 'success' ? 'text-success' : ($toast['type'] === 'error' ? 'text-danger' : 'text-info') ?>">
                    </i>
                    <div class="flex-grow-1"><?= sanitize($toast['message']) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <script>
        setTimeout(() => {
            document.querySelectorAll('.toast-custom').forEach(el => {
                el.style.opacity = '0';
                el.style.transform = 'translateX(100%)';
                setTimeout(() => el.remove(), 300);
            });
        }, 1500);
    </script>
    <?php
}

function mostrarPaginacion($total, $porPagina = 10, $paginaActual = 1) {
    $totalPaginas = ceil($total / $porPagina);
    if ($totalPaginas <= 1) return;
    
    $params = $_GET;
    unset($params['page']);
    $baseUrl = url('', $params);
    ?>
    <nav aria-label="Paginación">
        <ul class="pagination justify-content-center">
            <li class="page-item <?= $paginaActual <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= $baseUrl . '&page=' . ($paginaActual - 1) ?>" aria-label="Anterior">
                    <i class="bi bi-chevron-left"></i>
                </a>
            </li>
            <?php
            $start = max(1, $paginaActual - 2);
            $end = min($totalPaginas, $paginaActual + 2);
            
            if ($start > 1) {
                echo '<li class="page-item"><a class="page-link" href="' . $baseUrl . '&page=1">1</a></li>';
                if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            }
            
            for ($i = $start; $i <= $end; $i++):
            ?>
                <li class="page-item <?= $i == $paginaActual ? 'active' : '' ?>">
                    <a class="page-link" href="<?= $baseUrl . '&page=' . $i ?>"><?= $i ?></a>
                </li>
            <?php endfor;
            
            if ($end < $totalPaginas) {
                if ($end < $totalPaginas - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                echo '<li class="page-item"><a class="page-link" href="' . $baseUrl . '&page=' . $totalPaginas . '">' . $totalPaginas . '</a></li>';
            }
            ?>
            <li class="page-item <?= $paginaActual >= $totalPaginas ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= $baseUrl . '&page=' . ($paginaActual + 1) ?>" aria-label="Siguiente">
                    <i class="bi bi-chevron-right"></i>
                </a>
            </li>
        </ul>
    </nav>
    <?php
}

function renderServicioCard($servicio) {
    $imagenes = Servicio::getImages($servicio['id']);
    $imagenUrl = !empty($imagenes) ? $imagenes[0]['imagen_url'] : ($servicio['imagen_principal'] ?? null);
    $tieneMultiples = count($imagenes) > 1;
    $telefono = $servicio['vendedor_telefono'] ?? '';
    $telefonoLimpio = preg_replace('/[^0-9]/', '', $telefono);
    $mensajeWhatsApp = "Hola, vi tu anuncio en Milky Services y quería comunicarme contigo sobre tu servicio: " . $servicio['titulo'];
    $mensajeCodificado = urlencode($mensajeWhatsApp);
    ?>
    <div class="service-card animate-fade">
        <!-- 40% IMAGEN -->
        <div class="card-img-col">
            <?php if ($tieneMultiples): ?>
                <div id="carouselCard<?= $servicio['id'] ?>" class="card-carousel carousel slide carousel-fade">
                    <div class="carousel-inner">
                        <?php foreach($imagenes as $index => $img): ?>
                            <div class="carousel-item <?= $index === 0 ? 'active' : '' ?>">
                                <img src="<?= $img['imagen_url'] ?>" alt="<?= sanitize($servicio['titulo']) ?>" loading="lazy">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($imagenes) > 1): ?>
                        <button class="carousel-control-prev" type="button" data-bs-target="#carouselCard<?= $servicio['id'] ?>" data-bs-slide="prev">
                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Anterior</span>
                        </button>
                        <button class="carousel-control-next" type="button" data-bs-target="#carouselCard<?= $servicio['id'] ?>" data-bs-slide="next">
                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Siguiente</span>
                        </button>
                        <div class="carousel-indicators">
                            <?php for($i = 0; $i < count($imagenes); $i++): ?>
                                <button type="button" data-bs-target="#carouselCard<?= $servicio['id'] ?>" 
                                        data-bs-slide-to="<?= $i ?>" 
                                        class="<?= $i === 0 ? 'active' : '' ?>"></button>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($imagenUrl): ?>
                <img src="<?= $imagenUrl ?>" alt="<?= sanitize($servicio['titulo']) ?>" loading="lazy">
            <?php else: ?>
                <div class="img-placeholder">
                    <i class="bi bi-image"></i>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($servicio['destacado'])): ?>
                <span class="badge-destacado"><i class="bi bi-star-fill"></i> DESTACADO</span>
            <?php endif; ?>
            
            <?php if ($tieneMultiples): ?>
                <span class="badge-imagenes"><i class="bi bi-images"></i> <?= count($imagenes) ?></span>
            <?php endif; ?>
        </div>
        
        <!-- 60% TEXTO -->
        <div class="card-body-col">
            <div>
                <div class="card-title">
                    <a href="<?= url('detalle', ['id' => $servicio['id']]) ?>">
                        <?= sanitize($servicio['titulo']) ?>
                    </a>
                </div>
                
                <div class="price-tag"><?= formatPrice($servicio['precio'], 'PEN') ?></div>
                
                <div class="descripcion-corta">
                    <?= sanitize(substr($servicio['descripcion'], 0, 200)) ?>
                    <?php if (strlen($servicio['descripcion']) > 200): ?>...<?php endif; ?>
                </div>
                
                <div class="service-meta">
                    <span class="badge-expiracion">
                        <i class="bi bi-clock"></i> <?= $servicio['tiempo_publicacion'] ?>
                    </span>
                    
                    <span class="meta-item"><i class="bi bi-geo-alt"></i> <?= sanitize($servicio['departamento'] ?? '') ?>, <?= sanitize($servicio['provincia'] ?? '') ?>, <?= sanitize($servicio['distrito'] ?? '') ?></span>
                    <span class="meta-item"><i class="bi bi-eye"></i> <?= $servicio['visitas'] ?? 0 ?></span>
                </div>
            </div>
            
            <div class="service-footer">
                <div class="action-buttons">
                    <?php if (!empty($telefono)): ?>
                        <a href="https://wa.me/51<?= $telefonoLimpio ?>?text=<?= $mensajeCodificado ?>" 
                           class="btn-action btn-whatsapp" target="_blank" title="WhatsApp">
                            <i class="bi bi-whatsapp"></i> WhatsApp
                        </a>
                        <a href="tel:<?= $telefono ?>" class="btn-action btn-phone" title="Llamar">
                            <i class="bi bi-telephone-fill"></i> Llamar
                        </a>
                    <?php endif; ?>
                    
                    <a href="<?= url('detalle', ['id' => $servicio['id']]) ?>" class="btn-action btn-detail" title="Ver detalle">
                        <i class="bi bi-eye"></i> Ver
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php
}

function renderServicioCardDetalle($servicio) {
    $imagenes = Servicio::getImages($servicio['id']);
    ?>
    <div class="card shadow-sm border-0" style="border-radius: var(--border-radius);">
        <div class="card-body p-0">
            <?php if (count($imagenes) > 0): ?>
                <div id="carouselDetalle" class="carousel slide carousel-fade" data-bs-ride="carousel" data-bs-interval="2500">
                    <div class="carousel-inner">
                        <?php foreach($imagenes as $index => $img): ?>
                            <div class="carousel-item <?= $index === 0 ? 'active' : '' ?>">
                                <img src="<?= $img['imagen_url'] ?>" 
                                     class="d-block w-100" 
                                     style="max-height: 450px; object-fit: contain; background: #f8f9fa;"
                                     alt="<?= sanitize($servicio['titulo']) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($imagenes) > 1): ?>
                        <button class="carousel-control-prev" type="button" data-bs-target="#carouselDetalle" data-bs-slide="prev">
                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Anterior</span>
                        </button>
                        <button class="carousel-control-next" type="button" data-bs-target="#carouselDetalle" data-bs-slide="next">
                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Siguiente</span>
                        </button>
                        <div class="carousel-indicators">
                            <?php for($i = 0; $i < count($imagenes); $i++): ?>
                                <button type="button" data-bs-target="#carouselDetalle" 
                                        data-bs-slide-to="<?= $i ?>" 
                                        class="<?= $i === 0 ? 'active' : '' ?>"></button>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($servicio['imagen_principal']): ?>
                <img src="<?= $servicio['imagen_principal'] ?>" 
                     class="img-fluid rounded-top" 
                     style="max-height: 450px; object-fit: contain; width: 100%; background: #f8f9fa;" 
                     alt="<?= sanitize($servicio['titulo']) ?>">
            <?php else: ?>
                <div class="bg-light rounded-top d-flex align-items-center justify-content-center" style="height: 350px;">
                    <i class="bi bi-image text-secondary" style="font-size: 4rem;"></i>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-footer bg-white">
            <small class="text-muted">
                <i class="bi bi-eye"></i> <?= $servicio['visitas'] ?? 0 ?> visitas
                <span class="ms-3"><i class="bi bi-calendar"></i> Publicado: <?= timeAgo($servicio['fecha_publicacion']) ?></span>
                <span class="ms-3"><i class="bi bi-clock"></i> Vigencia: <?= $servicio['tiempo_publicacion'] ?></span>
                <span class="ms-3"><i class="bi bi-geo-alt"></i> <?= sanitize($servicio['departamento'] ?? '') ?>, <?= sanitize($servicio['provincia'] ?? '') ?>, <?= sanitize($servicio['distrito'] ?? '') ?></span>
            </small>
        </div>
    </div>
    <?php
}

// ==================== INSTALAR BD ====================
// Se ejecuta en cada request, pero ahora es seguro porque
// instalarBD() ya no borra las tablas existentes.
instalarBD();

if (!file_exists(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}

// ==================== RUTEO ====================
$action = $_GET['action'] ?? 'home';

switch($action) {
    // ========== GET PROVINCIAS (AJAX) ==========
    case 'get_provincias':
        header('Content-Type: application/json');
        $departamento = $_GET['departamento'] ?? '';
        $provincias = getProvinciasPorDepartamento($departamento);
        echo json_encode($provincias);
        break;
    
    // ========== GET DISTRITOS (AJAX) ==========
    case 'get_distritos':
        header('Content-Type: application/json');
        $departamento = $_GET['departamento'] ?? '';
        $provincia = $_GET['provincia'] ?? '';
        $distritos = getDistritosPorProvincia($departamento, $provincia);
        echo json_encode($distritos);
        break;
    
    // ========== HOME ==========
    case 'home':
        mostrarHeader('Inicio');
        mostrarAlertas();
        
        $buscar = trim($_GET['buscar'] ?? '');
        $pagina = max(1, intval($_GET['page'] ?? 1));
        $porPagina = ITEMS_PER_PAGE;
        $offset = ($pagina - 1) * $porPagina;
        
        $servicios = Servicio::getAll($porPagina, $offset, $buscar);
        $total = Servicio::countAll($buscar);
        $destacados = Servicio::getDestacados(4);
        ?>
        
        <div class="search-bar-fixed">
            <div class="container">
                <form class="input-group" method="GET" action="<?= url() ?>">
                    <input class="form-control" type="search" name="buscar" 
                           placeholder="Buscar por título, departamento, provincia, distrito o usuario..." 
                           value="<?= sanitize($buscar) ?>"
                           aria-label="Buscar">
                    <button class="btn btn-primary-custom" type="submit">
                        <i class="bi bi-search"></i> Buscar
                    </button>
                </form>
                <div class="search-hint">
                    <i class="bi bi-info-circle"></i> Busca por: título, departamento, provincia, distrito o nombre del usuario
                </div>
            </div>
        </div>
        
        <div class="container">
            <?php if (!empty($destacados)): ?>
                <div class="mb-4">
                    <h6 class="section-title"><i class="bi bi-star-fill text-warning"></i> Servicios Destacados</h6>
                    <div class="services-grid">
                        <?php foreach($destacados as $servicio): ?>
                            <?php renderServicioCard($servicio); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if (count($servicios) > 0): ?>
                <div class="services-grid">
                    <?php foreach($servicios as $servicio): ?>
                        <?php renderServicioCard($servicio); ?>
                    <?php endforeach; ?>
                </div>
                <?php mostrarPaginacion($total, $porPagina, $pagina); ?>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-inbox" style="font-size: 3.5rem; color: #dee2e6;"></i>
                    <h5 class="text-muted mt-3">No se encontraron servicios</h5>
                    <p class="text-muted small">Publica tu primer servicio y comienza a ofrecer tus habilidades</p>
                    <a href="<?= url('publicar') ?>" class="btn btn-primary-custom">
                        <i class="bi bi-plus-circle"></i> Publicar servicio
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== REGISTRO ==========
    case 'register':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $nombre = sanitize($_POST['nombre'] ?? '');
            $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
            $telefono = sanitize($_POST['telefono'] ?? '');
            $password = $_POST['password'] ?? '';
            
            $errors = [];
            
            if (empty($nombre)) $errors[] = "El nombre de usuario es obligatorio";
            if (empty($email)) $errors[] = "El email es obligatorio";
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Email inválido";
            if (strlen($password) < 6) $errors[] = "La contraseña debe tener al menos 6 caracteres";
            if (User::findByEmail($email)) $errors[] = "Este email ya está registrado";
            
            if (empty($errors)) {
                if (User::create($nombre, $email, $telefono, $password)) {
                    $_SESSION['success'] = "¡Registro exitoso! Ahora inicia sesión.";
                    redirect('login');
                } else {
                    $_SESSION['error'] = "Error al registrar. Intenta de nuevo.";
                }
            } else {
                $_SESSION['error'] = implode('<br>', $errors);
            }
            redirect('register');
        }
        
        mostrarHeader('Registro');
        mostrarAlertas();
        ?>
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <div class="card shadow-sm border-0 animate-fade" style="border-radius: var(--border-radius);">
                        <div class="card-header bg-white border-0" style="border-radius: var(--border-radius) var(--border-radius) 0 0;">
                            <h4 class="mb-0"><i class="bi bi-person-plus" style="color: var(--primary-color);"></i> Crear cuenta</h4>
                            <p class="text-muted small">Únete a nuestra comunidad de profesionales</p>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="<?= url('register') ?>">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Nombre de usuario *</label>
                                    <input type="text" name="nombre" class="form-control" required 
                                           value="<?= sanitize($_POST['nombre'] ?? '') ?>"
                                           placeholder="Tu nombre de usuario">
                                    <small class="text-muted">Este nombre se mostrará en tus publicaciones</small>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Email *</label>
                                    <input type="email" name="email" class="form-control" required 
                                           value="<?= sanitize($_POST['email'] ?? '') ?>"
                                           placeholder="ejemplo@correo.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Teléfono *</label>
                                    <input type="text" name="telefono" class="form-control" required
                                           value="<?= sanitize($_POST['telefono'] ?? '') ?>"
                                           placeholder="+51 999 999 999">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Contraseña *</label>
                                    <input type="password" name="password" class="form-control" required minlength="6">
                                    <small class="text-muted">Mínimo 6 caracteres</small>
                                </div>
                                <button type="submit" class="btn btn-primary-custom w-100 py-2 fw-bold">
                                    <i class="bi bi-person-plus"></i> Registrarse
                                </button>
                            </form>
                            <div class="mt-3 text-center">
                                ¿Ya tienes cuenta? <a href="<?= url('login') ?>" style="color: var(--primary-color); font-weight: 600;">Inicia sesión</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== LOGIN ==========
    case 'login':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
            $password = $_POST['password'] ?? '';
            
            if (empty($email) || empty($password)) {
                $_SESSION['error'] = "Email y contraseña son obligatorios";
                redirect('login');
            }
            
            $user = User::findByEmail($email);
            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['nombre'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_avatar'] = $user['avatar'];
                $_SESSION['success'] = "¡Bienvenido, " . $user['nombre'] . "!";
                redirect('dashboard');
            } else {
                $_SESSION['error'] = "Email o contraseña incorrectos";
                redirect('login');
            }
        }
        
        mostrarHeader('Iniciar sesión');
        mostrarAlertas();
        ?>
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-5">
                    <div class="card shadow-sm border-0 animate-fade" style="border-radius: var(--border-radius);">
                        <div class="card-header bg-white border-0" style="border-radius: var(--border-radius) var(--border-radius) 0 0;">
                            <h4 class="mb-0"><i class="bi bi-box-arrow-in-right" style="color: var(--primary-color);"></i> Iniciar sesión</h4>
                            <p class="text-muted small">Accede a tu cuenta para gestionar tus servicios</p>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="<?= url('login') ?>">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Email</label>
                                    <input type="email" name="email" class="form-control" required 
                                           placeholder="tu@email.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Contraseña</label>
                                    <input type="password" name="password" class="form-control" required 
                                           placeholder="Tu contraseña">
                                </div>
                                <button type="submit" class="btn btn-primary-custom w-100 py-2 fw-bold">
                                    <i class="bi bi-box-arrow-in-right"></i> Ingresar
                                </button>
                            </form>
                            <div class="mt-3 text-center">
                                ¿No tienes cuenta? <a href="<?= url('register') ?>" style="color: var(--primary-color); font-weight: 600;">Regístrate</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== LOGOUT ==========
    case 'logout':
        session_destroy();
        $_SESSION['success'] = "Sesión cerrada correctamente";
        redirect();
        break;
    
    // ========== PUBLICAR SERVICIO ==========
    case 'publicar':
        if (!isset($_SESSION['user_id'])) {
            $_SESSION['error'] = "Debes iniciar sesión para publicar un servicio";
            redirect('login');
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $titulo = sanitize($_POST['titulo'] ?? '');
            $descripcion = sanitize($_POST['descripcion'] ?? '');
            $precio = floatval($_POST['precio'] ?? 0);
            $departamento = sanitize($_POST['departamento'] ?? '');
            $provincia = sanitize($_POST['provincia'] ?? '');
            $distrito = sanitize($_POST['distrito'] ?? '');
            $tiempo_publicacion = sanitize($_POST['tiempo_publicacion'] ?? '1 semana');
            $imagen_principal = '';
            
            $errors = [];
            
            if (empty($titulo)) $errors[] = "El título es obligatorio";
            if (empty($descripcion)) $errors[] = "La descripción es obligatoria";
            if ($precio <= 0) $errors[] = "El precio debe ser mayor a 0";
            if (empty($departamento)) $errors[] = "El departamento es obligatorio";
            if (empty($provincia)) $errors[] = "La provincia es obligatoria";
            if (empty($distrito)) $errors[] = "El distrito es obligatorio";
            
            if (empty($errors) && isset($_FILES['imagenes']) && $_FILES['imagenes']['error'][0] === UPLOAD_ERR_OK) {
                $extensionesPermitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $maxSize = 5 * 1024 * 1024;
                $imagenes_subidas = [];
                
                foreach ($_FILES['imagenes']['tmp_name'] as $key => $tmp_name) {
                    if ($_FILES['imagenes']['error'][$key] === UPLOAD_ERR_OK) {
                        $extension = strtolower(pathinfo($_FILES['imagenes']['name'][$key], PATHINFO_EXTENSION));
                        if (in_array($extension, $extensionesPermitidas) && $_FILES['imagenes']['size'][$key] <= $maxSize) {
                            $nombreArchivo = time() . '_' . uniqid() . '_' . $key . '.' . $extension;
                            $ruta = UPLOAD_DIR . $nombreArchivo;
                            
                            if (move_uploaded_file($tmp_name, $ruta)) {
                                $imagenes_subidas[] = UPLOAD_URL . $nombreArchivo;
                            }
                        }
                    }
                }
                
                if (empty($imagenes_subidas)) {
                    $errors[] = "Debes subir al menos una imagen válida";
                } else {
                    $imagen_principal = $imagenes_subidas[0];
                }
            } else {
                $errors[] = "Debes subir al menos una imagen";
            }
            
            if (empty($errors)) {
                $fecha_expiracion = calcularFechaExpiracion($tiempo_publicacion);
                
                $data = [
                    'usuario_id' => $_SESSION['user_id'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'precio' => $precio,
                    'imagen_principal' => $imagen_principal,
                    'departamento' => $departamento,
                    'provincia' => $provincia,
                    'distrito' => $distrito,
                    'tiempo_publicacion' => $tiempo_publicacion,
                    'fecha_expiracion' => $fecha_expiracion
                ];
                
                $stmt = getDB()->prepare("
                    INSERT INTO servicios (usuario_id, titulo, descripcion, precio, imagen_principal, departamento, provincia, distrito, tiempo_publicacion, fecha_expiracion) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $result = $stmt->execute([
                    $data['usuario_id'], 
                    $data['titulo'],
                    $data['descripcion'], 
                    $data['precio'], 
                    $data['imagen_principal'],
                    $data['departamento'],
                    $data['provincia'],
                    $data['distrito'],
                    $data['tiempo_publicacion'],
                    $data['fecha_expiracion']
                ]);
                
                if ($result) {
                    $servicio_id = getDB()->lastInsertId();
                    
                    if ($imagen_principal) {
                        Servicio::addImage($servicio_id, $imagen_principal, 0);
                    }
                    
                    // Guardar imágenes adicionales
                    if (isset($imagenes_subidas) && count($imagenes_subidas) > 1) {
                        $orden = 1;
                        for ($i = 1; $i < count($imagenes_subidas); $i++) {
                            Servicio::addImage($servicio_id, $imagenes_subidas[$i], $orden);
                            $orden++;
                        }
                    }
                    
                    $_SESSION['success'] = "¡Servicio publicado con éxito! Vigencia: $tiempo_publicacion";
                    redirect('mis-servicios');
                } else {
                    $_SESSION['error'] = "Error al publicar el servicio. Intenta de nuevo.";
                }
            } else {
                $_SESSION['error'] = implode('<br>', $errors);
            }
            redirect('publicar');
        }
        
        $departamentos = getDepartamentos();
        $tiempos = getTiempoPublicacionOptions();
        
        mostrarHeader('Publicar servicio');
        mostrarAlertas();
        ?>
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card shadow-sm border-0 animate-fade" style="border-radius: var(--border-radius);">
                        <div class="card-header bg-white border-0" style="border-radius: var(--border-radius) var(--border-radius) 0 0;">
                            <h4 class="mb-0"><i class="bi bi-plus-circle" style="color: var(--primary-color);"></i> Publicar servicio</h4>
                            <p class="text-muted small">Completa los datos para ofrecer tu servicio profesional</p>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="<?= url('publicar') ?>" enctype="multipart/form-data">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Título del servicio *</label>
                                    <input type="text" name="titulo" class="form-control" required 
                                           value="<?= sanitize($_POST['titulo'] ?? '') ?>"
                                           placeholder="Ej: Limpieza de oficinas, Reparación de electrodomésticos">
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Precio (S/) *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">S/</span>
                                        <input type="number" name="precio" class="form-control" step="0.01" 
                                               required min="0.01" placeholder="0.00"
                                               value="<?= $_POST['precio'] ?? '' ?>">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold">Departamento *</label>
                                        <select name="departamento" id="departamento" class="form-select" required onchange="cargarProvincias()">
                                            <option value="">Selecciona departamento</option>
                                            <?php foreach($departamentos as $dep): ?>
                                                <option value="<?= $dep ?>" <?= ($_POST['departamento'] ?? '') == $dep ? 'selected' : '' ?>><?= $dep ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold">Provincia *</label>
                                        <select name="provincia" id="provincia" class="form-select" required onchange="cargarDistritos()">
                                            <option value="">Selecciona provincia</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold">Distrito *</label>
                                        <select name="distrito" id="distrito" class="form-select" required>
                                            <option value="">Selecciona distrito</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Tiempo de publicación *</label>
                                    <select name="tiempo_publicacion" class="form-select" required>
                                        <?php foreach($tiempos as $key => $value): ?>
                                            <option value="<?= $key ?>" <?= ($_POST['tiempo_publicacion'] ?? '') == $key ? 'selected' : '' ?>><?= $value ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="text-muted">Tiempo que tu anuncio estará visible (máximo 1 semana)</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Descripción del servicio *</label>
                                    <textarea name="descripcion" class="form-control" rows="5" required
                                              placeholder="Describe detalladamente tu servicio..."><?= sanitize($_POST['descripcion'] ?? '') ?></textarea>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Imágenes del servicio *</label>
                                    <input type="file" name="imagenes[]" class="form-control" accept="image/*" multiple required>
                                    <small class="text-muted">Selecciona una o más imágenes (JPG, PNG, GIF, WEBP - Máx. 5MB cada una)</small>
                                </div>
                                
                                <button type="submit" class="btn btn-primary-custom w-100 py-2 fw-bold">
                                    <i class="bi bi-rocket-takeoff"></i> Publicar servicio
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== DASHBOARD ==========
    case 'dashboard':
        if (!isset($_SESSION['user_id'])) {
            $_SESSION['error'] = "Debes iniciar sesión";
            redirect('login');
        }
        
        $usuario = User::findById($_SESSION['user_id']);
        $stats = User::getStats($_SESSION['user_id']);
        $misServicios = Servicio::getByUser($_SESSION['user_id']);
        
        mostrarHeader('Panel de control');
        mostrarAlertas();
        ?>
        <div class="container">
            <div class="row">
                <div class="col-md-3">
                    <div class="card shadow-sm border-0" style="border-radius: var(--border-radius);">
                        <div class="card-body sidebar-menu">
                            <div class="text-center mb-4">
                                <?php if ($usuario['avatar']): ?>
                                    <img src="<?= $usuario['avatar'] ?>" class="avatar-large mb-2" alt="Avatar">
                                <?php else: ?>
                                    <div style="width: 100px; height: 100px; border-radius: 50%; background: var(--primary-soft); 
                                                display: inline-flex; align-items: center; justify-content: center; margin: 0 auto;">
                                        <i class="bi bi-person" style="font-size: 3.5rem; color: var(--primary-color);"></i>
                                    </div>
                                <?php endif; ?>
                                <h6 class="mt-2"><?= sanitize($usuario['nombre']) ?></h6>
                                <small class="text-muted"><?= sanitize($usuario['email']) ?></small>
                            </div>
                            <hr>
                            <div class="list-group list-group-flush">
                                <a href="<?= url('dashboard') ?>" class="list-group-item active">
                                    <i class="bi bi-speedometer2"></i> Panel
                                </a>
                                <a href="<?= url('mis-servicios') ?>" class="list-group-item">
                                    <i class="bi bi-list-ul"></i> Mis servicios
                                    <span class="badge bg-secondary float-end" style="background: var(--primary-gradient) !important;"><?= $stats['total_servicios'] ?></span>
                                </a>
                                <a href="<?= url('publicar') ?>" class="list-group-item">
                                    <i class="bi bi-plus-circle"></i> Publicar
                                </a>
                                <a href="<?= url('perfil') ?>" class="list-group-item">
                                    <i class="bi bi-person"></i> Mi perfil
                                </a>
                                <a href="<?= url('configuracion') ?>" class="list-group-item">
                                    <i class="bi bi-gear"></i> Configuración
                                </a>
                                <a href="<?= url('logout') ?>" class="list-group-item text-danger">
                                    <i class="bi bi-box-arrow-right"></i> Cerrar sesión
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-9">
                    <div class="row g-4">
                        <div class="col-md-4">
                            <div class="stats-card">
                                <div class="stats-number"><?= $stats['total_servicios'] ?></div>
                                <div class="stats-label">Servicios publicados</div>
                                <a href="<?= url('mis-servicios') ?>" class="btn btn-sm btn-outline-primary-custom mt-2">
                                    Ver todos
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6 class="section-title"><i class="bi bi-clock-history"></i> Últimos servicios</h6>
                            <a href="<?= url('mis-servicios') ?>" class="btn btn-sm btn-link" style="color: var(--primary-color);">Ver todos →</a>
                        </div>
                        <?php 
                        $ultimos = array_slice($misServicios, 0, 3);
                        if (count($ultimos) > 0): 
                        ?>
                            <div class="services-grid" style="grid-template-columns: 1fr 1fr 1fr;">
                                <?php foreach($ultimos as $servicio): ?>
                                    <div class="service-card" style="height: 160px;">
                                        <div class="card-img-col" style="width: 40%; min-width: 40%;">
                                            <?php if ($servicio['imagen_principal']): ?>
                                                <img src="<?= $servicio['imagen_principal'] ?>" 
                                                     alt="<?= sanitize($servicio['titulo']) ?>">
                                            <?php else: ?>
                                                <div class="img-placeholder" style="font-size: 1.5rem;">
                                                    <i class="bi bi-image"></i>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="card-body-col" style="padding: 0.5rem 0.75rem;">
                                            <div class="card-title" style="font-size: 0.8rem;">
                                                <a href="<?= url('detalle', ['id' => $servicio['id']]) ?>">
                                                    <?= sanitize($servicio['titulo']) ?>
                                                </a>
                                            </div>
                                            <div class="price-tag" style="font-size: 0.9rem;"><?= formatPrice($servicio['precio'], 'PEN') ?></div>
                                            <div class="descripcion-corta" style="-webkit-line-clamp: 3; font-size: 0.7rem;">
                                                <?= sanitize(substr($servicio['descripcion'], 0, 150)) ?>
                                            </div>
                                            <div class="service-meta">
                                                <span class="badge-expiracion">
                                                    <i class="bi bi-clock"></i> <?= $servicio['tiempo_publicacion'] ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <p class="text-muted small">No has publicado servicios aún</p>
                                <a href="<?= url('publicar') ?>" class="btn btn-primary-custom btn-sm">
                                    <i class="bi bi-plus-circle"></i> Publicar ahora
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== DETALLE SERVICIO ==========
    case 'detalle':
        $id = intval($_GET['id'] ?? 0);
        if (!$id) {
            redirect();
        }
        
        Servicio::incrementVisits($id);
        $servicio = Servicio::findById($id);
        if (!$servicio) {
            $_SESSION['error'] = "Servicio no encontrado";
            redirect();
        }
        
        $esPropietario = isset($_SESSION['user_id']) && $_SESSION['user_id'] == $servicio['usuario_id'];
        $recientes = Servicio::getRecientes(4, $id);
        $mensajeWhatsApp = "Hola, vi tu anuncio en Milky Services y quería comunicarme contigo sobre tu servicio: " . $servicio['titulo'];
        $mensajeCodificado = urlencode($mensajeWhatsApp);
        $telefono = $servicio['vendedor_telefono'] ?? '';
        $telefonoLimpio = preg_replace('/[^0-9]/', '', $telefono);
        
        mostrarHeader($servicio['titulo']);
        mostrarAlertas();
        ?>
        <div class="container">
            <div class="row g-4">
                <div class="col-md-7">
                    <?php renderServicioCardDetalle($servicio); ?>
                </div>
                
                <div class="col-md-5">
                    <div class="card shadow-sm border-0" style="border-radius: var(--border-radius);">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <?php if (!empty($servicio['destacado'])): ?>
                                        <span class="badge" style="background: var(--primary-gradient); font-size: 0.75rem;"><i class="bi bi-star-fill"></i> Destacado</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <h3 class="mt-2" style="font-size: 1.3rem; font-weight: 700;"><?= sanitize($servicio['titulo']) ?></h3>
                            <p class="price-tag display-6" style="font-size: 1.8rem; background: var(--primary-gradient); -webkit-background-clip: text; -webkit-text-fill-color: transparent;"><?= formatPrice($servicio['precio'], 'PEN') ?></p>
                            
                            <p style="font-size: 0.9rem;"><i class="bi bi-geo-alt" style="color: var(--primary-color);"></i> <strong>Ubicación:</strong> <?= sanitize($servicio['departamento'] ?? '') ?>, <?= sanitize($servicio['provincia'] ?? '') ?>, <?= sanitize($servicio['distrito'] ?? '') ?></p>
                            
                            <p style="font-size: 0.9rem;"><i class="bi bi-clock" style="color: var(--primary-color);"></i> <strong>Vigencia:</strong> <?= $servicio['tiempo_publicacion'] ?></p>
                            
                            <?php if (!empty($telefono) && !$esPropietario): ?>
                                <div class="mt-3 d-flex gap-2">
                                    <a href="tel:<?= $telefono ?>" class="btn btn-success flex-grow-1" style="font-size: 0.9rem; border-radius: 10px; padding: 10px;">
                                        <i class="bi bi-telephone-fill"></i> Llamar
                                    </a>
                                    <a href="https://wa.me/51<?= $telefonoLimpio ?>?text=<?= $mensajeCodificado ?>" 
                                       class="btn btn-success flex-grow-1" target="_blank" style="font-size: 0.9rem; border-radius: 10px; padding: 10px;">
                                        <i class="bi bi-whatsapp"></i> WhatsApp
                                    </a>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($servicio['descripcion'])): ?>
                                <hr>
                                <h6 style="font-weight: 600;"><i class="bi bi-file-text" style="color: var(--primary-color);"></i> Descripción</h6>
                                <p class="text-muted" style="font-size: 0.9rem;"><?= nl2br(sanitize($servicio['descripcion'])) ?></p>
                            <?php endif; ?>
                            
                            <?php if ($esPropietario): ?>
                                <div class="d-grid gap-2 mt-3">
                                    <a href="<?= url('editar-servicio', ['id' => $id]) ?>" class="btn btn-outline-primary-custom">
                                        <i class="bi bi-pencil"></i> Editar servicio
                                    </a>
                                    <button onclick="eliminarServicio(<?= $id ?>)" class="btn btn-outline-danger" style="border-radius: 50px;">
                                        <i class="bi bi-trash"></i> Eliminar servicio
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if (count($recientes) > 0): ?>
                <div class="mt-5">
                    <h6 class="section-title"><i class="bi bi-clock-history"></i> Servicios recientes</h6>
                    <div class="services-grid">
                        <?php foreach($recientes as $rel): ?>
                            <?php renderServicioCard($rel); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== MIS SERVICIOS ==========
    case 'mis-servicios':
        if (!isset($_SESSION['user_id'])) {
            $_SESSION['error'] = "Debes iniciar sesión";
            redirect('login');
        }
        
        mostrarHeader('Mis servicios');
        mostrarAlertas();
        $servicios = Servicio::getByUser($_SESSION['user_id']);
        ?>
        <div class="container">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="section-title"><i class="bi bi-list-ul"></i> Mis servicios</h4>
                    <p class="text-muted small">Tienes <?= count($servicios) ?> servicios publicados</p>
                </div>
                <a href="<?= url('publicar') ?>" class="btn btn-primary-custom">
                    <i class="bi bi-plus-circle"></i> Nuevo servicio
                </a>
            </div>
            
            <?php if (count($servicios) > 0): ?>
                <div class="services-grid">
                    <?php foreach($servicios as $servicio): ?>
                        <div class="service-card" style="height: 180px;">
                            <div class="card-img-col" style="width: 40%; min-width: 40%;">
                                <?php if ($servicio['imagen_principal']): ?>
                                    <img src="<?= $servicio['imagen_principal'] ?>" 
                                         alt="<?= sanitize($servicio['titulo']) ?>">
                                <?php else: ?>
                                    <div class="img-placeholder" style="font-size: 2rem;">
                                        <i class="bi bi-image"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="card-body-col">
                                <div class="card-title">
                                    <a href="<?= url('detalle', ['id' => $servicio['id']]) ?>">
                                        <?= sanitize($servicio['titulo']) ?>
                                    </a>
                                </div>
                                <div class="price-tag" style="font-size: 1rem;"><?= formatPrice($servicio['precio'], 'PEN') ?></div>
                                <div class="descripcion-corta" style="-webkit-line-clamp: 3;">
                                    <?= sanitize(substr($servicio['descripcion'], 0, 150)) ?>
                                </div>
                                <div class="service-meta">
                                    <span class="badge-expiracion">
                                        <i class="bi bi-clock"></i> <?= $servicio['tiempo_publicacion'] ?>
                                    </span>
                                    <span class="meta-item"><i class="bi bi-eye"></i> <?= $servicio['visitas'] ?? 0 ?></span>
                                </div>
                                <div class="service-footer">
                                    <div class="action-buttons">
                                        <a href="<?= url('detalle', ['id' => $servicio['id']]) ?>" class="btn-action btn-detail" title="Ver">
                                            <i class="bi bi-eye"></i> Ver
                                        </a>
                                        <a href="<?= url('editar-servicio', ['id' => $servicio['id']]) ?>" class="btn-action" style="background: #f1f3f5; color: #495057;" title="Editar">
                                            <i class="bi bi-pencil"></i> Editar
                                        </a>
                                        <button onclick="eliminarServicio(<?= $servicio['id'] ?>)" class="btn-action" style="background: #dc3545; color: white;" title="Eliminar">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-box" style="font-size: 3.5rem; color: #dee2e6;"></i>
                    <h5 class="text-muted mt-3">Aún no has publicado servicios</h5>
                    <p class="text-muted small">Publica tu primer servicio y comienza a ofrecer tus habilidades</p>
                    <a href="<?= url('publicar') ?>" class="btn btn-primary-custom">
                        <i class="bi bi-plus-circle"></i> Publicar ahora
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== EDITAR SERVICIO ==========
    case 'editar-servicio':
        if (!isset($_SESSION['user_id'])) {
            $_SESSION['error'] = "Debes iniciar sesión";
            redirect('login');
        }
        
        $id = intval($_GET['id'] ?? 0);
        $servicio = Servicio::findById($id);
        
        if (!$servicio || $servicio['usuario_id'] != $_SESSION['user_id']) {
            $_SESSION['error'] = "No tienes permiso para editar este servicio";
            redirect();
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $titulo = sanitize($_POST['titulo'] ?? '');
            $descripcion = sanitize($_POST['descripcion'] ?? '');
            $precio = floatval($_POST['precio'] ?? 0);
            $departamento = sanitize($_POST['departamento'] ?? '');
            $provincia = sanitize($_POST['provincia'] ?? '');
            $distrito = sanitize($_POST['distrito'] ?? '');
            $tiempo_publicacion = sanitize($_POST['tiempo_publicacion'] ?? '1 semana');
            $imagen_principal = $_POST['imagen_actual'] ?? '';
            
            $errors = [];
            if (empty($titulo)) $errors[] = "El título es obligatorio";
            if (empty($descripcion)) $errors[] = "La descripción es obligatoria";
            if ($precio <= 0) $errors[] = "El precio debe ser mayor a 0";
            if (empty($departamento)) $errors[] = "El departamento es obligatorio";
            if (empty($provincia)) $errors[] = "La provincia es obligatoria";
            if (empty($distrito)) $errors[] = "El distrito es obligatorio";
            
            if (empty($errors) && isset($_FILES['imagenes']) && $_FILES['imagenes']['error'][0] === UPLOAD_ERR_OK) {
                $extensionesPermitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $maxSize = 5 * 1024 * 1024;
                $imagenes_subidas = [];
                
                foreach ($_FILES['imagenes']['tmp_name'] as $key => $tmp_name) {
                    if ($_FILES['imagenes']['error'][$key] === UPLOAD_ERR_OK) {
                        $extension = strtolower(pathinfo($_FILES['imagenes']['name'][$key], PATHINFO_EXTENSION));
                        if (in_array($extension, $extensionesPermitidas) && $_FILES['imagenes']['size'][$key] <= $maxSize) {
                            $nombreArchivo = time() . '_' . uniqid() . '_' . $key . '.' . $extension;
                            $ruta = UPLOAD_DIR . $nombreArchivo;
                            
                            if (move_uploaded_file($tmp_name, $ruta)) {
                                $imagenes_subidas[] = UPLOAD_URL . $nombreArchivo;
                            }
                        }
                    }
                }
                
                if (!empty($imagenes_subidas)) {
                    $imagen_principal = $imagenes_subidas[0];
                }
            }
            
            if (empty($errors)) {
                $fecha_expiracion = calcularFechaExpiracion($tiempo_publicacion);
                
                $data = [
                    'usuario_id' => $_SESSION['user_id'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'precio' => $precio,
                    'imagen_principal' => $imagen_principal,
                    'departamento' => $departamento,
                    'provincia' => $provincia,
                    'distrito' => $distrito,
                    'tiempo_publicacion' => $tiempo_publicacion,
                    'fecha_expiracion' => $fecha_expiracion
                ];
                
                if (Servicio::update($id, $data)) {
                    $_SESSION['success'] = "Servicio actualizado correctamente";
                    redirect('detalle', ['id' => $id]);
                } else {
                    $_SESSION['error'] = "Error al actualizar el servicio";
                }
            } else {
                $_SESSION['error'] = implode('<br>', $errors);
            }
            redirect('editar-servicio', ['id' => $id]);
        }
        
        $departamentos = getDepartamentos();
        $tiempos = getTiempoPublicacionOptions();
        
        mostrarHeader('Editar servicio');
        mostrarAlertas();
        ?>
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card shadow-sm border-0 animate-fade" style="border-radius: var(--border-radius);">
                        <div class="card-header bg-white border-0">
                            <h4 class="mb-0"><i class="bi bi-pencil" style="color: var(--primary-color);"></i> Editar servicio</h4>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="<?= url('editar-servicio', ['id' => $id]) ?>" enctype="multipart/form-data">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Título del servicio *</label>
                                    <input type="text" name="titulo" class="form-control" required 
                                           value="<?= sanitize($servicio['titulo']) ?>">
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Precio (S/) *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">S/</span>
                                        <input type="number" name="precio" class="form-control" step="0.01" 
                                               required min="0.01" value="<?= $servicio['precio'] ?>">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold">Departamento *</label>
                                        <select name="departamento" id="departamento_edit" class="form-select" required onchange="cargarProvinciasEdit()">
                                            <option value="">Selecciona departamento</option>
                                            <?php foreach($departamentos as $dep): ?>
                                                <option value="<?= $dep ?>" <?= $servicio['departamento'] == $dep ? 'selected' : '' ?>><?= $dep ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold">Provincia *</label>
                                        <select name="provincia" id="provincia_edit" class="form-select" required onchange="cargarDistritosEdit()">
                                            <option value="">Selecciona provincia</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold">Distrito *</label>
                                        <select name="distrito" id="distrito_edit" class="form-select" required>
                                            <option value="">Selecciona distrito</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Tiempo de publicación *</label>
                                    <select name="tiempo_publicacion" class="form-select" required>
                                        <?php foreach($tiempos as $key => $value): ?>
                                            <option value="<?= $key ?>" <?= $servicio['tiempo_publicacion'] == $key ? 'selected' : '' ?>><?= $value ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Descripción del servicio *</label>
                                    <textarea name="descripcion" class="form-control" rows="5" required><?= sanitize($servicio['descripcion']) ?></textarea>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Imagen actual</label>
                                    <?php if ($servicio['imagen_principal']): ?>
                                        <div class="mb-2">
                                            <img src="<?= $servicio['imagen_principal'] ?>" class="img-thumbnail" 
                                                 style="max-height: 120px; border-radius: 10px;" alt="Imagen actual">
                                        </div>
                                    <?php endif; ?>
                                    <input type="hidden" name="imagen_actual" value="<?= $servicio['imagen_principal'] ?>">
                                    <input type="file" name="imagenes[]" class="form-control" accept="image/*" multiple>
                                    <small class="text-muted">Deja vacío para mantener las imágenes actuales</small>
                                </div>
                                
                                <div class="d-grid gap-2">
                                    <button type="submit" class="btn btn-primary-custom py-2 fw-bold">
                                        <i class="bi bi-check-circle"></i> Actualizar servicio
                                    </button>
                                    <a href="<?= url('detalle', ['id' => $id]) ?>" class="btn btn-secondary" style="border-radius: 50px;">
                                        Cancelar
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
            function cargarProvinciasEdit() {
                var departamento = document.getElementById('departamento_edit').value;
                var provinciaSelect = document.getElementById('provincia_edit');
                var distritoSelect = document.getElementById('distrito_edit');
                
                provinciaSelect.innerHTML = '<option value="">Selecciona provincia</option>';
                distritoSelect.innerHTML = '<option value="">Selecciona distrito</option>';
                
                if (departamento) {
                    fetch('?action=get_provincias&departamento=' + encodeURIComponent(departamento))
                        .then(response => response.json())
                        .then(data => {
                            data.forEach(function(provincia) {
                                var option = document.createElement('option');
                                option.value = provincia;
                                option.textContent = provincia;
                                if (provincia === '<?= $servicio['provincia'] ?>') {
                                    option.selected = true;
                                }
                                provinciaSelect.appendChild(option);
                            });
                            // Cargar distritos después de cargar provincias
                            cargarDistritosEdit();
                        });
                }
            }
            
            function cargarDistritosEdit() {
                var departamento = document.getElementById('departamento_edit').value;
                var provincia = document.getElementById('provincia_edit').value;
                var distritoSelect = document.getElementById('distrito_edit');
                
                distritoSelect.innerHTML = '<option value="">Selecciona distrito</option>';
                
                if (departamento && provincia) {
                    fetch('?action=get_distritos&departamento=' + encodeURIComponent(departamento) + '&provincia=' + encodeURIComponent(provincia))
                        .then(response => response.json())
                        .then(data => {
                            data.forEach(function(distrito) {
                                var option = document.createElement('option');
                                option.value = distrito;
                                option.textContent = distrito;
                                if (distrito === '<?= $servicio['distrito'] ?>') {
                                    option.selected = true;
                                }
                                distritoSelect.appendChild(option);
                            });
                        });
                }
            }
            
            // Cargar provincias y distritos al cargar la página de edición
            document.addEventListener('DOMContentLoaded', function() {
                cargarProvinciasEdit();
            });
        </script>
        <?php
        mostrarFooter();
        break;
    
    // ========== ELIMINAR SERVICIO ==========
    case 'eliminar-servicio':
        if (!isset($_SESSION['user_id'])) {
            redirect('login');
        }
        
        $id = intval($_GET['id'] ?? 0);
        if ($id && Servicio::delete($id, $_SESSION['user_id'])) {
            $_SESSION['success'] = "Servicio eliminado correctamente";
        } else {
            $_SESSION['error'] = "No se pudo eliminar el servicio";
        }
        redirect('mis-servicios');
        break;
    
    // ========== PERFIL ==========
    case 'perfil':
        if (!isset($_SESSION['user_id'])) {
            $_SESSION['error'] = "Debes iniciar sesión";
            redirect('login');
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $nombre = sanitize($_POST['nombre'] ?? '');
            $telefono = sanitize($_POST['telefono'] ?? '');
            $avatar = $_POST['avatar_actual'] ?? '';
            
            $errors = [];
            if (empty($nombre)) $errors[] = "El nombre de usuario es obligatorio";
            if (empty($telefono)) $errors[] = "El teléfono es obligatorio";
            
            if (empty($errors) && isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $extension = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
                $extensionesPermitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $maxSize = 2 * 1024 * 1024;
                
                if (!in_array($extension, $extensionesPermitidas)) {
                    $errors[] = "Formato de imagen no permitido";
                } elseif ($_FILES['avatar']['size'] > $maxSize) {
                    $errors[] = "La imagen no puede superar los 2MB";
                } else {
                    $nombreArchivo = 'avatar_' . $_SESSION['user_id'] . '_' . time() . '.' . $extension;
                    $ruta = UPLOAD_DIR . $nombreArchivo;
                    
                    if (move_uploaded_file($_FILES['avatar']['tmp_name'], $ruta)) {
                        $avatar = UPLOAD_URL . $nombreArchivo;
                        $_SESSION['user_avatar'] = $avatar;
                    } else {
                        $errors[] = "Error al subir la imagen";
                    }
                }
            }
            
            if (empty($errors)) {
                $data = [
                    'nombre' => $nombre,
                    'telefono' => $telefono,
                    'avatar' => $avatar
                ];
                
                if (User::update($_SESSION['user_id'], $data)) {
                    $_SESSION['user_name'] = $nombre;
                    $_SESSION['success'] = "Perfil actualizado correctamente";
                } else {
                    $_SESSION['error'] = "Error al actualizar el perfil";
                }
            } else {
                $_SESSION['error'] = implode('<br>', $errors);
            }
            redirect('perfil');
        }
        
        $usuario = User::findById($_SESSION['user_id']);
        mostrarHeader('Mi perfil');
        mostrarAlertas();
        ?>
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card shadow-sm border-0 animate-fade" style="border-radius: var(--border-radius);">
                        <div class="card-header bg-white border-0">
                            <h4 class="mb-0"><i class="bi bi-person" style="color: var(--primary-color);"></i> Mi perfil</h4>
                            <p class="text-muted small">Actualiza tu información personal</p>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="<?= url('perfil') ?>" enctype="multipart/form-data">
                                <div class="text-center mb-4">
                                    <?php if ($usuario['avatar']): ?>
                                        <img src="<?= $usuario['avatar'] ?>" class="avatar-large" alt="Avatar">
                                    <?php else: ?>
                                        <div style="width: 100px; height: 100px; border-radius: 50%; background: var(--primary-soft); 
                                                    display: inline-flex; align-items: center; justify-content: center; margin: 0 auto;">
                                            <i class="bi bi-person" style="font-size: 3.5rem; color: var(--primary-color);"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="mt-2">
                                        <label class="btn btn-outline-secondary btn-sm" style="border-radius: 50px;">
                                            <i class="bi bi-camera"></i> Cambiar foto
                                            <input type="file" name="avatar" class="d-none" accept="image/*">
                                        </label>
                                        <input type="hidden" name="avatar_actual" value="<?= $usuario['avatar'] ?>">
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Nombre de usuario *</label>
                                    <input type="text" name="nombre" class="form-control" required 
                                           value="<?= sanitize($usuario['nombre']) ?>">
                                    <small class="text-muted">Este nombre se mostrará en tus publicaciones</small>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Email</label>
                                    <input type="email" class="form-control" value="<?= sanitize($usuario['email']) ?>" disabled>
                                    <small class="text-muted">Cambia tu email en Configuración</small>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Teléfono *</label>
                                    <input type="text" name="telefono" class="form-control" required
                                           value="<?= sanitize($usuario['telefono']) ?>"
                                           placeholder="+51 999 999 999">
                                </div>
                                <button type="submit" class="btn btn-primary-custom w-100 py-2 fw-bold">
                                    <i class="bi bi-save"></i> Actualizar perfil
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== CONFIGURACIÓN ==========
    case 'configuracion':
        if (!isset($_SESSION['user_id'])) {
            $_SESSION['error'] = "Debes iniciar sesión";
            redirect('login');
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            
            if ($action === 'cambiar_email') {
                $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
                $password = $_POST['password'] ?? '';
                
                $errors = [];
                if (empty($email)) $errors[] = "El email es obligatorio";
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Email inválido";
                if (empty($password)) $errors[] = "Debes ingresar tu contraseña actual";
                
                $usuario = User::findById($_SESSION['user_id']);
                if (!password_verify($password, $usuario['password_hash'])) {
                    $errors[] = "Contraseña incorrecta";
                }
                
                $existing = User::findByEmail($email);
                if ($existing && $existing['id'] != $_SESSION['user_id']) {
                    $errors[] = "Este email ya está registrado por otro usuario";
                }
                
                if (empty($errors)) {
                    if (User::updateEmail($_SESSION['user_id'], $email)) {
                        $_SESSION['user_email'] = $email;
                        $_SESSION['success'] = "Email actualizado correctamente";
                    } else {
                        $_SESSION['error'] = "Error al actualizar el email";
                    }
                } else {
                    $_SESSION['error'] = implode('<br>', $errors);
                }
            } elseif ($action === 'cambiar_password') {
                $password_actual = $_POST['password_actual'] ?? '';
                $password_nueva = $_POST['password_nueva'] ?? '';
                $password_confirm = $_POST['password_confirm'] ?? '';
                
                $errors = [];
                if (empty($password_actual)) $errors[] = "Debes ingresar tu contraseña actual";
                if (strlen($password_nueva) < 6) $errors[] = "La nueva contraseña debe tener al menos 6 caracteres";
                if ($password_nueva !== $password_confirm) $errors[] = "Las contraseñas no coinciden";
                
                $usuario = User::findById($_SESSION['user_id']);
                if (!password_verify($password_actual, $usuario['password_hash'])) {
                    $errors[] = "Contraseña actual incorrecta";
                }
                
                if (empty($errors)) {
                    if (User::updatePassword($_SESSION['user_id'], $password_nueva)) {
                        $_SESSION['success'] = "Contraseña actualizada correctamente";
                    } else {
                        $_SESSION['error'] = "Error al actualizar la contraseña";
                    }
                } else {
                    $_SESSION['error'] = implode('<br>', $errors);
                }
            }
            redirect('configuracion');
        }
        
        $usuario = User::findById($_SESSION['user_id']);
        mostrarHeader('Configuración');
        mostrarAlertas();
        ?>
        <div class="container">
            <div class="row">
                <div class="col-md-3">
                    <div class="card shadow-sm border-0" style="border-radius: var(--border-radius);">
                        <div class="card-body sidebar-menu">
                            <div class="text-center mb-4">
                                <?php if ($usuario['avatar']): ?>
                                    <img src="<?= $usuario['avatar'] ?>" class="avatar-large mb-2" alt="Avatar">
                                <?php else: ?>
                                    <div style="width: 100px; height: 100px; border-radius: 50%; background: var(--primary-soft); 
                                                display: inline-flex; align-items: center; justify-content: center; margin: 0 auto;">
                                        <i class="bi bi-person" style="font-size: 3.5rem; color: var(--primary-color);"></i>
                                    </div>
                                <?php endif; ?>
                                <h6 class="mt-2"><?= sanitize($usuario['nombre']) ?></h6>
                                <small class="text-muted"><?= sanitize($usuario['email']) ?></small>
                            </div>
                            <hr>
                            <div class="list-group list-group-flush">
                                <a href="<?= url('dashboard') ?>" class="list-group-item">
                                    <i class="bi bi-speedometer2"></i> Panel
                                </a>
                                <a href="<?= url('mis-servicios') ?>" class="list-group-item">
                                    <i class="bi bi-list-ul"></i> Mis servicios
                                </a>
                                <a href="<?= url('publicar') ?>" class="list-group-item">
                                    <i class="bi bi-plus-circle"></i> Publicar
                                </a>
                                <a href="<?= url('perfil') ?>" class="list-group-item">
                                    <i class="bi bi-person"></i> Mi perfil
                                </a>
                                <a href="<?= url('configuracion') ?>" class="list-group-item active">
                                    <i class="bi bi-gear"></i> Configuración
                                </a>
                                <a href="<?= url('logout') ?>" class="list-group-item text-danger">
                                    <i class="bi bi-box-arrow-right"></i> Cerrar sesión
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-9">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="card shadow-sm border-0 animate-fade" style="border-radius: var(--border-radius);">
                                <div class="card-header bg-white border-0">
                                    <h5 class="mb-0"><i class="bi bi-envelope" style="color: var(--primary-color);"></i> Cambiar Email</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" action="<?= url('configuracion') ?>">
                                        <input type="hidden" name="action" value="cambiar_email">
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Nuevo Email</label>
                                            <input type="email" name="email" class="form-control" required 
                                                   value="<?= sanitize($usuario['email']) ?>"
                                                   placeholder="nuevo@email.com">
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Contraseña actual</label>
                                            <input type="password" name="password" class="form-control" required 
                                                   placeholder="Ingresa tu contraseña actual">
                                        </div>
                                        <button type="submit" class="btn btn-primary-custom w-100">
                                            <i class="bi bi-save"></i> Actualizar Email
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="card shadow-sm border-0 animate-fade" style="border-radius: var(--border-radius);">
                                <div class="card-header bg-white border-0">
                                    <h5 class="mb-0"><i class="bi bi-key" style="color: var(--primary-color);"></i> Cambiar Contraseña</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" action="<?= url('configuracion') ?>">
                                        <input type="hidden" name="action" value="cambiar_password">
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Contraseña actual</label>
                                            <input type="password" name="password_actual" class="form-control" required 
                                                   placeholder="Ingresa tu contraseña actual">
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Nueva contraseña</label>
                                            <input type="password" name="password_nueva" class="form-control" required minlength="6"
                                                   placeholder="Mínimo 6 caracteres">
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Confirmar nueva contraseña</label>
                                            <input type="password" name="password_confirm" class="form-control" required
                                                   placeholder="Repite la nueva contraseña">
                                        </div>
                                        <button type="submit" class="btn btn-primary-custom w-100">
                                            <i class="bi bi-save"></i> Actualizar Contraseña
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        mostrarFooter();
        break;
    
    // ========== ERROR 404 ==========
    default:
        header('HTTP/1.0 404 Not Found');
        mostrarHeader('Error 404');
        ?>
        <div class="container">
            <div class="text-center py-5">
                <i class="bi bi-exclamation-triangle" style="font-size: 3.5rem; color: #ffc107;"></i>
                <h1 class="display-1 fw-bold text-muted">404</h1>
                <h5 class="text-muted">Página no encontrada</h5>
                <p class="text-muted small">La página que estás buscando no existe o fue movida.</p>
                <a href="<?= url() ?>" class="btn btn-primary-custom">
                    <i class="bi bi-house"></i> Volver al inicio
                </a>
            </div>
        </div>
        <?php
        mostrarFooter();
        break;
}