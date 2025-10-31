<?php
// cadastro.php
if (session_status() === PHP_SESSION_NONE) {
    session_start(); // <-- DEVE SER A PRIMEIRA LINHA
}
require_once 'config/db.php'; // Conexão com o banco

// --- Funções de Validação de Formato ---

/**
 * Verifica se o CPF tem o formato e dígitos válidos (algoritmo básico).
 * Recebe o CPF limpo (apenas números).
 * @param string $cpf
 * @return bool
 */
function validaCPF($cpf) {
    // Elimina CPFs invalidos conhecidos
    if (strlen($cpf) != 11 || preg_match('/(\d)\1{10}/', $cpf)) {
        return false;
    }
    // Calcula 1º dígito verificador
    for ($t = 9; $t < 11; $t++) {
        for ($d = 0, $c = 0; $c < $t; $c++) {
            $d += $cpf[$c] * (($t + 1) - $c);
        }
        $d = ((10 * $d) % 11) % 10;
        if ($cpf[$c] != $d) {
            return false;
        }
    }
    return true;
}

/**
 * Verifica se a senha atende aos requisitos de segurança.
 * Retorna um array associativo com o status de cada requisito.
 * @param string $senha
 * @return array
 */
function checkPasswordRequirements($senha) {
    return [
        'min_length' => strlen($senha) >= 8,
        'has_uppercase' => preg_match('/[A-Z]/', $senha),
        'has_lowercase' => preg_match('/[a-z]/', $senha),
        'has_number' => preg_match('/\d/', $senha),
        'has_special' => preg_match('/[^a-zA-Z\d\s]/', $senha), // Qualquer caracter não-letra/não-número/não-espaço
    ];
}


$errors = []; // Array para guardar erros de validação
$form_data = $_POST; // Guarda os dados submetidos para repopular

// --- Processamento do Formulário ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // --- Coleta de Dados ---
    $nome = trim($_POST['nome'] ?? '');
    $data_nascimento = trim($_POST['data_nascimento'] ?? '');
    $cpf = trim($_POST['cpf'] ?? '');
    $cpf_numeros = preg_replace('/[^0-9]/', '', $cpf); // Limpa a máscara
    $tel_fixo = trim($_POST['telefone_fixo'] ?? '');
    $tel_celular = trim($_POST['telefone_celular'] ?? '');
    $email = trim(strtolower($_POST['email'] ?? '')); // Salvar email em minúsculas
    $email_confirm = trim(strtolower($_POST['email_confirm'] ?? ''));
    $senha = $_POST['senha'] ?? '';
    $senha_confirm = $_POST['senha_confirm'] ?? '';
    $receber_promocoes = isset($_POST['receber_promocoes']);

    // --- Validação ---
    if (empty($nome)) $errors['nome'] = "Nome Completo é obrigatório.";
    if (empty($data_nascimento)) $errors['data_nascimento'] = "Data de Nascimento é obrigatória.";

    if (empty($cpf)) {
        $errors['cpf'] = "CPF é obrigatório.";
    } elseif (strlen($cpf_numeros) !== 11) {
        $errors['cpf'] = "O CPF deve ter 11 dígitos.";
    } elseif (!validaCPF($cpf_numeros)) {
        $errors['cpf'] = "CPF inválido.";
    }

    if (empty($tel_fixo) && empty($tel_celular)) $errors['telefone'] = "Informe pelo menos um telefone (Fixo ou Celular).";

    if (empty($email)) $errors['email'] = "E-mail é obrigatório.";
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = "Formato de e-mail inválido.";
    if (empty($email_confirm)) $errors['email_confirm'] = "Confirmação de e-mail é obrigatória.";
    elseif ($email !== $email_confirm) $errors['email_match'] = "Os e-mails não coincidem.";

    $password_checks = checkPasswordRequirements($senha); // Pega o array de verificação
    if (empty($senha)) {
        $errors['senha'] = "Senha é obrigatória.";
    } elseif (in_array(false, $password_checks, true)) { // Verifica se algum item no array é 'false'
        $errors['senha'] = "A senha não atende a todos os requisitos de segurança.";
    }

    if (empty($senha_confirm)) $errors['senha_confirm'] = "Confirmação de senha é obrigatória.";
    elseif ($senha !== $senha_confirm) $errors['senha_match'] = "As senhas não coincidem.";

    // --- Validação de Unicidade no Banco ---
    if (empty($errors['email']) && empty($errors['email_match'])) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = :email LIMIT 1");
            $stmt->execute(['email' => $email]);
            if ($stmt->fetch()) {
                $errors['email_exists'] = "Este e-mail já está cadastrado.";
            }
        } catch (PDOException $e) { $errors['db'] = "Erro ao verificar e-mail: " . $e->getMessage(); }
    }
    if (empty($errors['cpf'])) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE cpf = :cpf LIMIT 1");
            $stmt->execute(['cpf' => $cpf_numeros]); // Verifica SÓ os números
            if ($stmt->fetch()) {
                $errors['cpf_exists'] = "Este CPF já está cadastrado.";
            }
        } catch (PDOException $e) { $errors['db'] = "Erro ao verificar CPF: " . $e->getMessage(); }
    }


    // --- Se não houver erros, insere no banco ---
    if (empty($errors)) {
        $hashed_password = password_hash($senha, PASSWORD_DEFAULT);
        $tipo_usuario = 'cliente';

        try {
            $sql = "INSERT INTO usuarios (nome, email, senha, tipo, data_nascimento, cpf, telefone_fixo, telefone_celular, receber_promocoes, criado_em, is_bloqueado)
                    VALUES (:nome, :email, :senha, :tipo, :data_nascimento, :cpf, :tel_fixo, :tel_celular, :receber_promocoes, NOW(), false)"; // Adiciona is_bloqueado = false
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':nome' => $nome,
                ':email' => $email,
                ':senha' => $hashed_password,
                ':tipo' => $tipo_usuario,
                ':data_nascimento' => !empty($data_nascimento) ? $data_nascimento : null,
                ':cpf' => $cpf_numeros,
                ':tel_fixo' => !empty($tel_fixo) ? $tel_fixo : null,
                ':tel_celular' => !empty($tel_celular) ? $tel_celular : null,
                ':receber_promocoes' => $receber_promocoes
            ]);

            // Sucesso! Redireciona para o login com mensagem
            $_SESSION['success_message'] = "Cadastro realizado com sucesso! Faça seu login.";
            header("Location: login.php");
            exit;

        } catch (PDOException $e) {
             if ($e->getCode() == '23505' || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                 if (strpos($e->getMessage(), 'email') !== false) {
                     $errors['email_exists'] = "Este e-mail já está cadastrado (erro DB).";
                 } elseif (strpos($e->getMessage(), 'cpf') !== false) {
                     $errors['cpf_exists'] = "Este CPF já está cadastrado (erro DB).";
                 } else {
                     $errors['db'] = "Erro ao cadastrar (dado duplicado): Verifique E-mail ou CPF.";
                 }
             } else {
                 $errors['db'] = "Erro ao realizar cadastro. Tente novamente. Detalhe: " . $e->getMessage();
             }
        }
    }
}

// Verifica o status inicial da senha para repopular os requisitos visuais
$password_checks_initial = checkPasswordRequirements($_POST['senha'] ?? '');
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro de Cliente</title>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>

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
        body.cadastro-page { background-color: #fff; }
        .cadastro-content { flex-grow: 1; padding: 40px 0; background-color: #fff; }
        .cadastro-wrapper { max-width: 700px; margin: 0 auto; background-color: #fff; padding: 30px 40px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); border: 1px solid var(--border-color-light); }
        .tipo-pessoa-tabs { display: flex; justify-content: center; margin-bottom: 30px; }
        .tipo-pessoa-tabs button { padding: 10px 20px; border: 1px solid var(--border-color-medium); background-color: #eee; color: var(--text-color-medium); cursor: pointer; font-size: 1em; margin: 0; border-radius: 20px; transition: background-color 0.2s ease, color 0.2s ease; }
        .tipo-pessoa-tabs button.active { background-color: #555; color: #fff; border-color: #555; }
        .tipo-pessoa-tabs button:not(.active):hover { background-color: #ddd; }
        .tipo-pessoa-tabs button:disabled { cursor: not-allowed; opacity: 0.6; }
        .cadastro-wrapper h2 { font-size: 1.4em; color: var(--text-color-dark); margin-bottom: 10px; text-align: left; font-weight: bold; }
        .obrigatorio-info { font-size: 0.8em; color: var(--text-color-light); margin-bottom: 25px; text-align: left; }
        .obrigatorio-info span { color: var(--error-color); }
        .telefone-info { font-size: 0.9em; color: var(--text-color-medium); margin-top: 25px; margin-bottom: 10px; text-align: left; font-weight: bold; border-top: 1px solid var(--border-color-light); padding-top: 20px; }
        .form-group { margin-bottom: 18px; text-align: left; position: relative; }
        .form-group label { display: block; margin-bottom: 6px; font-weight: bold; font-size: 0.9em; color: var(--text-color-dark); }
        .form-group label span { color: var(--error-color); }
        .form-group input[type="text"], .form-group input[type="date"], .form-group input[type="email"], .form-group input[type="password"], .form-group input[type="tel"] { width: 100%; padding: 10px 12px; border: 1px solid var(--border-color-medium); border-radius: 4px; box-sizing: border-box; font-size: 1em; }
        .form-group input:focus { border-color: var(--green-accent); box-shadow: 0 0 0 2px rgba(154, 215, 0, 0.2); outline: none; }
        .form-group .hint { font-size: 0.8em; color: #888; margin-top: 4px; }
        .form-group-checkbox { display: flex; align-items: center; margin: 25px 0; }
        .form-group-checkbox input[type="checkbox"] { margin-right: 10px; width: auto; height: auto; accent-color: var(--green-accent); }
        .form-group-checkbox label { margin-bottom: 0; font-weight: normal; color: var(--text-color-medium); font-size: 0.9em; }
        .submit-button-wrapper { text-align: right; margin-top: 30px; }
        .btn-avancar { padding: 12px 30px; background-color: var(--green-accent); color: #fff; border: none; border-radius: 25px; font-size: 1em; font-weight: bold; transition: background-color 0.2s ease; }
        .btn-avancar:hover { background-color: #8cc600; }
        .error-message { color: var(--error-color); font-size: 0.8em; margin-top: 4px; display: block; }
        input.error-border { border-color: var(--error-color) !important; }
        .general-error { color: var(--error-color); font-weight: bold; text-align: center; margin-bottom: 15px; }

        .form-group input[type="date"] { position: relative; background-color: #fff; color: var(--text-color-dark); -webkit-appearance: none; -moz-appearance: none; appearance: none; background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="%23555555" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-calendar"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>'); background-repeat: no-repeat; background-position: right 12px center; background-size: 20px 20px; padding-right: 40px; }
        .form-group input[type="date"]::-webkit-calendar-picker-indicator { position: absolute; top: 0; left: 0; right: 0; bottom: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
        .form-group input[type="date"]::-webkit-datetime-edit-text,
        .form-group input[type="date"]::-webkit-datetime-edit-month-field,
        .form-group input[type="date"]::-webkit-datetime-edit-day-field,
        .form-group input[type="date"]::-webkit-datetime-edit-year-field { color: #999; }
        .form-group input[type="date"]:not(:valid) { color: #999; }
        .form-group input[type="date"]:valid { color: var(--text-color-dark); }

        .password-requirements { list-style: none; padding: 10px; margin: 10px 0 0 0; font-size: 0.85em; text-align: left; background-color: #f9f9f9; border: 1px solid var(--border-color-light); border-radius: 4px; display: none; grid-template-columns: 1fr 1fr; gap: 5px 15px; }
        .password-requirements li { margin-bottom: 5px; display: flex; align-items: center; transition: color 0.2s ease; }
         .password-requirements li:last-child { margin-bottom: 0; }
        .validation-icon { width: 16px; height: 16px; margin-right: 8px; display: inline-flex; align-items: center; justify-content: center; font-weight: bold; border-radius: 50%; color: white; flex-shrink: 0; font-size: 11px; line-height: 16px; }
        .status-invalid { color: var(--error-color); }
        .status-invalid .validation-icon { background-color: var(--error-color); content: '×'; }
        .status-valid { color: var(--success-color); text-decoration: line-through; }
        .status-valid .validation-icon { background-color: var(--success-color); content: '✓'; }
        .status-default { color: #888; }
        .status-default .validation-icon { background-color: #aaa; }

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

        /* --- CSS SOCIAL ICONS DESKTOP --- */
        .social-icons { text-align: left; }
        .social-icons a { display: inline-flex; align-items: center; justify-content: center; margin-right: 10px; color: #555; width: 32px; height: 32px; background-color: transparent; border-radius: 0; transition: color 0.2s ease; }
        .social-icons a:hover { color: var(--green-accent); }
        .social-icons a svg { width: 100%; height: 100%; fill: currentColor; }
        .social-icons img { display: none; }
        .footer-credits { border-top: 1px solid var(--border-color-medium); padding-top: 20px; margin-top: 30px; font-size: 0.75em; color: #888; text-align: center; }
        .footer-credits p strong { color: var(--text-color-medium); }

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
        .cart-body { flex-grow: 1; overflow-y: auto; padding: 20px; }
        .cart-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; color: var(--text-color-light); padding: 20px 0; }
        .cart-empty svg { width: 60px; height: 60px; stroke: var(--border-color-medium); fill: none; stroke-width: 1.5; }
        .cart-empty p { font-size: 1.1em; font-weight: bold; color: var(--text-color-medium); margin-top: 15px; }
        .cart-footer { flex-shrink: 0; border-top: 1px solid var(--border-color-light); padding: 20px; background-color: #f9f9f9; }
        .cart-footer-info { font-size: 0.8em; color: var(--text-color-light); border-bottom: 1px dashed var(--border-color-medium); padding-bottom: 15px; margin-bottom: 15px; }
        .cart-footer-info p { margin: 5px 0; }
        .cart-footer-actions { display: flex; flex-direction: column; gap: 15px; }
        .cart-continue-btn { text-align: center; color: var(--text-color-medium); font-size: 0.9em; font-weight: bold; }
        .cart-continue-btn:hover { color: var(--text-color-dark); }
        .cart-checkout-btn { width: 100%; text-align: center; padding: 15px; font-size: 1em; border-radius: 5px; background-color: var(--green-accent); color: white; }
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
        .alert-modal-body { text-align: center; }
        .alert-modal-body .icon { width: 50px; height: 50px; margin: 0 auto 20px auto; border-radius: 50%; background-color: var(--error-color); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 2em; font-weight: bold; line-height: 1; }
         .alert-modal-body .modal-title { font-size: 1.5em; color: var(--text-color-dark); margin-bottom: 10px; }
        .alert-modal-body p { font-size: 1em; color: var(--text-color-medium); line-height: 1.6; margin-bottom: 25px; }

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
            .cadastro-wrapper { padding: 20px; } .tipo-pessoa-tabs button { padding: 8px 15px; font-size: 0.9em; }
            .password-requirements { grid-template-columns: 1fr; } /* Coluna única no mobile */
        } /* Fim da @media query */

    </style>
</head>
<body class="cadastro-page">

    <div class="sticky-header-wrapper">
        <?php include 'templates/header.php'; ?>
    </div>

    <main class="cadastro-content">
        <div class="cadastro-wrapper">

             <div class="tipo-pessoa-tabs">
                 <button type="button" class="active" id="btn-pf">Pessoa Física</button>
                 </div>

             <form action="cadastro.php" method="POST" id="form-pf" novalidate>
                 <h2>Dados Pessoais</h2>
                 <p class="obrigatorio-info">Campos marcados com <span>*</span> são de preenchimento obrigatório</p>

                 <?php if(isset($errors['db'])): ?><p class="general-error"><?php echo $errors['db']; ?></p><?php endif; ?>

                 <div class="form-group">
                     <label for="nome"><span>*</span>Nome Completo:</label>
                     <input type="text" id="nome" name="nome" value="<?php echo htmlspecialchars($form_data['nome'] ?? ''); ?>" required class="<?php echo isset($errors['nome']) ? 'error-border' : ''; ?>">
                     <?php if(isset($errors['nome'])): ?><span class="error-message"><?php echo $errors['nome']; ?></span><?php endif; ?>
                 </div>

                 <div class="form-group">
                     <label for="data_nascimento"><span>*</span>Data Nascimento:</label>
                     <input type="date" id="data_nascimento" name="data_nascimento" value="<?php echo htmlspecialchars($form_data['data_nascimento'] ?? ''); ?>" required class="<?php echo isset($errors['data_nascimento']) ? 'error-border' : ''; ?>">
                     <?php if(isset($errors['data_nascimento'])): ?><span class="error-message"><?php echo $errors['data_nascimento']; ?></span><?php endif; ?>
                 </div>

                 <div class="form-group">
                     <label for="cpf"><span>*</span>CPF:</label>
                     <input type="text" id="cpf" name="cpf" placeholder="000.000.000-00" value="<?php echo htmlspecialchars($form_data['cpf'] ?? ''); ?>" required class="<?php echo (isset($errors['cpf']) || isset($errors['cpf_exists'])) ? 'error-border' : ''; ?>">
                     <?php if(isset($errors['cpf'])): ?><span class="error-message"><?php echo $errors['cpf']; ?></span><?php endif; ?>
                     <?php if(isset($errors['cpf_exists'])): ?><span class="error-message"><?php echo $errors['cpf_exists']; ?></span><?php endif; ?>
                 </div>

                 <p class="telefone-info">Ao menos um telefone deve ser informado:</p>
                 <?php if(isset($errors['telefone'])): ?><span class="error-message" style="display:block; text-align:left; margin-bottom: 10px;"><?php echo $errors['telefone']; ?></span><?php endif; ?>

                 <div class="form-group">
                     <label for="telefone_fixo">Telefone Fixo ou Comercial:</label>
                     <input type="tel" id="telefone_fixo" name="telefone_fixo" placeholder="(##) ####-####" value="<?php echo htmlspecialchars($form_data['telefone_fixo'] ?? ''); ?>">
                     <span class="hint"></span>
                 </div>

                 <div class="form-group">
                     <label for="telefone_celular">Telefone Celular:</label>
                     <input type="tel" id="telefone_celular" name="telefone_celular" placeholder="(##) 9####-####" value="<?php echo htmlspecialchars($form_data['telefone_celular'] ?? ''); ?>">
                      <span class="hint"></span>
                 </div>

                 <div class="form-group">
                     <label for="email"><span>*</span>E-mail:</label>
                     <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($form_data['email'] ?? ''); ?>" required class="<?php echo (isset($errors['email']) || isset($errors['email_exists'])) ? 'error-border' : ''; ?>">
                      <?php if(isset($errors['email'])): ?><span class="error-message"><?php echo $errors['email']; ?></span><?php endif; ?>
                         <?php if(isset($errors['email_exists'])): ?><span class="error-message"><?php echo $errors['email_exists']; ?></span><?php endif; ?>
                 </div>

                 <div class="form-group">
                     <label for="email_confirm"><span>*</span>Digite novamente:</label>
                     <input type="email" id="email_confirm" name="email_confirm" value="<?php echo htmlspecialchars($form_data['email_confirm'] ?? ''); ?>" required class="<?php echo (isset($errors['email_confirm']) || isset($errors['email_match'])) ? 'error-border' : ''; ?>">
                      <?php if(isset($errors['email_confirm'])): ?><span class="error-message"><?php echo $errors['email_confirm']; ?></span><?php endif; ?>
                      <?php if(isset($errors['email_match'])): ?><span class="error-message"><?php echo $errors['email_match']; ?></span><?php endif; ?>
                 </div>

                 <div class="form-group-checkbox">
                     <input type="checkbox" id="receber_promocoes" name="receber_promocoes" value="1" <?php echo (isset($form_data['receber_promocoes']) || !$_POST) ? 'checked' : ''; ?>>
                     <label for="receber_promocoes">Desejo receber e-mails promocionais</label>
                 </div>

                 <div class="form-group">
                     <label for="senha"><span>*</span>Crie sua Senha de acesso:</label>
                     <input type="password" id="senha" name="senha" required class="<?php echo isset($errors['senha']) ? 'error-border' : ''; ?>">
                     <?php if(isset($errors['senha'])): ?><span class="error-message"><?php echo $errors['senha']; ?></span><?php endif; ?>

                     <ul class="password-requirements" id="password-feedback">
                          <li id="req-length" class="<?php echo $password_checks_initial['min_length'] ? 'status-valid' : 'status-invalid'; ?>">
                              <span class="validation-icon"><?php echo $password_checks_initial['min_length'] ? '✓' : '×'; ?></span> Mínimo de 8 caracteres
                          </li>
                          <li id="req-upper" class="<?php echo $password_checks_initial['has_uppercase'] ? 'status-valid' : 'status-invalid'; ?>">
                              <span class="validation-icon"><?php echo $password_checks_initial['has_uppercase'] ? '✓' : '×'; ?></span> Pelo menos 1 letra maiúscula (A-Z)
                          </li>
                          <li id="req-lower" class="<?php echo $password_checks_initial['has_lowercase'] ? 'status-valid' : 'status-invalid'; ?>">
                              <span class="validation-icon"><?php echo $password_checks_initial['has_lowercase'] ? '✓' : '×'; ?></span> Pelo menos 1 letra minúscula (a-z)
                          </li>
                          <li id="req-number" class="<?php echo $password_checks_initial['has_number'] ? 'status-valid' : 'status-invalid'; ?>">
                              <span class="validation-icon"><?php echo $password_checks_initial['has_number'] ? '✓' : '×'; ?></span> Pelo menos 1 número (0-9)
                          </li>
                          <li id="req-special" class="<?php echo $password_checks_initial['has_special'] ? 'status-valid' : 'status-invalid'; ?>">
                              <span class="validation-icon"><?php echo $password_checks_initial['has_special'] ? '✓' : '×'; ?></span> Pelo menos 1 caracter especial
                          </li>
                     </ul>
                 </div>

                 <div class="form-group">
                     <label for="senha_confirm"><span>*</span>Digite novamente:</label>
                     <input type="password" id="senha_confirm" name="senha_confirm" required class="<?php echo (isset($errors['senha_confirm']) || isset($errors['senha_match'])) ? 'error-border' : ''; ?>">
                     <?php if(isset($errors['senha_confirm'])): ?><span class="error-message"><?php echo $errors['senha_confirm']; ?></span><?php endif; ?>
                     <?php if(isset($errors['senha_match'])): ?><span class="error-message"><?php echo $errors['senha_match']; ?></span><?php endif; ?>
                 </div>

                 <div class="submit-button-wrapper">
                      <button type="submit" class="btn-avancar">AVANÇAR</button>
                 </div>
             </form>

        </div>
    </main>

    <?php include 'templates/footer.php'; ?>

    <div class="modal-overlay" id="login-modal">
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


        // Função JS para verificar os requisitos da senha
        function checkPasswordRequirementsJS(password) {
            return {
                min_length: password.length >= 8,
                has_uppercase: /[A-Z]/.test(password),
                has_lowercase: /[a-z]/.test(password),
                has_number: /\d/.test(password),
                has_special: /[^a-zA-Z\d\s]/.test(password),
            };
        }

        // Função para ATUALIZAR o feedback visual
        function updatePasswordFeedback() {
            const passwordInput = document.getElementById('senha');
            const password = passwordInput.value;
            const checks = checkPasswordRequirementsJS(password);

            const requirements = [
                { id: 'req-length', check: checks.min_length, icon: '✓', text: 'Mínimo de 8 caracteres' },
                { id: 'req-upper', check: checks.has_uppercase, icon: '✓', text: 'Pelo menos 1 letra maiúscula (A-Z)' },
                { id: 'req-lower', check: checks.has_lowercase, icon: '✓', text: 'Pelo menos 1 letra minúscula (a-z)' },
                { id: 'req-number', check: checks.has_number, icon: '✓', text: 'Pelo menos 1 número (0-9)' },
                { id: 'req-special', check: checks.has_special, icon: '✓', text: 'Pelo menos 1 caracter especial' }
            ];

            const isTyping = password.length > 0;
            const feedbackList = document.getElementById('password-feedback');

            // Se o PHP indicou um erro de senha, mostra a caixa imediatamente
            <?php if (isset($errors['senha'])): ?>
                if (feedbackList) feedbackList.style.display = 'grid';
            <?php endif; ?>

            requirements.forEach(req => {
                const li = document.getElementById(req.id);
                if (li) {
                    const icon = li.querySelector('.validation-icon');
                    li.classList.remove('status-default', 'status-valid', 'status-invalid');

                    if (!isTyping && !<?php echo isset($errors['senha']) ? 'true' : 'false'; ?>) {
                        li.classList.add('status-default');
                        icon.textContent = ''; // Limpa ícone
                    } else if (req.check) {
                        li.classList.add('status-valid');
                        icon.textContent = '✓';
                    } else {
                        li.classList.add('status-invalid');
                        icon.textContent = '×';
                    }
                }
            });

            // Esconde a mensagem de erro PHP ao começar a digitar
            const errorMsg = passwordInput.parentNode.querySelector('.error-message');
            if (errorMsg && isTyping) {
                errorMsg.style.display = 'none';
                passwordInput.classList.remove('error-border');
            }
        }


        document.addEventListener('DOMContentLoaded', function() {
            const hamburgerBtn = document.getElementById('hamburger-btn');
            const closeBtn = document.getElementById('close-btn');
            const navMenu = document.getElementById('nav-menu');
            const accountTrigger = document.getElementById('minha-conta');
            const accountDropdown = document.getElementById('account-dropdown-content');
            let hideAccountTimer;
            const headerTop = document.querySelector('.header-top');
            let lastScrollTop = 0;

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

                 // --- CORREÇÃO BUG MOBILE (Igual da index.php) ---
                 const menuItemsWithChildrenMobile = navMenu.querySelectorAll('.has-children');
                 menuItemsWithChildrenMobile.forEach(function(item) {
                      const mainLink = item.querySelector('a:first-child');
                      if(mainLink){
                           mainLink.addEventListener('click', function(event) {
                               if (window.innerWidth <= 768 && item.classList.contains('has-children')) {
                                   event.preventDefault();
                               }
                               if (navMenu.classList.contains('nav-open')) {
                                   item.classList.toggle('item-open');
                               }
                           });
                      }
                 });
                 // --- FIM CORREÇÃO ---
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

            // --- CORREÇÃO DELAY DESKTOP (Igual da index.php) ---
            const categoryNav = document.querySelector('.header-nav');
            if (categoryNav) {
                const categoryItemsWithChildren = categoryNav.querySelectorAll('ul > li.has-children');
                categoryItemsWithChildren.forEach(item => {
                    const subMenu = item.querySelector('.sub-menu');
                    let hideCategoryTimer;

                    if (subMenu) {
                        const showCategoryDropdown = () => {
                            clearTimeout(hideCategoryTimer);
                            item.classList.add('visible');
                        };
                        const startCategoryHideTimer = () => {
                            clearTimeout(hideCategoryTimer);
                            hideCategoryTimer = setTimeout(() => {
                                item.classList.remove('visible');
                            }, 150); // Atraso de 150ms
                        };

                        item.addEventListener('mouseenter', showCategoryDropdown);
                        subMenu.addEventListener('mouseenter', showCategoryDropdown);
                        item.addEventListener('mouseleave', startCategoryHideTimer);
                        subMenu.addEventListener('mouseleave', startCategoryHideTimer);
                    }
                });
            }
            // --- FIM CORREÇÃO ---

            // --- Script do Modal de Login (do Header) ---
            const showModalBtnHeader = document.getElementById('show-login-modal');
            const loginModalHeader = document.getElementById('login-modal');
            const closeModalBtnHeader = document.getElementById('close-login-modal');
            if(showModalBtnHeader && loginModalHeader) { showModalBtnHeader.addEventListener('click', function() { loginModalHeader.classList.add('modal-open'); }); }
            if(closeModalBtnHeader && loginModalHeader) { closeModalBtnHeader.addEventListener('click', function() { loginModalHeader.classList.remove('modal-open'); }); }
            if(loginModalHeader) { loginModalHeader.addEventListener('click', function(event) { if (event.target === loginModalHeader) { loginModalHeader.classList.remove('modal-open'); } }); }

            // --- Lógica para Esconder/Mostrar Header Top no Scroll ---
             if (headerTop) {
                 window.addEventListener('scroll', function() {
                     let currentScrollTop = window.pageYOffset || document.documentElement.scrollTop;
                     if (currentScrollTop <= 5) { headerTop.classList.remove('header-top-hidden');
                     } else if (currentScrollTop > lastScrollTop) { headerTop.classList.add('header-top-hidden');
                     } else { headerTop.classList.add('header-top-hidden'); }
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

            // --- LÓGICA DE VALIDAÇÃO DE SENHA EM TEMPO REAL ---
            const passwordInput = document.getElementById('senha');
            const requisitosDiv = document.getElementById('password-feedback');
            if (passwordInput && requisitosDiv) {
                // Aplica o feedback inicial (se houver dados de POST com erro)
                <?php if (!empty($errors['senha']) || !empty($_POST['senha'])): ?>
                    requisitosDiv.style.display = 'grid';
                    updatePasswordFeedback();
                <?php endif; ?>
                // Monitora o foco para MOSTRAR
                passwordInput.addEventListener('focus', () => {
                    requisitosDiv.style.display = 'grid';
                    updatePasswordFeedback(); // Atualiza ao focar
                });
                // Monitora a digitação
                passwordInput.addEventListener('input', updatePasswordFeedback);
                // Opcional: Esconder ao perder o foco (blur)
                passwordInput.addEventListener('blur', () => {
                    <?php if (empty($errors['senha'])): ?>
                        if (passwordInput.value.length === 0) { // Só esconde se estiver vazio
                             requisitosDiv.style.display = 'none';
                        }
                    <?php endif; ?>
                });
            }

            // Carrega o carrinho quando a página abre
            updateCart();

        }); // Fim do DOMContentLoaded

        // --- Aplicação das Máscaras (JQuery Mask) ---
        $(document).ready(function(){
            $('#cpf').mask('000.000.000-00');
            $('#telefone_fixo').mask('(00) 0000-0000');
             var maskBehavior = function (val) {
               return val.replace(/\D/g, '').length === 11 ? '(00) 00000-0000' : '(00) 0000-00009';
             },
             options = {
               onKeyPress: function(val, e, field, options) {
                   field.mask(maskBehavior.apply({}, arguments), options);
                 }
             };
             $('#telefone_celular').mask(maskBehavior, options);

             // Owl Carousel (se houver, ex: no header/footer)
             const owlCarousel = $(".owl-carousel");
             if (owlCarousel.length && owlCarousel.find('.item').length > 0) {
                 if (owlCarousel.find('.item').length > 1) {
                     owlCarousel.owlCarousel({ items: 1, loop: true, autoplay: true, autoplayTimeout: 5000, autoplayHoverPause: true, dots: true, nav: false });
                 } else {
                     owlCarousel.owlCarousel({ items: 1, loop: false, autoplay: false, dots: false, nav: false });
                 }
             }
        });
    </script>

</body>
</html>