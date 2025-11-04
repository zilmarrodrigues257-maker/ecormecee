<?php
// config/db.php

$host = getenv('DB_HOST') ?: 'localhost';
$db   = getenv('DB_NAME') ?: 'e_commerce_jota';
$user = getenv('DB_USER') ?: 'postgres';
$pass = getenv('DB_PASS') ?: 'sua_senha_local';
$charset = 'utf8';

$dsn = "pgsql:host=$host;dbname=$db;sslmode=require;options='-c search_path=public'";

// Se estiver em um ambiente local ou Render configurado via DATABASE_URL
if (getenv('DATABASE_URL')) {
    $url = parse_url(getenv('DATABASE_URL'));
    $host = $url['host'];
    $db = substr($url['path'], 1);
    $user = $url['user'];
    $pass = $url['pass'];

    // Configuração específica para Render/PostgreSQL
    $dsn = "pgsql:host=$host;dbname=$db;user=$user;password=$pass;sslmode=require";
}

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);

    // --- EXECUÇÃO DA MIGRAÇÃO (PLUG AND PLAY) ---
    require_once 'migrations.php';
    runMigrations($pdo);
    // --- FIM DA EXECUÇÃO DA MIGRAÇÃO ---

} catch (\PDOException $e) {
    // Tenta conectar sem o 'sslmode=require' (pode ser útil para ambientes de teste locais)
    try {
        $dsn_no_ssl = "pgsql:host=$host;dbname=$db;user=$user;password=$pass";
        $pdo = new PDO($dsn_no_ssl, $user, $pass, $options);

        // Se a conexão for bem-sucedida sem SSL, ainda tenta a migração
        require_once 'migrations.php';
        runMigrations($pdo);

    } catch (\PDOException $e) {
        // Erro fatal de conexão ou migração
        throw new \PDOException("Erro ao conectar ou inicializar DB: " . $e->getMessage(), (int)$e->getCode());
    }
}