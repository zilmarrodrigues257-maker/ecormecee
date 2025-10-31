<?php
// api/create_payment.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// CORREÇÃO: Fuso horário para garantir que as datas de expiração sejam salvas corretamente
date_default_timezone_set('America/Sao_Paulo');

header('Content-Type: application/json'); // Sempre retorna JSON

// --- 1. CONFIGURAÇÃO E SEGURANÇA ---
require_once '../config/db.php'; // Carrega $pdo

$pixup_config = [];
try {
    $stmt_config = $pdo->query("SELECT chave, valor FROM config_api WHERE chave LIKE 'pixup_%'");
    $pixup_config = $stmt_config->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Erro ao ler configuração da API.']);
    exit;
}

$PIXUP_CLIENT_ID = $pixup_config['pixup_client_id'] ?? null;
$PIXUP_CLIENT_SECRET = $pixup_config['pixup_client_secret'] ?? null;
$PIXUP_POSTBACK_URL = $pixup_config['pixup_postback_url'] ?? null;

if (!$PIXUP_CLIENT_ID || !$PIXUP_CLIENT_SECRET || !$PIXUP_POSTBACK_URL) {
    echo json_encode(['status' => 'error', 'message' => 'Configurações do Gateway PixUp (ID, Secret ou Postback URL) não encontradas no banco de dados.']);
    exit;
}

if (!isset($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true) {
    echo json_encode(['status' => 'error', 'message' => 'Usuário não autenticado.']);
    exit;
}

if (empty($_SESSION['cart'])) {
    echo json_encode(['status' => 'error', 'message' => 'Seu carrinho está vazio.']);
    exit;
}

/**
 * Obtém o token de autenticação da PixUp, usando a sessão para cache.
 */
function getPixUpToken(string $clientId, string $clientSecret): string {
    if (isset($_SESSION['pixup_token']) && time() < $_SESSION['pixup_token_expires']) {
        return $_SESSION['pixup_token'];
    }
    $url = 'https://api.pixupbr.com/v2/oauth/token';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Basic ' . base64_encode($clientId . ':' . $clientSecret)]
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($http_code !== 200) {
        throw new Exception("Falha na autenticação com o gateway (HTTP $http_code). Verifique suas credenciais.");
    }
    $responseData = json_decode($response, true);
    if (!isset($responseData['access_token'])) {
        throw new Exception("Resposta inesperada do gateway ao autenticar.");
    }
    $_SESSION['pixup_token'] = $responseData['access_token'];
    $_SESSION['pixup_token_expires'] = time() + ($responseData['expires_in'] - 60);
    return $responseData['access_token'];
}


// --- 2. PROCESSAMENTO DO PEDIDO ---
$input = json_decode(file_get_contents('php://input'), true);

$user_id = (int)$_SESSION['user_id'];
$endereco_id = (int)($input['endereco_id'] ?? 0);
$envio_id = (int)($input['envio_id'] ?? 0);
$pag_id = (int)($input['pag_id'] ?? 0);
$observacoes = trim($input['observacoes'] ?? '');

$subtotal = 0.00;
$valor_total = 0.00;
$cart_items_details = [];

try {
    if ($endereco_id === 0 || $envio_id === 0 || $pag_id === 0) {
        throw new Exception("Seleção inválida. Por favor, escolha endereço, frete e pagamento.");
    }

    $pdo->beginTransaction();

    // --- 2.1. RECALCULAR TOTAIS E VERIFICAR CARRINHO (LADO DO SERVIDOR) ---
    // (Lógica de verificação do carrinho mantida, pois está correta)
    $cart_product_ids = array_keys($_SESSION['cart']);
    if (empty($cart_product_ids)) { throw new Exception("Carrinho vazio."); }
    $placeholders = implode(',', array_fill(0, count($cart_product_ids), '?'));
    $stmt_cart = $pdo->prepare("SELECT id, nome, preco, estoque, ativo FROM produtos WHERE id IN ($placeholders)");
    $stmt_cart->execute($cart_product_ids);
    $produtos_no_carrinho = $stmt_cart->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    foreach ($_SESSION['cart'] as $product_id => $quantity) {
        if (!isset($produtos_no_carrinho[$product_id])) continue;
        $produto = $produtos_no_carrinho[$product_id];
        if (!$produto['ativo'] || $produto['estoque'] <= 0) { throw new Exception("O produto '{$produto['nome']}' não está mais disponível."); }
        $real_quantity = min($quantity, $produto['estoque']);
        if ($real_quantity <= 0) { throw new Exception("O produto '{$produto['nome']}' não tem estoque suficiente."); }
        $total_item = $produto['preco'] * $real_quantity;
        $subtotal += $total_item;
        $cart_items_details[] = ['id' => $product_id, 'quantidade' => $real_quantity, 'preco_unitario' => $produto['preco']];
    }
    if (empty($cart_items_details)) { throw new Exception("Produtos no carrinho não estão mais disponíveis."); }


    // --- MUDANÇA 1: Buscar dados de Envio, Pagamento e Endereço para COPIAR ---

    // 2.2. Buscar dados do Envio (Nome, Prazo e Custo)
    $stmt_frete = $pdo->prepare("SELECT nome, custo_base, prazo_estimado_dias FROM formas_envio WHERE id = ? AND ativo = true");
    $stmt_frete->execute([$envio_id]);
    $envio_data = $stmt_frete->fetch(PDO::FETCH_ASSOC);
    if (!$envio_data) {
        throw new Exception("Forma de envio inválida ou indisponível.");
    }
    $custo_frete = (float)$envio_data['custo_base'];
    $envio_nome = $envio_data['nome'];
    $envio_prazo_dias = (int)$envio_data['prazo_estimado_dias'];

    $valor_total = $subtotal + $custo_frete;

    // 2.3. Buscar nome do Pagamento
    $stmt_pag = $pdo->prepare("SELECT nome FROM formas_pagamento WHERE id = ? AND ativo = true");
    $stmt_pag->execute([$pag_id]);
    $pag_nome = $stmt_pag->fetchColumn();
    if (!$pag_nome) {
        throw new Exception("Forma de pagamento inválida.");
    }

    // 2.4. Buscar dados do Endereço (para copiar)
    $stmt_addr = $pdo->prepare("SELECT * FROM enderecos WHERE id = ? AND usuario_id = ?");
    $stmt_addr->execute([$endereco_id, $user_id]);
    $endereco_data = $stmt_addr->fetch(PDO::FETCH_ASSOC);
    if (!$endereco_data) {
        throw new Exception("Endereço selecionado não pertence a este usuário.");
    }

    // 2.5. Buscar dados do Usuário (para o PIX)
    $stmt_user = $pdo->prepare("SELECT nome, email, cpf FROM usuarios WHERE id = ?");
    $stmt_user->execute([$user_id]);
    $user = $stmt_user->fetch(PDO::FETCH_ASSOC);
    if (!$user || empty($user['cpf'])) {
        throw new Exception("CPF não encontrado. Por favor, complete seu cadastro em 'Meus Dados'.");
    }

    // --- MUDANÇA 2: INSERIR O PEDIDO COM OS DADOS COPIADOS ---
    $sql_pedido = "INSERT INTO pedidos (
        usuario_id, endereco_id, forma_envio_id, forma_pagamento_id,
        valor_subtotal, valor_frete, valor_total, status, observacoes,
        endereco_destinatario, endereco_cep, endereco_logradouro, endereco_numero,
        endereco_complemento, endereco_bairro, endereco_cidade, endereco_estado,
        envio_nome, envio_prazo_dias, pag_nome
    ) VALUES (
        :uid, :end_id, :env_id, :pag_id,
        :subtotal, :frete, :total, 'PENDENTE', :obs,
        :e_dest, :e_cep, :e_rua, :e_num,
        :e_comp, :e_bairro, :e_cid, :e_uf,
        :env_nome, :env_prazo, :pag_nome
    )";

    $stmt_pedido = $pdo->prepare($sql_pedido);
    $stmt_pedido->execute([
        'uid' => $user_id,
        'end_id' => $endereco_id,
        'env_id' => $envio_id,
        'pag_id' => $pag_id,
        'subtotal' => $subtotal,
        'frete' => $custo_frete,
        'total' => $valor_total,
        'obs' => $observacoes,
        'e_dest' => $endereco_data['destinatario'],
        'e_cep' => $endereco_data['cep'],
        'e_rua' => $endereco_data['endereco'],
        'e_num' => $endereco_data['numero'],
        'e_comp' => $endereco_data['complemento'],
        'e_bairro' => $endereco_data['bairro'],
        'e_cid' => $endereco_data['cidade'],
        'e_uf' => $endereco_data['estado'],
        'env_nome' => $envio_nome,
        'env_prazo' => $envio_prazo_dias,
        'pag_nome' => $pag_nome
    ]);
    $pedidoId = $pdo->lastInsertId();

    // --- 2.6. INSERIR OS ITENS E ATUALIZAR ESTOQUE ---
    $sql_itens = "INSERT INTO pedidos_itens (pedido_id, produto_id, quantidade, preco_unitario) VALUES (?, ?, ?, ?)";
    $stmt_itens = $pdo->prepare($sql_itens);
    foreach ($cart_items_details as $item) {
        $stmt_itens->execute([$pedidoId, $item['id'], $item['quantidade'], $item['preco_unitario']]);

        $stmt_estoque = $pdo->prepare("UPDATE produtos SET estoque = estoque - ? WHERE id = ?");
        $stmt_estoque->execute([$item['quantidade'], $item['id']]);
    }

    // --- 2.7. CHAMAR A API PIXUP ---
    $pixupToken = getPixUpToken($PIXUP_CLIENT_ID, $PIXUP_CLIENT_SECRET);

    $payload = json_encode([
        'amount' => (float)$valor_total,
        'external_id' => (string)$pedidoId,
        'postbackUrl' => $PIXUP_POSTBACK_URL,
        'payerQuestion' => "Pedido #" . $pedidoId,
        'payer' => [
            'name' => $user['nome'],
            'document' => $user['cpf'],
            'email' => $user['email']
        ]
    ]);

    $ch = curl_init('https://api.pixupbr.com/v2/pix/qrcode');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer {$pixupToken}", "Content-Type: application/json"]
    ]);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code !== 200) {
        throw new Exception("Gateway de pagamento indisponível (HTTP: $http_code). Resposta: " . $response);
    }

    $responseData = json_decode($response, true);
    if (!isset($responseData['qrcode']) || !isset($responseData['transactionId'])) {
        throw new Exception("Resposta inesperada do gateway: " . $response);
    }

    // --- MUDANÇA 3: Definir tempo de expiração e formato ISO para o JS ---

    // Define 10 minutos (600 segundos) a partir de agora
    $expiracao_timestamp = strtotime('+10 minutes');

    // Formato para o DB (timestamp without time zone)
    $expira_em_db = date('Y-m-d H:i:s', $expiracao_timestamp);

    // Formato ISO 8601 (com fuso) para o JavaScript entender
    $expira_em_iso_js = date(DATE_ATOM, $expiracao_timestamp);

    // --- 2.8. ATUALIZAR PEDIDO COM DADOS DO PIX E EXPIRAÇÃO ---
    $stmtUpdate = $pdo->prepare("UPDATE pedidos SET pix_code = ?, gateway_txid = ?, pix_expira_em = ? WHERE id = ?");
    $stmtUpdate->execute([
        $responseData['qrcode'],
        $responseData['transactionId'],
        $expira_em_db,  // Salva no DB
        $pedidoId
    ]);

    // --- 2.9. SUCESSO ---
    $pdo->commit();
    unset($_SESSION['cart']);

    // Retorna os dados do PIX, incluindo a expiração formatada para JS
    echo json_encode([
        'status' => 'success',
        'pix_code' => $responseData['qrcode'],
        'pedidoId' => $pedidoId,
        'expira_em' => $expira_em_iso_js // Retorna a data formatada
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>