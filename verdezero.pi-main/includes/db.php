<?php
// includes/db.php
// Conexão MySQL robusta + utilitários usados em todo o site.

if (!defined('VERDEZERO_BOOTSTRAP')) {
    define('VERDEZERO_BOOTSTRAP', true);
}

define('DB_HOST', getenv('VERDEZERO_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('VERDEZERO_DB_NAME') ?: 'verdezero');
define('DB_USER', getenv('VERDEZERO_DB_USER') ?: 'root');
define('DB_PASS', getenv('VERDEZERO_DB_PASS') ?: '');

// URL base (ajuste se necessário, ex.: '/verdezero' quando estiver em htdocs/verdezero)
if (!defined('BASE_PATH')) {
    define('BASE_PATH', rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\'));
    define('BASE_URL', (BASE_PATH === '' ? '/' : BASE_PATH . '/'));
}

function db() {
    static $mysqli = null;
    if ($mysqli !== null) return $mysqli;

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        $mysqli->set_charset('utf8mb4');
        return $mysqli;
    } catch (Throwable $e) {
        // Fallback: sem DB. Retornamos null e o site funciona com dados mock.
        return null;
    }
}

// Sanitização simples para saída HTML
function h($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Recupera lista de ebooks; se o DB falhar, usa dados de exemplo.
function get_ebooks(?string $category = null): array {
    $user_id = $_SESSION['user']['id'] ?? 0;
    $conn = db();
    $all_ebooks = [];

    if ($conn) {
        // Subquery para verificar se o ebook está nos favoritos
        $favorite_subquery = "LEFT JOIN favorites AS f ON f.ebook_id = e.id AND f.user_id = ?";
        $select_favorite = $user_id > 0 ? ", IF(f.ebook_id IS NOT NULL, 1, 0) as is_favorite" : ", 0 as is_favorite";

        // Buscar ebooks da tabela principal 'ebooks'
        $query_ebooks =
            "SELECT
                e.id, e.title, e.author, e.price_cents, e.category, e.cover_path, e.featured, e.promo, e.redirect_link, 'original' as source
                {$select_favorite}
            FROM ebooks e
            {$favorite_subquery}";
        $bind_types = "";
        $bind_params = [];

        if ($category) {
            // CORREÇÃO: Usar o alias 'e' para a tabela ebooks
            $query_ebooks .= " WHERE e.category = ?";
            $bind_types .= "s";
            $bind_params[] = $category;
        }

        // CORREÇÃO: Usar o alias 'e' para a tabela ebooks na ordenação
        $query_ebooks .= " ORDER BY e.featured DESC, e.id DESC";

        $stmt_ebooks = $conn->prepare($query_ebooks);

        // O $user_id (ou 0) é SEMPRE o primeiro parâmetro para o LEFT JOIN de favoritos (linha 48)
        $bind_types_ebooks = "i" . $bind_types;
        $params_ebooks = array_merge([$user_id], $bind_params);
        $stmt_ebooks->bind_param($bind_types_ebooks, ...$params_ebooks);

        $stmt_ebooks->execute();
        $res_ebooks = $stmt_ebooks->get_result();
        while ($row = $res_ebooks->fetch_assoc()) {
            $all_ebooks[] = $row;
        }
        $stmt_ebooks->close();

        // Buscar ebooks da tabela 'user_ebooks'
        // NOTA: A tabela 'user_ebooks' não tem o campo 'redirect_link' e 'price_cents' é 0.
        // O ID do user_ebooks é usado como ID do ebook para favoritar.
        $favorite_subquery_user = "LEFT JOIN favorites AS f ON f.ebook_id = ue.id AND f.user_id = ?";
        $select_favorite_user = $user_id > 0 ? ", IF(f.ebook_id IS NOT NULL, 1, 0) as is_favorite" : ", 0 as is_favorite";

        $query_user_ebooks =
            "SELECT
                ue.id, ue.title, ue.author, 0 as price_cents, ue.category, ue.cover_path, 0 as featured, 0 as promo, 'user' as source, ue.file_path
                {$select_favorite_user}
            FROM user_ebooks ue -- CORREÇÃO: Adicionado o alias 'ue' aqui
            {$favorite_subquery_user}";

        $bind_types = "";
        $bind_params = [];

        if ($category) {
            $query_user_ebooks .= " WHERE ue.category = ?";
            $bind_types .= "s";
            $bind_params[] = $category;
        }

        $query_user_ebooks .= " ORDER BY ue.created_at DESC";

        $stmt_user_ebooks = $conn->prepare($query_user_ebooks);

        // O $user_id (ou 0) é SEMPRE o primeiro parâmetro para o LEFT JOIN de favoritos (linha 91)
        $bind_types_user = "i" . $bind_types;
        $params_user = array_merge([$user_id], $bind_params);
        $stmt_user_ebooks->bind_param($bind_types_user, ...$params_user);

        $stmt_user_ebooks->execute();
        $res_user_ebooks = $stmt_user_ebooks->get_result();
        while ($row = $res_user_ebooks->fetch_assoc()) {
            $all_ebooks[] = $row;
        }
        $stmt_user_ebooks->close();

        return $all_ebooks;
    }


    // Fallback estático
    $fallback = [
        ['id'=>1,'title'=>'Cozinha Verde Essencial','author'=>'Equipe VerdeZero','price_cents'=>4900,'category'=>'receitas','cover_path'=>'assets/img/cover_receitas_1.svg','featured'=>1,'promo'=>0, 'is_favorite'=>0],
        ['id'=>2,'title'=>'Treinos para Iniciantes','author'=>'Ana Lima','price_cents'=>3900,'category'=>'exercicios','cover_path'=>'assets/img/cover_exercicios_1.svg','featured'=>1,'promo'=>1, 'is_favorite'=>0],
        ['id'=>3,'title'=>'Sopas Funcionais','author'=>'Luís Prado','price_cents'=>2900,'category'=>'receitas','cover_path'=>'assets/img/cover_receitas_2.svg','featured'=>0,'promo'=>0, 'is_favorite'=>0],
        ['id'=>4,'title'=>'Mobilidade e Alongamento','author'=>'Rafael Souza','price_cents'=>3500,'category'=>'exercicios','cover_path'=>'assets/img/cover_exercicios_2.svg','featured'=>0,'promo'=>0, 'is_favorite'=>0],
    ];
    if ($category) {
        $fallback = array_values(array_filter($fallback, fn($e) => $e['category'] === $category));
    }
    return $fallback;
}

function cents_to_brl(int $cents): string {
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}

// Auth helpers
function find_user_by_email(string $email) {
    $conn = db();
    if (!$conn) return null;
    $stmt = $conn->prepare('SELECT id, name, email, password_hash FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function create_user(string $name, string $email, string $password): bool {
    $conn = db();
    if (!$conn) return false;
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
    $stmt->bind_param('sss', $name, $email, $hash);
    return $stmt->execute();
}

function update_user(int $id, string $name, string $email, ?string $newPassword): bool {
    $conn = db();
    if (!$conn) return false;
    if ($newPassword) {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('UPDATE users SET name=?, email=?, password_hash=? WHERE id=?');
        $stmt->bind_param('sssi', $name, $email, $hash, $id);
    } else {
        $stmt = $conn->prepare('UPDATE users SET name=?, email=? WHERE id=?');
        $stmt->bind_param('ssi', $name, $email, $id);
    }
    return $stmt->execute();
}

// Funções de Favoritos
function add_favorite(int $user_id, int $ebook_id): bool {
    $conn = db();
    if (!$conn) return false;

    // Verifica se já existe
    if (is_favorite($user_id, $ebook_id)) {
        return true;
    }

    $stmt = $conn->prepare('INSERT INTO favorites (user_id, ebook_id) VALUES (?, ?)');
    $stmt->bind_param('ii', $user_id, $ebook_id);
    return $stmt->execute();
}

function remove_favorite(int $user_id, int $ebook_id): bool {
    $conn = db();
    if (!$conn) return false;

    $stmt = $conn->prepare('DELETE FROM favorites WHERE user_id = ? AND ebook_id = ?');
    $stmt->bind_param('ii', $user_id, $ebook_id);
    return $stmt->execute();
}

function is_favorite(int $user_id, int $ebook_id): bool {
    $conn = db();
    if (!$conn) return false;

    $stmt = $conn->prepare('SELECT 1 FROM favorites WHERE user_id = ? AND ebook_id = ? LIMIT 1');
    $stmt->bind_param('ii', $user_id, $ebook_id);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

function get_favorites_by_user(int $user_id): array {
    $conn = db();
    if (!$conn) return [];

    // Junta ebooks originais e user_ebooks
    // NOTA: O campo redirect_link é usado para armazenar o file_path dos user_ebooks para simplificar a exibição
    $query =
        "SELECT
            e.id, e.title, e.author, e.price_cents, e.category, e.cover_path, e.featured, e.promo, e.redirect_link, 'original' as source, f.created_at
        FROM favorites f
        JOIN ebooks e ON f.ebook_id = e.id
        WHERE f.user_id = ?

        UNION ALL

        SELECT
            ue.id, ue.title, ue.author, 0 as price_cents, ue.category, ue.cover_path, 0 as featured, 0 as promo, ue.file_path as redirect_link, 'user' as source, f.created_at
        FROM favorites f
        JOIN user_ebooks ue ON f.ebook_id = ue.id
        WHERE f.user_id = ?

        ORDER BY created_at DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param('ii', $user_id, $user_id);
    $stmt->execute();
    $res = $stmt->get_result();

    $favorites = [];
    while ($row = $res->fetch_assoc()) {
        $favorites[] = $row;
    }

    return $favorites;
}
?>