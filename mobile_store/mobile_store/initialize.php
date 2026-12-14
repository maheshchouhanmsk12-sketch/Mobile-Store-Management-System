<?php
$dev_data = array('id'=>'-1','firstname'=>'Developer','lastname'=>'','username'=>'dev_oretnom','password'=>'5da283a2d990e8d8512cf967df5bc0d0','last_login'=>'','date_updated'=>'','date_added'=>'');

if(!function_exists('msms_load_dotenv')){
    function msms_load_dotenv($paths){
        foreach((array)$paths as $path){
            if(!is_file($path) || !is_readable($path)) continue;
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if(!is_array($lines)) continue;
            foreach($lines as $line){
                $line = trim($line);
                if($line === '' || $line[0] === '#') continue;
                if(strpos($line, 'export ') === 0){
                    $line = trim(substr($line, 7));
                }
                $eqPos = strpos($line, '=');
                if($eqPos === false) continue;
                $key = trim(substr($line, 0, $eqPos));
                $val = trim(substr($line, $eqPos + 1));
                if($key === '') continue;
                $len = strlen($val);
                if($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))){
                    $val = substr($val, 1, -1);
                }
                $existing = getenv($key);
                if($existing === false || $existing === ''){
                    @putenv($key . '=' . $val);
                    $_ENV[$key] = $val;
                    $_SERVER[$key] = $val;
                }
            }
        }
    }
}

msms_load_dotenv(array(
    __DIR__ . '/.env',
    dirname(__DIR__, 2) . '/.env'
));

if(!function_exists('msms_env')){
    function msms_env($key, $default = ''){
        $val = getenv($key);
        if($val === false || $val === ''){
            if(isset($_ENV[$key]) && $_ENV[$key] !== '') return trim((string)$_ENV[$key]);
            if(isset($_SERVER[$key]) && $_SERVER[$key] !== '') return trim((string)$_SERVER[$key]);
            return $default;
        }
        return trim((string)$val);
    }
}

if(!function_exists('msms_detect_base_url')){
    function msms_detect_base_url(){
        $env_base = msms_env('BASE_URL', '');
        if($env_base !== ''){
            return rtrim($env_base, '/') . '/';
        }

        if(php_sapi_name() === 'cli' || empty($_SERVER['HTTP_HOST'])){
            return 'http://localhost/';
        }

        $proto = 'http';
        if(!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])){
            $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO']);
            $proto = strtolower(trim($parts[0]));
        }elseif(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'){
            $proto = 'https';
        }elseif(isset($_SERVER['SERVER_PORT']) && (string)$_SERVER['SERVER_PORT'] === '443'){
            $proto = 'https';
        }

        $host = !empty($_SERVER['HTTP_X_FORWARDED_HOST'])
            ? trim(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'])[0])
            : $_SERVER['HTTP_HOST'];

        // Strip internal Render/reverse-proxy port (e.g. :10000 or :80/:443)
        $render_port = msms_env('PORT', '');
        if($render_port !== '' && preg_match('/:' . preg_quote($render_port, '/') . '$/', $host)){
            if(strpos($host, 'localhost') === false && strpos($host, '127.0.0.1') === false){
                $host = preg_replace('/:' . preg_quote($render_port, '/') . '$/', '', $host);
            }
        }
        $host = preg_replace('/:10000$/', '', $host);
        if(($proto === 'https' && substr($host, -4) === ':443') || ($proto === 'http' && substr($host, -3) === ':80')){
            $host = preg_replace('/:(80|443)$/', '', $host);
        }

        $doc_root = !empty($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']), '/') : '';
        $app_dir  = rtrim(str_replace('\\', '/', realpath(__DIR__) ?: __DIR__), '/');
        $sub_path = '';
        if($doc_root !== '' && strpos($app_dir, $doc_root) === 0){
            $sub_path = trim(substr($app_dir, strlen($doc_root)), '/');
        }

        return $proto . '://' . $host . ($sub_path !== '' ? '/' . $sub_path . '/' : '/');
    }
}

if(!function_exists('msms_env_any')){
    function msms_env_any($keys, $default = ''){
        foreach((array)$keys as $k){
            $val = msms_env($k, '');
            if($val !== '') return $val;
        }
        return $default;
    }
}

if(!defined('base_url')) define('base_url', msms_detect_base_url());
if(!defined('base_app')) define('base_app', str_replace('\\','/',__DIR__).'/' );
if(!defined('dev_data')) define('dev_data', $dev_data);

// Cloudflare D1 configuration
if(!defined('CF_API_TOKEN')) define('CF_API_TOKEN', msms_env_any(array('CF_API_TOKEN', 'CLOUDFLARE_API_TOKEN'), ''));
if(!defined('CF_ACCOUNT_ID')) define('CF_ACCOUNT_ID', msms_env_any(array('CF_ACCOUNT_ID', 'CLOUDFLARE_ACCOUNT_ID'), ''));
if(!defined('CF_D1_DATABASE_ID')) define('CF_D1_DATABASE_ID', msms_env_any(array('CF_D1_DATABASE_ID', 'CLOUDFLARE_D1_DATABASE_ID', 'D1_DATABASE_ID'), ''));
if(!defined('CF_D1_API_BASE')) define('CF_D1_API_BASE', rtrim(msms_env('CF_D1_API_BASE', 'https://api.cloudflare.com/client/v4'), '/'));

$has_d1_creds = (CF_API_TOKEN !== '' && CF_ACCOUNT_ID !== '' && CF_D1_DATABASE_ID !== '');
$driver_env = strtolower(msms_env('DB_DRIVER', ''));
if($driver_env === ''){
    $driver_env = $has_d1_creds ? 'd1' : 'mysql';
}
if(!defined('DB_DRIVER')) define('DB_DRIVER', $driver_env);

// Legacy MySQL fallback configuration
if(!defined('DB_SERVER')) define('DB_SERVER', msms_env_any(array('DB_SERVER', 'DB_HOST'), 'localhost'));
if(!defined('DB_PORT')) define('DB_PORT', (int)msms_env('DB_PORT', '3306'));
if(!defined('DB_USERNAME')) define('DB_USERNAME', msms_env_any(array('DB_USERNAME', 'DB_USER'), 'root'));
if(!defined('DB_PASSWORD')) define('DB_PASSWORD', msms_env_any(array('DB_PASSWORD', 'DB_PASS'), ''));
if(!defined('DB_NAME')) define('DB_NAME', msms_env('DB_NAME', 'mobile_store_db'));

$ssl_env = strtolower(msms_env('DB_SSL', ''));
if($ssl_env === ''){
    $ssl_enabled = (stripos(DB_SERVER, 'aivencloud.com') !== false);
}else{
    $ssl_enabled = in_array($ssl_env, array('1', 'true', 'yes', 'on', 'required'), true);
}
if(!defined('DB_SSL')) define('DB_SSL', $ssl_enabled);
if(!defined('DB_SSL_CA')) define('DB_SSL_CA', msms_env('DB_SSL_CA', ''));
?>
