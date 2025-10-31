<?php
// api/check_payment_status.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

// 1. Conexão com o banco
require_once '../config/db.php';

// 2. Validação de Segurança
// Verifica se o usuário está logado E se um pedido ID foi fornecido
if (!isset($_SESSION['user_logged_in']) || !isset($_GET['pedido_id'])) {
    http_response_code(401); // Unauthorized
    echo json_encode(['status' => 'ERRO', 'message' => 'Acesso não autorizado.']);
    exit;
}

$pedido_id = (int)$_GET['pedido_id'];
$user_id = (int)$_SESSION['user_id'];

// 3. Consulta ao Banco de Dados
try {
    // Busca o status do pedido, MAS garante que o pedido pertença ao usuário logado
    $stmt = $pdo->prepare("SELECT status FROM pedidos WHERE id = :pedido_id AND usuario_id = :user_id");
    $stmt->execute([
        ':pedido_id' => $pedido_id,
        ':user_id' => $user_id
    ]);

    $status = $stmt->fetchColumn();

    if ($status) {
        // Encontrou o pedido, retorna o status (ex: "PENDENTE", "APROVADO", "CONCLUIDO")
        echo json_encode(['status' => $status]);
    } else {
        // Pedido não encontrado ou não pertence a este usuário
        http_response_code(404); // Not Found
        echo json_encode(['status' => 'NAO_ENCONTRADO', 'message' => 'Pedido não encontrado.']);
    }

} catch (PDOException $e) {
    http_response_code(500); // Internal Server Error
    error_log("Erro check_payment_status: " . $e->getMessage()); // Loga o erro
    echo json_encode(['status' => 'ERRO_DB', 'message' => 'Erro interno do servidor.']);
}
?>