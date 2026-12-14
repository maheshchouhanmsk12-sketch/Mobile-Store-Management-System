<?php
if(!defined('DB_DRIVER')){
    require_once(__DIR__ . "/../initialize.php");
}
require_once(__DIR__ . "/D1Client.php");

if(!function_exists('msms_is_db_connected')){
    function msms_is_db_connected($conn){
        return ($conn instanceof D1Connection && $conn->is_connected()) || ($conn instanceof mysqli);
    }
}

if(!function_exists('msms_is_db_result')){
    function msms_is_db_result($res){
        return ($res instanceof D1Result) || ($res instanceof mysqli_result);
    }
}

if(!function_exists('msms_resolve_md5_id')){
    function msms_resolve_md5_id($conn, $table, $hash){
        if(!msms_is_db_connected($conn)){
            return null;
        }
        $hash = strtolower(trim((string)$hash));
        if($hash === '' || !preg_match('/^[a-f0-9]{32}$/', $hash)){
            return null;
        }
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$table);
        $res = @$conn->query("SELECT id FROM `{$safeTable}`");
        if(msms_is_db_result($res)){
            while($r = $res->fetch_assoc()){
                if(md5((string)$r['id']) === $hash){
                    return (int)$r['id'];
                }
            }
        }
        return null;
    }
}

class DBConnection{

    private $driver;
    private $host;
    private $port;
    private $username;
    private $password;
    private $database;
    private $use_ssl;

    public $conn;
    public $last_error = '';

    public function __construct(){
        $this->driver = defined('DB_DRIVER') ? strtolower((string)DB_DRIVER) : 'mysql';

        if (!isset($this->conn)) {
            if ($this->driver === 'd1') {
                $accountId = defined('CF_ACCOUNT_ID') ? CF_ACCOUNT_ID : '';
                $dbId = defined('CF_D1_DATABASE_ID') ? CF_D1_DATABASE_ID : '';
                $apiToken = defined('CF_API_TOKEN') ? CF_API_TOKEN : '';
                $apiBase = defined('CF_D1_API_BASE') ? CF_D1_API_BASE : 'https://api.cloudflare.com/client/v4';

                $d1 = new D1Connection($accountId, $dbId, $apiToken, $apiBase);
                if ($d1->connect()) {
                    $this->conn = $d1;
                } else {
                    $this->last_error = $d1->connect_error ?: 'Unable to connect to Cloudflare D1';
                    $this->conn = null;
                }
                return;
            }

            // Legacy MySQLi connection fallback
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
        if ($this->conn instanceof mysqli || $this->conn instanceof D1Connection) {
            @$this->conn->close();
        }
    }
}
?>
