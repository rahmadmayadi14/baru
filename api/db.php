<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $databaseUrl = getenv("DATABASE_URL");

    if (!$databaseUrl) {
        throw new Exception("DATABASE_URL belum tersedia.");
    }

    $db = parse_url($databaseUrl);

    $host = $db["host"] ?? "";
    $port = $db["port"] ?? 3306;
    $user = $db["user"] ?? "";
    $pass = $db["pass"] ?? "";
    $name = isset($db["path"]) ? ltrim($db["path"], "/") : "";

    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    echo json_encode([
        "success" => true,
        "message" => "Koneksi MySQL berhasil"
    ]);

} catch (Throwable $e) {
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
