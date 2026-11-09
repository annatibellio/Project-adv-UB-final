<?php
require_once __DIR__ . '/env.php';

/**
 * Conexão com o MySQL/MariaDB usando PDO.
 * Os dados de acesso vêm do arquivo .env (veja .env.example).
 * Se não conectar, o detalhe técnico vai só para o log do PHP.
 */
function getConexao(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $host  = env('DB_HOST', 'localhost');
    $porta = env('DB_PORT', '3306');
    $banco = env('DB_NAME', 'advub');
    $dsn   = "mysql:host=$host;port=$porta;dbname=$banco;charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Deixa o MySQL no mesmo fuso do PHP, para NOW() e CURDATE() baterem com as datas do sistema
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    } catch (PDOException $e) {
        error_log('Falha na conexão com o banco: ' . $e->getMessage());
        throw new RuntimeException('Não foi possível conectar ao banco de dados. Confira se o MySQL está ligado, se o banco foi criado e se os dados do arquivo .env estão certos.');
    }

    return $pdo;
}
