<?php
// admin_panel/admin_login.php
session_start();

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: index.php');
    exit;
}

define('ADMIN_USERNAME', 'admin');
define('ADMIN_PASSWORD', 'admin123');

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];

    if ($username === ADMIN_USERNAME && $password === ADMIN_PASSWORD) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_username'] = $username;
        header('Location: index.php');
        exit;
    } else {
        $error_message = 'Usuário ou senha inválidos.';
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Painel Admin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">


<style>
        /* ==========================================================
           1. ESTILOS BASE (APLICADOS A TODAS AS TELAS)
           ========================================================== */
        :root {
            --primary-color: #4a69bd;
            --secondary-color: #6a89cc;
            --text-color: #f9fafb;
            --light-text-color: #9ca3af;
            --border-color: rgba(255, 255, 255, 0.1);
            --background-color-fallback: #111827;
            --glass-background: rgba(31, 41, 55, 0.85);
            --border-radius: 8px;
            --box-shadow: 0 4px 25px rgba(0, 0, 0, 0.7);
            --error-color: #e74c3c;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', sans-serif;
            color: var(--text-color);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            overflow: hidden;
            background-color: var(--background-color-fallback);
        }

        /* Container de Imagem de Fundo (Blur) */
        .background-image-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 1;

            background-image: url('assets/images/fundo-e-commerce.png');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;

            filter: blur(5px);
            -webkit-filter: blur(5px);
            transform: scale(1.02);
        }

        /* Overlay para escurecer */
        .background-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.4);
            z-index: 2;
        }

        /* Modal de Login (Nítido) */
        .login-container {
            background: var(--glass-background);
            padding: 2.5rem 3rem;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            border: 1px solid var(--border-color);
            z-index: 10;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            width: 100%;
            max-width: 400px;
            animation: fadeIn 0.6s ease-out;
            position: relative;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: scale(0.95); }
            to { opacity: 1; transform: scale(1); }
        }

        .login-container h2 {
            text-align: center;
            margin-bottom: 2rem;
            color: var(--primary-color);
            font-weight: 700;
            font-size: 1.8rem;
        }

        .form-group { margin-bottom: 1.5rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 500; color: var(--light-text-color); }
        .form-group input {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius);
            background-color: rgba(0, 0, 0, 0.3);
            color: var(--text-color);
            box-sizing: border-box;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .form-group input:focus { border-color: var(--primary-color); box-shadow: 0 0 8px rgba(74, 105, 189, 0.5); outline: none; }

        .login-container button {
            width: 100%;
            padding: 0.75rem;
            background-color: var(--primary-color);
            color: white;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-size: 1.1rem;
            font-weight: 600;
            transition: background-color 0.3s ease, transform 0.1s ease;
        }

        .login-container button:hover { background-color: var(--secondary-color); transform: translateY(-2px); }

        .error-message {
            color: var(--error-color);
            text-align: center;
            margin-top: 1.25rem;
            padding: 0.75rem;
            background-color: rgba(231, 76, 60, 0.2);
            border-radius: var(--border-radius);
            font-weight: 500;
        }

        /* ==========================================================
           2. MEDIA QUERIES (OTIMIZAÇÕES ESPECÍFICAS)
           ========================================================== */

        /* ----------------------------------------------------------
           4K (3840px e acima) - Escala para telas grandes
           ---------------------------------------------------------- */
        @media (min-width: 2560px) {
            .login-container {
                max-width: 550px; /* Aumenta o tamanho do modal */
                padding: 3.5rem 4.5rem;
                border-radius: 12px;
            }
            .login-container h2 {
                font-size: 2.2rem;
            }
            .form-group label {
                font-size: 1.1rem;
            }
            .form-group input, .login-container button {
                padding: 1rem;
                font-size: 1.2rem;
            }
            /* A imagem de fundo já se adapta bem com 'background-size: cover' */
            .background-image-container {
                 filter: blur(7px); /* Desfoque um pouco mais forte para grandes telas */
            }
        }

        /* ----------------------------------------------------------
           LAPTOP L (1440px)
           ---------------------------------------------------------- */
        @media (max-width: 1440px) {
            /* Mantém o padrão */
        }

        /* ----------------------------------------------------------
           LAPTOP (1024px)
           ---------------------------------------------------------- */
        @media (max-width: 1024px) {
            .login-container {
                max-width: 380px;
                padding: 2rem;
            }
            .login-container h2 {
                font-size: 1.6rem;
            }
        }

        /* ----------------------------------------------------------
           TABLET (768px) / MOBILE L
           ---------------------------------------------------------- */
        @media (max-width: 768px) {
            .background-image-container {
                /* Mantém o desfoque, mas centraliza o foco móvel */
                background-position: 50% 50%;
            }
            .login-container {
                max-width: 340px;
                padding: 2rem 1.5rem;
            }
            .login-container h2 {
                font-size: 1.5rem;
            }
            .form-group label {
                font-size: 0.9rem;
            }
            .form-group input, .login-container button {
                padding: 0.7rem;
                font-size: 1rem;
            }
        }

        /* ----------------------------------------------------------
           MOBILE L (425px)
           ---------------------------------------------------------- */
        @media (max-width: 425px) {
            .login-container {
                max-width: 90%; /* Ocupa 90% da largura na vertical */
                margin: 0 1rem;
                padding: 1.5rem;
            }
            .login-container h2 {
                font-size: 1.4rem;
            }
            .error-message {
                font-size: 0.9rem;
            }
        }

        /* ----------------------------------------------------------
           MOBILE M (375px)
           ---------------------------------------------------------- */
        @media (max-width: 375px) {
            .login-container {
                padding: 1.2rem;
            }
            .login-container h2 {
                font-size: 1.3rem;
            }
        }

        /* ----------------------------------------------------------
           MOBILE S (320px)
           ---------------------------------------------------------- */
        @media (max-width: 320px) {
            .login-container {
                max-width: 95%;
                padding: 1rem;
            }
            .login-container button {
                font-size: 0.95rem;
                padding: 0.6rem;
            }
        }
    </style>
</head>
<body>

    <div class="background-image-container"></div>

    <div class="background-overlay"></div>

    <div class="login-container">
        <h2>Entrar no Painel Admin</h2>
        <form action="admin_login.php" method="POST">
            <div class="form-group">
                <label for="username">Usuário:</label>
                <input type="text" id="username" name="username" required
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label for="password">Senha:</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit">Acessar Painel</button>
        </form>
        <?php if (!empty($error_message)): ?>
            <p class="error-message"><?php echo $error_message; ?></p>
        <?php endif; ?>
    </div>

</body>
</html>