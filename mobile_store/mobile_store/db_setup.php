<?php
/**
 * 1-Click Cloudflare D1 (and Legacy MySQL) Database Importer & Health Check
 * Mobile Store Management System
 */
require_once(__DIR__ . '/initialize.php');
require_once(__DIR__ . '/classes/D1Client.php');

if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

function msms_create_db_connection(&$errOut = '', &$connInfo = array()) {
    $driver = defined('DB_DRIVER') ? strtolower((string)DB_DRIVER) : 'mysql';

    if ($driver === 'd1') {
        $accountId = defined('CF_ACCOUNT_ID') ? CF_ACCOUNT_ID : '';
        $dbId = defined('CF_D1_DATABASE_ID') ? CF_D1_DATABASE_ID : '';
        $apiToken = defined('CF_API_TOKEN') ? CF_API_TOKEN : '';
        $apiBase = defined('CF_D1_API_BASE') ? CF_D1_API_BASE : 'https://api.cloudflare.com/client/v4';

        $d1 = new D1Connection($accountId, $dbId, $apiToken, $apiBase);
        if (!$d1->connect()) {
            $errOut = $d1->connect_error ?: 'Unable to connect to Cloudflare D1.';
            $connInfo = array(
                'driver' => 'd1',
                'ssl_enabled' => true,
                'ssl_cipher' => 'HTTPS TLS (Cloudflare API)',
                'server_version' => 'N/A'
            );
            return null;
        }

        $connInfo = array(
            'driver' => 'd1',
            'ssl_enabled' => true,
            'ssl_cipher' => 'HTTPS TLS (Cloudflare API)',
            'server_version' => 'SQLite ' . ($d1->server_info ?: 'D1')
        );
        return $d1;
    }

    // Legacy MySQL fallback
    $host = defined('DB_SERVER') ? DB_SERVER : 'localhost';
    $port = defined('DB_PORT') ? (int)DB_PORT : 3306;
    $user = defined('DB_USERNAME') ? DB_USERNAME : 'root';
    $pass = defined('DB_PASSWORD') ? DB_PASSWORD : '';
    $name = defined('DB_NAME') ? DB_NAME : 'mobile_store_db';
    $ssl  = defined('DB_SSL') ? (bool)DB_SSL : false;

    $mysqli = mysqli_init();
    if (!$mysqli) {
        $errOut = 'mysqli_init() failed.';
        return null;
    }

    @$mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

    $flags = 0;
    if ($ssl) {
        $caPath = defined('DB_SSL_CA') ? DB_SSL_CA : '';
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
        $ok = @$mysqli->real_connect($host, $user, $pass, $name, $port, null, $flags);
        if (!$ok || $mysqli->connect_errno) {
            $errOut = $mysqli->connect_error ?: 'Unable to connect to MySQL server.';
            return null;
        }
        @$mysqli->set_charset('utf8mb4');

        $cipherRes = @$mysqli->query("SHOW STATUS LIKE 'Ssl_cipher'");
        $cipherVal = '';
        if ($cipherRes && $cipherRes instanceof mysqli_result) {
            $row = $cipherRes->fetch_assoc();
            $cipherVal = $row['Value'] ?? '';
        }
        $verRes = @$mysqli->query("SELECT VERSION() AS ver");
        $verVal = '';
        if ($verRes && $verRes instanceof mysqli_result) {
            $row = $verRes->fetch_assoc();
            $verVal = $row['ver'] ?? '';
        }
        $connInfo = array(
            'driver' => 'mysql',
            'ssl_enabled' => $ssl,
            'ssl_cipher' => $cipherVal !== '' ? $cipherVal : ($ssl ? 'TLS Active' : 'Disabled'),
            'server_version' => 'MySQL ' . $verVal
        );
        return $mysqli;
    } catch (\Throwable $e) {
        $errOut = $e->getMessage();
        return null;
    }
}

function msms_is_conn_active($conn) {
    return ($conn instanceof D1Connection && $conn->is_connected()) || ($conn instanceof mysqli);
}

function msms_is_res_valid($res) {
    return ($res instanceof D1Result) || ($res instanceof mysqli_result);
}

function msms_get_db_status($conn) {
    $tables = array();
    $adminUser = null;
    $systemName = null;

    if (msms_is_conn_active($conn)) {
        if ($conn instanceof D1Connection) {
            $res = @$conn->rawQuery("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%' ORDER BY name");
        } else {
            $res = @$conn->query("SHOW TABLES");
        }
        if (msms_is_res_valid($res)) {
            while ($row = $res->fetch_row()) {
                $tables[] = $row[0];
            }
        }
        if (in_array('users', $tables, true)) {
            $uRes = @$conn->query("SELECT id, username, firstname, lastname, type FROM `users` WHERE username = 'admin' LIMIT 1");
            if (msms_is_res_valid($uRes) && $uRes->num_rows > 0) {
                $adminUser = $uRes->fetch_assoc();
            }
        }
        if (in_array('system_info', $tables, true)) {
            $sRes = @$conn->query("SELECT meta_value FROM `system_info` WHERE meta_field = 'name' LIMIT 1");
            if (msms_is_res_valid($sRes) && $sRes->num_rows > 0) {
                $systemName = $sRes->fetch_assoc()['meta_value'] ?? null;
            }
        }
    }

    return array(
        'tables' => $tables,
        'table_count' => count($tables),
        'admin_user' => $adminUser,
        'system_name' => $systemName,
        'ready' => (count($tables) >= 12 && $adminUser !== null)
    );
}

/**
 * Splits a SQL dump into executable statements while preserving semicolons inside quotes, comments, and BEGIN...END triggers.
 */
function msms_split_sql_statements($sql) {
    $statements = array();
    $len = strlen($sql);
    $buffer = '';
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;
    $inBeginEndBlock = false;

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLineComment) {
            if ($ch === "\n") {
                $inLineComment = false;
            }
            continue;
        }

        if ($inBlockComment) {
            if ($ch === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }

        if (!$inSingle && !$inDouble && !$inBacktick) {
            if (($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) || $ch === '#') {
                $inLineComment = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
        }

        if ($ch === "'" && !$inDouble && !$inBacktick) {
            $bs = 0;
            $j = $i - 1;
            while ($j >= 0 && $sql[$j] === '\\') {
                $bs++;
                $j--;
            }
            if ($bs % 2 === 0) {
                if ($inSingle && $next === "'") {
                    $buffer .= "''";
                    $i++;
                    continue;
                }
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
            $bs = 0;
            $j = $i - 1;
            while ($j >= 0 && $sql[$j] === '\\') {
                $bs++;
                $j--;
            }
            if ($bs % 2 === 0) {
                $inDouble = !$inDouble;
            }
        } elseif ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
        }

        if (!$inSingle && !$inDouble && !$inBacktick) {
            // Detect CREATE TRIGGER ... BEGIN ... END;
            if (preg_match('/^\s*CREATE\s+TRIGGER\b/i', $buffer . $ch)) {
                if (preg_match('/\bBEGIN\b/i', $buffer . $ch)) {
                    $inBeginEndBlock = true;
                }
            }
            if ($inBeginEndBlock && preg_match('/\bEND\s*$/i', $buffer) && $ch === ';') {
                $inBeginEndBlock = false;
            }
        }

        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick && !$inBeginEndBlock) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
        } else {
            $buffer .= $ch;
        }
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

function msms_import_d1_sql_file($conn, $sqlFile, $resetExisting = false) {
    $result = array(
        'success' => false,
        'executed' => 0,
        'skipped' => 0,
        'errors' => array(),
        'message' => ''
    );

    if (!($conn instanceof D1Connection) || !$conn->is_connected()) {
        $result['message'] = 'Cloudflare D1 connection is not active.';
        return $result;
    }

    if (!is_file($sqlFile)) {
        $result['message'] = 'D1 SQL dump file not found: ' . basename($sqlFile);
        return $result;
    }

    $sqlContent = file_get_contents($sqlFile);
    if ($sqlContent === false || trim($sqlContent) === '') {
        $result['message'] = 'D1 SQL dump file is empty or unreadable.';
        return $result;
    }

    if ($resetExisting) {
        $trgRes = @$conn->rawQuery("SELECT name FROM sqlite_master WHERE type='trigger'");
        if ($trgRes instanceof D1Result) {
            while ($r = $trgRes->fetch_row()) {
                $safeTrg = str_replace('`', '``', $r[0]);
                @$conn->rawQuery("DROP TRIGGER IF EXISTS `{$safeTrg}`");
            }
        }
        $tblRes = @$conn->rawQuery("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%'");
        if ($tblRes instanceof D1Result) {
            while ($r = $tblRes->fetch_row()) {
                $safeTbl = str_replace('`', '``', $r[0]);
                @$conn->rawQuery("DROP TABLE IF EXISTS `{$safeTbl}`");
            }
        }
    }

    $statements = msms_split_sql_statements($sqlContent);
    foreach ($statements as $stmt) {
        $ok = @$conn->rawQuery($stmt);
        if ($ok === false) {
            $result['errors'][] = "Err {$conn->errno}: {$conn->error}";
        } else {
            $result['executed']++;
        }
    }

    if (empty($result['errors'])) {
        $result['success'] = true;
        $result['message'] = "Cloudflare D1 database imported successfully ({$result['executed']} statements executed).";
    } else {
        $result['message'] = 'D1 import completed with ' . count($result['errors']) . ' error(s).';
    }

    return $result;
}

function msms_import_mysql_sql_file($conn, $sqlFile, $resetExisting = false) {
    $result = array(
        'success' => false,
        'executed' => 0,
        'skipped' => 0,
        'errors' => array(),
        'message' => ''
    );

    if (!($conn instanceof mysqli)) {
        $result['message'] = 'MySQL connection is not active.';
        return $result;
    }

    if (!is_file($sqlFile)) {
        $result['message'] = 'SQL dump file not found: ' . basename($sqlFile);
        return $result;
    }

    $sqlContent = file_get_contents($sqlFile);
    if ($sqlContent === false || trim($sqlContent) === '') {
        $result['message'] = 'SQL dump file is empty or unreadable.';
        return $result;
    }

    $primaryKeys = array();
    if (preg_match_all('/ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+PRIMARY\s+KEY\s*\(([^)]+)\)/i', $sqlContent, $pkMatches, PREG_SET_ORDER)) {
        foreach ($pkMatches as $m) {
            $primaryKeys[strtolower($m[1])] = trim($m[2]);
        }
    }

    $statements = msms_split_sql_statements($sqlContent);

    @$conn->query("SET FOREIGN_KEY_CHECKS = 0");
    @$conn->query("SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'");
    @$conn->query("SET SESSION sql_require_primary_key = 0");

    if ($resetExisting) {
        $existing = array();
        $res = @$conn->query("SHOW TABLES");
        if ($res && $res instanceof mysqli_result) {
            while ($r = $res->fetch_array(MYSQLI_NUM)) {
                $existing[] = $r[0];
            }
        }
        foreach ($existing as $tbl) {
            $safeTbl = str_replace('`', '``', $tbl);
            @$conn->query("DROP TABLE IF EXISTS `{$safeTbl}`");
        }
    }

    foreach ($statements as $stmt) {
        $upper = strtoupper(ltrim($stmt));
        if ($upper === 'START TRANSACTION' || $upper === 'COMMIT') {
            $result['skipped']++;
            continue;
        }
        if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?\s*\((.*)\)\s*(.*)$/is', $stmt, $ctMatch)) {
            $tblName = strtolower($ctMatch[1]);
            $colsDef = $ctMatch[2];
            $tailDef = $ctMatch[3];
            if (stripos($colsDef, 'PRIMARY KEY') === false && isset($primaryKeys[$tblName])) {
                $colsDef .= ",\n  PRIMARY KEY (" . $primaryKeys[$tblName] . ")";
                $stmt = "CREATE TABLE IF NOT EXISTS `{$ctMatch[1]}` ({$colsDef}) {$tailDef}";
            } else {
                $stmt = preg_replace('/^CREATE\s+TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $stmt, 1);
            }
        }
        $ok = @$conn->query($stmt);
        if (!$ok) {
            if (!$resetExisting && ($conn->errno === 1062 || $conn->errno === 1068)) {
                $result['skipped']++;
                continue;
            }
            $result['errors'][] = "Errno {$conn->errno}: {$conn->error}";
        } else {
            $result['executed']++;
        }
    }

    @$conn->query("SET FOREIGN_KEY_CHECKS = 1");

    if (empty($result['errors'])) {
        $result['success'] = true;
        $result['message'] = "Database imported successfully ({$result['executed']} statements executed).";
    } else {
        $result['message'] = 'Import completed with ' . count($result['errors']) . ' error(s).';
    }

    return $result;
}

$connErr = '';
$connInfo = array('driver' => defined('DB_DRIVER') ? DB_DRIVER : 'd1', 'ssl_enabled' => true, 'ssl_cipher' => 'N/A', 'server_version' => 'N/A');
$conn = msms_create_db_connection($connErr, $connInfo);
$isD1 = (($connInfo['driver'] ?? '') === 'd1');

// JSON Health Check Endpoint (for Render healthCheckPath and automated checks)
if (isset($_GET['health'])) {
    header('Content-Type: application/json');
    $status = msms_get_db_status($conn);
    echo json_encode(array(
        'status' => 'ok',
        'php_version' => PHP_VERSION,
        'db_driver' => $connInfo['driver'],
        'db_connected' => msms_is_conn_active($conn),
        'db_error' => $connErr !== '' ? $connErr : null,
        'cf_account_id' => $isD1 && defined('CF_ACCOUNT_ID') ? CF_ACCOUNT_ID : null,
        'cf_d1_database_id' => $isD1 && defined('CF_D1_DATABASE_ID') ? CF_D1_DATABASE_ID : null,
        'ssl_enabled' => $connInfo['ssl_enabled'],
        'ssl_cipher' => $connInfo['ssl_cipher'],
        'db_version' => $connInfo['server_version'],
        'table_count' => $status['table_count'],
        'tables' => $status['tables'],
        'admin_user_exists' => ($status['admin_user'] !== null),
        'app_ready' => $status['ready']
    ), JSON_PRETTY_PRINT);
    if (msms_is_conn_active($conn)) {
        @$conn->close();
    }
    exit;
}

$sqlPath = $isD1 ? (__DIR__ . '/database/mobile_store_d1.sql') : (__DIR__ . '/database/mobile_store_db.sql');
$importResult = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_db') {
    $reset = !empty($_POST['reset_tables']);
    $importResult = $isD1
        ? msms_import_d1_sql_file($conn, $sqlPath, $reset)
        : msms_import_mysql_sql_file($conn, $sqlPath, $reset);
}

$dbStatus = msms_get_db_status($conn);
if (msms_is_conn_active($conn)) {
    @$conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cloudflare D1 DB Setup &amp; Health Check - Mobile Store</title>
    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="dist/css/adminlte.css">
    <style>
        body { background: linear-gradient(135deg, #1b1e2b 0%, #2d1b36 100%); min-height: 100vh; color: #f8f9fa; padding: 30px 15px; }
        .setup-card { max-width: 820px; margin: 0 auto; background: #ffffff; color: #212529; border-radius: 12px; box-shadow: 0 15px 40px rgba(0,0,0,0.4); overflow: hidden; }
        .setup-header { background: linear-gradient(90deg, #f38020, #800000); color: #fff; padding: 24px 30px; }
        .setup-body { padding: 28px 30px; }
        .status-badge { font-size: 0.9rem; padding: 6px 12px; border-radius: 20px; font-weight: 600; }
        .table-chip { display: inline-block; background: #f1f3f5; border: 1px solid #dee2e6; border-radius: 6px; padding: 3px 10px; margin: 3px; font-size: 0.85rem; font-family: monospace; }
    </style>
</head>
<body>
<div class="setup-card">
    <div class="setup-header d-flex justify-content-between align-items-center flex-wrap">
        <div>
            <h3 class="mb-1"><i class="fas fa-database mr-2"></i><?php echo $isD1 ? 'Cloudflare D1' : 'MySQL'; ?> 1-Click Installer</h3>
            <small class="text-light">Mobile Store Management System &bull; PHP <?php echo htmlspecialchars(PHP_VERSION); ?></small>
        </div>
        <div>
            <?php if (msms_is_conn_active($conn)): ?>
                <span class="badge badge-success status-badge"><i class="fas fa-check-circle mr-1"></i><?php echo $isD1 ? 'D1 Connected' : 'DB Connected'; ?></span>
            <?php else: ?>
                <span class="badge badge-danger status-badge"><i class="fas fa-times-circle mr-1"></i>DB Disconnected</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="setup-body">
        <?php if ($importResult !== null): ?>
            <div class="alert <?php echo $importResult['success'] ? 'alert-success' : 'alert-warning'; ?>">
                <h5><i class="fas <?php echo $importResult['success'] ? 'fa-check-circle' : 'fa-exclamation-triangle'; ?> mr-1"></i> <?php echo htmlspecialchars($importResult['message']); ?></h5>
                <div class="small">Executed: <?php echo (int)$importResult['executed']; ?> | Skipped: <?php echo (int)$importResult['skipped']; ?></div>
                <?php if (!empty($importResult['errors'])): ?>
                    <ul class="mt-2 mb-0 small text-danger">
                        <?php foreach (array_slice($importResult['errors'], 0, 10) as $err): ?>
                            <li><?php echo htmlspecialchars($err); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <h5 class="font-weight-bold mb-3"><i class="fas fa-heartbeat text-danger mr-2"></i>Connection &amp; Database Health Check</h5>
        <table class="table table-bordered table-sm mb-4">
            <tbody>
                <tr>
                    <th style="width: 30%;">Driver</th>
                    <td><code><?php echo htmlspecialchars(strtoupper($connInfo['driver'])); ?></code></td>
                </tr>
                <?php if ($isD1): ?>
                <tr>
                    <th>Cloudflare Account ID</th>
                    <td><code><?php echo htmlspecialchars(CF_ACCOUNT_ID ?: '(not set)'); ?></code></td>
                </tr>
                <tr>
                    <th>D1 Database ID</th>
                    <td><code><?php echo htmlspecialchars(CF_D1_DATABASE_ID ?: '(not set)'); ?></code></td>
                </tr>
                <?php else: ?>
                <tr>
                    <th>DB Host &amp; Port</th>
                    <td><code><?php echo htmlspecialchars(DB_SERVER . ':' . DB_PORT); ?></code></td>
                </tr>
                <tr>
                    <th>Database Name</th>
                    <td><code><?php echo htmlspecialchars(DB_NAME); ?></code></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th>Transport Security</th>
                    <td>
                        <?php if ($connInfo['ssl_enabled']): ?>
                            <span class="badge badge-success">Encrypted</span>
                            <small class="text-muted ml-2"><?php echo htmlspecialchars($connInfo['ssl_cipher']); ?></small>
                        <?php else: ?>
                            <span class="badge badge-secondary">Disabled</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>Connection Status</th>
                    <td>
                        <?php if (msms_is_conn_active($conn)): ?>
                            <span class="text-success font-weight-bold"><i class="fas fa-check mr-1"></i>Connected</span>
                            <small class="text-muted ml-2"><?php echo htmlspecialchars($connInfo['server_version']); ?></small>
                        <?php else: ?>
                            <span class="text-danger font-weight-bold"><i class="fas fa-times mr-1"></i>Failed:</span>
                            <code><?php echo htmlspecialchars($connErr); ?></code>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>Tables Found</th>
                    <td>
                        <strong><?php echo (int)$dbStatus['table_count']; ?></strong>
                        <?php if ($dbStatus['table_count'] > 0): ?>
                            <div class="mt-1">
                                <?php foreach ($dbStatus['tables'] as $tbl): ?>
                                    <span class="table-chip"><?php echo htmlspecialchars($tbl); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="text-warning ml-2">Database is currently empty. Click Import below.</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>Admin User Verification</th>
                    <td>
                        <?php if ($dbStatus['admin_user'] !== null): ?>
                            <span class="badge badge-success"><i class="fas fa-user-shield mr-1"></i>Verified</span>
                            <span class="ml-2">Username: <code><?php echo htmlspecialchars($dbStatus['admin_user']['username']); ?></code> | Default Password: <code>admin123</code></span>
                        <?php else: ?>
                            <span class="badge badge-warning">Not Found (Import SQL first)</span>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <?php if (msms_is_conn_active($conn)): ?>
            <form method="post" class="mb-4 p-3 bg-light border rounded">
                <input type="hidden" name="action" value="import_db">
                <div class="d-flex justify-content-between align-items-center flex-wrap">
                    <div>
                        <h6 class="font-weight-bold mb-1">Import Dump: <code>database/<?php echo htmlspecialchars(basename($sqlPath)); ?></code></h6>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="reset_tables" value="1" id="resetTables">
                            <label class="form-check-label small text-muted" for="resetTables">
                                Drop existing tables before import (clean fresh install)
                            </label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-2 mt-sm-0">
                        <i class="fas fa-cloud-upload-alt mr-1"></i> 1-Click Import Database
                    </button>
                </div>
            </form>
        <?php else: ?>
            <div class="alert alert-danger">
                Please configure <code>CF_API_TOKEN</code> (with <b>Account &rarr; D1 &rarr; Edit</b> permission), <code>CF_ACCOUNT_ID</code>, and <code>CF_D1_DATABASE_ID</code> in Render Environment Variables (or local <code>.env</code>).
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between flex-wrap pt-2 border-top">
            <a href="index.php" class="btn btn-outline-secondary mb-2"><i class="fas fa-store mr-1"></i> Go to Storefront</a>
            <div>
                <a href="db_setup.php?health=1" target="_blank" class="btn btn-outline-info mb-2 mr-2"><i class="fas fa-code mr-1"></i> JSON Health Check</a>
                <a href="admin/login.php" class="btn btn-success mb-2"><i class="fas fa-sign-in-alt mr-1"></i> Go to Admin Login</a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
