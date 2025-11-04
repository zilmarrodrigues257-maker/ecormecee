<?php
// api/sugestao_cores_ia.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

require_once '../config/db.php'; // Carrega $pdo
// Garante que o PHP e o DB usem o mesmo fuso horário
date_default_timezone_set('America/Sao_Paulo');

// Proteção básica
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['status' => 'error', 'message' => 'Acesso negado.']);
    exit;
}

// ==========================================================
// SUA CHAVE DE API DO GOOGLE AI STUDIO (GEMINI) VAI AQUI
// (VERIFIQUE SE ESTÁ CORRETA, SEM ASPAS EXTRAS)
// ==========================================================
$GEMINI_API_KEY = "AIzaSyBG3kARy8sFYpU382HrOu6msVu760xbGKQ";
// ==========================================================

// A verificação compara com o placeholder
if ($GEMINI_API_KEY === "COLE_SUA_CHAVE_DE_API_AQUI") {
    echo json_encode(['status' => 'error', 'message' => 'Chave de API do Gemini não configurada no arquivo api/sugestao_cores_ia.php']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

// 1. Recebe os dados do formulário do modal
$nicho = $input['nicho'] ?? 'e-commerce genérico';
$vibe = $input['vibe'] ?? 'moderno';
$tema = $input['tema'] ?? 'claro';

// 2. Monta o Prompt para a IA
$prompt = "
    Gere uma paleta de cores para um site de e-commerce.
    O nicho é: '$nicho'.
    A personalidade desejada é: '$vibe'.
    O tema base deve ser: '$tema'.

    Retorne EXATAMENTE 10 chaves de cor.
    As chaves devem ser:
    'cor_acento' (a cor principal, vibrante),
    'cor_fundo_header' (fundo principal, ex: branco ou cinza claro se o tema for claro),
    'cor_fundo_nav' (fundo da navegação, geralmente sutilmente diferente do header),
    'cor_texto_principal' (cor de texto mais escura, ex: #333),
    'cor_texto_medio' (cor de texto secundária, ex: #555),
    'cor_texto_claro' (cor de texto mais clara, ex: #777),
    'cor_borda_clara' (ex: #EEE),
    'cor_borda_media' (ex: #CCC),
    'cor_erro' (um tom de vermelho),
    'cor_sucesso' (um tom de verde).

    Responda APENAS com o objeto JSON válido (começando com { e terminando com }), sem nenhuma outra palavra ou formatação (como 'json' ou '```').
";

// 3. Configuração da API do Gemini (Google AI)
// Método preferido: Chave no Header
$url = "[https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash-latest:generateContent](https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash-latest:generateContent)";

$data = [
    "contents" => [
        [
            "parts" => [
                ["text" => $prompt]
            ]
        ]
    ],
    "generationConfig" => [
        "responseMimeType" => "application/json",
    ]
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

// CORREÇÃO: Headers de autenticação e conteúdo
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'x-goog-api-key: ' . $GEMINI_API_KEY
]);

// ==========================================================
// CORREÇÃO CRÍTICA: Ajustes de Timeouts e Conexão SSL
// ==========================================================

// Define um tempo limite de conexão (para não demorar demais)
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

// Força o uso de TLS 1.2 e desliga a verificação de certificado (o que causa HTTP 0 no XAMPP)
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
// ==========================================================


$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code != 200 || !$response) {
    // Se o HTTP Code for 0, o problema é puramente de conexão/XAMPP/SSL.
    echo json_encode(['status' => 'error', 'message' => "Erro ao contatar a API do Gemini (HTTP $http_code). Resposta: $response"]);
    exit;
}

// 4. Processa a resposta da IA
try {
    $responseData = json_decode($response, true);

    // Verifica se há um erro na resposta da API (ex: chave inválida, permissão)
    if (isset($responseData['error'])) {
        throw new Exception($responseData['error']['message'] ?? 'Erro desconhecido da API');
    }

    // Tenta extrair o texto JSON da resposta
    $json_text = $responseData['candidates'][0]['content']['parts'][0]['text'] ?? '';

    if (empty($json_text)) {
         throw new Exception("A IA retornou uma resposta vazia.");
    }

    // Tenta decodificar o JSON retornado pela IA
    $cores_sugeridas = json_decode($json_text, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        // Isso acontece se a IA devolver texto extra (Markdown, etc.)
        throw new Exception("A IA retornou um JSON inválido. Verifique o formato.");
    }

    // Retorna o JSON limpo para o frontend
    echo json_encode(['status' => 'success', 'cores' => $cores_sugeridas]);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>