<?php
if(!defined('DB_SERVER')){
    require_once(__DIR__ . "/../initialize.php");
}
class DBConnection{

    private $host;
    private $port;
    private $username;
    private $password;
    private $database;
    private $use_ssl;

    public $conn;
    public $last_error = '';

    public function __construct(){
        // Initialize properties inside constructor for full PHP 8.x compatibility
        $this->host = defined('DB_SERVER') ? DB_SERVER : (getenv('DB_SERVER') ?: 'localhost');
        $this->port = defined('DB_PORT') ? (int)DB_PORT : (int)(getenv('DB_PORT') ?: 3306);
        $this->username = defined('DB_USERNAME') ? DB_USERNAME : (getenv('DB_USERNAME') ?: 'root');
        $this->password = defined('DB_PASSWORD') ? DB_PASSWORD : (getenv('DB_PASSWORD') ?: '');
        $this->database = defined('DB_NAME') ? DB_NAME : (getenv('DB_NAME') ?: 'mobile_store_db');

        if(defined('DB_SSL')){
            $this->use_ssl = (bool)DB_SSL;
        }else{
            $sslEnv = strtolower((string)(getenv('DB_SSL') ?: ''));
            $this->use_ssl = in_array($sslEnv, array('1', 'true', 'yes', 'on', 'required'), true);
        }

        if (!isset($this->conn)) {
            if (function_exists('mysqli_report')) {
                mysqli_report(MYSQLI_REPORT_OFF);
            }

            $mysqli = mysqli_init();
            if (!$mysqli) {
                $this->last_error = 'Failed to initialize MySQLi';
                $this->conn = null;
                return;
            }

            @$mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

            $flags = 0;
            if ($this->use_ssl) {
                $caPath = defined('DB_SSL_CA') ? DB_SSL_CA : (getenv('DB_SSL_CA') ?: '');
                if ($caPath !== '' && is_file($caPath)) {
                    $mysqli->ssl_set(null, null, $caPath, null, null);
                    $flags = MYSQLI_CLIENT_SSL;
                } else {
                    if (defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                        @$mysqli->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
                    }
                    $mysqli->ssl_set(null, null, null, null, null);
                    $flags = defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')
                        ? (MYSQLI_CLIENT_SSL | MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT)
                        : MYSQLI_CLIENT_SSL;
                }
            }

            try {
                $connected = @$mysqli->real_connect(
                    $this->host,
                    $this->username,
                    $this->password,
                    $this->database,
                    $this->port,
                    null,
                    $flags
                );
                if ($connected && !$mysqli->connect_errno) {
                    @$mysqli->set_charset('utf8mb4');
                    $this->conn = $mysqli;
                } else {
                    $this->last_error = $mysqli->connect_error ?: 'Cannot connect to database server';
                    $this->conn = null;
                }
            } catch (\Throwable $e) {
                $this->last_error = $e->getMessage();
                $this->conn = null;
            }
        }
    }

    public function __destruct(){
        if ($this->conn instanceof mysqli) {
            @$this->conn->close();
        }
    }
}
?>
