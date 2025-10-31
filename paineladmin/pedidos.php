<?php
// admin_panel/pedidos.php
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

require_once '../config/db.php'; // Conexão com o DB
date_default_timezone_set('America/Sao_Paulo'); // Garante fuso horário

$message = '';
$message_type = ''; // success, error, info, warning
$edit_pedido = null;
$is_editing_pedido = false; // Renomeado para $is_viewing_details
$is_viewing_details = false;

// Array de Status Permitidos
$status_options = [
    'PENDENTE' => 'Pendente',
    'AGUARDANDO PAGAMENTO' => 'Aguardando Pagamento',
    'APROVADO' => 'Aprovado',
    'PROCESSANDO' => 'Processando',
    'EM TRANSPORTE' => 'Em Transporte',
    'ENTREGUE' => 'Entregue',
    'CANCELADO' => 'Cancelado'
];

// ==========================================================
// LÓGICA CRUD PARA PEDIDOS
// ==========================================================

// 1P. ATUALIZAR STATUS DO PEDIDO (Formulário de Detalhes)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $pedido_id = filter_input(INPUT_POST, 'pedido_id', FILTER_VALIDATE_INT);
    $new_status = trim($_POST['status_novo'] ?? '');
    $new_status_upper = strtoupper($new_status);

    if ($pedido_id && array_key_exists($new_status_upper, $status_options)) {
        try {
            $sql = "UPDATE pedidos SET status = :status WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['status' => $new_status_upper, 'id' => $pedido_id]);

            $_SESSION['flash_message'] = "Status do Pedido #{$pedido_id} atualizado para '{$status_options[$new_status_upper]}'!";
            $_SESSION['flash_type'] = "success";
            header("Location: pedidos.php?view_pedido={$pedido_id}#edit-form"); // Redireciona de volta para a edição
            exit;

        } catch (PDOException $e) {
            $message = "Erro ao atualizar status: Verifique o log para detalhes.";
            $message_type = "error";
            error_log("Erro update_status pedido {$pedido_id}: " . $e->getMessage());
            $is_viewing_details = true;
            $_GET['view_pedido'] = $pedido_id; // Força recarregar a pág de detalhes
        }
    } else {
        $message = "Dados inválidos para atualizar status (ID: {$pedido_id}, Status: {$new_status}).";
        $message_type = "error";
        $is_viewing_details = isset($_POST['pedido_id']);
        if ($is_viewing_details) $_GET['view_pedido'] = $_POST['pedido_id'];
    }
}

// 2P. ATUALIZAR ENDEREÇO DO PEDIDO (Formulário de Detalhes)
// Esta lógica permanece, pois o admin PODE precisar corrigir um endereço na tabela original 'enderecos'
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_endereco'])) {
    $pedido_id = filter_input(INPUT_POST, 'pedido_id', FILTER_VALIDATE_INT);
    $endereco_id = filter_input(INPUT_POST, 'endereco_id', FILTER_VALIDATE_INT);
    $endereco = trim(filter_input(INPUT_POST, 'endereco', FILTER_SANITIZE_SPECIAL_CHARS));
    $numero = trim(filter_input(INPUT_POST, 'numero', FILTER_SANITIZE_SPECIAL_CHARS));
    $complemento = trim(filter_input(INPUT_POST, 'complemento', FILTER_SANITIZE_SPECIAL_CHARS));
    $bairro = trim(filter_input(INPUT_POST, 'bairro', FILTER_SANITIZE_SPECIAL_CHARS));
    $cidade = trim(filter_input(INPUT_POST, 'cidade', FILTER_SANITIZE_SPECIAL_CHARS));
    $estado = trim(filter_input(INPUT_POST, 'estado', FILTER_SANITIZE_SPECIAL_CHARS));
    $cep = trim(filter_input(INPUT_POST, 'cep', FILTER_SANITIZE_SPECIAL_CHARS));
    $destinatario = trim(filter_input(INPUT_POST, 'destinatario', FILTER_SANITIZE_SPECIAL_CHARS));

    if (!$pedido_id || !$endereco_id) {
         $message = "IDs inválidos para atualizar endereço."; $message_type = "error";
         $is_viewing_details = true; $_GET['view_pedido'] = $pedido_id;
    } elseif (empty($endereco) || empty($numero) || empty($cidade) || empty($cep) || empty($destinatario)) {
         $message = "Os campos Destinatário, CEP, Endereço, Número e Cidade são obrigatórios."; $message_type = "error";
         $is_viewing_details = true; $_GET['view_pedido'] = $pedido_id;
    } else {
         try {
             // ATENÇÃO: Isso ainda edita a tabela 'enderecos'.
             // Se a intenção é editar o endereço *deste pedido*, o UPDATE deveria ser na tabela 'pedidos'.
             // Mantive a lógica original (editar a tabela 'enderecos').
             $sql = "UPDATE enderecos SET endereco = :endereco, numero = :numero, complemento = :complemento, bairro = :bairro, cidade = :cidade, estado = :estado, cep = :cep, destinatario = :destinatario WHERE id = :id";
             $stmt = $pdo->prepare($sql);
             $stmt->execute([ 'endereco' => $endereco, 'numero' => $numero, 'complemento' => $complemento ?: null, 'bairro' => $bairro ?: null, 'cidade' => $cidade, 'estado' => $estado ?: null, 'cep' => $cep, 'destinatario' => $destinatario, 'id' => $endereco_id ]);

             // Se você quiser que a edição do admin ATUALIZE os dados copiados no pedido (recomendado):
             $sql_pedido_update = "UPDATE pedidos SET
                endereco_destinatario = :destinatario, endereco_cep = :cep, endereco_logradouro = :endereco,
                endereco_numero = :numero, endereco_complemento = :complemento, endereco_bairro = :bairro,
                endereco_cidade = :cidade, endereco_estado = :estado
             WHERE id = :pedido_id";
             $stmt_pedido_update = $pdo->prepare($sql_pedido_update);
             $stmt_pedido_update->execute([
                'destinatario' => $destinatario, 'cep' => $cep, 'endereco' => $endereco,
                'numero' => $numero, 'complemento' => $complemento ?: null, 'bairro' => $bairro ?: null,
                'cidade' => $cidade, 'estado' => $estado ?: null, 'pedido_id' => $pedido_id
             ]);

             $_SESSION['flash_message'] = "Endereço do Pedido #{$pedido_id} atualizado!"; $_SESSION['flash_type'] = "success";
             header("Location: pedidos.php?view_pedido={$pedido_id}#edit-form"); exit;
         } catch (PDOException $e) {
             $message = "Erro ao atualizar endereço: Verifique o log."; $message_type = "error"; $is_viewing_details = true; $_GET['view_pedido'] = $pedido_id;
             error_log("Erro update_endereco pedido {$pedido_id}, endereco {$endereco_id}: " . $e->getMessage());
         }
    }
}

// 3P. CANCELAR PEDIDO (Ação da Lista)
if (isset($_GET['cancel_pedido'])) {
    $id = (int)$_GET['cancel_pedido'];
    try {
        $sql = "UPDATE pedidos SET status = 'CANCELADO' WHERE id = :id AND status NOT IN ('ENTREGUE', 'CANCELADO')";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $id]);

        if ($stmt->rowCount() > 0) {
            $_SESSION['flash_message'] = "Pedido #{$id} foi cancelado.";
            $_SESSION['flash_type'] = "success";
        } else {
            $_SESSION['flash_message'] = "Não foi possível cancelar o Pedido #{$id} (pode já estar finalizado ou cancelado).";
            $_SESSION['flash_type'] = "warning";
        }
    } catch (PDOException $e) {
        $_SESSION['flash_message'] = "Erro ao cancelar pedido: " . $e->getMessage();
        $_SESSION['flash_type'] = "error";
    }
    header("Location: pedidos.php"); exit;
}


// Verifica mensagens flash da sessão (após redirecionamentos)
if (isset($_SESSION['flash_message']) && empty($message)) {
    $message = $_SESSION['flash_message'];
    $message_type = $_SESSION['flash_type'] ?? 'info';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// 4P. MODO DE VISUALIZAÇÃO DE DETALHES
if (isset($_GET['view_pedido'])) {
    $id = filter_input(INPUT_GET, 'view_pedido', FILTER_VALIDATE_INT);
    if ($id) {
        $is_viewing_details = true; // Flag para mostrar a view de detalhes
        try {
            // ==========================================================
            // CORREÇÃO SQL: Buscar dados copiados, remover JOINs desnecessários
            // ==========================================================
            $stmt = $pdo->prepare("
                SELECT p.*, u.nome AS nome_usuario, u.email AS email_usuario
                FROM pedidos p
                LEFT JOIN usuarios u ON p.usuario_id = u.id
                WHERE p.id = :id
            ");
            $stmt->execute(['id' => $id]);
            $edit_pedido = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($edit_pedido) {
                $stmt_itens = $pdo->prepare("
                    SELECT ip.quantidade, ip.preco_unitario, (ip.preco_unitario * ip.quantidade) AS preco_total_calculado,
                           prod.nome AS nome_produto, prod.imagem_url
                    FROM pedidos_itens ip
                    JOIN produtos prod ON ip.produto_id = prod.id
                    WHERE ip.pedido_id = :pedido_id
                ");
                $stmt_itens->execute(['pedido_id' => $id]);
                $itens_pedido = $stmt_itens->fetchAll(PDO::FETCH_ASSOC);
                $edit_pedido['itens'] = $itens_pedido;
            } else {
                $is_viewing_details = false;
                $message = "Pedido #{$id} não encontrado.";
                $message_type = "warning";
            }
        } catch (PDOException $e) {
             $is_viewing_details = false;
             $message = "Erro ao carregar detalhes do pedido: Verifique o log.";
             $message_type = "error";
             error_log("Erro view_pedido {$id}: " . $e->getMessage());
        }
    } else {
        header("Location: pedidos.php");
        exit;
    }
}


// --- LEITURA DE DADOS (LISTA PRINCIPAL E CARDS) ---
$all_pedidos = [];
$stats = ['pendentes' => 0, 'aprovados_hoje' => 0, 'faturamento_mes' => 0.00];

try {
    // Estatísticas
    $stats['pendentes'] = $pdo->query("SELECT COUNT(*) FROM pedidos WHERE status = 'PENDENTE' OR status = 'AGUARDANDO PAGAMENTO'")->fetchColumn();
    $stats['aprovados_hoje'] = $pdo->query("SELECT COUNT(*) FROM pedidos WHERE (status = 'APROVADO' OR status = 'ENTREGUE') AND DATE(criado_em) = CURRENT_DATE")->fetchColumn();
    $stats['faturamento_mes'] = $pdo->query("SELECT SUM(valor_total) FROM pedidos WHERE (status = 'APROVADO' OR status = 'ENTREGUE') AND criado_em >= date_trunc('month', CURRENT_DATE)")->fetchColumn() ?? 0.00;

    // Filtros
    $filter_id = preg_replace('/[^0-9]/', '', $_GET['filter_id'] ?? '');
    $filter_client = filter_input(INPUT_GET, 'filter_client', FILTER_SANITIZE_SPECIAL_CHARS);
    $filter_status = filter_input(INPUT_GET, 'filter_status', FILTER_SANITIZE_SPECIAL_CHARS);

    $sql_where = [];
    $sql_params = [];

    if (!empty($filter_id)) { $sql_where[] = "p.id = :id"; $sql_params[':id'] = $filter_id; }
    if (!empty($filter_client)) { $sql_where[] = "(u.nome ILIKE :client OR u.email ILIKE :client)"; $sql_params[':client'] = '%' . $filter_client . '%'; }
    if (!empty($filter_status) && array_key_exists(strtoupper($filter_status), $status_options)) { $sql_where[] = "p.status = :status"; $sql_params[':status'] = strtoupper($filter_status); }

    $where_clause = !empty($sql_where) ? "WHERE " . implode(" AND ", $sql_where) : '';

    // Query da Lista Principal
    $sql = "SELECT p.id, p.valor_total, p.status, p.criado_em, COALESCE(u.nome, 'N/A') AS nome_usuario, p.valor_frete, p.valor_subtotal
            FROM pedidos p LEFT JOIN usuarios u ON p.usuario_id = u.id
            {$where_clause} ORDER BY p.criado_em DESC";
    $stmt_pedidos = $pdo->prepare($sql);
    $stmt_pedidos->execute($sql_params);
    $all_pedidos = $stmt_pedidos->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    if (empty($message)) {
        $message .= " Erro ao carregar dados: Verifique o log.";
        $message_type = "error";
    }
    error_log("Erro listagem/stats pedidos: " . $e->getMessage());
}

// --- Funções Helper ---
function get_status_class($status) { $s = strtoupper($status ?? ''); if (in_array($s, ['APROVADO', 'ENTREGUE'])) return 'status-aprovado'; if (in_array($s, ['PENDENTE', 'AGUARDANDO PAGAMENTO'])) return 'status-pendente'; if (in_array($s, ['EM TRANSPORTE', 'PROCESSANDO'])) return 'status-processando'; if ($s === 'CANCELADO') return 'status-cancelado'; return 'status-inativo'; }
function formatCurrency($value) { $numericValue = filter_var($value, FILTER_VALIDATE_FLOAT); if ($numericValue === false) { $numericValue = 0.00; } return 'R$ ' . number_format($numericValue, 2, ',', '.'); }
// --- Fim Funções Helper ---

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Pedidos - Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/particles.js/2.0.0/particles.min.js"></script>
    <style>
        /* ==========================================================
           CSS COMPLETO DO PAINEL ADMIN
           (Omitido por brevidade, mas está no seu arquivo original)
           ========================================================== */
        :root {
            --primary-color: #4a69bd; --secondary-color: #6a89cc; --text-color: #f9fafb;
            --light-text-color: #9ca3af; --border-color: rgba(255, 255, 255, 0.1); --background-color: #111827;
            --sidebar-color: #1f2937; --glass-background: rgba(31, 41, 55, 0.7);
            --success-bg: rgba(40, 167, 69, 0.3); --success-text: #c3e6cb; --success-border: rgba(40, 167, 69, 0.5);
            --error-bg: rgba(220, 53, 69, 0.3); --error-text: #f5c6cb; --error-border: rgba(220, 53, 69, 0.5);
            --info-bg: rgba(0, 123, 255, 0.2); --info-text: #bee5eb; --info-border: rgba(0, 123, 255, 0.4);
            --warning-bg: rgba(255, 193, 7, 0.2); --warning-text: #ffeeba; --warning-border: rgba(255, 193, 7, 0.4);
            --danger-color: #e74c3c; --danger-color-hover: #c0392b;
            --sidebar-width: 240px; --border-radius: 8px; --box-shadow: 0 4px 15px rgba(0, 0, 0, 0.4);
            /* Status Específicos */
            --status-aprovado-rgb: 40, 167, 69; --status-pendente-rgb: 255, 193, 7;
            --status-cancelado-rgb: 220, 53, 69; --status-processando-rgb: 23, 162, 184; --status-inativo-rgb: 108, 117, 125;
            --status-aprovado: #28a745; --status-pendente: #ffc107; --status-cancelado: #dc3545; --status-processando: #17a2b8; --status-inativo: #6c757d;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Poppins', sans-serif; background-color: var(--background-color); color: var(--text-color); display: flex; min-height: 100vh; overflow-x: hidden; line-height: 1.6;}
        #particles-js { position: fixed; width: 100%; height: 100%; top: 0; left: 0; z-index: -1; opacity: 0.6; }
        a { color: var(--primary-color); text-decoration: none; transition: color 0.2s ease;} a:hover { color: var(--secondary-color); text-decoration: underline;}

        /* --- Sidebar --- */
        .sidebar { width: var(--sidebar-width); background-color: var(--sidebar-color); height: 100vh; position: fixed; left: 0; top: 0; padding: 1.5rem; display: flex; flex-direction: column; border-right: 1px solid var(--border-color); z-index: 1000; transition: transform 0.3s ease; box-shadow: var(--box-shadow); }
        .sidebar .logo-area { display: flex; flex-direction: column; align-items: center; margin-bottom: 1rem; } .sidebar .logo-circle { width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 0.5rem; box-shadow: 0 0 10px rgba(74, 105, 189, 0.6); overflow: hidden; background-color: #fff; } .sidebar .logo-circle svg { color: var(--primary-color); width: 24px; height: 24px; } .sidebar .logo-text { font-size: 1rem; font-weight: 600; color: var(--text-color); text-align: center; } .sidebar .divider { width: 100%; height: 1px; background-color: var(--border-color); margin: 1rem 0; } .sidebar nav { flex-grow: 1; } .sidebar nav a { display: flex; align-items: center; gap: 0.8rem; padding: 0.8rem 1rem; color: var(--light-text-color); text-decoration: none; border-radius: var(--border-radius); margin-bottom: 0.5rem; transition: all 0.3s ease; border: 1px solid transparent; background-color: transparent; } .sidebar nav a:hover, .sidebar nav a.active { background-color: var(--glass-background); color: var(--text-color); border-color: var(--primary-color); box-shadow: 0 2px 8px rgba(74, 105, 189, 0.4); } .sidebar nav a svg { width: 20px; height: 20px; flex-shrink: 0; } .user-profile { position: relative; margin-top: auto; background-color: var(--glass-background); padding: 0.75rem; border-radius: var(--border-radius); display: flex; align-items: center; gap: 1rem; cursor: pointer; border: 1px solid var(--border-color); transition: all 0.3s ease; } .user-profile:hover { border-color: var(--primary-color); } .avatar { width: 35px; height: 35px; border-radius: 50%; background-color: var(--primary-color); display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.9rem; } .user-info .user-name { font-weight: 600; font-size: 0.85rem; line-height: 1.2; } .user-info .user-level { font-size: 0.7rem; color: var(--light-text-color); } .profile-dropdown { position: absolute; bottom: calc(100% + 10px); left: 0; width: 100%; background-color: #2c3a4f; border-radius: var(--border-radius); border: 1px solid var(--border-color); padding: 0.5rem; z-index: 20; visibility: hidden; opacity: 0; transform: translateY(10px); transition: all 0.3s ease; } .profile-dropdown.show { visibility: visible; opacity: 1; transform: translateY(0); } .profile-dropdown a { display: flex; gap: 0.75rem; padding: 0.75rem; color: var(--light-text-color); font-size: 0.85rem; border-radius: 6px; } .profile-dropdown a:hover { background-color: var(--glass-background); color: var(--text-color); }
        .sidebar nav .sidebar-submenu { padding-left: 20px; margin-top: -5px; margin-bottom: 5px; overflow: hidden; transition: max-height 0.3s ease-out; max-height: 0; } .sidebar nav .sidebar-submenu.open { max-height: 500px; } .sidebar nav a.has-children { display: flex; justify-content: space-between; align-items: center; } .sidebar nav a .menu-chevron { width: 16px; height: 16px; color: var(--light-text-color); transition: transform 0.3s ease; } .sidebar nav a.open .menu-chevron { transform: rotate(90deg); }

        /* --- Conteúdo Principal --- */
        .main-content { margin-left: var(--sidebar-width); flex-grow: 1; padding: 2rem 2.5rem; min-height: 100vh; overflow-y: auto; transition: margin-left 0.3s ease, width 0.3s ease; width: calc(100% - var(--sidebar-width)); }
        .content-header { margin-bottom: 2rem; background: var(--glass-background); padding: 1.5rem 2rem; border-radius: var(--border-radius); border: 1px solid var(--border-color); backdrop-filter: blur(5px); }
        .content-header h1 { font-size: 1.8rem; font-weight: 600; color: var(--primary-color); margin: 0 0 0.25rem 0; }
        .content-header p { font-size: 1rem; color: var(--light-text-color); margin: 0; }

        /* --- Stat Cards (do index.php) --- */
         .dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; margin-bottom: 2.5rem; }
         .stat-card { background: var(--glass-background); padding: 1.5rem; border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--box-shadow); text-align: left; display: flex; flex-direction: column; justify-content: space-between; }
         .stat-card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; }
         .stat-card-header h4 { font-size: 1rem; color: var(--light-text-color); margin: 0; font-weight: 500; }
         .stat-card-header .icon { font-size: 1.5rem; color: var(--primary-color); }
         .stat-card-header .icon svg { width: 24px; height: 24px; }
         .stat-card .value { font-size: 2.5rem; font-weight: 700; color: var(--text-color); line-height: 1.2; }
         .stat-card.highlight .value, .stat-card.highlight .icon { color: var(--warning-text); }
         .stat-card.success .value, .stat-card.success .icon { color: var(--success-text); }
         .stat-card.info .value, .stat-card.info .icon { color: var(--info-text); }

        /* --- Seções CRUD --- */
        .crud-section { margin-bottom: 2.5rem; }
        .crud-section h3 { font-size: 1.25rem; color: var(--text-color); margin-bottom: 1.25rem; padding-bottom: 0.5rem; border-bottom: 1px solid var(--border-color); font-weight: 600; }
        .form-container, .list-container, .detail-container, .filter-container { background: var(--glass-background); padding: 1.5rem 2rem; border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--box-shadow); margin-bottom: 2rem; backdrop-filter: blur(5px); }

        /* --- Estilos Detalhes do Pedido --- */
        .detail-container h4 { font-size: 1.1rem; color: var(--primary-color); margin: 1.5rem 0 1rem 0; font-weight: 600; border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem; }
        .detail-container h4:first-of-type { margin-top: 0; }
        .info-card { background-color: rgba(0,0,0, 0.15); padding: 1rem 1.5rem; border-radius: var(--border-radius); border: 1px solid rgba(255, 255, 255, 0.08); height: 100%; display: flex; flex-direction: column;}
        .detail-info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem; }
        .detail-block h5 { color: var(--primary-color); font-size: 0.9rem; margin-bottom: 0.5rem; text-transform: uppercase; font-weight: 600;}
        .detail-block p { font-size: 0.9rem; color: var(--light-text-color); margin: 0; line-height: 1.6;}
        .detail-block p strong { color: var(--text-color); font-weight: 500;}
        .detail-block span[class^="status-"] { display: inline-block; padding: 0.2em 0.6em; border-radius: 1em; font-size: 0.8em; font-weight: 600; }
        .detail-total { color: var(--status-aprovado); font-weight: 600; font-size: 1rem;}
        .address-card { background-color: rgba(0,0,0, 0.15); padding: 0; border-radius: var(--border-radius); border: 1px solid rgba(255, 255, 255, 0.08); margin-bottom: 1.5rem; overflow: hidden; }
        .address-display { padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; border-bottom: 1px solid transparent; transition: border-color 0.4s ease-out; }
        .address-card.editing .address-display { border-bottom-color: var(--border-color); }
        .address-display p { font-size: 0.9rem; line-height: 1.6; color: var(--light-text-color); margin: 0;}
        .address-display p strong { color: var(--text-color); font-weight: 600; display: block; margin-bottom: 0.25rem;}
        .address-display .btn-toggle-edit { background-color: var(--secondary-color); color: var(--text-color); padding: 0.4rem 0.8rem; border-radius: var(--border-radius); font-size: 0.8em; cursor: pointer; border: none; transition: background-color 0.2s; white-space: nowrap;}
        .address-display .btn-toggle-edit:hover { background-color: var(--primary-color); }
        #endereco-edit-form { max-height: 0; overflow: hidden; transition: max-height 0.4s ease-out, padding 0.4s ease-out; padding: 0 1.5rem; background: rgba(0, 0, 0, 0.1); }
        #endereco-edit-form.open { max-height: 700px; padding: 1.5rem; }

        /* --- Formulários --- */
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem 1.5rem; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-size: 0.85em; font-weight: 500; color: var(--light-text-color); text-transform: uppercase; }
        .form-group input[type="text"], .form-group input[type="email"], .form-group input[type="date"], .form-group input[type="number"], .form-group textarea, .form-group select { width: 100%; padding: 0.75rem 1rem; border: 1px solid var(--border-color); border-radius: var(--border-radius); background-color: rgba(0, 0, 0, 0.2); color: var(--text-color); box-sizing: border-box; font-size: 0.9em; transition: border-color 0.3s ease, box-shadow 0.3s ease; }
        .form-group input:focus, .form-group textarea:focus, .form-group select:focus { outline: none; border-color: var(--primary-color); box-shadow: 0 0 0 2px rgba(74, 105, 189, 0.4); }
        .form-group textarea { resize: vertical; min-height: 80px; }
        .form-group input[type="date"] { color-scheme: dark; }

        .form-actions { display: flex; gap: 1rem; margin-top: 1.5rem; justify-content: flex-end; flex-wrap: wrap; }
        .btn { padding: 0.65rem 1.2rem; background-color: var(--primary-color); color: #fff; border: none; border-radius: var(--border-radius); cursor: pointer; font-weight: 600; transition: all 0.3s ease; font-size: 0.9em; display: inline-block; text-decoration: none; }
        .btn:hover { background-color: var(--secondary-color); transform: translateY(-1px); text-decoration: none; color: #fff;}
        .btn.update { background-color: #28a745; }
        .btn.update:hover { background-color: #218838; }
        .btn.cancel { background-color: var(--light-text-color); color: var(--background-color) !important; }
        .btn.cancel:hover { background-color: #bbb; }
        .btn.danger { background-color: var(--danger-color); }
        .btn.danger:hover { background-color: var(--danger-color-hover); }

        .filter-container .form-grid { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); align-items: flex-end; }
        .filter-container .form-actions { margin-top: 0; }

        /* --- Tabelas --- */
        .list-container { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .list-container table { width: 100%; border-collapse: collapse; margin-top: 1rem; background-color: var(--glass-background); border-radius: var(--border-radius); overflow: hidden; border: 1px solid var(--border-color); min-width: 800px; }
        .list-container th, .list-container td { padding: 0.9rem 1rem; text-align: left; border-bottom: 1px solid var(--border-color); font-size: 0.85em; }
        .list-container th { background-color: rgba(0,0,0,0.2); font-weight: 600; color: var(--light-text-color); text-transform: uppercase; letter-spacing: 0.5px; }
        .list-container td { color: var(--text-color); }
        .list-container tbody tr:last-child td { border-bottom: none; }
        .list-container tbody tr:hover { background-color: rgba(255, 255, 255, 0.03); }
        .list-container td.actions { white-space: nowrap; text-align: right; }
        .list-container .actions a, .list-container .actions button { color: var(--primary-color); text-decoration: none; margin-left: 1rem; font-weight: 500; background: none; border: none; font-size: 1em; font-family: inherit; cursor: pointer; }
        .list-container .actions a:hover, .list-container .actions button:hover { color: var(--secondary-color); text-decoration: underline;}
        .list-container .actions .action-icon { color: var(--light-text-color); text-decoration: none; font-size: 0.9em;}
        .list-container .actions .action-icon:hover { color: var(--primary-color); }
        .list-container .actions .action-icon.delete:hover { color: var(--danger-color); }
        .list-container .actions .action-icon svg { width: 18px; height: 18px; vertical-align: middle; }

        .item-list-table { margin: 0; width: 100%; border: none; min-width: auto; }
        .item-list-table img { width: 40px; height: 40px; object-fit: contain; vertical-align: middle; background-color: rgba(255,255,255,0.1); border-radius: 4px; margin-right: 10px;}
        .item-list-table td:first-child { display: flex; align-items: center; gap: 10px; }
        .item-list-table th, .item-list-table td { padding: 0.75rem 1rem; border-radius: 0; }
        .item-list-table tbody tr:last-child td { border-bottom: none;}

        span[class^="status-"] { padding: 0.3em 0.7em; border-radius: 1em; font-size: 0.75em; font-weight: 600; text-transform: uppercase; white-space: nowrap; }
        .status-aprovado { background-color: rgba(var(--status-aprovado-rgb), 0.15); color: var(--status-aprovado); }
        .status-pendente { background-color: rgba(var(--status-pendente-rgb), 0.15); color: var(--status-pendente); }
        .status-cancelado { background-color: rgba(var(--status-cancelado-rgb), 0.15); color: var(--status-cancelado); }
        .status-processando { background-color: rgba(var(--status-processando-rgb), 0.15); color: var(--status-processando); }
        .status-inativo { background-color: rgba(var(--status-inativo-rgb), 0.15); color: var(--status-inativo); }

        /* --- Modal de Confirmação --- */
        .modal-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.8); backdrop-filter: blur(5px); z-index: 2000; display: none; opacity: 0; transition: opacity 0.3s ease; }
        .modal-overlay.active { display: block; opacity: 1; }
        .modal-container { position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: var(--sidebar-color); border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--box-shadow); z-index: 2001; width: 90%; max-width: 450px; opacity: 0; transform: translate(-50%, -40%) scale(0.95); transition: all 0.3s ease; }
        .modal-overlay.active .modal-container { opacity: 1; transform: translate(-50%, -50%) scale(1); }
        .modal-header { padding: 1.5rem 2rem; border-bottom: 1px solid var(--border-color); }
        .modal-header h4 { margin: 0; font-size: 1.25rem; color: var(--text-color); }
        .modal-body { padding: 2rem; }
        .modal-body p { margin: 0; color: var(--light-text-color); font-size: 0.95em; line-height: 1.7; }
        .modal-footer { padding: 1.5rem 2rem; background-color: rgba(0,0,0,0.2); border-top: 1px solid var(--border-color); border-bottom-left-radius: var(--border-radius); border-bottom-right-radius: var(--border-radius); display: flex; justify-content: flex-end; gap: 1rem; }

        /* --- Mobile / Responsivo --- */
        .menu-toggle { display: none; position: fixed; top: 1rem; left: 1rem; z-index: 1003; cursor: pointer; padding: 8px; background-color: var(--sidebar-color); border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--box-shadow);}
        .menu-toggle svg { width: 20px; height: 20px; color: var(--text-color); display: block; }
        @media (max-width: 1024px) {
            body { position: relative; }
            .sidebar { width: 280px; transform: translateX(-280px); box-shadow: 5px 0 15px rgba(0, 0, 0, 0.5); z-index: 1002; height: 100%; overflow-y: auto; }
            .menu-toggle { display: flex; }
            .main-content { margin-left: 0; width: 100%; padding: 1.5rem; padding-top: 5rem; }
            body.sidebar-open .sidebar { transform: translateX(0); }
            body.sidebar-open::after { content: ''; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.7); z-index: 1001; backdrop-filter: blur(2px);}
        }
        @media (max-width: 768px) {
            .dashboard-grid { grid-template-columns: 1fr; }
            .list-container table { border: none; min-width: 100%; display: block; }
            .list-container thead { display: none; }
            .list-container tr { display: block; margin-bottom: 1rem; border: 1px solid var(--border-color); border-radius: var(--border-radius); padding: 1rem; background: rgba(0,0,0,0.1); }
            .list-container td { display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0; border-bottom: none; text-align: right; }
            .list-container td::before { content: attr(data-label); font-weight: 600; color: var(--light-text-color); text-align: left; margin-right: 1rem; flex-basis: 40%;}
            .list-container td.actions { justify-content: flex-end; }
            .list-container td.actions::before { display: none; }
            .detail-info-grid { grid-template-columns: 1fr; }
            .filter-container .form-grid { grid-template-columns: 1fr; }
            .filter-container .form-actions { justify-content: flex-start; }
        }
        @media (max-width: 576px) {
            .main-content { padding: 1rem; padding-top: 4.5rem; }
            .content-header { padding: 1rem 1.5rem;}
            .content-header h1 { font-size: 1.5rem; }
            .content-header p { font-size: 0.9rem;}
            .form-container, .list-container, .detail-container, .filter-container { padding: 1rem 1.5rem;}
            .crud-section h3 { font-size: 1.1rem;}
            .form-container h4, .detail-container h4 { font-size: 1rem;}
            .list-container td, .list-container td::before { font-size: 0.8em; }
            .address-display { flex-direction: column; gap: 0.75rem; align-items: flex-start;}
            .address-display button { margin-top: 0.5rem;}
            .item-list-table th, .item-list-table td { padding: 0.5rem 1rem;}
            .modal-container { width: 95%; }
            .modal-header, .modal-body, .modal-footer { padding: 1.25rem 1.5rem; }
            .modal-footer { flex-direction: column-reverse; gap: 0.75rem; }
            .modal-footer .btn { width: 100%; text-align: center; }
        }
    </style>
</head>
<body>
    <div class="modal-overlay" id="confirmation-modal">
        <div class="modal-container">
            <div class="modal-header">
                <h4 id="modal-title">Confirmar Ação</h4>
            </div>
            <div class="modal-body">
                <p id="modal-text">Você tem certeza que deseja prosseguir?</p>
            </div>
            <div class="modal-footer">
                <button class="btn cancel" id="modal-cancel">Cancelar</button>
                <a href="#" class="btn danger" id="modal-confirm-link">Confirmar</a>
            </div>
        </div>
    </div>
    <div class="menu-toggle" id="menu-toggle"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg></div>
    <div id="particles-js"></div>

    <?php include 'admin_sidebar.php'; ?>

    <main class="main-content">
        <div class="content-header">
            <h1>Gerenciar Pedidos</h1>
            <p>Visualize, filtre e edite o status e endereço dos pedidos.</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo $message_type; ?>"><?php echo nl2br(htmlspecialchars($message)); ?></div>
        <?php endif; ?>

        <?php if ($is_viewing_details && $edit_pedido): ?>
        <div class="crud-section" id="edit-form">
            <h3>Detalhes do Pedido #<?php echo $edit_pedido['id']; ?></h3>
            <div class="detail-container">
                <h4>Informações Gerais</h4>
                <div class="detail-info-grid">
                    <div class="info-card">
                        <div class="detail-block">
                            <h5>Cliente</h5>
                            <p><strong>Nome:</strong> <a href="usuarios.php?view_user=<?php echo $edit_pedido['usuario_id']; ?>" title="Ver perfil do usuário"><?php echo htmlspecialchars($edit_pedido['nome_usuario'] ?? 'N/A'); ?></a><br>
                               <strong>Email:</strong> <?php echo htmlspecialchars($edit_pedido['email_usuario'] ?? 'N/A'); ?><br>
                               <strong>Data:</strong> <?php echo date('d/m/Y H:i', strtotime($edit_pedido['criado_em'])); ?>
                            </p>
                        </div>
                    </div>
                    <div class="info-card">
                        <div class="detail-block">
                            <h5>Valores</h5>
                            <p><strong>Subtotal:</strong> <?php echo formatCurrency($edit_pedido['valor_subtotal']); ?><br>
                                <strong>Frete:</strong> <?php echo formatCurrency($edit_pedido['valor_frete']); ?> (<?php echo htmlspecialchars($edit_pedido['envio_nome'] ?? 'N/A'); ?>)<br>
                               <strong class="detail-total">Total: <?php echo formatCurrency($edit_pedido['valor_total']); ?></strong>
                            </p>
                        </div>
                    </div>
                    <div class="info-card">
                         <div class="detail-block">
                            <h5>Pagamento / Status</h5>
                            <p><strong>Método:</strong> <?php echo htmlspecialchars($edit_pedido['pag_nome'] ?? 'N/A'); ?><br>
                               <strong>Status Atual:</strong> <span class="<?php echo get_status_class($edit_pedido['status']); ?>"><?php echo htmlspecialchars($edit_pedido['status'] ?? 'N/A'); ?></span>
                            </p>
                         </div>
                    </div>
                </div>

                <h4>Endereço de Entrega</h4>
                <div class="address-card" id="address-card">
                    <div class="address-display">
                        <p>
                            <strong><?php echo htmlspecialchars($edit_pedido['endereco_destinatario'] ?? 'N/A'); ?></strong><br>
                            <?php echo htmlspecialchars($edit_pedido['endereco_logradouro'] ?? 'N/A'); ?>, <?php echo htmlspecialchars($edit_pedido['endereco_numero'] ?? 'S/N'); ?> <?php echo $edit_pedido['endereco_complemento'] ? ' - '.htmlspecialchars($edit_pedido['endereco_complemento']) : ''; ?><br>
                            <?php echo htmlspecialchars($edit_pedido['endereco_bairro'] ?? 'N/A'); ?>, <?php echo htmlspecialchars($edit_pedido['endereco_cidade'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($edit_pedido['endereco_estado'] ?? 'N/A'); ?><br>
                            CEP: <?php echo htmlspecialchars($edit_pedido['endereco_cep'] ?? 'N/A'); ?>
                        </p>
                        <button type="button" class="btn-toggle-edit" onclick="toggleEditAddress()">Editar Endereço</button>
                    </div>
                    <div id="endereco-edit-form">
                        <?php
                            // Solução: Se estamos editando, buscamos o endereço original (da tabela enderecos) para preencher o form
                            $endereco_original_para_edicao = null;
                            if ($edit_pedido['endereco_id']) {
                                $stmt_addr_orig = $pdo->prepare("SELECT * FROM enderecos WHERE id = ?");
                                $stmt_addr_orig->execute([$edit_pedido['endereco_id']]);
                                $endereco_original_para_edicao = $stmt_addr_orig->fetch(PDO::FETCH_ASSOC);
                            }
                        ?>
                        <?php if($endereco_original_para_edicao): ?>
                        <form action="pedidos.php?view_pedido=<?php echo $edit_pedido['id']; ?>#edit-form" method="POST">
                            <input type="hidden" name="update_endereco" value="1">
                            <input type="hidden" name="pedido_id" value="<?php echo $edit_pedido['id']; ?>">
                            <input type="hidden" name="endereco_id" value="<?php echo $edit_pedido['endereco_id']; ?>">

                            <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));">
                                <div class="form-group" style="grid-column: 1 / -1;"> <label for="destinatario">Destinatário</label> <input type="text" id="destinatario" name="destinatario" value="<?php echo htmlspecialchars($endereco_original_para_edicao['destinatario'] ?? ''); ?>" required> </div>
                                <div class="form-group"> <label for="cep">CEP</label> <input type="text" id="cep" name="cep" value="<?php echo htmlspecialchars($endereco_original_para_edicao['cep'] ?? ''); ?>" required> </div>
                                <div class="form-group" style="grid-column: span 2;"> <label for="endereco">Rua/Avenida</label> <input type="text" id="endereco" name="endereco" value="<?php echo htmlspecialchars($endereco_original_para_edicao['endereco'] ?? ''); ?>" required> </div>
                                <div class="form-group"> <label for="numero">Número</label> <input type="text" id="numero" name="numero" value="<?php echo htmlspecialchars($endereco_original_para_edicao['numero'] ?? ''); ?>" required> </div>
                                <div class="form-group"> <label for="complemento">Complemento</label> <input type="text" id="complemento" name="complemento" value="<?php echo htmlspecialchars($endereco_original_para_edicao['complemento'] ?? ''); ?>"> </div>
                                <div class="form-group"> <label for="bairro">Bairro</label> <input type="text" id="bairro" name="bairro" value="<?php echo htmlspecialchars($endereco_original_para_edicao['bairro'] ?? ''); ?>"> </div>
                                <div class="form-group"> <label for="cidade">Cidade</label> <input type="text" id="cidade" name="cidade" value="<?php echo htmlspecialchars($endereco_original_para_edicao['cidade'] ?? ''); ?>" required> </div>
                                <div class="form-group"> <label for="estado">Estado (UF)</label> <input type="text" id="estado" name="estado" value="<?php echo htmlspecialchars($endereco_original_para_edicao['estado'] ?? ''); ?>" required maxlength="2"> </div>
                            </div>
                            <div class="form-actions"> <button type="submit" class="btn update">Salvar Endereço</button> <button type="button" class="btn cancel" onclick="toggleEditAddress()">Cancelar</button> </div>
                        </form>
                        <?php else: ?>
                            <p style="padding: 1.5rem; color: var(--warning-text);">O endereço original (ID: <?php echo $edit_pedido['endereco_id']; ?>) não foi encontrado na tabela 'enderecos' e não pode ser editado.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <h4>Itens Comprados</h4>
                <div class="info-card" style="padding: 0; margin-bottom: 1.5rem; overflow: hidden;">
                    <div style="overflow-x: auto;">
                        <table class="item-list-table">
                            <thead><tr><th>Produto</th><th>Qtd</th><th>Preço Unit.</th><th>Total Item</th></tr></thead>
                            <tbody>
                                <?php if(empty($edit_pedido['itens'])): ?> <tr><td colspan="4" style="text-align: center; color: var(--light-text-color);">Nenhum item encontrado.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($edit_pedido['itens'] as $item): ?>
                                    <tr>
                                        <td>
                                            <?php $imageUrl = $item['imagem_url'] ?? null; $imageSrc = '../uploads/placeholder.png'; if ($imageUrl) { if (strpos($imageUrl, 'http://') === 0 || strpos($imageUrl, 'https://') === 0) { $imageSrc = $imageUrl; } elseif (strpos($imageUrl, 'uploads/') === 0) { $imageSrc = '../' . $imageUrl; } } ?>
                                            <img src="<?php echo htmlspecialchars($imageSrc); ?>" alt="Img">
                                            <?php echo htmlspecialchars($item['nome_produto']); ?>
                                        </td>
                                        <td><?php echo $item['quantidade']; ?></td>
                                        <td><?php echo formatCurrency($item['preco_unitario']); ?></td>
                                        <td><?php echo formatCurrency($item['preco_total_calculado']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <h4>Atualizar Status</h4>
                <div class="form-container" style="margin-bottom: 0; background: rgba(0,0,0, 0.1);">
                    <form action="pedidos.php?view_pedido=<?php echo $edit_pedido['id']; ?>#edit-form" method="POST">
                        <input type="hidden" name="update_status" value="1">
                        <input type="hidden" name="pedido_id" value="<?php echo $edit_pedido['id']; ?>">
                        <div class="form-grid" style="grid-template-columns: auto 1fr auto; align-items: center; gap: 1.5rem;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label>Status Atual:</label>
                                <span class="<?php echo get_status_class($edit_pedido['status']); ?>" style="display: inline-block; font-size: 1em; padding: 0.5em 1em;"><?php echo htmlspecialchars($edit_pedido['status'] ?? 'N/A'); ?></span>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="status_novo">Mudar Para:</label>
                                <select id="status_novo" name="status_novo" required>
                                    <?php foreach ($status_options as $key => $label): ?>
                                    <option value="<?php echo $key; ?>" <?php echo (strtoupper($edit_pedido['status'] ?? '') == $key) ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-actions" style="margin-top: 0; margin-bottom: 0;">
                                <button type="submit" name="update_status_btn" class="btn update">Salvar Status</button>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="form-actions" style="justify-content: flex-start; padding: 1.5rem 0 0 0; border-top: 1px solid var(--border-color); margin-top: 2rem;">
                    <a href="pedidos.php" class="btn cancel">Voltar para Lista</a>
                </div>
            </div>
        </div>

        <?php else: ?>
        <div class="dashboard-grid">
            <div class="stat-card highlight">
                <div class="stat-card-header">
                    <h4>Pendentes/Aguardando</h4>
                    <span class="icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                    </span>
                </div>
                <div class="value"><?php echo $stats['pendentes']; ?></div>
            </div>
            <div class="stat-card info">
                <div class="stat-card-header">
                    <h4>Aprovados Hoje</h4>
                    <span class="icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" /></svg>
                    </span>
                </div>
                <div class="value"><?php echo $stats['aprovados_hoje']; ?></div>
            </div>
            <div class="stat-card success">
                <div class="stat-card-header">
                    <h4>Faturamento (Mês)</h4>
                    <span class="icon">
                         <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                    </span>
                </div>
                <div class="value"><?php echo formatCurrency($stats['faturamento_mes']); ?></div>
            </div>
        </div>

        <div class="filter-container">
            <h3>Filtros de Pedidos</h3>
            <form action="pedidos.php#section-pedidos" method="GET">
                <div class="form-grid" style="grid-template-columns: 1fr 1fr 1fr auto;">
                    <div class="form-group">
                         <label for="filter_id">ID do Pedido:</label>
                         <input type="text" id="filter_id" name="filter_id" value="<?php echo htmlspecialchars($filter_id ?? ''); ?>" placeholder="#123">
                    </div>
                    <div class="form-group">
                        <label for="filter_client">Cliente/Email:</label>
                        <input type="text" id="filter_client" name="filter_client" value="<?php echo htmlspecialchars($filter_client ?? ''); ?>" placeholder="Nome ou email">
                    </div>
                    <div class="form-group">
                        <label for="filter_status">Status:</label>
                        <select id="filter_status" name="filter_status">
                            <option value="">-- Todos --</option>
                            <?php foreach ($status_options as $key => $label): ?>
                            <option value="<?php echo $key; ?>" <?php echo (isset($filter_status) && strtoupper($filter_status) == $key) ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn update">Filtrar</button>
                        <a href="pedidos.php" class="btn cancel" style="padding: 0.65rem 1rem; line-height: 1.5;">Limpar</a>
                    </div>
                </div>
            </form>
        </div>

        <div class="crud-section" id="section-pedidos">
            <h3>Lista de Pedidos (<?php echo count($all_pedidos); ?>)</h3>
            <div class="list-container">
                <?php if (empty($all_pedidos)): ?>
                    <p style="text-align: center; color: var(--light-text-color); padding: 1.5rem 0;">Nenhum pedido encontrado<?php echo (!empty($filter_id) || !empty($filter_client) || !empty($filter_status)) ? ' para os filtros aplicados' : ''; ?>.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Data</th>
                                <th>Cliente</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th class="actions">Ações</th>
                            </tr>
                        </thead>
                        <tbody id="pedidos-table-body">
                            <?php foreach ($all_pedidos as $pedido): ?>
                            <tr>
                                <td data-label="ID"><strong>#<?php echo $pedido['id']; ?></strong></td>
                                <td data-label="Data"><?php echo date('d/m/y H:i', strtotime($pedido['criado_em'])); ?></td>
                                <td data-label="Cliente"><?php echo htmlspecialchars($pedido['nome_usuario'] ?? 'N/A'); ?></td>
                                <td data-label="Total"><?php echo formatCurrency($pedido['valor_total']); ?></td>
                                <td data-label="Status"><span class="<?php echo get_status_class($pedido['status']); ?>"><?php echo htmlspecialchars($pedido['status']); ?></span></td>
                                <td class="actions">
                                    <a href="pedidos.php?view_pedido=<?php echo $pedido['id']; ?>#edit-form" class="action-icon" title="Ver/Editar Detalhes">
                                         <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" /></svg>
                                    </a>
                                    <?php if ($pedido['status'] !== 'CANCELADO' && $pedido['status'] !== 'ENTREGUE'): ?>
                                    <button class="action-icon delete" title="Cancelar Pedido"
                                            onclick="openModal(
                                                'Cancelar Pedido',
                                                'Tem certeza que deseja cancelar o Pedido #<?php echo $pedido['id']; ?>?<br><br>Esta ação não pode ser desfeita.',
                                                'pedidos.php?cancel_pedido=<?php echo $pedido['id']; ?>'
                                            )">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

    </main>

    <script>
        // --- JavaScript para Partículas ---
        particlesJS('particles-js', {"particles":{"number":{"value":60,"density":{"enable":true,"value_area":800}},"color":{"value":"#4a69bd"},"shape":{"type":"circle"},"opacity":{"value":0.4,"random":false},"size":{"value":3,"random":true},"line_linked":{"enable":true,"distance":150,"color":"#ffffff","opacity":0.1,"width":1},"move":{"enable":true,"speed":1.5,"direction":"none","random":false,"straight":false,"out_mode":"out","bounce":false}},"interactivity":{"detect_on":"canvas","events":{"onhover":{"enable":true,"mode":"repulse"},"onclick":{"enable":true,"mode":"push"},"resize":true}},"retina_detect":true});

        // --- JavaScript para Abrir/Fechar Edição de Endereço ---
        function toggleEditAddress() {
            const formWrapper = document.getElementById('endereco-edit-form');
            const cardWrapper = document.getElementById('address-card');
            if (formWrapper && cardWrapper) {
                const isOpen = formWrapper.classList.contains('open');
                if (isOpen) {
                    formWrapper.style.maxHeight = null;
                } else {
                    formWrapper.style.maxHeight = formWrapper.scrollHeight + 40 + "px";
                    setTimeout(() => { formWrapper.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 400);
                }
                formWrapper.classList.toggle('open');
                cardWrapper.classList.toggle('editing');
            }
        }

        // --- JavaScript Geral (DOMContentLoaded) ---
        document.addEventListener('DOMContentLoaded', () => {
             // --- Lógica de Menu e Perfil (do admin_sidebar.php) ---
            const menuToggle = document.getElementById('menu-toggle');
            const sidebar = document.getElementById('admin-sidebar');
            const userProfile = document.getElementById('user-profile');
            const profileDropdown = document.getElementById('profile-dropdown');

            if (menuToggle && sidebar) {
                menuToggle.addEventListener('click', () => {
                    document.body.classList.toggle('sidebar-open');
                });
            }
            if (sidebar) {
                 document.body.addEventListener('click', (e) => {
                    if (document.body.classList.contains('sidebar-open') && !sidebar.contains(e.target) && !menuToggle.contains(e.target)) {
                        document.body.classList.remove('sidebar-open');
                    }
                 });
            }
            if (userProfile && profileDropdown) {
                userProfile.addEventListener('click', (e) => {
                    e.stopPropagation();
                    profileDropdown.classList.toggle('show');
                });
                document.addEventListener('click', (e) => {
                    if (profileDropdown.classList.contains('show') && !userProfile.contains(e.target)) {
                        profileDropdown.classList.remove('show');
                    }
                });
            }
            document.querySelectorAll('.sidebar-nav .has-children > a').forEach(menuLink => {
                menuLink.addEventListener('click', function(e) {
                    if (document.body.classList.contains('sidebar-open') || window.innerWidth > 1024) {
                        e.preventDefault();
                        const parentLi = this.parentElement;
                        parentLi.classList.toggle('open');
                        const submenu = parentLi.querySelector('.sidebar-submenu');
                        if (submenu) {
                            if (submenu.style.maxHeight) {
                                submenu.style.maxHeight = null;
                            } else {
                                submenu.style.maxHeight = submenu.scrollHeight + "px";
                            }
                        }
                    }
                });
            });


             // --- Ancoragem suave ---
             const urlParams = new URLSearchParams(window.location.search);
             const viewPedidoId = urlParams.get('view_pedido');
             let targetHash = window.location.hash;

             if (viewPedidoId && !targetHash) {
                 targetHash = '#edit-form'; // Ancora no formulário de edição
             } else if ((urlParams.has('saved') || urlParams.has('status_changed')) && !targetHash) {
                 targetHash = '#edit-form';
             } else if (!viewPedidoId && !targetHash) { // Só ancora na lista se NÃO estiver editando
                 targetHash = '#section-pedidos'; // Padrão é a lista
             }

             if (targetHash) {
                 const targetElement = document.querySelector(targetHash);
                 if (targetElement) {
                     setTimeout(() => {
                         const headerElement = targetElement.querySelector('h3') || targetElement;
                         headerElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                     }, 150);
                 }
             }

             // --- Lógica do Modal de Confirmação ---
            const modalOverlay = document.getElementById('confirmation-modal');
            const modalTitle = document.getElementById('modal-title');
            const modalText = document.getElementById('modal-text');
            const modalConfirmLink = document.getElementById('modal-confirm-link');
            const modalCancel = document.getElementById('modal-cancel');

            window.openModal = function(title, text, confirmUrl) {
                if (modalOverlay) {
                    modalTitle.innerText = title;
                    modalText.innerHTML = text; // innerHTML para aceitar <br>
                    modalConfirmLink.href = confirmUrl;

                    modalConfirmLink.classList.remove('update', 'danger');
                    if (title.toLowerCase().includes('cancelar') || title.toLowerCase().includes('excluir')) {
                        modalConfirmLink.classList.add('danger');
                    } else {
                        modalConfirmLink.classList.add('update');
                    }
                    modalOverlay.classList.add('active');
                }
            }
            window.closeModal = function() {
                if (modalOverlay) { modalOverlay.classList.remove('active'); }
            }
            if (modalOverlay) {
                modalCancel.addEventListener('click', closeModal);
                modalOverlay.addEventListener('click', function(e) {
                    if (e.target === modalOverlay) { closeModal(); }
                });
            }

             // --- Reabre form de endereço se houver erro nele ---
             const messageDivError = document.querySelector('.message.error');
             if (messageDivError && document.getElementById('endereco-edit-form')) {
                 const formWrapper = document.getElementById('endereco-edit-form');
                 if (formWrapper && messageDivError.textContent.toLowerCase().includes('endere')) {
                     if (!formWrapper.classList.contains('open')) { toggleEditAddress(); }
                 }
             }

        });
    </script>
</body>
</html>