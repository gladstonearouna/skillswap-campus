
<?php

// false = base locale XAMPP
// true  = base distante Aiven
$useAiven = true;

if ($useAiven) {

    // Configuration Aiven
    $host = "mysql-21425cc4-renauduntiti-9197.f.aivencloud.com";
    $port = "13858";
    $dbname = "defaultdb";
    $username = "avnadmin";
    $password = getenv('AIVEN_DB_PASSWORD') ?: '';

    // Certificat SSL Aiven
    $sslCa = __DIR__ . "/../certs/ca.pem";

    $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

        ];
        
        if (PHP_VERSION_ID >= 80500) {
            $options[\Pdo\Mysql::ATTR_SSL_CA] = $sslCa;
        } else {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        }
    

} else {

    // Configuration locale XAMPP
    $host = "localhost";
    $dbname = "skillswap_campus";
    $username = "root";
    $password = "";

    $dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ];
}

try {

    $pdo = new PDO($dsn, $username, $password, $options);

} catch (PDOException $e) {

    error_log($e->getMessage());
    die("Impossible de se connecter à la base de données.");

}
