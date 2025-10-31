<?php
// admin_panel/envios.php
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

require_once '../config/db.php'; // Conexão com o DB

// --- INCLUSÃO DO AUTOLOADER DO COMPOSER ---
$autoloadPath = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($autoloadPath)) {
    die("Erro: Autoload do Composer não encontrado em '$autoloadPath'. Execute 'composer install' na raiz do projeto.");
}
require_once $autoloadPath;

// --- NAMESPACE DA NOVA BIBLIOTECA (REMOVIDO, POIS USAMOS cURL NATIVO) ---

$message = '';
$message_type = ''; // success, error, info, warning

// --- FUNÇÃO CHAVE: OBTÉM O ACCESS TOKEN DO MELHOR ENVIO (OAuth2) ---
/**
 * Obtém o Access Token da API Melhor Envio usando o Client ID e Client Secret.
 * O Token é necessário para todas as requisições de API subsequentes.
 * @param string $client_id
 * @param string $client_secret
 * @return string|null O Access Token ou null em caso de falha.
 */
function getMelhorEnvioAccessToken($client_id, $client_secret) {
    // URL do endpoint de autenticação (usando Sandbox)
    $url_token = 'https://sandbox.melhorenvio.com.br/oauth/token';
    // Para PRODUÇÃO, mude para: 'https://api.melhorenvio.com.br/oauth/token';

    $data = [
        'grant_type' => 'client_credentials',
        'client_id' => $client_id,
        // O Client Secret é usado para obter o Access Token
        'client_secret' => $client_secret,
    ];

    $ch = curl_init($url_token);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

    // Headers necessários para o OAuth2
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Accept: application/json',
        'Content-Type: application/json',
        'User-Agent: E-commerce-Jota (suporte@e-commerce-jota.com.br)' // Obrigatório
    ]);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($curl_error) {
        error_log("Erro cURL na autenticação ME: " . $curl_error);
        return null;
    }

    $token_data = json_decode($response, true);

    if ($http_code != 200 || !isset($token_data['access_token'])) {
        $error_message = $token_data['message'] ?? ($token_data['error'] ?? 'Falha desconhecida');
        error_log("Erro {$http_code} ao obter Access Token ME: " . print_r($token_data, true));
        return null;
    }

    // Retorna o token de acesso (Bearer Token)
    return $token_data['access_token'];
}
// --- FIM DA FUNÇÃO CHAVE ---


// --- INICIALIZAÇÃO DE VARIÁVEIS ---
$edit_envio = null;
$is_editing_envio = false;
$config_valores = [
    'cep_origem' => '',
    // NOVAS CHAVES para o Melhor Envio
    'melhorenvio_client_id' => '',
    'melhorenvio_client_secret' => '',
    // NOVO: Chave para o simulador de frete no produto
    'exibir_calculador_frete_produto' => 'false' // Valor padrão
];

// --- FUNÇÃO AUXILIAR PARA UPSERT EM config_api E config_site ---
/**
 * Realiza um UPSERT (INSERT OR UPDATE) simplificado em config_api ou public.config_site.
 */
$upsert_config = function(PDO $pdo, string $table, string $chave, string $valor, string $descricao, ?string $tipo_input = null) {
    $sql = "";
    $params = [':chave' => $chave, ':valor' => $valor];

    if ($table === 'config_api') {
         // Não é estritamente necessário passar a descrição se ela não for alterada
         $sql = "INSERT INTO config_api (chave, valor, descricao, atualizado_em)
                 VALUES (:chave, :valor, :descricao, NOW())
                 ON CONFLICT (chave) DO UPDATE SET valor = EXCLUDED.valor, atualizado_em = NOW()";
         $params[':descricao'] = $descricao;
    } elseif ($table === 'public.config_site') {
         // O tipo_input é necessário para a primeira inserção
         $sql = "INSERT INTO public.config_site (chave, valor, descricao, tipo_input)
                 VALUES (:chave, :valor, :descricao, :tipo_input)
                 ON CONFLICT (chave) DO UPDATE SET valor = EXCLUDED.valor, descricao = EXCLUDED.descricao, tipo_input = EXCLUDED.tipo_input";
         $params[':descricao'] = $descricao;
         $params[':tipo_input'] = $tipo_input;
    } else {
        throw new Exception("Tabela desconhecida: " . $table);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
};
// --- FIM DA FUNÇÃO AUXILIAR ---


// ==========================================================
// LÓGICA PARA SALVAR CONFIGURAÇÕES DE API (CEP E CREDENCIAIS ME)
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salvar_config_melhorenvio'])) {
    $novo_cep = preg_replace('/[^0-9]/', '', $_POST['cep_origem_valor'] ?? '');
    $novo_client_id = trim($_POST['melhorenvio_client_id'] ?? '');
    $novo_client_secret = trim($_POST['melhorenvio_client_secret'] ?? '');

    if (strlen($novo_cep) !== 8) {
        $message = "Erro: O CEP de Origem deve conter 8 dígitos numéricos.";
        $message_type = "error";
    // Nota: O Client Secret é checado apenas se estiver sendo alterado. O Client ID deve ser sempre exigido.
    } elseif (empty($novo_client_id)) {
         $message = "Erro: Client ID é obrigatório para a API do Melhor Envio.";
         $message_type = "error";
    } else {
        try {
            $pdo->beginTransaction();

            // 1. Salvar CEP (config_api - UPSERT)
            $upsert_config($pdo, 'config_api', 'cep_origem', $novo_cep, 'CEP de Origem para Cálculo de Frete');

            // 2. Salvar Client ID (config_api - UPSERT)
            $upsert_config($pdo, 'config_api', 'melhorenvio_client_id', $novo_client_id, 'Client ID da API Melhor Envio');

            // 3. Salvar Client Secret (config_api - UPSERT - APENAS SE UMA NOVA FOI DIGITADA)
            if (!empty($novo_client_secret)) {
                $upsert_config($pdo, 'config_api', 'melhorenvio_client_secret', $novo_client_secret, 'Client Secret da API Melhor Envio');
            }

            // Opcional: Remover chaves antigas dos Correios
            $pdo->exec("DELETE FROM config_api WHERE chave IN ('correios_codigo_admin', 'correios_senha')");

            $pdo->commit();
            $message = "Configurações do Melhor Envio (API) salvas com sucesso!";
            $message_type = "success";

        } catch (PDOException $e) {
            $pdo->rollBack();
            $message = "Erro ao salvar configurações de API: " . $e->getMessage();
            $message_type = "error";
        } catch (\Throwable $e) {
            $pdo->rollBack();
            $message = "Erro interno ao salvar configurações de API: " . $e->getMessage();
            $message_type = "error";
        }
    }
    // Salva mensagem na sessão e redireciona para a aba correta e seção de API
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $message_type;
    // Note o uso de âncora para forçar o foco na seção correta
    header("Location: envios.php#tab-config");
    exit;
}

// ==========================================================
// NOVO BLOCO: LÓGICA PARA SALVAR CONFIGURAÇÕES GERAIS (SITE)
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salvar_config_site'])) {
    // NOVO: Lendo o valor do checkbox (true ou false)
    $novo_exibir_calculador = isset($_POST['exibir_calculador_frete_produto']) ? 'true' : 'false';

    try {
        $pdo->beginTransaction();

        // 1. Salvar Opção do Calculador de Frete no Produto (public.config_site - UPSERT)
        // O tipo_input e a descrição são mantidos aqui para o UPSERT
        $upsert_config($pdo, 'public.config_site', 'exibir_calculador_frete_produto', $novo_exibir_calculador, 'Exibir o simulador de frete na página de detalhes do produto? Use "true" ou "false".', 'boolean');

        $pdo->commit();
        $message = "Configuração do Simulador de Frete no Produto salva com sucesso!";
        $message_type = "success";

    } catch (PDOException $e) {
        $pdo->rollBack();
        $message = "Erro ao salvar configuração do Site: " . $e->getMessage();
        $message_type = "error";
    } catch (\Throwable $e) {
        $pdo->rollBack();
        $message = "Erro interno ao salvar configuração do Site: " . $e->getMessage();
        $message_type = "error";
    }

    // Salva mensagem na sessão e redireciona para a aba correta e seção específica
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $message_type;
    // Note o uso de âncora para forçar o foco na seção correta
    header("Location: envios.php#tab-config");
    exit;
}


// ==========================================================
// LÓGICA AJAX: CÁLCULO DE FRETE (USANDO MELHOR ENVIO + OAuth2)
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'calcular_frete') {
    header('Content-Type: application/json');

    // --- LER CONFIGURAÇÕES DO BANCO ---
    $config_db = [];
    try {
        $stmt_config = $pdo->query("SELECT chave, valor FROM config_api WHERE chave IN ('cep_origem', 'melhorenvio_client_id', 'melhorenvio_client_secret')");
        $config_db = $stmt_config->fetchAll(PDO::FETCH_KEY_PAIR);

        $cep_origem_db = preg_replace('/[^0-9]/', '', $config_db['cep_origem'] ?? '');
        $client_id_db = $config_db['melhorenvio_client_id'] ?? '';
        $client_secret_db = $config_db['melhorenvio_client_secret'] ?? '';

    } catch (PDOException $e) {
        error_log("Erro ao buscar configurações para cálculo: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Erro interno ao buscar credenciais.']); exit;
    }

    if (strlen($cep_origem_db) !== 8) { echo json_encode(['success' => false, 'message' => 'CEP de Origem inválido ou não configurado (precisa ter 8 dígitos).']); exit; }
    if (empty($client_id_db) || empty($client_secret_db)) { echo json_encode(['success' => false, 'message' => 'Client ID e Client Secret do Melhor Envio não configurados na aba "Configurações".']); exit; }

    // 1. Obter e Sanitizar Dados do POST
    $cep_destino = preg_replace('/[^0-9]/', '', $_POST['cep_destino'] ?? '');
    $peso_kg = filter_var($_POST['peso_kg'] ?? 0, FILTER_VALIDATE_FLOAT);
    $comprimento_cm = filter_var($_POST['comprimento_cm'] ?? 16, FILTER_VALIDATE_INT);
    $altura_cm = filter_var($_POST['altura_cm'] ?? 2, FILTER_VALIDATE_INT);
    $largura_cm = filter_var($_POST['largura_cm'] ?? 11, FILTER_VALIDATE_INT);
    $valor_declarado = filter_var($_POST['valor_declarado'] ?? 0, FILTER_VALIDATE_FLOAT);

    // Validações
    if (strlen($cep_destino) !== 8) { echo json_encode(['success' => false, 'message' => 'CEP de destino inválido (deve ter 8 dígitos).']); exit; }
    if ($peso_kg <= 0) { echo json_encode(['success' => false, 'message' => 'Peso deve ser maior que zero.']); exit; }
    if (($comprimento_cm + $largura_cm + $altura_cm) > 200) { echo json_encode(['success' => false, 'message' => 'A soma das dimensões (C+L+A) não pode exceder 200cm.']); exit; }


    $resultados_frete = [];
    $erro_geral = null;

    try {
        // PASSO CHAVE 1: OBTER O ACCESS TOKEN
        $api_token = getMelhorEnvioAccessToken($client_id_db, $client_secret_db);

        if (empty($api_token)) {
            // A mensagem de erro já foi logada na função getMelhorEnvioAccessToken
            throw new Exception("Falha na autenticação (código 401). Verifique Client ID/Secret e logs.");
        }

        // PASSO CHAVE 2: USAR O ACCESS TOKEN PARA O CÁLCULO
        $url_api = 'https://sandbox.melhorenvio.com.br/api/v2/me/shipment/calculate'; // USANDO SANDBOX

        $dados_frete_me = [
            'from' => ['postal_code' => $cep_origem_db],
            'to' => ['postal_code' => $cep_destino],
            'package' => [
                'weight' => $peso_kg,
                'height' => $altura_cm,
                'width' => $largura_cm,
                'length' => $comprimento_cm,
            ],
            'options' => [
                'insurance_value' => $valor_declarado,
            ],
            // 'services' => [] // Deixe vazio para calcular TUDO
        ];

        $ch = curl_init($url_api);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($dados_frete_me));

        // --- HEADERS COM O BEARER TOKEN ---
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . $api_token,
            'User-Agent: E-commerce-Jota (suporte@e-commerce-jota.com.br)'
        ]);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($curl_error) {
            throw new Exception("Erro cURL: " . $curl_error);
        }

        $resultados_api = json_decode($response, true);

        // TRATAMENTO DE ERROS DA API MELHOR ENVIO
        if ($http_code != 200) {
            $error_detail = 'Resposta desconhecida.';
            if (isset($resultados_api['error']) && is_string($resultados_api['error'])) {
                   $error_detail = $resultados_api['error'];
            } elseif (isset($resultados_api['message']) && is_string($resultados_api['message'])) {
                   $error_detail = $resultados_api['message'];
            } elseif (isset($resultados_api[0]['error'])) {
                   $error_detail = $resultados_api[0]['error']; // Erro de validação de campo
            }
            throw new Exception("Erro {$http_code}: " . $error_detail);
        }

        if (empty($resultados_api) || !is_array($resultados_api)) {
            throw new Exception("A API Melhor Envio não retornou resultados válidos.");
        }

        // 4. Mapear Resultados
        foreach ($resultados_api as $resultado_servico) {
            // Ignora serviços com erro de roteamento/disponibilidade
            if (!empty($resultado_servico['error'])) {
                 $resultados_frete[] = [
                     'nome' => ($resultado_servico['company']['name'] ?? 'Serviço') . ' - ' . ($resultado_servico['name'] ?? 'Desconhecido'),
                     'valor' => null,
                     'prazo' => null,
                     'erro' => "Indisponível: " . $resultado_servico['error']
                 ];
                 continue;
            }

            if (isset($resultado_servico['price']) && isset($resultado_servico['name'])) {
                $resultados_frete[] = [
                    'nome' => $resultado_servico['company']['name'] . ' - ' . $resultado_servico['name'],
                    // Usando 'custom_price' e 'custom_delivery_time' se existirem, conforme documentação
                    'valor' => (float) ($resultado_servico['custom_price'] ?? $resultado_servico['price']),
                    'prazo' => (int) ($resultado_servico['custom_delivery_time'] ?? $resultado_servico['delivery_time']),
                    'erro' => null
                ];
            } else {
                 $resultados_frete[] = [
                     'nome' => $resultado_servico['company']['name'] . ' - ' . $resultado_servico['name'] ?? 'Serviço Desconhecido',
                     'valor' => null,
                     'prazo' => null,
                     'erro' => "Resultado inesperado da API."
                 ];
            }
        }

    } catch (\Throwable $e) {
        $erro_geral = "Erro ao calcular frete (API Melhor Envio): " . $e->getMessage();
        error_log("Erro cálculo frete (Melhor Envio): " . $e->getMessage() . "\n" . $e->getTraceAsString());
    }

    // 5. Retornar JSON
    if ($erro_geral) { echo json_encode(['success' => false, 'message' => $erro_geral]); }
    elseif (empty($resultados_frete)) { echo json_encode(['success' => false, 'message' => 'Nenhum resultado de frete válido retornado pela API. Verifique credenciais, CEPs e dimensões.']); }
    else { echo json_encode(['success' => true, 'data' => $resultados_frete]); }
    exit;
}


// ==========================================================
// LÓGICA CRUD: FORMAS DE ENVIO (INSERT/UPDATE/DELETE/EDIT)
// ==========================================================
// 1E. ADICIONAR ou ATUALIZAR Envio
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salvar_envio'])) {
    $id = isset($_POST['envio_id']) ? (int)$_POST['envio_id'] : null;
    $nome = trim($_POST['nome']);
    $descricao = trim($_POST['descricao']);
    $custo_base = filter_var($_POST['custo_base'], FILTER_VALIDATE_FLOAT);
    $prazo_estimado_dias = filter_var($_POST['prazo_estimado_dias'], FILTER_VALIDATE_INT);
    $codigo_servico = trim($_POST['codigo_servico']);
    $ativo = isset($_POST['ativo']);

    if (empty($nome) || $custo_base === false || $custo_base < 0 || $prazo_estimado_dias === false || $prazo_estimado_dias < 0) {
        $message = "Erro: Nome, Custo Base (>= 0) e Prazo Padrão (>= 0) são obrigatórios.";
        $message_type = "error";
    } else {
        try {
            if ($id) { // UPDATE
                $sql = "UPDATE formas_envio SET nome = :nome, descricao = :descricao, custo_base = :custo_base, prazo_estimado_dias = :prazo, codigo_servico = :codigo, ativo = :ativo WHERE id = :id";
                $stmt = $pdo->prepare($sql);
            } else { // INSERT
                $sql = "INSERT INTO formas_envio (nome, descricao, custo_base, prazo_estimado_dias, codigo_servico, ativo) VALUES (:nome, :descricao, :custo_base, :prazo, :codigo, :ativo)";
                $stmt = $pdo->prepare($sql);
            }
            $codigo_servico_param = !empty($codigo_servico) ? $codigo_servico : null;
            $stmt->bindParam(':nome', $nome, PDO::PARAM_STR);
            $stmt->bindParam(':descricao', $descricao, PDO::PARAM_STR);
            $stmt->bindParam(':custo_base', $custo_base);
            $stmt->bindParam(':prazo', $prazo_estimado_dias, PDO::PARAM_INT);
            $stmt->bindParam(':codigo', $codigo_servico_param, PDO::PARAM_STR);
            $stmt->bindParam(':ativo', $ativo, PDO::PARAM_BOOL);
            if($id) $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $message = "Forma de envio salva com sucesso!"; $message_type = "success";
        } catch (PDOException $e) {
             if ($e->getCode() == '23505') { $message = "Erro: Já existe uma forma de envio com este Nome ou Código de Serviço."; }
             else { $message = "Erro ao salvar forma de envio: " . $e->getMessage(); }
             $message_type = "error";
             $edit_envio = ['id' => $id, 'nome' => $nome, 'descricao' => $descricao, 'custo_base' => $custo_base, 'prazo_estimado_dias' => $prazo_estimado_dias, 'codigo_servico' => $codigo_servico, 'ativo' => $ativo];
             $is_editing_envio = (bool)$id;
        }
    }
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $message_type;
    header("Location: envios.php#tab-metodos"); exit;
}

// 2E. DELETAR Envio
if (isset($_GET['delete_envio'])) {
    $id = (int)$_GET['delete_envio'];
    try {
        $sql = "DELETE FROM formas_envio WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $message = "Forma de envio removida!"; $message_type = "success";
    } catch (PDOException $e) {
        if ($e->getCode() == '23503') { $message = "Erro: Não é possível remover esta forma de envio pois existem pedidos associados a ela."; }
        else { $message = "Erro ao remover forma de envio: " . $e->getMessage(); }
        $message_type = "error";
    }
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $message_type;
    header("Location: envios.php#tab-metodos"); exit;
}

// 3E. MODO DE EDIÇÃO Envio (Carrega dados no formulário)
if (isset($_GET['edit_envio'])) {
    $id = (int)$_GET['edit_envio'];
    $is_editing_envio = true;
    $stmt = $pdo->prepare("SELECT * FROM formas_envio WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $edit_envio = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$edit_envio) {
        $is_editing_envio = false;
        $message = "Forma de envio não encontrada para edição.";
        $message_type = "warning";
    }
}

// ==========================================================
// LÓGICA DE LEITURA (PARA PREENCHER PÁGINA)
// ==========================================================

// Pega mensagens flash da sessão
if (isset($_SESSION['flash_message']) && empty($message)) {
    $message = $_SESSION['flash_message'];
    $message_type = $_SESSION['flash_type'] ?? 'info';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

try {
    // 1. Ler CEP de Origem e Credenciais do ME (config_api)
    $stmt_config_api = $pdo->query("SELECT chave, valor FROM config_api WHERE chave IN ('cep_origem', 'melhorenvio_client_id', 'melhorenvio_client_secret')");
    $config_api_lida = $stmt_config_api->fetchAll(PDO::FETCH_KEY_PAIR);

    // 2. Ler configuração de exibir calculador de frete (public.config_site)
    $stmt_config_site = $pdo->query("SELECT chave, valor FROM public.config_site WHERE chave = 'exibir_calculador_frete_produto'");
    $config_site_lida = $stmt_config_site->fetchAll(PDO::FETCH_KEY_PAIR);

    // Preenche o array $config_valores com base no banco
    $config_valores['cep_origem'] = $config_api_lida['cep_origem'] ?? '';
    $config_valores['melhorenvio_client_id'] = $config_api_lida['melhorenvio_client_id'] ?? '';
    // A secret não é lida para o formulário por segurança, mas o status é verificado abaixo.
    $config_valores['melhorenvio_client_secret'] = $config_api_lida['melhorenvio_client_secret'] ?? '';

    // Lendo o valor da configuração do site do banco (convertendo 'true'/'false' para bool)
    $config_valores['exibir_calculador_frete_produto'] = ($config_site_lida['exibir_calculador_frete_produto'] ?? 'false') === 'true';

    // 3. Sobrescrever com valores do POST em caso de erro (para não perder o que foi digitado)
    if (isset($_POST['salvar_config_melhorenvio']) && $message_type === 'error') {
        $config_valores['cep_origem'] = $_POST['cep_origem_valor'] ?? '';
        $config_valores['melhorenvio_client_id'] = $_POST['melhorenvio_client_id'] ?? '';
        $config_valores['melhorenvio_client_secret'] = $_POST['melhorenvio_client_secret'] ?? ''; // Mantém a nova secret digitada em caso de erro de submissão
    }

    if (isset($_POST['salvar_config_site']) && $message_type === 'error') {
        // Se houve erro no POST do Site, preenche o valor do POST para manter o estado do checkbox
        $config_valores['exibir_calculador_frete_produto'] = isset($_POST['exibir_calculador_frete_produto']);
    }

    // 4. Ler Formas de Envio
    $stmt_envio = $pdo->query("SELECT * FROM formas_envio ORDER BY nome ASC");
    $all_envio = $stmt_envio->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    if (empty($message)) {
        $message .= " Erro ao carregar dados: " . $e->getMessage();
        $message_type = "error";
    }
    $all_envio = [];
}

$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Formas de Envio - Admin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/particles.js/2.0.0/particles.min.js"></script>

    <style>
        /* CSS OMITIDO PARA BREVIDADE, MAS INCLUÍDO NA SUA VERSÃO */
        /* ... Seu CSS ... */
        :root {
            --primary-color: #4a69bd; --secondary-color: #6a89cc; --text-color: #f9fafb;
            --light-text-color: #9ca3af; --border-color: rgba(255, 255, 255, 0.1); --background-color: #111827;
            --sidebar-color: #1f2937; --glass-background: rgba(31, 41, 55, 0.7);
            --success-bg: rgba(40, 167, 69, 0.3); --success-text: #c3e6cb;
            --error-bg: rgba(220, 53, 69, 0.3); --error-text: #f5c6cb;
            --info-bg: rgba(0, 123, 255, 0.2); --info-text: #bee5eb;
            --warning-bg: rgba(255, 193, 7, 0.2); --warning-text: #ffeeba;
            --danger-color: #e74c3c; --sidebar-width: 240px; --border-radius: 8px;
            --box-shadow: 0 4px 15px rgba(0, 0, 0, 0.4);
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

        /* --- CSS PARA ABAS (TABS) --- */
        .tab-navigation { display: flex; gap: 0.5rem; margin-bottom: -1px; position: relative; z-index: 10; padding-left: 1rem; }
        .tab-button { padding: 0.8rem 1.5rem; border: 1px solid var(--border-color); background-color: var(--sidebar-color); color: var(--light-text-color); border-radius: var(--border-radius) var(--border-radius) 0 0; cursor: pointer; font-weight: 500; transition: all 0.2s ease-in-out; border-bottom-color: var(--border-color); }
        .tab-button:hover { background-color: var(--glass-background); color: var(--text-color); }
        .tab-button.active { background-color: var(--glass-background); color: var(--primary-color); font-weight: 600; border-bottom-color: var(--glass-background); box-shadow: 0 2px 8px rgba(0,0,0,0.3); }
        .tab-pane { display: none; padding: 0; background: transparent; }
        .tab-pane.active { display: block; animation: fadeIn 0.4s ease-in-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        /* --- Seções CRUD --- */
        .crud-section { margin-bottom: 2.5rem; }
        .tab-pane .crud-section:last-child { margin-bottom: 0; }
        .crud-section h3 { font-size: 1.25rem; color: var(--text-color); margin-bottom: 1.25rem; padding-bottom: 0.5rem; border-bottom: 1px solid var(--border-color); font-weight: 600; }
        .form-container, .list-container { background: var(--glass-background); padding: 1.5rem 2rem; border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--box-shadow); margin-bottom: 2rem; backdrop-filter: blur(5px); }
        .tab-pane .crud-section:first-child .form-container,
        .tab-pane .crud-section:first-child .list-container {
            border-top-left-radius: 0;
            border-top-right-radius: 0;
        }
        .form-container h4 { font-size: 1.1rem; color: var(--primary-color); margin-bottom: 1.25rem; font-weight: 600; }

        /* --- Formulários --- */
        .form-group { margin-bottom: 1.25rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: var(--light-text-color); font-size: 0.8rem; text-transform: uppercase; }
        .form-group input[type="text"], .form-group input[type="password"], .form-group input[type="number"], .form-group textarea { width: 100%; padding: 0.65rem 0.8rem; border: 1px solid var(--border-color); border-radius: var(--border-radius); background-color: rgba(0, 0, 0, 0.3); color: var(--text-color); box-sizing: border-box; transition: border-color 0.3s ease, box-shadow 0.3s ease; font-size: 0.9em; }
        .form-group input:focus, .form-group textarea:focus { border-color: var(--primary-color); box-shadow: 0 0 8px rgba(74, 105, 189, 0.5); outline: none; }
        .form-group textarea { min-height: 80px; resize: vertical; }
        .form-group small { font-size: 0.8em; color: var(--light-text-color); display: block; margin-top: 0.3rem; }
        .form-group-check { display: flex; align-items: center; padding-top: 0; margin-bottom: 0.5rem; }
        .form-group-check label { font-weight: 400; color: var(--text-color); display: inline; margin-left: 0.5rem; text-transform: none; }
        .form-group-check input[type="checkbox"] { width: auto; vertical-align: middle; accent-color: var(--primary-color); cursor: pointer;}
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem 1.5rem; }
        button[type="submit"], button.calculate-btn { padding: 0.65rem 1.2rem; background-color: var(--primary-color); color: #fff; border: none; border-radius: var(--border-radius); cursor: pointer; font-weight: 600; transition: background-color 0.3s ease, transform 0.1s ease; font-size: 0.9em; }
        button[type="submit"]:hover, button.calculate-btn:hover { background-color: var(--secondary-color); transform: translateY(-1px); }
        button[type="submit"].update { background-color: #28a745; }
        button[type="submit"].update:hover { background-color: #218838; }
        button:disabled { background-color: var(--light-text-color); cursor: not-allowed; transform: none; }
        .form-container a.cancel { color: var(--light-text-color); margin-left: 1rem; font-size: 0.9em; }
        .form-container a.cancel:hover { text-decoration: underline; }

        /* --- Tabelas --- */
        .list-container { overflow-x: auto; }
        .list-container table { width: 100%; border-collapse: collapse; background-color: transparent; border-radius: 0; overflow: hidden; font-size: 0.85em; border: none; min-width: 600px; }
        .list-container th, .list-container td { border-bottom: 1px solid var(--border-color); padding: 10px 12px; text-align: left; vertical-align: middle; }
        .list-container th { background-color: rgba(0, 0, 0, 0.4); color: var(--text-color); font-weight: 600; text-transform: uppercase; font-size: 0.75em; white-space: nowrap; }
        .list-container tbody tr:last-child td { border-bottom: none; }
        .list-container tbody tr:hover { background-color: rgba(255, 255, 255, 0.05); }
        .list-container td.actions { white-space: nowrap; text-align: right; }
        .list-container .actions a { color: var(--primary-color); margin-left: 1rem; font-size: 0.85em; transition: color 0.2s ease; }
        .list-container .actions a:hover { color: var(--secondary-color); }
        .list-container .actions a.delete { color: var(--danger-color); }
        .list-container .actions a.delete:hover { color: #c0392b; }
        .status-ativo { color: #82e0aa; font-weight: bold; }
        .status-inativo { color: var(--danger-color); font-weight: bold; }

        /* --- Mensagens --- */
        .message { padding: 1rem; border-radius: var(--border-radius); margin-bottom: 1.5rem; font-weight: 600; border: 1px solid transparent; backdrop-filter: blur(3px); }
        .message.success { background-color: var(--success-bg); color: var(--success-text); border-color: rgba(21, 87, 36, 0.5); }
        .message.error { background-color: var(--error-bg); color: var(--error-text); border-color: rgba(114, 28, 36, 0.5); }
        .message.info { background-color: var(--info-bg); color: var(--info-text); border-color: rgba(8, 66, 152, 0.5); }
        .message.warning { background-color: var(--warning-bg); color: var(--warning-text); border-color: rgba(255,193,7,0.5); }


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
            .form-grid { grid-template-columns: 1fr; }
            .tab-navigation { gap: 0.2rem; padding-left: 0.5rem; }
            .tab-button { padding: 0.7rem 1rem; font-size: 0.85em; }
            /* Tabela vira cards */
            .list-container table { border: none; min-width: auto; display: block; }
            .list-container thead { display: none; }
            .list-container tr { display: block; margin-bottom: 1rem; border: 1px solid var(--border-color); border-radius: var(--border-radius); padding: 1rem; background: rgba(0,0,0,0.1); }
            .list-container td { display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0; border-bottom: none; text-align: right; }
            .list-container td::before { content: attr(data-label); font-weight: 600; color: var(--light-text-color); text-align: left; margin-right: 1rem; flex-basis: 40%;}
            .list-container td.actions { justify-content: flex-end; }
            .list-container td.actions::before { display: none; }
            #resultado-calculo div { flex-direction: column; align-items: flex-start; }
        }
        @media (max-width: 576px) {
            .main-content { padding: 1rem; padding-top: 4.5rem; }
            .content-header { padding: 1rem 1.5rem;}
            .content-header h1 { font-size: 1.5rem; }
            .content-header p { font-size: 0.9rem;}
            .form-container, .list-container { padding: 1rem 1.5rem;}
            .crud-section h3 { font-size: 1.1rem;}
            .form-container h4 { font-size: 1rem;}
            .tab-navigation { flex-wrap: wrap; }
            .tab-button { width: 100%; border-radius: var(--border-radius); margin-bottom: 0.5rem; }
            .tab-button.active { border-radius: var(--border-radius); }
            .tab-pane .crud-section:first-child .form-container { border-top-left-radius: var(--border-radius); border-top-right-radius: var(--border-radius); }
            .list-container td, .list-container td::before { font-size: 0.8em; }
            #form-calculo-frete .form-grid[style*="grid-template-columns: repeat(3"] { grid-template-columns: 1fr; }
        }

        /* Estilos para Seção de Cálculo de Frete */
        #resultado-calculo { margin-top: 1.5rem; padding: 1rem; border: 1px dashed var(--border-color); border-radius: var(--border-radius); background-color: rgba(0,0,0,0.1); min-height: 50px; }
        #resultado-calculo p { margin: 0 0 0.5rem 0; font-size: 0.9em;}
        #resultado-calculo div { padding: 0.8rem 0; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
        #resultado-calculo div:last-child { border-bottom: none; }
        #resultado-calculo strong { color: var(--primary-color); }
        #resultado-calculo .valor-frete { font-weight: 600; color: var(--success-text); white-space: nowrap; }
        #resultado-calculo .prazo-frete { color: var(--light-text-color); font-size: 0.85em; white-space: nowrap; }
        #resultado-calculo .erro-frete { color: var(--error-text); font-style: italic; font-size: 0.85em; width: 100%; }
        .loading-spinner { display: inline-block; border: 3px solid rgba(255,255,255,0.3); border-radius: 50%; border-top-color: var(--primary-color); width: 16px; height: 16px; animation: spin 1s ease-in-out infinite; margin-left: 10px; vertical-align: middle; }
        @keyframes spin { to { transform: rotate(360deg); } }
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
            <h1>Gerenciar Formas de Envio</h1>
            <p>Adicione, edite, remova e simule cálculos de frete para as formas de envio.</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo $message_type; ?>">
                <?php echo nl2br(htmlspecialchars($message)); ?>
            </div>
        <?php endif; ?>

        <div class="tab-navigation">
            <button class="tab-button active" data-tab-target="#tab-config">Configurações</button>
            <button class="tab-button" data-tab-target="#tab-metodos">Métodos de Envio</button>
            <button class="tab-button" data-tab-target="#tab-simulacao">Simulação de Frete</button>
        </div>

        <div class="tab-content-wrapper">

            <div class="tab-pane active" id="tab-config">

                <div class="crud-section" id="section-config-api">
                    <h3>Credenciais da API e CEP de Origem</h3>
                    <div class="form-container">
                        <form action="envios.php#tab-config" method="POST">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="cep_origem_valor">CEP de Origem</label>
                                    <input type="text" id="cep_origem_valor" name="cep_origem_valor"
                                             value="<?php echo htmlspecialchars($config_valores['cep_origem']); ?>"
                                             required pattern="[0-9]{8}" maxlength="8"
                                             title="Digite 8 números, sem traço" placeholder="00000000">
                                    <small>CEP de onde os produtos serão enviados.</small>
                                </div>
                                <div class="form-group">
                                    <label for="melhorenvio_client_id">Client ID (API Melhor Envio)</label>
                                    <input type="text" id="melhorenvio_client_id" name="melhorenvio_client_id"
                                             value="<?php echo htmlspecialchars($config_valores['melhorenvio_client_id']); ?>"
                                             placeholder="Ex: 7317 (Obtido no painel Dev)">
                                    <small>Obrigatório. Seu identificador de aplicativo.</small>
                                </div>
                                <div class="form-group">
                                    <label for="melhorenvio_client_secret">Client Secret</label>
                                    <input type="password" id="melhorenvio_client_secret" name="melhorenvio_client_secret"
                                             value=""
                                             placeholder="Digite para alterar (deixe em branco para manter)">
                                    <small>Sua chave secreta (Ex: t5sjX...). Salvo: <?php echo !empty($config_valores['melhorenvio_client_secret']) ? '********' : '(Vazio)'; ?></small>
                                </div>
                            </div>

                            <button type="submit" name="salvar_config_melhorenvio" class="update" style="margin-top: 1.25rem;">Salvar Configurações da API</button>
                        </form>
                    </div>
                </div>

                <div class="crud-section" id="section-config-site">
                    <h3>Configurações de Exibição do Frete</h3>
                    <div class="form-container">
                        <form action="envios.php#tab-config" method="POST">
                            <div class="form-group-check">
                               <input type="checkbox" id="exibir_calculador_frete_produto" name="exibir_calculador_frete_produto" value="1"
                                        <?php echo $config_valores['exibir_calculador_frete_produto'] ? 'checked' : ''; ?>>
                               <label for="exibir_calculador_frete_produto">Exibir simulador de frete na página de detalhes do produto?</label>
                               <small style="margin-left: 1.8rem; font-style: italic; color: var(--info-text);">Isso permite que o cliente calcule o frete diretamente na página do produto.</small>
                            </div>

                            <button type="submit" name="salvar_config_site" class="update" style="margin-top: 1.25rem;">Salvar Configurações do Site</button>
                        </form>
                    </div>
                </div>

            </div>

            <div class="tab-pane" id="tab-metodos">
            <div class="crud-section" id="form-envio">
                    <h3><?php echo $is_editing_envio ? 'Editar Forma de Envio' : 'Adicionar Nova Forma de Envio'; ?></h3>
                    <div class="form-container">
                        <form action="envios.php#tab-metodos" method="POST">
                            <?php if ($is_editing_envio): ?>
                                <input type="hidden" name="envio_id" value="<?php echo htmlspecialchars($edit_envio['id']); ?>">
                            <?php endif; ?>

                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="nome_envio">Nome (Ex: Sedex, PAC)</label>
                                    <input type="text" id="nome_envio" name="nome" value="<?php echo htmlspecialchars($edit_envio['nome'] ?? ''); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="codigo_servico">Código Serviço Correios</label>
                                    <input type="text" id="codigo_servico" name="codigo_servico" value="<?php echo htmlspecialchars($edit_envio['codigo_servico'] ?? ''); ?>" placeholder="Ex: 04014 (SEDEX), 04510 (PAC)">
                                    <small>Obrigatório para cálculo via API.</small>
                                </div>
                                    <div class="form-group">
                                        <label for="custo_base">Custo Base (R$)</label>
                                        <input type="number" id="custo_base" name="custo_base" step="0.01" min="0" value="<?php echo htmlspecialchars($edit_envio['custo_base'] ?? '0.00'); ?>" required placeholder="10.50">
                                        <small>Usado se a API falhar ou não houver código.</small>
                                    </div>
                                    <div class="form-group">
                                        <label for="prazo_estimado_dias">Prazo Padrão (em dias)</label>
                                        <input type="number" id="prazo_estimado_dias" name="prazo_estimado_dias" min="0" value="<?php echo htmlspecialchars($edit_envio['prazo_estimado_dias'] ?? '5'); ?>" required>
                                        <small>Usado se a API falhar ou não houver código.</small>
                                    </div>
                            </div>

                            <div class="form-group">
                                <label for="descricao_envio">Descrição (Ex: Entrega em até 5 dias úteis)</label>
                                <textarea id="descricao_envio" name="descricao"><?php echo htmlspecialchars($edit_envio['descricao'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-group-check" style="padding-top: 0;">
                               <input type="checkbox" id="ativo_envio" name="ativo" value="1"
                                            <?php
                                                 $isChecked = ($is_editing_envio && !empty($edit_envio['ativo'])) || !$is_editing_envio;
                                                 echo $isChecked ? 'checked' : '';
                                              ?>>
                               <label for="ativo_envio">Ativo (Disponível no checkout e para cálculo)</label>
                            </div>

                            <button type="submit" name="salvar_envio" class="<?php echo $is_editing_envio ? 'update' : ''; ?>">
                                <?php echo $is_editing_envio ? 'Salvar Alterações' : 'Adicionar Envio'; ?>
                            </button>
                            <?php if ($is_editing_envio): ?>
                                <a href="envios.php#tab-metodos" class="cancel">Cancelar Edição</a>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <div class="crud-section" id="list-envio">
                    <h3>Formas de Envio Cadastradas</h3>
                    <div class="list-container">
                        <?php if (empty($all_envio)): ?>
                            <p style="text-align: center; color: var(--light-text-color); padding: 1rem 0;">Nenhuma forma de envio cadastrada.</p>
                        <?php else: ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Nome</th>
                                        <th>Cód. Serviço</th>
                                        <th>Custo Base</th>
                                        <th>Prazo Padrão</th>
                                        <th>Status</th>
                                        <th class="actions">Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($all_envio as $envio): ?>
                                        <tr>
                                            <td data-label="Nome"><?php echo htmlspecialchars($envio['nome']); ?></td>
                                            <td data-label="Cód. Serviço"><?php echo htmlspecialchars($envio['codigo_servico'] ?? '-'); ?></td>
                                            <td data-label="Custo Base">R$ <?php echo number_format($envio['custo_base'], 2, ',', '.'); ?></td>
                                            <td data-label="Prazo Padrão"><?php echo htmlspecialchars($envio['prazo_estimado_dias']); ?> dias</td>
                                            <td data-label="Status">
                                                <?php if ($envio['ativo']): ?>
                                                    <span class="status-ativo">Ativo</span>
                                                <?php else: ?>
                                                    <span class="status-inativo">Inativo</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="actions">
                                                <a href="envios.php?edit_envio=<?php echo $envio['id']; ?>#form-envio">Editar</a>
                                                <a href="envios.php?delete_envio=<?php echo $envio['id']; ?>" onclick="return confirm('Tem certeza?');" class="delete">Remover</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="tab-pane" id="tab-simulacao">
                <div class="crud-section" id="section-calculo-cep">
                    <h3>Simular Cálculo de Frete (Melhor Envio API)</h3>
                    <div class="form-container">
                        <form id="form-calculo-frete">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="cep_destino">CEP Destino</label>
                                    <input type="text" id="cep_destino" name="cep_destino" required pattern="[0-9]{8}" title="Digite 8 números, sem traço" placeholder="00000000">
                                </div>
                                <div class="form-group">
                                    <label for="peso_kg">Peso Total (Kg)</label>
                                    <input type="number" id="peso_kg" name="peso_kg" step="0.01" min="0.01" required placeholder="0.5">
                                </div>
                                <div class="form-group">
                                    <label for="valor_declarado">Valor Declarado (R$)</label>
                                    <input type="number" id="valor_declarado" name="valor_declarado" step="0.01" min="0" value="0.00" placeholder="0.00">
                                </div>
                            </div>
                            <p style="color: var(--light-text-color); font-size:0.9em; margin-bottom: 1rem;">Dimensões da Embalagem (cm - mínimos Correios: C:16, L:11, A:2):</p>
                            <div class="form-grid" style="grid-template-columns: repeat(3, 1fr);">
                                <div class="form-group">
                                    <label for="comprimento_cm">Comprimento</label>
                                    <input type="number" id="comprimento_cm" name="comprimento_cm" min="16" required placeholder="16">
                                </div>
                                <div class="form-group">
                                    <label for="largura_cm">Largura</label>
                                    <input type="number" id="largura_cm" name="largura_cm" min="11" required placeholder="11">
                                </div>
                                <div class="form-group">
                                    <label for="altura_cm">Altura</label>
                                    <input type="number" id="altura_cm" name="altura_cm" min="2" required placeholder="2">
                                </div>
                            </div>

                            <button type="submit" class="calculate-btn">Calcular Fretes</button>
                        </form>

                        <div id="resultado-calculo">
                            <p>Resultados do cálculo aparecerão aqui...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <script>
        // --- JavaScript para Partículas ---
        particlesJS('particles-js', {"particles":{"number":{"value":60,"density":{"enable":true,"value_area":800}},"color":{"value":"#4a69bd"},"shape":{"type":"circle"},"opacity":{"value":0.4,"random":false},"size":{"value":3,"random":true},"line_linked":{"enable":true,"distance":150,"color":"#ffffff","opacity":0.1,"width":1},"move":{"enable":true,"speed":1.5,"direction":"none","random":false,"straight":false,"out_mode":"out","bounce":false}},"interactivity":{"detect_on":"canvas","events":{"onhover":{"enable":true,"mode":"repulse"},"onclick":{"enable":true,"mode":"push"},"resize":true}},"retina_detect":true});

        // --- JavaScript Específico da Página ---
        document.addEventListener('DOMContentLoaded', () => {
             // --- Lógica de Menu e Perfil REMOVIDA (Já está no admin_sidebar.php) ---

             // --- Lógica das ABAS (TABS) ---
             const tabButtons = document.querySelectorAll('.tab-navigation .tab-button');
             const tabPanes = document.querySelectorAll('.tab-content-wrapper .tab-pane');

             tabButtons.forEach(button => {
                 button.addEventListener('click', (e) => {
                     e.preventDefault();
                     tabButtons.forEach(btn => btn.classList.remove('active'));
                     tabPanes.forEach(pane => pane.classList.remove('active'));

                     button.classList.add('active');
                     const targetPaneId = button.getAttribute('data-tab-target'); // Ex: #tab-config
                     const targetPane = document.querySelector(targetPaneId);
                     if (targetPane) {
                         targetPane.classList.add('active');
                     }

                     const newUrl = window.location.pathname + targetPaneId; // Ex: envios.php#tab-config
                     history.pushState(null, null, newUrl);
                 });
             });

             // --- Lógica para Ancoragem e Abas (CORRIGIDA) ---
             function activateTabFromHash(hash) {
                 let targetPane = null;
                 let elementToScroll = null;

                 // Se o hash é para uma aba (ex: #tab-config)
                 if (hash.startsWith('#tab-')) {
                     targetPane = document.querySelector(hash);
                     elementToScroll = targetPane;
                 }
                 // Se o hash é para uma âncora interna (ex: #form-envio, #section-config-api)
                 else if (hash && hash !== '#') {
                     const targetElement = document.querySelector(hash);
                     if (targetElement) {
                         targetPane = targetElement.closest('.tab-pane'); // Encontra a aba pai
                         elementToScroll = targetElement; // Rola para a seção específica
                     }
                 }

                 // Ativa a aba correta
                 if (targetPane) {
                     const targetTabButton = document.querySelector(`.tab-button[data-tab-target="#${targetPane.id}"]`);
                     if (targetTabButton && !targetTabButton.classList.contains('active')) {
                         tabButtons.forEach(btn => btn.classList.remove('active'));
                         tabPanes.forEach(pane => pane.classList.remove('active'));
                         targetTabButton.classList.add('active');
                         targetPane.classList.add('active');
                     }
                 } else {
                      // Ativa a primeira aba se nenhum hash válido for encontrado
                      const firstTabButton = document.querySelector('.tab-navigation .tab-button:first-child');
                      const firstPane = document.querySelector('.tab-content-wrapper .tab-pane:first-child');
                      if (firstTabButton && firstPane && !document.querySelector('.tab-button.active')) {
                          tabButtons.forEach(btn => btn.classList.remove('active'));
                          tabPanes.forEach(pane => pane.classList.remove('active'));
                          firstTabButton.classList.add('active');
                          firstPane.classList.add('active');
                      }
                 }

                 // Rola para a seção específica
                 if (elementToScroll && elementToScroll.id !== 'tab-config' && elementToScroll.id !== 'tab-metodos' && elementToScroll.id !== 'tab-simulacao') {
                     setTimeout(() => {
                         const headerElement = elementToScroll.querySelector('h3') || elementToScroll.querySelector('h4') || elementToScroll;
                         if(headerElement) {
                             headerElement.scrollIntoView({ behavior: 'smooth', block: 'start', inline: 'nearest' });
                         }
                     }, 150);
                 }
             }

             // --- Lógica de Carregamento (MELHORADA) ---
             const urlParams = new URLSearchParams(window.location.search);
             let hashToActivate = window.location.hash; // Pega o hash atual (ex: #tab-metodos)

             // Verifica se algum parâmetro GET força uma âncora ou aba diferente
             if (urlParams.has('edit_envio')) {
                 hashToActivate = '#form-envio'; // Força âncora
             }
             // Os redirects do PHP já cuidam de #tab-config

             // Ativa a aba correta no carregamento da página
             activateTabFromHash(hashToActivate);


             // --- Lógica para Cálculo de Frete (AJAX) ---
             const formCalculo = document.getElementById('form-calculo-frete');
             const resultadoDiv = document.getElementById('resultado-calculo');

             if (formCalculo && resultadoDiv) {
                 const calculateButton = formCalculo.querySelector('.calculate-btn');
                 formCalculo.addEventListener('submit', function(event) {
                     event.preventDefault();
                     resultadoDiv.innerHTML = '<p>Calculando... <span class="loading-spinner"></span></p>';
                     calculateButton.disabled = true;

                     const formData = new FormData(formCalculo);
                     formData.append('action', 'calcular_frete');

                     fetch('envios.php', {
                         method: 'POST',
                         body: formData
                     })
                     .then(res => {
                          if (!res.ok) {
                             return res.text().then(text => {throw new Error(`Erro ${res.status}: ${text}`)});
                          }
                          try {
                             return res.json();
                          } catch (e) {
                             throw new Error('Resposta inesperada do servidor (não é JSON). Verifique os logs do PHP.');
                          }
                     })
                     .then(data => {
                          resultadoDiv.innerHTML = ''; // Limpa
                          if (data.success && data.data) {
                               if (data.data.length === 0) {
                                   resultadoDiv.innerHTML = '<p class="erro-frete">Nenhuma forma de envio ativa encontrada ou erro na API para os parâmetros informados.</p>';
                               } else {
                                  resultadoDiv.innerHTML = '<p><strong>Resultados:</strong></p>';
                                  data.data.forEach(result => {
                                       const div = document.createElement('div');
                                       let content = `<span><strong>${result.nome}:</strong></span>`;
                                       if (result.erro) {
                                           content += `<span class="erro-frete">${result.erro}</span>`;
                                       } else {
                                           const valorFormatado = result.valor !== null ? parseFloat(result.valor).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) : 'Indisponível';
                                           let prazoFormatado = '';
                                           // Ajuste para mostrar prazo retornado pelo Melhor Envio
                                           if (result.prazo !== null && result.prazo > 0) {
                                               prazoFormatado = ` <span class="prazo-frete">(${result.prazo} dia(s) úteis)</span>`;
                                           }
                                           content += `<div><span class="valor-frete">${valorFormatado}</span>${prazoFormatado}</div>`;
                                       }
                                       div.innerHTML = content;
                                       resultadoDiv.appendChild(div);
                                   });
                               }
                          } else {
                               resultadoDiv.innerHTML = `<p class="erro-frete">Erro: ${data.message || 'Não foi possível calcular o frete.'}</p>`;
                          }
                     })
                     .catch(error => {
                          resultadoDiv.innerHTML = `<p class="erro-frete">Erro na comunicação ou processamento: ${error.message}. Verifique o console (F12) e os logs do PHP.</p>`;
                          console.error('Erro no fetch:', error);
                     })
                     .finally(() => {
                          calculateButton.disabled = false;
                     });
                 });
             }

        });
    </script>
</body>
</html>