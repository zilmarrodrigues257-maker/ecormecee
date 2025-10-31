<?php
// ---------------------------------------------
// ARQUIVO DE CONEXÃO COM POSTGRESQL (config/db.php)
// ---------------------------------------------

// --- Configurações do Banco de Dados ---
$host = '127.0.0.1'; // ou 'localhost'
$port = '5432';      // Porta padrão do PostgreSQL
$db   = 'e-commerce-jota'; // O nome do banco que você criou (ou vai criar)
$user = 'postgres';    // O usuário padrão do PostgreSQL
$pass = 'Lucas8536@'; // !! Coloque a senha que você ACABOU de definir !!

// --- Fim das Configurações ---


// DSN (Data Source Name) - A "string de conexão"
// Note que usamos "pgsql:" em vez de "mysql:"
$dsn = "pgsql:host=$host;port=$port;dbname=$db";

// Opções do PDO
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Lança exceções em caso de erros
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Retorna resultados como array associativo
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Usa "prepared statements" reais
];

// Bloco try...catch para tentar a conexão
try {

     // Cria a instância do PDO
     $pdo = new PDO($dsn, $user, $pass, $options);

     // Se chegou até aqui, a conexão foi bem-sucedida!
     // A variável $pdo está pronta para ser usada no restante do seu projeto.

} catch (\PDOException $e) {

     // Se houver um erro na conexão, ele será capturado aqui
     echo "Falha na conexão com o banco de dados PostgreSQL: <br><br>";
     // Exibe a mensagem de erro detalhada
     throw new \PDOException($e->getMessage(), (int)$e->getCode());

     // Você pode descomentar a linha abaixo em produção para uma msg mais amigável
     // die("Erro: Não foi possível conectar ao banco de dados. Tente mais tarde.");
}
?>