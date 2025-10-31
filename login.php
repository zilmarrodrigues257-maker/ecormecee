<?php
// login.php
if (session_status() === PHP_SESSION_NONE) {
    session_start(); // <-- DEVE SER A PRIMEIRA LINHA
}
require_once 'config/db.php'; // Garante $pdo para includes

$login_error_modal = ''; // Erro para o modal de login (ex: senha errada)
$alert_modal_title = ''; // Título para o modal de Alerta (ex: Conta Bloqueada)
$alert_modal_message = ''; // Mensagem para o modal de Alerta

// Verifica se há uma mensagem de sucesso vinda do cadastro.php
$success_message = '';
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']); // Limpa a mensagem da sessão
}

// --- LÓGICA DE LOGIN REAL ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['modal_login_email'], $_POST['modal_login_senha'])) {

    $login_identifier = trim($_POST['modal_login_email']);
    $senha = $_POST['modal_login_senha'];

    // AJUSTADO: Busca as novas colunas
    $sql = "SELECT id, nome, email, senha, is_bloqueado, motivo_bloqueio FROM usuarios WHERE ";
    $params = [];

    $cpf_numeros = preg_replace('/[^0-9]/', '', $login_identifier);

    if (filter_var($login_identifier, FILTER_VALIDATE_EMAIL)) {
        $sql .= "email = :identifier";
        $params[':identifier'] = strtolower($login_identifier);
    } elseif (strlen($cpf_numeros) === 11) {
        $sql .= "cpf = :identifier";
        $params[':identifier'] = $cpf_numeros;
    } else {
        $login_error_modal = "Formato de e-mail ou CPF inválido.";
    }

    $user = null;
    if (empty($login_error_modal)) {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $user = $stmt->fetch();
        } catch (PDOException $e) {
            $login_error_modal = "Erro no banco de dados. Tente novamente.";
            error_log("Login Error: " . $e->getMessage());
        }
    }

    // --- NOVA LÓGICA DE VERIFICAÇÃO ---
    if ($user) {
        // 1. VERIFICA SE ESTÁ BLOQUEADO
        if ($user['is_bloqueado']) {
            $alert_modal_title = "Conta Bloqueada";
            $alert_modal_message = htmlspecialchars($user['motivo_bloqueio'] ?? 'Sua conta foi suspensa. Entre em contato com o suporte.');

        // 2. VERIFICA A SENHA
        } elseif (password_verify($senha, $user['senha'])) {
            // --- LOGIN BEM SUCEDIDO ---
            session_regenerate_id(true);

            $_SESSION['user_logged_in'] = true;
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_nome'] = $user['nome'];
            $_SESSION['user_email'] = $user['email'];

            // Redireciona para a index.php
            header("Location: index.php");
            exit;

        } else {
            // 3. SENHA INCORRETA
            $login_error_modal = "E-mail, CPF ou senha incorretos.";
        }
    } else {
        // 4. USUÁRIO NÃO ENCONTRADO
        if (empty($login_error_modal)) {
            $login_error_modal = "E-mail, CPF ou senha incorretos.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login / Cadastro</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.carousel.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.theme.default.min.css">

    <style>
        /* ==========================================================
            CSS COPIADO DA INDEX.PHP (ATUALIZADO)
            ========================================================== */

        /* --- Variáveis Globais --- */
        :root {
            --green-accent: #9ad700;
            --header-footer-bg: #e9efe8; /* Cor verde claro */
            --nav-bg: #fff;             /* Cor da barra de navegação */
            --text-color-dark: #333;
            --text-color-medium: #555;
            --text-color-light: #777; /* Ajustado para cinza */
            --border-color-light: #eee;
            --border-color-medium: #ccc;
            --error-color: #dc3545; /* Vermelho Erro */
            --success-color: #28a745; /* Verde Sucesso */
        }

        /* --- Reset Básico e Fontes --- */
        html, body { height: 100%; }
        body { margin: 0; font-family: Arial, sans-serif; background-color: #fff; /* Fundo principal branco */ color: var(--text-color-dark); display: flex; flex-direction: column; }
        .container { width: 100%; max-width: 1140px; margin: 0 auto; padding: 0 15px; box-sizing: border-box; }
        a { text-decoration: none; color: inherit; }
        button { cursor: pointer; border: none; background: none; padding: 0;}
        *, *::before, *::after { box-sizing: border-box; }

        /* --- Estrutura Principal do Header --- */
        .sticky-header-wrapper { background-color: var(--header-footer-bg); }
        header { background-color: var(--header-footer-bg); width: 100%; padding: 0 2%; box-sizing: border-box; flex-shrink: 0; }
        .header-top { display: flex; justify-content: flex-end; padding: 8px 2%; box-sizing: border-box; width: 100%; background-color: var(--header-footer-bg); transition: transform 0.3s ease-in-out; transform: translateY(0); will-change: transform; }
        .header-top a { font-size: 11px; color: var(--text-color-medium); margin-left: 20px; text-transform: uppercase; }
        .header-top-hidden { transform: translateY(-100%); }
        .header-main { display: flex; align-items: center; justify-content: center; height: auto; padding: 0px 0; background-color: var(--header-footer-bg); }
        .header-main > div { padding: 0 10px; }
        .hamburger-menu { display: none; background: none; border: none; padding: 0;}
        .logo { flex-shrink: 0; }
        .search-bar { text-align: center; width: 450px; margin: 0 30px; }
        .search-bar form { position: relative; width: 100%; }
        .search-bar input[type="search"]::placeholder { color: #999; opacity: 1; }
        .search-bar input[type="search"] { width: 100%; height: 40px; border-radius: 20px; border: 1px solid var(--border-color-medium); background-color: #fff; padding: 0 50px 0 20px; box-sizing: border-box; font-size: 14px; }
        .search-bar button { position: absolute; right: 5px; top: 50%; transform: translateY(-50%); width: 35px; height: 35px; border: none; background: none; cursor: pointer; color: var(--text-color-light); display: flex; align-items: center; justify-content: center; padding: 0; }
        .search-bar button svg { width: 20px; height: 20px; color: var(--text-color-dark); }
        .user-actions { flex-shrink: 0; display: flex; justify-content: flex-end; align-items: center; }
        .action-item { display: flex; align-items: center; margin-left: 25px; cursor: pointer; /* Adiciona cursor pointer aos itens de ação */ }
        .action-item svg { width: 28px; height: 28px; margin-right: 8px; color: var(--text-color-dark); stroke-width: 1.5; }
        .action-item .text-content { display: flex; flex-direction: column; }
        .action-item .text-content strong { font-size: 14px; color: var(--text-color-dark); line-height: 1.2; }
        .action-item .text-content span { font-size: 12px; color: var(--text-color-dark); line-height: 1.2; }
        .header-nav { background-color: var(--nav-bg); display: flex; justify-content: center; padding: 10px 0; border-top: 1px solid #ddd; flex-shrink: 0; }
        .header-nav ul { list-style: none; margin: 0; padding: 0; display: flex; }
        .header-nav li { position: relative; }
        .header-nav li a { padding: 10px 15px; font-size: 13px; font-weight: bold; color: var(--text-color-dark); text-transform: uppercase; transition: background-color 0.2s ease, color 0.2s ease; display: block; }
        .mobile-nav-header, .header-nav .chevron { display: none; }
        .header-nav .sub-menu { display: none; }
        .header-nav li.visible > a { background-color: var(--green-accent); color: #fff; }
        .header-nav .sub-menu { opacity: 0; visibility: hidden; transition: opacity 0.2s ease, visibility 0s linear 0.2s; position: absolute; left: 0; top: 100%; background-color: #fff; padding: 15px; box-shadow: 0 4px 10px rgba(0,0,0,0.1); border: 2px solid var(--green-accent); border-radius: 8px; margin-top: 5px; width: 220px; min-width: max-content; z-index: 100; list-style: none; margin-left: 0; }
        .header-nav li.visible .sub-menu { opacity: 1; visibility: visible; transition: opacity 0.2s ease; display: block; }
        .header-nav .sub-menu li { border: none; width: 100%; }
        .header-nav .sub-menu li a { padding: 8px 10px; font-size: 14px; font-weight: normal; color: var(--text-color-dark); text-transform: none; display: block; }
        .header-nav .sub-menu li a:hover { color: var(--green-accent); background-color: #f5f5f5; }
        #minha-conta { position: relative; cursor: pointer; }
        .text-content .dropdown-chevron { display: inline-block; width: 6px; height: 6px; border-right: 2px solid var(--text-color-light); border-bottom: 2px solid var(--text-color-light); transform: rotate(45deg); margin-left: 5px; transition: transform 0.2s ease; vertical-align: middle; }
        #minha-conta.visible .dropdown-chevron { transform: rotate(225deg); }
        .account-dropdown { opacity: 0; visibility: hidden; transition: opacity 0.2s ease, visibility 0s linear 0.2s; position: absolute; top: calc(100% + 10px); right: -15px; width: 240px; background-color: #4a4a4a; color: #fff; border-radius: 8px; padding: 20px; box-shadow: 0 4px 10px rgba(0,0,0,0.15); z-index: 100; }
        .account-dropdown.visible { opacity: 1; visibility: visible; transition: opacity 0.2s ease; }
        .account-dropdown::before { content: ""; position: absolute; bottom: 100%; right: 25px; margin-bottom: -1px; border-left: 10px solid transparent; border-right: 10px solid transparent; border-bottom: 10px solid #4a4a4a; }
        .account-dropdown .btn-entrar { display: block; width: 100%; padding: 10px; background-color: #fff; color: #333; font-size: 15px; font-weight: bold; text-align: center; border: none; border-radius: 25px; cursor: pointer; box-sizing: border-box; transition: transform 0.2s ease; }
        .account-dropdown .btn-entrar:hover { transform: scale(1.03); }
        .account-dropdown .divider { text-align: center; margin: 15px 0; color: #ccc; position: relative; font-size: 13px; }
        .account-dropdown .divider::before, .account-dropdown .divider::after { content: ""; position: absolute; top: 50%; width: 38%; height: 1px; background-color: #888; }
        .account-dropdown .divider::before { left: 0; } .account-dropdown .divider::after { right: 0; }
        .account-dropdown .link-cadastrar { display: block; text-align: center; color: #fff; font-size: 14px; }
        .account-dropdown .link-cadastrar:hover { text-decoration: underline; }
        @media (min-width: 769px) {
            .sticky-header-wrapper { position: sticky; top: 0; z-index: 999; background-color: var(--header-footer-bg); }
             .header-top-hidden + header { box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        }
        .sticky-header-wrapper > header,
        .sticky-header-wrapper > nav.header-nav { margin-bottom: 0; }
        .sticky-header-wrapper > header { background-color: var(--header-footer-bg); }
        .sticky-header-wrapper > header > .header-main { background-color: var(--header-footer-bg); }
        .sticky-header-wrapper > nav.header-nav { background-color: var(--nav-bg); }
        .banner-full { width: 100%; background-color: #f0f0f0; flex-shrink: 0;}
        .banner-full .item a, .banner-full .item img { display: block; width: 100%; height: auto; }
        .owl-theme .owl-dots .owl-dot.active span, .owl-theme .owl-dots .owl-dot:hover span { background: var(--green-accent); }
        .promo-grid-section { padding: 30px 0; background-color: #fff; }
        .promo-grid { display: grid; gap: 20px; margin-top: 20px; }
        .promo-grid:first-child { margin-top: 0; }
        .promo-row-4 { grid-template-columns: repeat(4, 1fr); }
        .promo-row-2 { grid-template-columns: repeat(2, 1fr); }
        .promo-item a { display: block; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 10px rgba(0,0,0,0.08); transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .promo-item a:hover { transform: translateY(-5px); box-shadow: 0 8px 15px rgba(0,0,0,0.12); }
        .promo-item img { width: 100%; height: auto; display: block; }
        .product-section { padding-top: 40px; border-top: 1px solid var(--border-color-light); margin-top: 40px; }
        .main-content { flex-grow: 1; padding: 0; background-color: #fff; }
        body.login-page { background-color: #fff; }
        .login-content { flex-grow: 1; display: flex; flex-direction: column; /* Alterado */ justify-content: center; align-items: center; width: 100%; padding: 50px 0; background-color: #fff; }
        /* Mensagem de Sucesso (vinda do cadastro) */
        .success-message-box {
            background-color: #f0f9eb; /* Verde bem claro */
            border: 1px solid var(--success-color);
            color: var(--success-color);
            padding: 15px 20px;
            border-radius: 5px;
            margin: 0 auto 30px auto; /* Centraliza e dá espaço */
            max-width: 90%;
            text-align: center;
            font-weight: bold;
        }
        .login-wrapper { display: flex; justify-content: center; width: 100%; max-width: 1000px; gap: 0; background-color: #fff; border: 1px solid var(--border-color-light); border-radius: 5px; box-shadow: 0 3px 10px rgba(0,0,0,0.08); overflow: hidden; margin: 0 15px; box-sizing: border-box; }
        .login-section, .register-section { padding: 60px 80px; text-align: center; width: 50%; box-sizing: border-box; }
        .login-section { border-right: 1px solid var(--border-color-light); }
        .login-section h2, .register-section h2 { font-size: 1.3em; margin-top: 0; margin-bottom: 10px; color: var(--text-color-dark); font-weight: normal; }
        .login-section p, .register-section p { font-size: 0.85em; color: var(--text-color-medium); margin-bottom: 35px; line-height: 1.5; }
        .btn { display: inline-block; padding: 12px 35px; border-radius: 4px; font-size: 1em; font-weight: normal; text-align: center; text-decoration: none; cursor: pointer; transition: all 0.3s ease; border: 1px solid transparent; min-width: 150px; }
        .btn-primary { background-color: var(--green-accent); color: #fff; border-color: var(--green-accent); }
        .btn-primary:hover { background-color: #8cc600; border-color: #8cc600; }
        .btn-secondary { background-color: #fff; color: var(--green-accent); border-color: var(--green-accent); }
        .btn-secondary:hover { background-color: #f7f7f7; border-color: #8cc600; color: #8cc600; }
        .newsletter-section { background-color: var(--header-footer-bg); padding: 40px 0; text-align: center; flex-shrink: 0; }
        .newsletter-section h3 { margin-top: 0; margin-bottom: 10px; font-size: 1.2em; color: var(--text-color-dark); font-weight: bold; text-transform: uppercase; }
        .newsletter-section p { font-size: 0.9em; color: var(--text-color-medium); margin-bottom: 20px; }
        .newsletter-form { max-width: 450px; margin: 0 auto; position: relative; }
        .newsletter-form input[type="email"] { width: 100%; padding: 12px 50px 12px 20px; border: 1px solid var(--border-color-medium); border-radius: 25px; box-sizing: border-box; font-size: 0.9em; }
        .newsletter-form button { position: absolute; right: 5px; top: 50%; transform: translateY(-50%); background-color: var(--green-accent); color: white; border: none; border-radius: 20px; padding: 8px 15px; font-size: 0.9em; font-weight: bold; }
        .main-footer { background-color: var(--header-footer-bg); padding: 50px 0 30px 0; color: var(--text-color-medium); font-size: 0.85em; flex-shrink: 0; border-top: 1px solid var(--border-color-medium); }
        .footer-columns { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 30px; margin-bottom: 40px; }
        .footer-column { flex: 1; min-width: 180px; }
        .footer-column h4 { font-size: 0.9em; color: var(--text-color-dark); margin-top: 0; margin-bottom: 15px; text-transform: uppercase; font-weight: bold; }
        .footer-column ul { list-style: none; padding: 0; margin: 0; }
        .footer-column ul li { margin-bottom: 8px; }
        .footer-column ul li a { color: var(--text-color-medium); font-size: 0.9em; }
        .footer-column ul li a:hover { color: var(--green-accent); }
        .footer-column p { font-size: 0.9em; line-height: 1.5; margin: 5px 0; display: flex; align-items: center; color: var(--text-color-medium); }
        .footer-column p i svg { fill: var(--text-color-medium); }
        .footer-column p a { color: var(--text-color-medium); }
        .footer-column p a:hover { color: var(--green-accent); }
        .footer-icons img { max-height: 34px; margin-right: 8px; margin-bottom: 8px; vertical-align: middle; }
        .footer-column-seguranca .footer-icons { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; }
        .footer-column-seguranca .footer-icons a { display: inline-block; }
        .footer-column-seguranca .footer-icons img { max-height: 35px; max-width: 120px; margin-right: 0; margin-bottom: 0; }

        /* CSS SOCIAL ICONS DESKTOP */
        .social-icons { text-align: left; }
        .social-icons a { display: inline-flex; align-items: center; justify-content: center; margin-right: 10px; color: #555; width: 32px; height: 32px; background-color: transparent; border-radius: 0; transition: color 0.2s ease; }
        .social-icons a:hover { color: var(--green-accent); }
        .social-icons a svg { width: 100%; height: 100%; fill: currentColor; }
        .social-icons img { display: none; }

        .footer-credits { border-top: 1px solid var(--border-color-medium); padding-top: 20px; margin-top: 30px; font-size: 0.75em; color: #888; text-align: center; }
        .footer-credits p strong { color: var(--text-color-medium); }
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.6); display: flex; justify-content: center; align-items: center; z-index: 1000; opacity: 0; visibility: hidden; transition: opacity 0.3s ease, visibility 0s linear 0.3s; }
        .modal-overlay.modal-open { opacity: 1; visibility: visible; transition: opacity 0.3s ease; }
        .modal-content { background-color: #fff; padding: 30px; border-radius: 5px; width: 90%; max-width: 450px; box-shadow: 0 5px 15px rgba(0,0,0,0.2); position: relative; transform: translateY(-20px); transition: transform 0.3s ease-out; }
        .modal-overlay.modal-open .modal-content { transform: translateY(0); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 1px solid var(--border-color-light); }
        .modal-title { font-size: 1.3em; color: var(--text-color-dark); margin: 0; font-weight: normal; }
        .modal-close { background: none; border: none; font-size: 1.8em; font-weight: bold; color: #aaa; cursor: pointer; padding: 0 5px; line-height: 1; }
        .modal-close:hover { color: #777; }
        .modal-body .form-group { margin-bottom: 15px; text-align: left; }
        .modal-body .form-group label { display: block; margin-bottom: 5px; font-weight: normal; color: var(--text-color-medium); }
        .modal-body .form-group input { width: 100%; padding: 12px; border: 1px solid var(--border-color-medium); border-radius: 4px; box-sizing: border-box; font-size: 1em; }
        .modal-footer { margin-top: 25px; text-align: right; }
        .modal-footer .btn-primary { min-width: 120px; }
        .modal-body .error-message { color: var(--error-color); font-size: 0.9em; margin-top: 10px; text-align: left; }

        /* Estilos do Modal da Sacola (Cart) */
        .cart-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.6); z-index: 1001; opacity: 0; visibility: hidden; transition: opacity 0.3s ease; }
        .cart-overlay.open { opacity: 1; visibility: visible; }
        .cart-modal { position: fixed; top: 0; right: 0; width: 100%; max-width: 400px; height: 100%; background-color: #fff; z-index: 1002; display: flex; flex-direction: column; box-shadow: -5px 0 15px rgba(0,0,0,0.15); transform: translateX(100%); transition: transform 0.3s ease-in-out; }
        .cart-modal.open { transform: translateX(0); }
        .cart-header { display: flex; justify-content: space-between; align-items: center; padding: 15px 20px; border-bottom: 1px solid var(--border-color-light); flex-shrink: 0; }
        .cart-header-title { display: flex; align-items: center; gap: 10px; font-size: 1.1em; font-weight: bold; color: var(--text-color-dark); }
        .cart-header-title svg { width: 24px; height: 24px; stroke: var(--text-color-dark); fill: none; stroke-width: 1.5; }
        .cart-close-btn { cursor: pointer; padding: 5px; }
        .cart-close-btn svg { width: 40px; height: 40px; fill: var(--text-color-dark); }
        .cart-body { flex-grow: 1; overflow-y: auto; padding: 20px; } /* Ajustado */
        .cart-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; color: var(--text-color-light); padding: 20px 0; }
        .cart-empty svg { width: 60px; height: 60px; stroke: var(--border-color-medium); fill: none; stroke-width: 1.5; }
        .cart-empty p { font-size: 1.1em; font-weight: bold; color: var(--text-color-medium); margin-top: 15px; }
        .cart-footer { flex-shrink: 0; border-top: 1px solid var(--border-color-light); padding: 20px; background-color: #f9f9f9; }
        .cart-footer-info { font-size: 0.8em; color: var(--text-color-light); border-bottom: 1px dashed var(--border-color-medium); padding-bottom: 15px; margin-bottom: 15px; }
        .cart-footer-info p { margin: 5px 0; }
        .cart-footer-actions { display: flex; flex-direction: column; gap: 15px; }
        .cart-continue-btn { text-align: center; color: var(--text-color-medium); font-size: 0.9em; font-weight: bold; }
        .cart-continue-btn:hover { color: var(--text-color-dark); }
        .cart-checkout-btn { width: 100%; text-align: center; padding: 15px; font-size: 1em; border-radius: 5px; background-color: var(--green-accent); color: white; } /* Ajustado o border-radius */

        /* NOVO: Estilos do Conteúdo da Sacola */
        .cart-items-list { display: flex; flex-direction: column; gap: 15px; width: 100%; }
        .cart-item { display: flex; gap: 10px; border-bottom: 1px solid var(--border-color-light); padding-bottom: 10px; position: relative; }
        .cart-item-img { width: 70px; height: 70px; object-fit: contain; border: 1px solid var(--border-color-light); border-radius: 4px; }
        .cart-item-info { flex-grow: 1; display: flex; flex-direction: column; }
        .cart-item-name { font-size: 0.9em; font-weight: bold; color: var(--text-color-dark); margin: 0 0 5px 0; }
        .cart-item-qty { font-size: 0.85em; color: var(--text-color-light); margin: 0 0 5px 0; }
        .cart-item-price { font-size: 1em; font-weight: bold; color: var(--text-color-dark); margin: 0; }
        .cart-item-remove { position: absolute; top: 5px; right: 5px; background: none; border: none; font-size: 1.5rem; color: var(--text-color-light); cursor: pointer; padding: 0 5px; line-height: 1; }
        .cart-item-remove:hover { color: var(--error-color); }
        .cart-summary { padding-top: 15px; margin-top: 15px; border-top: 1px solid var(--border-color-medium); }
        .cart-subtotal-display { display: flex; justify-content: space-between; font-size: 1.1em; font-weight: bold; margin-bottom: 15px; }
        .cart-clear-btn { display: block; text-align: center; font-size: 0.9em; color: var(--error-color); text-decoration: underline; cursor: pointer; }
        .cart-clear-btn:hover { color: #a00; }

        /* NOVO: Modal de Alerta (Conta Bloqueada) */
        /* (Usa a mesma base do .modal-content) */
        .alert-modal-body {
            text-align: center;
        }
        .alert-modal-body .icon {
            width: 50px;
            height: 50px;
            margin: 0 auto 20px auto;
            border-radius: 50%;
            background-color: var(--error-color);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2em;
            font-weight: bold;
            line-height: 1;
        }
         .alert-modal-body .modal-title {
             font-size: 1.5em;
             color: var(--text-color-dark);
             margin-bottom: 10px;
         }
        .alert-modal-body p {
            font-size: 1em;
            color: var(--text-color-medium);
            line-height: 1.6;
            margin-bottom: 25px;
        }


        /* --- Responsividade --- */
        @media (max-width: 768px) {
            header { padding: 0; } .header-top, #minha-conta, .action-item .text-content { display: none; } .header-main { flex-wrap: wrap; justify-content: space-between; padding: 10px 15px; } .hamburger-menu { display: block; order: 1; background: none; border: none; cursor: pointer; padding: 0; } .hamburger-menu svg { width: 30px; height: 30px; stroke: #333; } .logo { order: 2; flex-grow: 1; text-align: center; margin: 0; padding: 0; } .logo img { max-width: 180px !important; max-height: 100px !important; height: auto !important; width: auto !important; } .user-actions { order: 3; }
            .action-item { margin-left: 0; cursor: pointer; }
            .action-item svg { margin-right: 0; }
            .search-bar { order: 4; width: 100%; margin: 15px 0 10px 0; padding: 0; }
            .header-nav { position: fixed; top: 0; left: 0; width: 280px; height: 100%; background: #fff; z-index: 1000; flex-direction: column; justify-content: flex-start; padding: 0; border-top: none; transform: translateX(-100%); transition: transform 0.3s ease-in-out; overflow-y: auto; } .header-nav.nav-open { transform: translateX(0); } .mobile-nav-header { display: flex; align-items: center; padding: 10px; background: #5A6D5A; color: #fff; } .mobile-nav-close { display: block; background: none; border: none; cursor: pointer; padding: 0 10px; } .mobile-nav-close svg { width: 24px; height: 24px; stroke: #fff; } .mobile-nav-account { flex-grow: 1; padding-left: 10px; } .mobile-nav-account span { display: block; font-size: 12px; } .mobile-nav-account a { font-size: 16px; font-weight: bold; } .header-nav ul { flex-direction: column; width: 100%; } .header-nav li { border-bottom: 1px solid #f0f0f0; } .header-nav li a { padding: 15px 20px; font-size: 14px; font-weight: normal; color: #333; text-transform: none; display: block; } .header-nav li.has-children > a { display: flex; justify-content: space-between; align-items: center; } .header-nav .chevron { display: block; width: 8px; height: 8px; border-right: 2px solid #555; border-bottom: 2px solid #555; transform: rotate(45deg); transition: transform 0.2s ease; } .header-nav li.item-open > a > .chevron { transform: rotate(225deg); } .header-nav .sub-menu { display: block; position: static; width: 100%; border: none; border-radius: 0; margin-top: 0; box-shadow: none; padding: 0; margin-left: 0; list-style: none; background: #f7f7f7; max-height: 0; overflow: hidden; transition: max-height 0.3s ease-out; } .header-nav li.item-open .sub-menu { max-height: 500px; } .header-nav .sub-menu li a { padding-left: 35px; font-size: 13px; color: #444; } .header-nav .sub-menu li a:hover { background-color: #f0f0f0; color: var(--green-accent); }
            /* Estilo específico do login em mobile */
            .login-wrapper { flex-direction: column; align-items: center; gap: 0; border: none; box-shadow: none; background: none; width: 100%; margin: 0; }
            .login-section, .register-section { width: 100%; max-width: 450px; padding: 30px; background-color: #fff; border: 1px solid var(--border-color-light); border-radius: 5px; box-shadow: 0 3px 10px rgba(0,0,0,0.08); }
            .login-section { border-right: none; border-bottom: 1px solid var(--border-color-light); margin-bottom: 30px; } /* Ajuste de borda para mobile */
            /* Footer Mobile (Accordion) */
            .footer-columns { flex-direction: column; align-items: stretch; gap: 0; margin-bottom: 0; }
            .footer-column { min-width: 100%; align-items: stretch; text-align: left; margin-bottom: 0; border-bottom: 1px solid var(--border-color-medium); }
            .footer-column h4 { font-size: 0.9em; color: var(--text-color-dark); margin: 0; padding: 18px 15px; text-transform: uppercase; font-weight: normal; cursor: pointer; display: flex; justify-content: space-between; align-items: center; }
            .footer-column h4::after { content: ''; display: inline-block; width: 8px; height: 8px; border-right: 2px solid #888; border-bottom: 2px solid #888; transform: rotate(45deg); transition: transform 0.10s ease; }
            .footer-column.mobile-open h4::after { transform: rotate(225deg); }
            .footer-accordion-content { background-color: #fff; max-height: 0; overflow: hidden; transition: max-height 0.2s ease-in-out; padding-left: 15px; padding-right: 15px; }
            .footer-column.mobile-open .footer-accordion-content { max-height: 600px; padding-top: 10px; padding-bottom: 15px; }
            .footer-accordion-content p, .footer-accordion-content ul { text-align: left; margin-left: 0; margin-right: 0; }
            .footer-accordion-content ul { list-style: none; padding: 0; margin: 0; }
            .footer-accordion-content ul li { margin-bottom: 8px; }
             .footer-accordion-content ul li:last-child { margin-bottom: 0; }
            .footer-accordion-content ul li a { padding: 3px 0; font-size: 0.9em; }
            .footer-accordion-content .footer-icons { text-align: left; }
            .footer-accordion-content .footer-column-seguranca .footer-icons { align-items: flex-start; }
            .social-icons { display: flex !important; justify-content: center; align-items: center; gap: 15px; padding: 20px 0; width: 100%; }
            .social-icons a { display: flex; justify-content: center; align-items: center; width: 44px; height: 44px; border-radius: 50%; background-color: #8a8a8a; color: white; margin-right: 0; }
            .social-icons a svg { width: 24px; height: 24px; fill: white; }
            .footer-credits { text-align: center; width: 100%; border-top: 1px solid var(--border-color-medium); padding-top: 20px; margin-top: 0; }
            .modal-content { width: 90%; padding: 20px; } .modal-title { font-size: 1.2em; }
            .cart-modal { max-width: 100%; width: 100%; }
        } /* Fim da @media query */

    </style>
</head>
<body class="login-page">

    <div class="sticky-header-wrapper">
        <?php include 'templates/header.php'; ?>
    </div>

    <main class="login-content">

        <?php if (!empty($success_message)): ?>
            <div class="success-message-box">
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>

        <div class="login-wrapper">
            <section class="login-section">
                <h2>Já sou cadastrado</h2>
                <p>Para se autenticar, informe seu e-mail ou CPF/CNPJ</p>
                <button type="button" class="btn btn-primary" id="show-login-modal">Entrar</button>
            </section>
            <section class="register-section">
                <h2>Esta é minha primeira compra</h2>
                <p>O cadastro em nossa loja é simples e rápido</p>
                <a href="cadastro.php" class="btn btn-secondary">Cadastre-se</a>
            </section>
        </div>
    </main>

    <?php include 'templates/footer.php'; ?>

    <div class="modal-overlay" id="login-modal">
        <div class="modal-content">
             <div class="modal-header">
                 <h3 class="modal-title">Identifique-se</h3>
                 <button class="modal-close" id="close-login-modal">&times;</button>
             </div>
             <div class="modal-body">
                 <form action="login.php" method="POST">
                     <div class="form-group">
                         <label for="modal_login_email">E-mail ou CPF/CNPJ:</label>
                         <input type="text" id="modal_login_email" name="modal_login_email" placeholder="Digite seu e-mail ou CPF/CNPJ" required>
                     </div>

                     <div class="form-group">
                         <label for="modal_login_senha">Senha:</label>
                         <input type="password" id="modal_login_senha" name="modal_login_senha" placeholder="Digite sua senha" required>
                     </div>

                      <?php if (!empty($login_error_modal)): ?>
                         <p class="error-message"><?php echo $login_error_modal; ?></p>
                      <?php endif; ?>

                     <div class="modal-footer">
                          <button type="submit" class="btn btn-primary">Continuar</button>
                     </div>
                 </form>
             </div>
        </div>
    </div>

    <div class="modal-overlay" id="alert-modal">
        <div class="modal-content">
             <div class="modal-body alert-modal-body">
                 <div class="icon">!</div>
                 <h3 class="modal-title" id="alert-modal-title"></h3>
                 <p id="alert-modal-message"></p>
                 <button class="btn btn-primary" id="close-alert-modal">Entendi</button>
             </div>
        </div>
    </div>

    <div class="cart-overlay" id="cart-overlay"></div>
    <div class="cart-modal" id="cart-modal">
        <div class="cart-header">
            <div class="cart-header-title">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
                <span>Sacola de Compras</span>
            </div>
            <button class="cart-close-btn" id="cart-close-btn">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" viewBox="0 0 16 16">
                     <path fill-rule="evenodd" d="M4 8a.5.5 0 0 1 .5-.5h5.793L8.146 5.354a.5.5 0 1 1 .708-.708l3 3a.5.5 0 0 1 0 .708l-3 3a.5.5 0 0 1-.708-.708L10.293 8.5H4.5A.5.5 0 0 1 4 8z"/>
                </svg>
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
                 <a href="#" class="cart-continue-btn" id="cart-continue-shopping">< Continuar Comprando</a>
                 <a href="checkout.php" class="btn btn-primary cart-checkout-btn">COMPRAR AGORA</a>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/owl.carousel.min.js"></script>
    <script>

        // ==========================================================
        // FUNÇÕES DO CARRINHO (ADIÇÃO, REMOÇÃO, ATUALIZAÇÃO)
        // ==========================================================
        const cartModal = document.getElementById('cart-modal');
        const cartOverlay = document.getElementById('cart-overlay');
        const openCart = () => {
            if (cartModal) cartModal.classList.add('open');
            if (cartOverlay) cartOverlay.classList.add('open');
        };
        const closeCart = () => {
            if (cartModal) cartModal.classList.remove('open');
            if (cartOverlay) cartOverlay.classList.remove('open');
        };

        async function updateCart() {
            try {
                // 1. Busca o HTML do corpo da sacola
                const responseHtml = await fetch('cart_manager.php?action=get_cart_html');
                const dataHtml = await responseHtml.json();
                if (dataHtml.status === 'success') {
                    const cartBody = document.getElementById('cart-body-content');
                    if (cartBody) { cartBody.innerHTML = dataHtml.html; }
                }

                // 2. Busca a contagem de itens
                const responseCount = await fetch('cart_manager.php?action=get_cart_count');
                const dataCount = await responseCount.json();
                if (dataCount.status === 'success') {
                    const cartCountSpan = document.getElementById('cart-item-count');
                    if(cartCountSpan) { cartCountSpan.textContent = dataCount.item_text; }
                }
            } catch (error) { console.error("Erro ao atualizar a sacola:", error); }
        }

        async function removeItemFromCart(produtoId) {
            try {
                const response = await fetch('cart_manager.php?action=remove', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ produto_id: produtoId })
                });
                const data = await response.json();
                if (data.status === 'success') { updateCart(); }
            } catch (error) { console.error('Erro ao remover item:', error); }
        }

        async function clearCart() {
            if (!confirm('Tem certeza que deseja esvaziar sua sacola?')) { return; }
            try {
                const response = await fetch('cart_manager.php?action=clear', { method: 'POST' });
                const data = await response.json();
                if (data.status === 'success') { updateCart(); }
            } catch (error) { console.error('Erro ao limpar sacola:', error); }
        }

        // ==========================================================
        // SCRIPT CENTRAL DOMContentLoaded
        // ==========================================================
        document.addEventListener('DOMContentLoaded', function() {
            const hamburgerBtn = document.getElementById('hamburger-btn');
            const closeBtn = document.getElementById('close-btn');
            const navMenu = document.getElementById('nav-menu');
            const accountTrigger = document.getElementById('minha-conta');
            const accountDropdown = document.getElementById('account-dropdown-content');
            let hideAccountTimer; // Timer para dropdown da conta

            // --- Lógica Menu Mobile e Clicar Fora ---
            if (hamburgerBtn && navMenu) { hamburgerBtn.addEventListener('click', function() { navMenu.classList.add('nav-open'); }); }
            if (closeBtn && navMenu) { closeBtn.addEventListener('click', function() { navMenu.classList.remove('nav-open'); }); }
            if(navMenu){
                document.addEventListener('click', function(event) {
                    const isClickInsideMenu = navMenu.contains(event.target);
                    const isClickOnHamburger = hamburgerBtn ? hamburgerBtn.contains(event.target) : false;
                    if (navMenu.classList.contains('nav-open') && !isClickInsideMenu && !isClickOnHamburger) {
                        navMenu.classList.remove('nav-open');
                    }
                });

                // --- CORREÇÃO BUG MOBILE ---
                const menuItemsWithChildrenMobile = navMenu.querySelectorAll('.has-children');
                menuItemsWithChildrenMobile.forEach(function(item) {
                    const mainLink = item.querySelector('a:first-child');
                    if(mainLink){
                         mainLink.addEventListener('click', function(event) {
                             // Se estamos no mobile E o item clicado tem filhos, PREVINE a navegação
                             if (window.innerWidth <= 768 && item.classList.contains('has-children')) {
                                 event.preventDefault();
                             }
                             // Só abre/fecha o sub-menu se estiver no modo de navegação mobile
                             if (navMenu.classList.contains('nav-open')) {
                                 item.classList.toggle('item-open');
                             }
                         });
                    }
                });
                // --- FIM CORREÇÃO BUG MOBILE ---
            }

            // --- Lógica Dropdown Conta Desktop com Delay ---
            if (accountTrigger && accountDropdown) {
                const showDropdown = () => { clearTimeout(hideAccountTimer); accountDropdown.classList.add('visible'); accountTrigger.classList.add('visible'); };
                const startHideTimer = () => { clearTimeout(hideAccountTimer); hideAccountTimer = setTimeout(() => { accountDropdown.classList.remove('visible'); accountTrigger.classList.remove('visible'); }, 150); };
                accountTrigger.addEventListener('mouseenter', showDropdown);
                accountDropdown.addEventListener('mouseenter', showDropdown);
                accountTrigger.addEventListener('mouseleave', startHideTimer);
                accountDropdown.addEventListener('mouseleave', startHideTimer);
            }

            // --- CORREÇÃO DELAY DESKTOP ---
            const categoryNav = document.querySelector('.header-nav');
            if (categoryNav) {
                const categoryItemsWithChildren = categoryNav.querySelectorAll('ul > li.has-children');
                categoryItemsWithChildren.forEach(item => {
                    const subMenu = item.querySelector('.sub-menu');
                    let hideCategoryTimer; // Timer individual para cada item

                    if (subMenu) {
                        const showCategoryDropdown = () => {
                            clearTimeout(hideCategoryTimer);
                            item.classList.add('visible');
                        };
                        const startCategoryHideTimer = () => {
                            clearTimeout(hideCategoryTimer);
                            hideCategoryTimer = setTimeout(() => {
                                item.classList.remove('visible');
                            }, 150); // Atraso de 150ms para fechar
                        };

                        item.addEventListener('mouseenter', showCategoryDropdown);
                        subMenu.addEventListener('mouseenter', showCategoryDropdown);
                        item.addEventListener('mouseleave', startCategoryHideTimer);
                        subMenu.addEventListener('mouseleave', startCategoryHideTimer);
                    }
                });
            }
            // --- FIM CORREÇÃO DELAY DESKTOP ---

            // --- Script do Modal de Login (Específico da login.php) ---
            const showModalBtn = document.getElementById('show-login-modal');
            const loginModal = document.getElementById('login-modal');
            const closeModalBtn = document.getElementById('close-login-modal');

            if(showModalBtn && loginModal) {
                showModalBtn.addEventListener('click', function() {
                    loginModal.classList.add('modal-open');
                });
            }
            if(closeModalBtn && loginModal) {
                closeModalBtn.addEventListener('click', function() {
                    loginModal.classList.remove('modal-open');
                });
            }
            if(loginModal) { // Fechar clicando fora
                loginModal.addEventListener('click', function(event) {
                    if (event.target === loginModal) {
                        loginModal.classList.remove('modal-open');
                    }
                });
                 // Reabrir se houver erro de login (Lógica do PHP)
                 <?php if (!empty($login_error_modal) && empty($alert_modal_message)): // Só abre se NÃO for um alerta de bloqueio ?>
                     loginModal.classList.add('modal-open');
                 <?php endif; ?>
            }

            // --- NOVO: Lógica do Modal de Alerta (Conta Bloqueada) ---
            const alertModal = document.getElementById('alert-modal');
            const closeAlertBtn = document.getElementById('close-alert-modal');

            <?php if (!empty($alert_modal_message)): ?>
                // Preenche e abre o modal de alerta
                document.getElementById('alert-modal-title').textContent = "<?php echo $alert_modal_title; ?>";
                document.getElementById('alert-modal-message').textContent = "<?php echo $alert_modal_message; ?>";
                if(alertModal) alertModal.classList.add('modal-open');
            <?php endif; ?>

            // Fechar modal de alerta
            if(closeAlertBtn && alertModal) {
                closeAlertBtn.addEventListener('click', function() {
                    alertModal.classList.remove('modal-open');
                });
            }
            if(alertModal) {
                alertModal.addEventListener('click', function(event) {
                    if (event.target === alertModal) {
                        alertModal.classList.remove('modal-open');
                    }
                });
            }
            // --- FIM LÓGICA MODAL ALERTA ---


            // --- Lógica para Esconder/Mostrar Header Top no Scroll ---
            const headerTop = document.querySelector('.header-top');
            let lastScrollTop = 0;
            if (headerTop) {
                window.addEventListener('scroll', function() {
                    let currentScrollTop = window.pageYOffset || document.documentElement.scrollTop;
                    if (currentScrollTop <= 5) {
                        headerTop.classList.remove('header-top-hidden');
                    } else if (currentScrollTop > lastScrollTop) {
                        headerTop.classList.add('header-top-hidden');
                    } else {
                         headerTop.classList.add('header-top-hidden');
                    }
                    lastScrollTop = currentScrollTop <= 0 ? 0 : currentScrollTop;
                }, false);
            }

            // --- LÓGICA GERAL DA SACOLA (Botões do Header) ---
            const cartTriggerBtn = document.getElementById('cart-trigger-btn');
            const cartCloseBtn = document.getElementById('cart-close-btn');
            const cartContinueShopping = document.getElementById('cart-continue-shopping');
            const cartOverlayEl = document.getElementById('cart-overlay');

            if (cartTriggerBtn) { cartTriggerBtn.addEventListener('click', openCart); }
            if (cartCloseBtn) { cartCloseBtn.addEventListener('click', closeCart); }
            if (cartContinueShopping) { cartContinueShopping.addEventListener('click', function(e) { e.preventDefault(); closeCart(); }); }
            if (cartOverlayEl) { cartOverlayEl.addEventListener('click', closeCart); }

            // Adiciona ID ao span de contagem do carrinho no header
            if (cartTriggerBtn) {
                 const cartCountSpan = cartTriggerBtn.querySelector('.text-content span');
                 if (cartCountSpan && !cartCountSpan.id) {
                     cartCountSpan.id = 'cart-item-count';
                 }
            }

            // --- EVENTOS DELEGAÇÃO DA SACOLA (REMOVER/LIMPAR) ---
             document.addEventListener('click', function(e) {
                 // Botão de remover item
                const removeButton = e.target.closest('.cart-item-remove');
                if (removeButton) {
                    e.preventDefault();
                    const id = removeButton.getAttribute('data-id');
                    removeItemFromCart(id);
                }

                // Botão de limpar sacola
                if (e.target.id === 'clear-cart-btn') {
                    e.preventDefault();
                    clearCart();
                }
             });

            // --- LÓGICA FOOTER ACCORDION MOBILE ---
            const footerColumns = document.querySelectorAll('.footer-columns .footer-column');
            footerColumns.forEach(column => {
                if (column.querySelector('.footer-accordion-content')) { return; }
                const title = column.querySelector('h4');
                if (!title) return;
                const contentWrapper = document.createElement('div');
                contentWrapper.className = 'footer-accordion-content';
                const childrenToWrap = Array.from(column.children).filter(child => child !== title);
                if (childrenToWrap.length > 0) {
                    childrenToWrap.forEach(child => contentWrapper.appendChild(child));
                    column.appendChild(contentWrapper);
                    title.addEventListener('click', () => {
                        if (window.innerWidth <= 768) { column.classList.toggle('mobile-open'); }
                    });
                } else { title.style.cursor = 'default'; }
            });

            // Carrega o carrinho quando a página abre
            updateCart();

        }); // Fim do DOMContentLoaded
    </script>

</body>
</html>