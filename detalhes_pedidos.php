<?php
// detalhes_pedido.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- 1. PROTEÇÃO DA PÁGINA E OBTENÇÃO DO ID ---
if (!isset($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true) {
    $_SESSION['redirect_url'] = basename($_SERVER['REQUEST_URI']);
    header('Location: login.php');
    exit;
}

require_once 'config/db.php'; // Inclui a conexão $pdo
// Define o fuso horário para garantir que as datas sejam exibidas corretamente
date_default_timezone_set('America/Sao_Paulo');

$user_id = $_SESSION['user_id'];
$pedido_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$pedido_id) {
    header('Location: pedidos.php');
    exit;
}

$pedido = null;
$itens_pedido = [];
$errors = []; // Para armazenar erros
$page_alert_message = ''; // Para o modal de erro

try {
    // --- 2. BUSCAR DADOS DO PEDIDO E VALIDAR PROPRIEDADE ---
    // CORREÇÃO: Removemos os JOINs desnecessários.
    // Agora buscamos os dados de endereço, envio e pagamento
    // diretamente da tabela 'pedidos'.
    $stmt = $pdo->prepare("
        SELECT
            p.*
        FROM
            pedidos p
        WHERE
            p.id = :pedido_id AND p.usuario_id = :user_id
    ");

    $stmt->execute(['pedido_id' => $pedido_id, 'user_id' => $user_id]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) {
        $errors['db'] = "Pedido não encontrado ou acesso negado.";
        $page_alert_message = $errors['db'];
    } else {
        // --- 3. BUSCAR ITENS DO PEDIDO (USANDO pedidos_itens) ---
        $stmt_itens = $pdo->prepare("
            SELECT
                ip.quantidade,
                ip.preco_unitario,
                (ip.preco_unitario * ip.quantidade) AS preco_total_calculado,
                prod.nome AS nome_produto,
                prod.imagem_url,
                prod.id AS produto_id
            FROM
                pedidos_itens ip
            JOIN
                produtos prod ON ip.produto_id = prod.id
            WHERE
                ip.pedido_id = :pedido_id
        ");
        $stmt_itens->execute(['pedido_id' => $pedido_id]);
        $itens_pedido = $stmt_itens->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $errors['db'] = "Erro ao carregar detalhes do pedido: " . $e->getMessage();
    $page_alert_message = $errors['db'];
}

/** Funções helper */
function getTimelineStatus($status) {
    $status = strtoupper($status);
    if ($status === 'PEDIDO FEITO' || $status === 'PENDENTE' || $status === 'AGUARDANDO PAGAMENTO' || $status === 'PROCESSANDO') {
        return 1;
    }
    if ($status === 'APROVADO') {
        return 2;
    }
    if ($status === 'EM TRANSPORTE' || $status === 'ENVIADO') {
        return 3;
    }
    if ($status === 'ENTREGUE' || $status === 'CONCLUIDO') {
        return 4;
    }
    return 1;
}
function getStatusClass($status) {
    $status_upper = strtoupper($status);
    if (str_contains($status_upper, 'PENDENTE') || str_contains($status_upper, 'AGUARDANDO')) return 'warning';
    if (str_contains($status_upper, 'APROVADO') || str_contains($status_upper, 'CONCLUIDO') || str_contains($status_upper, 'ENTREGUE')) return 'success';
    if (str_contains($status_upper, 'CANCELADO')) return 'danger';
    if (str_contains($status_upper, 'ENVIADO') || str_contains($status_upper, 'TRANSPORTE')) return 'info';
    return 'default';
}

// --- CALCULO DO PROGRESSO PARA INJEÇÃO CSS ---
if ($pedido) {
    $current_step = getTimelineStatus($pedido['status']);
    $progress_percent = min(100, (($current_step - 1) / 3.85) * 100);
    $formatted_percent = rtrim(rtrim(number_format($progress_percent, 4, '.', ''), '0'), '.');
} else {
    $formatted_percent = 0;
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalhes do Pedido #<?php echo $pedido_id; ?> - Minha Loja</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.carousel.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.theme.default.min.css">
    <style>
        /* ==========================================================
           CSS ESPECÍFICO DESTA PÁGINA (Detalhes do Pedido e Timeline)
           ========================================================== */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 15px 0 25px 0;
            padding-bottom: 10px;
        }
        .page-header h1 {
            font-size: 1.8em;
            color: var(--text-color-dark);
            margin: 0;
        }
        .status-badge {
            font-size: 1em;
            font-weight: bold;
            padding: 5px 15px;
            border-radius: 20px;
            text-transform: uppercase;
            color: #fff;
        }
        .status-badge.success { background-color: var(--success-color); }
        .status-badge.warning { background-color: var(--warning-color); color: var(--text-color-dark); }
        .status-badge.danger { background-color: var(--error-color); }
        .status-badge.info { background-color: var(--info-color); }
        .status-badge.default { background-color: var(--text-color-medium); }

        /* --- Timeline --- */
        .status-timeline {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 20px 10px;
            margin-bottom: 25px;
            border: 1px solid var(--border-color-light);
            border-radius: 5px;
            background-color: #fcfcfc;
            position: relative;
            overflow-x: auto;
            min-height: 80px;
        }
        .status-timeline::before {
            content: '';
            position: absolute;
            top: 41px;
            left: 12%;
            width: 74%;
            height: 4px;
            background-color: var(--border-color-medium);
            z-index: 1;
        }

        .timeline-step {
            flex: 1;
            text-align: center;
            position: relative;
            z-index: 2;
            min-width: 100px;
            padding-top: 15px;
            top: 7px;
        }
        .step-icon {
            width: 30px;
            height: 30px;
            background-color: #fff;
            border: 4px solid var(--border-color-medium);
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 8px;
            transition: all 0.3s ease;
            color: var(--text-color-medium);
            position: absolute;
            top: 0;
            left: 50%;
            transform: translateX(-50%);
        }
        .step-icon svg { width: 16px; height: 16px; stroke-width: 2.5; }
        .step-text {
            font-size: 0.85em;
            font-weight: normal;
            color: var(--text-color-light);
            line-height: 1.2;
            display: block;
            margin-top: 24px;
            position: relative;
            left: 0;
        }
        .timeline-step.complete .step-icon {
            background-color: var(--green-accent);
            border-color: var(--green-accent);
            color: #fff;
        }
        .timeline-step.complete .step-text {
            font-weight: bold;
            color: var(--text-color-dark);
        }
        .timeline-step.active .step-icon {
            border-color: var(--green-accent);
            transform: translateX(-50%) scale(1.1);
            box-shadow: 0 0 0 5px rgba(154, 215, 0, 0.3);
        }
        .status-timeline .progress-bar-fill {
            content: '';
            position: absolute;
            top: 41px;
            left: 12%;
            height: 4px;
            background-color: var(--green-accent);
            z-index: 1;
            transition: width 0.6s ease;
            width: calc(var(--timeline-progress) - 20px);
        }

        /* --- Layout dos Detalhes --- */
        .detail-layout {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
            align-items: flex-start;
        }
        .detail-card {
            background-color: #fff;
            border: 1px solid var(--border-color-medium);
            border-radius: 5px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .detail-card h2 {
            font-size: 1.2em;
            font-weight: bold;
            color: var(--text-color-dark);
            margin-top: 0;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border-color-light);
        }
        .item-list { display: flex; flex-direction: column; gap: 15px; }
        .item-row { display: flex; gap: 15px; padding: 10px 0; border-bottom: 1px dashed var(--border-color-light); }
        .item-row:last-child { border-bottom: none; }
        .item-img { width: 60px; height: 60px; border: 1px solid var(--border-color-light); border-radius: 4px; object-fit: contain; }
        .item-info { flex-grow: 1; }
        .item-info .name { font-size: 1em; font-weight: bold; color: var(--text-color-dark); margin-bottom: 3px; display: block; }
        .item-info .qty-price { font-size: 0.9em; color: var(--text-color-medium); }
        .item-total-price { font-size: 1em; font-weight: bold; color: var(--text-color-dark); }
        .detail-card.observacoes p { font-style: italic; color: var(--text-color-medium); line-height: 1.5; margin: 0; white-space: pre-wrap; }
        .detail-card.observacoes .no-obs { color: var(--text-color-light); }
        .summary-block { padding: 15px 0; }
        .summary-block h3 { font-size: 1.1em; font-weight: bold; color: var(--text-color-dark); margin-top: 0; margin-bottom: 10px; padding-bottom: 5px; border-bottom: 1px dotted var(--border-color-light); }
        .summary-block p { font-size: 0.9em; color: var(--text-color-medium); line-height: 1.5; margin: 5px 0; }
        .summary-block strong { color: var(--text-color-dark); font-weight: bold; }
        .summary-block .address-line { display: block; }
        .summary-totals { margin-top: 20px; border-top: 1px solid var(--border-color-medium); padding-top: 15px; }
        .summary-totals .total-row { display: flex; justify-content: space-between; font-size: 1em; color: var(--text-color-medium); margin-bottom: 8px; }
        .summary-totals .total-row.grand-total { font-size: 1.3em; font-weight: bold; color: var(--text-color-dark); margin-top: 15px; }
        .summary-totals .total-row span:last-child { font-weight: bold; }
        .detail-actions { margin-top: 25px; display: flex; gap: 10px; }
        .detail-actions .btn { min-width: auto; }
        .general-error { color: var(--error-color); font-weight: bold; text-align: center; margin-bottom: 15px; }

        /* --- Responsividade (Apenas dos Detalhes) --- */
        @media (max-width: 992px) {
            .detail-layout { grid-template-columns: 1fr; }
            .profile-layout, .profile-sidebar {
                display: block !important;
                position: static !important;
                width: auto !important;
            }
        }
        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: flex-start;
                margin-top: 0;
            }
            .status-badge { margin-top: 10px; }
            .status-timeline {
                justify-content: space-around;
                padding: 20px 0;
            }
            .status-timeline::before { left: 10%; width: 81%; }
            .status-timeline .progress-bar-fill {
                left: 10%;
                width: calc(var(--timeline-progress) - 10px);
            }
            .step-text { font-size: 10px; margin-top: 24px; }
            .item-total-price { font-size: 15px; }
        }
    </style>
</head>
<body class="checkout-page">

    <?php include 'templates/header.php'; ?>

    <main class="main-content container">
        <?php if ($pedido): ?>

        <div class="page-header">
            <h1>Detalhes do Pedido #<?php echo $pedido['id']; ?></h1>
            <span class="status-badge <?php echo getStatusClass($pedido['status']); ?>">
                <?php echo htmlspecialchars($pedido['status']); ?>
            </span>
        </div>

        <div class="status-timeline" style="--timeline-progress: <?php echo $formatted_percent; ?>%;">
            <div class="progress-bar-fill"></div>
            <div class="timeline-step <?php echo $current_step >= 1 ? 'complete' : ''; ?> <?php echo $current_step == 1 ? 'active' : ''; ?>">
                <div class="step-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007z"/></svg>
                </div>
                <span class="step-text">Pedido Feito</span>
            </div>
            <div class="timeline-step <?php echo $current_step >= 2 ? 'complete' : ''; ?> <?php echo $current_step == 2 ? 'active' : ''; ?>">
                <div class="step-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
                <span class="step-text">Pagamento Aprovado</span>
            </div>
            <div class="timeline-step <?php echo $current_step >= 3 ? 'complete' : ''; ?> <?php echo $current_step == 3 ? 'active' : ''; ?>">
                <div class="step-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                    </svg>
                </div>
                <span class="step-text">Em Transporte</span>
            </div>
            <div class="timeline-step <?php echo $current_step >= 4 ? 'complete' : ''; ?> <?php echo $current_step == 4 ? 'active' : ''; ?>">
                <div class="step-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                    </svg>
                </div>
                <span class="step-text">Pedido Entregue</span>
            </div>
        </div>

        <div class="detail-layout">

            <section>
                <div class="detail-card">
                    <h2>Itens do Pedido</h2>
                    <?php if (!empty($itens_pedido)): ?>
                    <div class="item-list">
                        <?php foreach ($itens_pedido as $item):
                            $preco_total_item = $item['preco_total_calculado'];
                        ?>
                        <div class="item-row">
                            <img src="<?php echo htmlspecialchars($item['imagem_url'] ?? 'assets/placeholder.jpg'); ?>" alt="<?php echo htmlspecialchars($item['nome_produto']); ?>" class="item-img">
                            <div class="item-info">
                                <a href="produto_detalhe.php?id=<?php echo $item['produto_id']; ?>" class="name"><?php echo htmlspecialchars($item['nome_produto']); ?></a>
                                <span class="qty-price">
                                    <?php echo $item['quantidade']; ?> x R$ <?php echo number_format($item['preco_unitario'], 2, ',', '.'); ?>
                                </span>
                            </div>
                            <span class="item-total-price">R$ <?php echo number_format($preco_total_item, 2, ',', '.'); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                        <p style="color: var(--error-color);">Nenhum item encontrado para este pedido.</p>
                    <?php endif; ?>
                </div>

                <div class="detail-card observacoes">
                    <h2>Observações do Cliente</h2>
                    <?php if (!empty($pedido['observacoes'])): ?>
                        <p><?php echo nl2br(htmlspecialchars($pedido['observacoes'])); ?></p>
                    <?php else: ?>
                        <p class="no-obs">O cliente não adicionou observações.</p>
                    <?php endif; ?>
                </div>

                <div class="detail-actions">
                    <a href="pedidos.php" class="btn btn-secondary">Voltar para Meus Pedidos</a>
                    <?php if ($pedido['status'] == 'PENDENTE' && strtoupper($pedido['pag_nome']) == 'PIX'): ?>
                        <a href="checkout.php?reopen_pix=<?php echo $pedido['id']; ?>" class="btn btn-primary">Gerar 2ª Via PIX</a>
                    <?php endif; ?>
                </div>
            </section>


            <aside class="detail-card">
                <h2>Resumo da Transação</h2>

                <div class="summary-block">
                    <h3>Totais</h3>
                    <div class="summary-totals">
                        <div class="total-row">
                            <span>Subtotal</span>
                            <span>R$ <?php echo number_format($pedido['valor_subtotal'], 2, ',', '.'); ?></span>
                        </div>
                        <div class="total-row">
                            <span>Frete (<?php echo htmlspecialchars($pedido['envio_nome']); ?>)</span>
                            <span>R$ <?php echo number_format($pedido['valor_frete'], 2, ',', '.'); ?></span>
                        </div>
                        <div class="total-row grand-total">
                            <span>Total pago</span>
                            <span>R$ <?php echo number_format($pedido['valor_total'], 2, ',', '.'); ?></span>
                        </div>
                    </div>
                </div>

                <div class="summary-block">
                    <h3>Endereço de Entrega</h3>
                    <p>
                        <strong><?php echo htmlspecialchars($pedido['endereco_destinatario']); ?></strong><br>
                        <span class="address-line"><?php echo htmlspecialchars($pedido['endereco_logradouro']); ?>, <?php echo htmlspecialchars($pedido['endereco_numero']); ?> <?php echo $pedido['endereco_complemento'] ? ' - ' . htmlspecialchars($pedido['endereco_complemento']) : ''; ?></span>
                        <span class="address-line"><?php echo htmlspecialchars($pedido['endereco_bairro']); ?> - <?php echo htmlspecialchars($pedido['endereco_cidade']); ?>/<?php echo htmlspecialchars($pedido['endereco_estado']); ?></span>
                        <span class="address-line">CEP: <?php echo htmlspecialchars($pedido['endereco_cep']); ?></span>
                    </p>
                </div>

                <div class="summary-block">
                    <h3>Envio e Prazo</h3>
                    <p>
                        <strong>Método:</strong> <?php echo htmlspecialchars($pedido['envio_nome']); ?><br>
                        <strong>Estimativa:</strong> <?php echo htmlspecialchars($pedido['envio_prazo_dias']); ?> dias úteis
                    </p>
                </div>

                <div class="summary-block">
                    <h3>Pagamento</h3>
                    <p>
                        <strong>Método:</strong> <?php echo htmlspecialchars($pedido['pag_nome']); ?><br>
                        <?php if (strtoupper($pedido['status']) == 'PENDENTE'): ?>
                            <strong style="color: var(--warning-color);">Aguardando processamento/confirmação.</strong>
                        <?php endif; ?>
                    </p>
                </div>

                <div class="summary-block" style="border-top: 1px dotted var(--border-color-light); padding-top: 15px;">
                    <h3>Detalhes do Pedido</h3>
                    <p>
                        <strong>ID do Pedido:</strong> #<?php echo $pedido['id']; ?><br>
                        <strong>Data da Compra:</strong> <?php echo date('d/m/Y H:i', strtotime($pedido['criado_em'])); ?>
                    </p>
                </div>

            </aside>

        </div>

        <?php else: ?>

            <div class="data-card" style="text-align: center; padding: 60px 20px; margin: 20px auto; max-width: 600px;">
                <h2>Pedido Não Encontrado</h2>
                <?php if (isset($errors['db'])): ?>
                    <p class="general-error"><?php echo $errors['db']; ?></p>
                <?php else: ?>
                    <p>Verifique o ID informado ou entre em contato com o suporte.</p>
                <?php endif; ?>
                <a href="pedidos.php" class="btn btn-primary" style="border-radius: 4px; padding: 12px 30px;">Ver Meus Pedidos</a>
            </div>

        <?php endif; ?>
    </main>

    <?php include 'templates/footer.php'; ?>

    <div class="modal-overlay" id="login-modal">
         <div class="modal-content">
              <div class="modal-header">
                   <h3 class="modal-title">Identifique-se</h3>
                   <button class="modal-close" data-dismiss="modal">&times;</button>
              </div>
              <div class="modal-body">
                   <form action="login.php" method="POST">
                        <div class="form-group">
                             <label for="modal_login_email_header_detalhes">E-mail ou CPF/CNPJ:</label>
                             <input type="text" id="modal_login_email_header_detalhes" name="modal_login_email" placeholder="Digite seu e-mail ou CPF/CNPJ" required>
                        </div>
                        <div class="form-group">
                             <label for="modal_login_senha_header_detalhes">Senha:</label>
                             <input type="password" id="modal_login_senha_header_detalhes" name="modal_login_senha" placeholder="Digite sua senha" required>
                        </div>
                        <div class="modal-footer">
                             <button type="submit" class="btn btn-primary">Continuar</button>
                        </div>
                   </form>
              </div>
         </div>
    </div>

    <div class="cart-overlay" id="cart-overlay"></div>
    <div class="cart-modal" id="cart-modal">
        <div class="cart-header">
            <div class="cart-header-title">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
                <span>Sacola de Compras</span>
            </div>
            <button class="cart-close-btn" data-dismiss="modal">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M4 8a.5.5 0 0 1 .5-.5h5.793L8.146 5.354a.5.5 0 1 1 .708-.708l3 3a.5.5 0 0 1 0 .708l-3 3a.5.5 0 0 1-.708-.708L10.293 8.5H4.5A.5.5 0 0 1 4 8z"/></svg>
            </button>
        </div>
        <div class="cart-body" id="cart-body-content">
             </div>
        <div class="cart-footer">
            <div class="cart-footer-info">
                <p>* Calcule seu frete na página de finalização.</p>
                <p>* Insira seu cupom de desconto na página de finalização.</p>
            </div>
            <div class="cart-footer-actions">
                 <a href="#" class="cart-continue-btn" data-dismiss="modal">< Continuar Comprando</a>
                 <a href="checkout.php" class="btn btn-primary cart-checkout-btn">COMPRAR AGINA</a>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="info-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Atenção</h3>
                <button class="modal-close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p id="info-modal-message"></p>
            </div>
            <div class="modal-footer" style="text-align: right;">
                <button class="btn btn-primary modal-close" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="delete-confirm-modal">
         <div class="modal-content">
             </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/owl.carousel.min.js"></script>

    <?php include 'templates/scripts.php'; ?>

    <script>
        $(document).ready(function(){
            // (Lógica de Modal de Erro de DB)
            <?php if (isset($errors['db']) && !empty($page_alert_message)): ?>
                const infoModal = document.getElementById('info-modal');
                const infoModalMessage = document.getElementById('info-modal-message');
                if (infoModal && infoModalMessage) {
                   infoModalMessage.innerHTML = <?php echo json_encode($page_alert_message); ?>;
                   infoModal.classList.add('modal-open');
                }
             <?php endif; ?>
         });
    </script>

</body>
</html>