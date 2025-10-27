<?php
session_start(); // <--- LINHA ADICIONADA: INICIA A SESSÃO
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

if (empty($_SESSION['user'])) {
    // Retorna status 403 para que o JS possa redirecionar
    http_response_code(403  );
    $response['message'] = 'Usuário não autenticado.';
    echo json_encode($response);
    exit;
}

$user_id = (int)$_SESSION['user']['id'];
$ebook_id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

if ($ebook_id <= 0 || !in_array($action, ['add', 'remove'])) {
    $response['message'] = 'Parâmetros inválidos.';
    echo json_encode($response);
    exit;
}

if ($action === 'add') {
    if (add_favorite($user_id, $ebook_id)) {
        $response['success'] = true;
        $response['is_favorite'] = 1;
        $response['message'] = 'Adicionado aos favoritos.';
    } else {
        $response['message'] = 'Falha ao adicionar aos favoritos.';
    }
} elseif ($action === 'remove') {
    if (remove_favorite($user_id, $ebook_id)) {
        $response['success'] = true;
        $response['is_favorite'] = 0;
        $response['message'] = 'Removido dos favoritos.';
    } else {
        $response['message'] = 'Falha ao remover dos favoritos.';
    }
}

echo json_encode($response);
exit;
