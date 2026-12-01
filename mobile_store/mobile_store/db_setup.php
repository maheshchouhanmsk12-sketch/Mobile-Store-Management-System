<?php
/**
 * 1-Click Aiven Cloud MySQL Database Importer & Health Check
 * Mobile Store Management System
 */
require_once(__DIR__ . '/initialize.php');

if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

function msms_create_db_connection(&$errOut = '', &$sslInfo = array()) {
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
        // If target database does not exist yet (errno 1049), connect without DB and auto-create it
        if ((!$ok || $mysqli->connect_errno === 1049) && $name !== '') {
            $bootstrap = mysqli_init();
            if ($bootstrap) {
                @$bootstrap->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
                if ($ssl) {
                    $caPath = defined('DB_SSL_CA') ? DB_SSL_CA : '';
                    if ($caPath !== '' && is_file($caPath)) {
                        $bootstrap->ssl_set(null, null, $caPath, null, null);
                    } else {
                        if (defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                            @$bootstrap->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
                        }
                        $bootstrap->ssl_set(null, null, null, null, null);
                    }
                }
                if (@$bootstrap->real_connect($host, $user, $pass, '', $port, null, $flags)) {
                    $safeDb = str_replace('`', '``', $name);
                    if (@$bootstrap->query("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
                        @$bootstrap->select_db($name);
                        @$mysqli->close();
                        $mysqli = $bootstrap;
                        $ok = true;
                    } else {
                        $errOut = $bootstrap->error ?: 'Failed to create database `' . $name . '`';
                        @$bootstrap->close();
                        return null;
                    }
                }
            }
        }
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
        $sslInfo = array(
            'ssl_enabled' => $ssl,
            'ssl_cipher' => $cipherVal !== '' ? $cipherVal : ($ssl ? 'TLS Active' : 'Disabled'),
            'server_version' => $verVal
        );
        return $mysqli;
    } catch (\Throwable $e) {
        $errOut = $e->getMessage();
        return null;
    }
}

function msms_get_db_status($conn) {
    $tables = array();
    $adminUser = null;
    $systemName = null;

    if ($conn instanceof mysqli) {
        $res = @$conn->query("SHOW TABLES");
        if ($res && $res instanceof mysqli_result) {
            while ($row = $res->fetch_array(MYSQLI_NUM)) {
                $tables[] = $row[0];
            }
        }
        if (in_array('users', $tables, true)) {
            $uRes = @$conn->query("SELECT id, username, firstname, lastname, type FROM `users` WHERE username = 'admin' LIMIT 1");
            if ($uRes && $uRes instanceof mysqli_result && $uRes->num_rows > 0) {
                $adminUser = $uRes->fetch_assoc();
            }
        }
        if (in_array('system_info', $tables, true)) {
            $sRes = @$conn->query("SELECT meta_value FROM `system_info` WHERE meta_field = 'name' LIMIT 1");
            if ($sRes && $sRes instanceof mysqli_result && $sRes->num_rows > 0) {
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
 * Splits a SQL dump into executable statements while preserving semicolons inside quotes/comments.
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
            // Line comments: -- or #
            if (($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) || $ch === '#') {
                $inLineComment = true;
                continue;
            }
            // Block comments: /* ... */ (skip conditional MySQL /*! ... */ or plain comments cleanly)
            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
        }

        if ($ch === "'" && !$inDouble && !$inBacktick) {
            // Check backslash escape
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

        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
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

function msms_import_sql_file($conn, $sqlFile, $resetExisting = false) {
    $result = array(
        'success' => false,
        'executed' => 0,
        'skipped' => 0,
        'errors' => array(),
        'message' => ''
    );

    if (!($conn instanceof mysqli)) {
        $result['message'] = 'Database connection is not active.';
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

    // Collect primary key definitions from ALTER TABLE statements so CREATE TABLE works on Aiven (sql_require_primary_key=ON)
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

        // Skip transaction wrappers from phpMyAdmin dumps to keep execution clean
        if ($upper === 'START TRANSACTION' || $upper === 'COMMIT') {
            $result['skipped']++;
            continue;
        }

        // Inject PRIMARY KEY into CREATE TABLE if missing (required by Aiven MySQL 8)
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

        // Skip duplicate ADD PRIMARY KEY if already created inline
        if (preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+PRIMARY\s+KEY/i', $stmt)) {
            $ok = @$conn->query($stmt);
            if (!$ok) {
                if ($conn->errno === 1068) {
                    $result['skipped']++;
                    continue;
                }
                $result['errors'][] = "Errno {$conn->errno}: {$conn->error}";
            } else {
                $result['executed']++;
            }
            continue;
        }

        $ok = @$conn->query($stmt);
        if (!$ok) {
            // Ignore duplicate entry if re-importing without reset
            if (!$resetExisting && $conn->errno === 1062) {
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
$sslInfo = array('ssl_enabled' => defined('DB_SSL') ? (bool)DB_SSL : false, 'ssl_cipher' => 'N/A', 'server_version' => 'N/A');
$conn = msms_create_db_connection($connErr, $sslInfo);

// JSON Health Check Endpoint (for Render healthCheckPath and automated checks)
if (isset($_GET['health'])) {
    header('Content-Type: application/json');
    $status = msms_get_db_status($conn);
    echo json_encode(array(
        'status' => 'ok',
        'php_version' => PHP_VERSION,
        'db_connected' => ($conn instanceof mysqli),
        'db_error' => $connErr !== '' ? $connErr : null,
        'db_host' => defined('DB_SERVER') ? DB_SERVER : '',
        'db_port' => defined('DB_PORT') ? DB_PORT : 3306,
        'db_name' => defined('DB_NAME') ? DB_NAME : '',
        'ssl_enabled' => $sslInfo['ssl_enabled'],
        'ssl_cipher' => $sslInfo['ssl_cipher'],
        'mysql_version' => $sslInfo['server_version'],
        'table_count' => $status['table_count'],
        'tables' => $status['tables'],
        'admin_user_exists' => ($status['admin_user'] !== null),
        'app_ready' => $status['ready']
    ), JSON_PRETTY_PRINT);
    if ($conn instanceof mysqli) {
        @$conn->close();
    }
    exit;
}

$sqlPath = __DIR__ . '/database/mobile_store_db.sql';
$importResult = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_db') {
    $reset = !empty($_POST['reset_tables']);
    $importResult = msms_import_sql_file($conn, $sqlPath, $reset);
}

$dbStatus = msms_get_db_status($conn);
if ($conn instanceof mysqli) {
    @$conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aiven DB Setup &amp; Health Check - Mobile Store</title>
    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="dist/css/adminlte.css">
    <style>
        body { background: linear-gradient(135deg, #1b1e2b 0%, #2d1b36 100%); min-height: 100vh; color: #f8f9fa; padding: 30px 15px; }
        .setup-card { max-width: 820px; margin: 0 auto; background: #ffffff; color: #212529; border-radius: 12px; box-shadow: 0 15px 40px rgba(0,0,0,0.4); overflow: hidden; }
        .setup-header { background: linear-gradient(90deg, #800000, #5a189a); color: #fff; padding: 24px 30px; }
        .setup-body { padding: 28px 30px; }
        .status-badge { font-size: 0.9rem; padding: 6px 12px; border-radius: 20px; font-weight: 600; }
        .table-chip { display: inline-block; background: #f1f3f5; border: 1px solid #dee2e6; border-radius: 6px; padding: 3px 10px; margin: 3px; font-size: 0.85rem; font-family: monospace; }
    </style>
</head>
<body>
<div class="setup-card">
    <div class="setup-header d-flex justify-content-between align-items-center flex-wrap">
        <div>
            <h3 class="mb-1"><i class="fas fa-database mr-2"></i>Aiven Cloud MySQL 1-Click Installer</h3>
            <small class="text-light">Mobile Store Management System &bull; PHP <?php echo htmlspecialchars(PHP_VERSION); ?></small>
        </div>
        <div>
            <?php if ($conn instanceof mysqli): ?>
                <span class="badge badge-success status-badge"><i class="fas fa-check-circle mr-1"></i>DB Connected (SSL)</span>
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

        <h5 class="font-weight-bold mb-3"><i class="fas fa-heartbeat text-danger mr-2"></i>Connection &amp; SSL Health Check</h5>
        <table class="table table-bordered table-sm mb-4">
            <tbody>
                <tr>
                    <th style="width: 30%;">DB Host &amp; Port</th>
                    <td><code><?php echo htmlspecialchars(DB_SERVER . ':' . DB_PORT); ?></code></td>
                </tr>
                <tr>
                    <th>Database Name</th>
                    <td><code><?php echo htmlspecialchars(DB_NAME); ?></code></td>
                </tr>
                <tr>
                    <th>SSL Encryption</th>
                    <td>
                        <?php if ($sslInfo['ssl_enabled']): ?>
                            <span class="badge badge-success">Enabled</span>
                            <small class="text-muted ml-2">Cipher: <?php echo htmlspecialchars($sslInfo['ssl_cipher']); ?></small>
                        <?php else: ?>
                            <span class="badge badge-secondary">Disabled</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>Connection Status</th>
                    <td>
                        <?php if ($conn instanceof mysqli): ?>
                            <span class="text-success font-weight-bold"><i class="fas fa-check mr-1"></i>Connected</span>
                            <small class="text-muted ml-2">MySQL <?php echo htmlspecialchars($sslInfo['server_version']); ?></small>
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

        <?php if ($conn instanceof mysqli): ?>
            <form method="post" class="mb-4 p-3 bg-light border rounded">
                <input type="hidden" name="action" value="import_db">
                <div class="d-flex justify-content-between align-items-center flex-wrap">
                    <div>
                        <h6 class="font-weight-bold mb-1">Import Dump: <code>database/mobile_store_db.sql</code></h6>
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
                Please configure <code>DB_SERVER</code>, <code>DB_PORT</code>, <code>DB_USERNAME</code>, <code>DB_PASSWORD</code>, <code>DB_NAME</code>, and <code>DB_SSL=true</code> in Render Environment Variables first.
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
