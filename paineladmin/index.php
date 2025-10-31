<?php
// index.php - Novo Dashboard (Index do Painel Admin)
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { header('Location: admin_login.php'); exit; }
require_once '../config/db.php';

// ==========================================================
// LÓGICA DO DASHBOARD
// ==========================================================
$total_pedidos_pendentes = 0;
$total_usuarios = 0;
$faturamento_hoje = 0.00;

try {
    // 1. Total de Pedidos Pendentes
    $stmt_pedidos = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE status = :status");
    $stmt_pedidos->execute(['status' => 'PENDENTE']);
    $total_pedidos_pendentes = $stmt_pedidos->fetchColumn();

    // 2. Total de Usuários Cadastrados
    $total_usuarios = $pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();

    // 3. Faturamento do Dia (Soma de pedidos 'APROVADO' ou 'CONCLUIDO' de HOJE)
    $stmt_faturamento = $pdo->prepare("
        SELECT SUM(valor_total)
        FROM pedidos
        WHERE (status = :status1 OR status = :status2)
        AND criado_em >= CURRENT_DATE
    ");
    $stmt_faturamento->execute(['status1' => 'APROVADO', 'status2' => 'CONCLUIDO']);
    $faturamento_hoje = $stmt_faturamento->fetchColumn();

    // Garante que não seja NULL se não houver vendas
    if ($faturamento_hoje === null) {
        $faturamento_hoje = 0.00;
    }

} catch (PDOException $e) {
    // Define como 'Erro' se a query falhar
    $total_pedidos_pendentes = 'Erro';
    $total_usuarios = 'Erro';
    $faturamento_hoje = 'Erro';
    error_log("Erro no Dashboard: " . $e->getMessage());
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Dashboard</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/particles.js/2.0.0/particles.min.js"></script>

    <style>
        /* ==========================================================
           CSS COMPLETO DO PAINEL ADMIN
           ========================================================== */
        :root {
            --primary-color: #4a69bd;
            --secondary-color: #6a89cc;
            --text-color: #f9fafb;
            --light-text-color: #9ca3af;
            --border-color: rgba(255, 255, 255, 0.1);
            --background-color: #111827;
            --sidebar-color: #1f2937;
            --glass-background: rgba(31, 41, 55, 0.7);
            --success-bg: rgba(40, 167, 69, 0.3);
            --success-text: #c3e6cb;
            --error-bg: rgba(220, 53, 69, 0.3);
            --error-text: #f5c6cb;
            --info-bg: rgba(0, 123, 255, 0.2);
            --info-text: #bee5eb;
            --warning-bg: rgba(255, 193, 7, 0.2);  /* Laranja para pendentes */
            --warning-text: #ffeeba;
            --danger-color: #e74c3c;
            --sidebar-width: 240px;
            --border-radius: 8px;
            --box-shadow: 0 4px 15px rgba(0, 0, 0, 0.4);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--background-color);
            color: var(--text-color);
            display: flex;
            min-height: 100vh;
            overflow-x: hidden;
        }
        #particles-js { position: fixed; width: 100%; height: 100%; top: 0; left: 0; z-index: -1; opacity: 0.6; }

        /* --- Sidebar --- */
        .sidebar { width: var(--sidebar-width); background-color: var(--sidebar-color); height: 100vh; position: fixed; left: 0; top: 0; padding: 1.5rem; display: flex; flex-direction: column; border-right: 1px solid var(--border-color); z-index: 1000; transition: transform 0.3s ease; box-shadow: var(--box-shadow); }
        .sidebar .logo-area { display: flex; flex-direction: column; align-items: center; margin-bottom: 1rem; }
        .sidebar .logo-circle { width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 0.5rem; box-shadow: 0 0 10px rgba(74, 105, 189, 0.6); overflow: hidden; background-color: #fff; }
        .sidebar .logo-circle svg { color: var(--primary-color); width: 24px; height: 24px; }
        .sidebar .logo-text { font-size: 1rem; font-weight: 600; color: var(--text-color); text-align: center; }
        .sidebar .divider { width: 100%; height: 1px; background-color: var(--border-color); margin: 1rem 0; }
        .sidebar nav { flex-grow: 1; }
        .sidebar nav a { display: flex; align-items: center; gap: 0.8rem; padding: 0.8rem 1rem; color: var(--light-text-color); text-decoration: none; border-radius: var(--border-radius); margin-bottom: 0.5rem; transition: all 0.3s ease; border: 1px solid transparent; background-color: transparent; }
        .sidebar nav a:hover, .sidebar nav a.active { background-color: var(--glass-background); color: var(--text-color); border-color: var(--primary-color); box-shadow: 0 2px 8px rgba(74, 105, 189, 0.4); }
        .sidebar nav a svg { width: 20px; height: 20px; flex-shrink: 0; }
        .user-profile { position: relative; margin-top: auto; background-color: var(--glass-background); padding: 0.75rem; border-radius: var(--border-radius); display: flex; align-items: center; gap: 1rem; cursor: pointer; border: 1px solid var(--border-color); transition: all 0.3s ease; }
        .user-profile:hover { border-color: var(--primary-color); }
        .avatar { width: 35px; height: 35px; border-radius: 50%; background-color: var(--primary-color); display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.9rem; }
        .user-info .user-name { font-weight: 600; font-size: 0.85rem; line-height: 1.2; }
        .user-info .user-level { font-size: 0.7rem; color: var(--light-text-color); }
        .profile-dropdown { position: absolute; bottom: calc(100% + 10px); left: 0; width: 100%; background-color: #2c3a4f; border-radius: var(--border-radius); border: 1px solid var(--border-color); padding: 0.5rem; z-index: 20; visibility: hidden; opacity: 0; transform: translateY(10px); transition: all 0.3s ease; }
        .profile-dropdown.show { visibility: visible; opacity: 1; transform: translateY(0); }
        .profile-dropdown a { display: flex; gap: 0.75rem; padding: 0.75rem; color: var(--light-text-color); font-size: 0.85rem; border-radius: 6px; }
        .profile-dropdown a:hover { background-color: var(--glass-background); color: var(--text-color); }

        /* --- Conteúdo Principal --- */
        .main-content { margin-left: var(--sidebar-width); flex-grow: 1; padding: 2rem 2.5rem; min-height: 100vh; overflow-y: auto; transition: margin-left 0.3s ease, width 0.3s ease; width: calc(100% - var(--sidebar-width)); }
        .content-header { margin-bottom: 2rem; background: var(--glass-background); padding: 1.5rem 2rem; border-radius: var(--border-radius); border: 1px solid var(--border-color); backdrop-filter: blur(5px); }
        .content-header h1 { font-size: 1.8rem; font-weight: 600; color: var(--primary-color); margin: 0 0 0.25rem 0; }
        .content-header p { font-size: 1rem; color: var(--light-text-color); margin: 0; }

        /* Estilos do Dashboard */
         .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
        }
         .stat-card {
            background: var(--glass-background);
            padding: 1.5rem;
            border-radius: var(--border-radius);
            border: 1px solid var(--border-color);
            box-shadow: var(--box-shadow);
            text-align: left;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
         }
         .stat-card-header {
             display: flex;
             justify-content: space-between;
             align-items: center;
             margin-bottom: 0.5rem;
         }
        .stat-card-header h4 { font-size: 1rem; color: var(--light-text-color); margin: 0; font-weight: 500; }
        .stat-card-header .icon {
            font-size: 1.5rem;
            color: var(--primary-color);
        }
        .stat-card .value {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--text-color);
            line-height: 1.2;
        }
        .stat-card .card-footer {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border-color);
        }
        .stat-card .card-footer a {
            color: var(--primary-color);
            text-decoration: none;
            font-size: 0.9em;
            font-weight: 500;
        }
        .stat-card .card-footer a:hover {
            text-decoration: underline;
        }

        /* Card de Destaque (Pedidos Pendentes) */
        .stat-card.highlight {
            border-color: var(--warning-text);
            background: var(--warning-bg);
        }
        .stat-card.highlight h4 { color: var(--warning-text); }
        .stat-card.highlight .value { color: var(--warning-text); }
        .stat-card.highlight .icon { color: var(--warning-text); }
        .stat-card.highlight .card-footer a { color: var(--warning-text); }

        /* Card de Sucesso (Faturamento) */
        .stat-card.success .value,
        .stat-card.success .icon {
            color: var(--success-text);
        }

        /* --- Mobile / Responsivo --- */
        .menu-toggle { display: none; position: fixed; top: 1rem; left: 1rem; z-index: 1001; cursor: pointer; padding: 8px; background-color: var(--sidebar-color); border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--box-shadow);}
        .menu-toggle svg { width: 20px; height: 20px; color: var(--text-color); display: block; }
        @media (max-width: 1024px) {
            body { position: relative; }
            .sidebar { width: 280px; transform: translateX(-280px); box-shadow: 5px 0 15px rgba(0, 0, 0, 0.5); z-index: 1002; height: 100%; overflow-y: auto; }
            .menu-toggle { display: flex; }
            .main-content { margin-left: 0; width: 100%; padding: 1.5rem; padding-top: 5rem; }
            body.sidebar-open .sidebar { transform: translateX(0); }
            body.sidebar-open::after { content: ''; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.7); z-index: 1001; backdrop-filter: blur(2px);}
        }
        @media (max-width: 576px) {
            .main-content { padding: 1rem; padding-top: 4.5rem; }
            .content-header { padding: 1rem 1.5rem;}
            .content-header h1 { font-size: 1.5rem; }
            .content-header p { font-size: 0.9rem;}
        }
    </style>
</head>
<body>

    <div class="menu-toggle" id="menu-toggle">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
        </svg>
    </div>

    <div id="particles-js"></div>

    <?php include 'admin_sidebar.php'; ?>

    <main class="main-content">
        <div class="content-header">
            <h1>Dashboard</h1>
            <p>Visão geral e resumo das atividades da loja.</p>
        </div>

        <div class="dashboard-grid">
            <div class="stat-card <?php echo ($total_pedidos_pendentes > 0) ? 'highlight' : ''; ?>">
                <div class="stat-card-header">
                    <h4>Pedidos Pendentes</h4>
                    <span class="icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" width="24" height="24">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                    </span>
                </div>
                <div class="value"><?php echo $total_pedidos_pendentes; ?></div>
                <div class="card-footer">
                    <a href="pedidos.php">Gerenciar Pedidos &rarr;</a>
                </div>
            </div>

            <div class="stat-card success">
                <div class="stat-card-header">
                    <h4>Faturamento do Dia</h4>
                    <span class="icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" width="24" height="24">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                    </span>
                </div>
                <div class="value">R$ <?php echo number_format($faturamento_hoje, 2, ',', '.'); ?></div>
                 <div class="card-footer">
                    <a href="pedidos.php">Ver Relatório de Vendas &rarr;</a>
                 </div>
            </div>

            <div class="stat-card">
                <div class="stat-card-header">
                    <h4>Total de Usuários</h4>
                    <span class="icon">
                         <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" width="24" height="24">
                           <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-3-5.49M15 11.655A5.25 5.25 0 1 1 9.75 6.405a5.25 5.25 0 0 1 5.25 5.25Z" />
                           <path stroke-linecap="round" stroke-linejoin="round" d="M12 20.25a.75.75 0 0 1 .75-.75H13.5a.75.75 0 0 1 0 1.5H12.75a.75.75 0 0 1-.75-.75Z" />
                           <path stroke-linecap="round" stroke-linejoin="round" d="M12 20.25v.001M4.873 18.718a9.094 9.094 0 0 1-3.741-.479 3 3 0 0 1 3-5.49M8.25 11.655A5.25 5.25 0 1 0 3 6.405a5.25 5.25 0 0 0 5.25 5.25Z" />
                         </svg>
                    </span>
                </div>
                <div class="value"><?php echo $total_usuarios; ?></div>
                 <div class="card-footer">
                    <a href="usuarios.php">Gerenciar Usuários &rarr;</a>
                 </div>
            </div>

        </div>

    </main>

    <script>
        // Inicializa o fundo de partículas
        particlesJS('particles-js', {"particles":{"number":{"value":60,"density":{"enable":true,"value_area":800}},"color":{"value":"#4a69bd"},"shape":{"type":"circle"},"opacity":{"value":0.4,"random":false},"size":{"value":3,"random":true},"line_linked":{"enable":true,"distance":150,"color":"#ffffff","opacity":0.1,"width":1},"move":{"enable":true,"speed":1.5,"direction":"none","random":false,"straight":false,"out_mode":"out","bounce":false}},"interactivity":{"detect_on":"canvas","events":{"onhover":{"enable":true,"mode":"repulse"},"onclick":{"enable":true,"mode":"push"},"resize":true}},"retina_detect":true});

        // O SCRIPT 'DOMContentLoaded' FOI COMPLETAMENTE REMOVIDO DAQUI
        // Ele era uma duplicata do script que já está em 'admin_sidebar.php'
    </script>
    </body>
</html>