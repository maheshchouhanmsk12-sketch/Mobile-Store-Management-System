<?php
/**
 * Cloudflare D1 REST API Client with MySQLi-compatible interface
 * Mobile Store Management System
 */

if (!defined('MYSQLI_ASSOC')) define('MYSQLI_ASSOC', 1);
if (!defined('MYSQLI_NUM')) define('MYSQLI_NUM', 2);
if (!defined('MYSQLI_BOTH')) define('MYSQLI_BOTH', 3);

class D1Result {
    /** @var array<int, array<string, mixed>> */
    private $rows = array();
    /** @var int */
    private $cursor = 0;
    /** @var int */
    public $num_rows = 0;

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function __construct($rows = array()) {
        $this->rows = is_array($rows) ? array_values($rows) : array();
        $this->num_rows = count($this->rows);
        $this->cursor = 0;
    }

    public function fetch_assoc() {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        $row = $this->rows[$this->cursor++];
        return is_array($row) ? $row : null;
    }

    public function fetch_row() {
        $row = $this->fetch_assoc();
        return $row !== null ? array_values($row) : null;
    }

    public function fetch_array($mode = MYSQLI_BOTH) {
        $row = $this->fetch_assoc();
        if ($row === null) {
            return null;
        }
        if ($mode === MYSQLI_ASSOC) {
            return $row;
        }
        if ($mode === MYSQLI_NUM) {
            return array_values($row);
        }
        $both = $row;
        $i = 0;
        foreach ($row as $val) {
            $both[$i++] = $val;
        }
        return $both;
    }

    public function fetch_all($mode = MYSQLI_NUM) {
        $out = array();
        foreach ($this->rows as $row) {
            if ($mode === MYSQLI_ASSOC) {
                $out[] = $row;
            } elseif ($mode === MYSQLI_NUM) {
                $out[] = array_values($row);
            } else {
                $both = $row;
                $i = 0;
                foreach ($row as $val) {
                    $both[$i++] = $val;
                }
                $out[] = $both;
            }
        }
        return $out;
    }

    public function data_seek($offset) {
        $offset = (int)$offset;
        if ($offset >= 0 && $offset < $this->num_rows) {
            $this->cursor = $offset;
            return true;
        }
        if ($offset === 0 && $this->num_rows === 0) {
            $this->cursor = 0;
            return true;
        }
        return false;
    }

    public function free() {
        $this->rows = array();
        $this->num_rows = 0;
        $this->cursor = 0;
    }

    public function close() {
        $this->free();
    }
}

class D1Connection {
    private $accountId;
    private $databaseId;
    private $apiToken;
    private $apiBase;
    private $curlHandle = null;
    private $connected = false;

    public $insert_id = 0;
    public $affected_rows = 0;
    public $error = '';
    public $errno = 0;
    public $connect_error = '';
    public $connect_errno = 0;
    public $server_info = '';

    public function __construct($accountId, $databaseId, $apiToken, $apiBase = 'https://api.cloudflare.com/client/v4') {
        $this->accountId = trim((string)$accountId);
        $this->databaseId = trim((string)$databaseId);
        $this->apiToken = trim((string)$apiToken);
        $this->apiBase = rtrim(trim((string)$apiBase), '/');
    }

    public function __destruct() {
        $this->close();
    }

    public function connect() {
        if ($this->accountId === '' || $this->databaseId === '' || $this->apiToken === '') {
            $this->connect_errno = 1045;
            $this->connect_error = 'Missing CF_API_TOKEN, CF_ACCOUNT_ID, or CF_D1_DATABASE_ID.';
            $this->error = $this->connect_error;
            $this->errno = $this->connect_errno;
            $this->connected = false;
            return false;
        }

        $res = $this->rawQuery('SELECT 1 AS ok');
        if ($res === false) {
            $this->connect_errno = $this->errno ?: 2002;
            $this->connect_error = $this->error ?: 'Unable to connect to Cloudflare D1.';
            $this->connected = false;
            return false;
        }

        $this->server_info = 'Cloudflare D1 (SQLite)';
        $this->connected = true;
        $this->connect_errno = 0;
        $this->connect_error = '';
        return true;
    }

    public function is_connected() {
        return $this->connected;
    }

    public function ping() {
        return $this->connect();
    }

    public function close() {
        if ($this->curlHandle !== null && function_exists('curl_close')) {
            @curl_close($this->curlHandle);
            $this->curlHandle = null;
        }
        $this->connected = false;
        return true;
    }

    public function set_charset($charset) {
        return true;
    }

    public function real_escape_string($str) {
        $str = (string)$str;
        $str = str_replace("\0", '', $str);
        return str_replace("'", "''", $str);
    }

    /**
     * Executes a SQL statement (translating MySQL syntax to SQLite when needed).
     * Returns D1Result for SELECT/PRAGMA/WITH/EXPLAIN, true for writes/DDL, or false on error.
     */
    public function query($sql) {
        $this->error = '';
        $this->errno = 0;
        $this->affected_rows = 0;

        $trimmed = trim((string)$sql);
        if ($trimmed === '') {
            return true;
        }

        // Ignore MySQL-only session/transaction wrapper statements cleanly
        if (preg_match('/^(SET\s+(?:FOREIGN_KEY_CHECKS|SQL_MODE|SESSION\s+sql_require_primary_key|time_zone|NAMES)|START\s+TRANSACTION|COMMIT)\b/i', $trimmed)) {
            return true;
        }

        $sqliteSql = $this->translateMySqlToSqlite($trimmed);
        return $this->rawQuery($sqliteSql);
    }

    /**
     * Executes raw SQLite SQL directly against Cloudflare D1 REST API.
     */
    public function rawQuery($sql, $params = array()) {
        $this->error = '';
        $this->errno = 0;

        $endpoint = $this->apiBase . '/accounts/' . rawurlencode($this->accountId)
            . '/d1/database/' . rawurlencode($this->databaseId) . '/query';

        $payload = array('sql' => (string)$sql);
        if (!empty($params)) {
            $payload['params'] = array_values($params);
        }

        $jsonBody = json_encode($payload);
        if ($jsonBody === false) {
            $this->errno = 1064;
            $this->error = 'Failed to encode SQL payload to JSON.';
            return false;
        }

        $response = $this->httpPostJson($endpoint, $jsonBody);
        if ($response === false) {
            return false;
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            $this->errno = $response['status'] ?: 500;
            $this->error = 'Invalid JSON response from Cloudflare D1 (HTTP ' . $response['status'] . ').';
            return false;
        }

        if (empty($decoded['success'])) {
            $errMsgs = array();
            if (!empty($decoded['errors']) && is_array($decoded['errors'])) {
                foreach ($decoded['errors'] as $e) {
                    $code = isset($e['code']) ? (int)$e['code'] : 0;
                    $msg = isset($e['message']) ? (string)$e['message'] : 'Unknown D1 error';
                    if ($this->errno === 0 && $code !== 0) {
                        $this->errno = $code;
                    }
                    $errMsgs[] = ($code ? "[{$code}] " : '') . $msg;
                }
            }
            if ($this->errno === 0) {
                $this->errno = $response['status'] ?: 1;
            }
            $this->error = !empty($errMsgs) ? implode('; ', $errMsgs) : ('Cloudflare D1 query failed (HTTP ' . $response['status'] . ').');
            return false;
        }

        $firstResult = (isset($decoded['result']) && is_array($decoded['result']) && isset($decoded['result'][0]))
            ? $decoded['result'][0]
            : array();

        $meta = isset($firstResult['meta']) && is_array($firstResult['meta']) ? $firstResult['meta'] : array();
        if (isset($meta['changes'])) {
            $this->affected_rows = (int)$meta['changes'];
        }
        if (isset($meta['last_row_id']) && (int)$meta['last_row_id'] > 0) {
            $this->insert_id = (int)$meta['last_row_id'];
        }

        $rows = isset($firstResult['results']) && is_array($firstResult['results']) ? $firstResult['results'] : array();

        if ($this->isRowReturningStatement($sql) || !empty($rows)) {
            return new D1Result($rows);
        }

        return true;
    }

    private function isRowReturningStatement($sql) {
        return (bool)preg_match('/^\s*(SELECT|PRAGMA|EXPLAIN|WITH)\b/i', (string)$sql)
            || (bool)preg_match('/\bRETURNING\b/i', (string)$sql);
    }

    private function httpPostJson($url, $jsonBody) {
        $headers = array(
            'Authorization: Bearer ' . $this->apiToken,
            'Content-Type: application/json',
            'Accept: application/json'
        );

        if (function_exists('curl_init')) {
            if ($this->curlHandle === null) {
                $this->curlHandle = curl_init();
            }
            $ch = $this->curlHandle;
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

            $body = curl_exec($ch);
            if ($body === false) {
                usleep(150000);
                $body = curl_exec($ch);
            }
            if ($body === false) {
                $this->errno = curl_errno($ch) ?: 2002;
                $this->error = 'Cloudflare D1 HTTP error: ' . curl_error($ch);
                return false;
            }
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            return array('status' => $status, 'body' => (string)$body);
        }

        // Stream context fallback when ext-curl is not installed (e.g., local Windows PHP CLI)
        $context = stream_context_create(array(
            'http' => array(
                'method' => 'POST',
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => $jsonBody,
                'timeout' => 30,
                'ignore_errors' => true
            ),
            'ssl' => array(
                'verify_peer' => true,
                'verify_peer_name' => true
            )
        ));

        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            usleep(150000);
            $body = @file_get_contents($url, false, $context);
        }
        if ($body === false) {
            $err = error_get_last();
            $this->errno = 2002;
            $this->error = 'Cloudflare D1 HTTP error: ' . ($err['message'] ?? 'Request failed');
            return false;
        }

        $status = 200;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $hdr) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $hdr, $m)) {
                    $status = (int)$m[1];
                }
            }
        }
        return array('status' => $status, 'body' => (string)$body);
    }

    /**
     * Translates common MySQL query idioms used in this app into valid SQLite SQL for Cloudflare D1.
     */
    public function translateMySqlToSqlite($sql) {
        $sql = trim((string)$sql);

        if (preg_match('/^SHOW\s+TABLES\b/i', $sql)) {
            return "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%' ORDER BY name";
        }

        if (preg_match('/^SHOW\s+STATUS\s+LIKE/i', $sql)) {
            return "SELECT 'D1_TLS' AS Variable_name, 'TLS 1.3 (Cloudflare HTTPS)' AS Value";
        }

        // Handle INSERT [IGNORE] INTO table SET col1=val1, col2=val2
        if (preg_match('/^\s*INSERT\s+(IGNORE\s+)?INTO\s+((?:`[^`]+`|[a-zA-Z0-9_]+))\s+SET\s+(.*)$/is', $sql, $m)) {
            $ignore = !empty($m[1]) ? 'OR IGNORE ' : '';
            $table = $m[2];
            $setBody = $m[3];
            $assignments = $this->splitTopLevel($setBody, ',');
            $cols = array();
            $vals = array();
            foreach ($assignments as $assign) {
                $assign = trim($assign);
                if ($assign === '') continue;
                $parts = $this->splitTopLevel($assign, '=', 2);
                if (count($parts) === 2) {
                    $cols[] = trim($parts[0]);
                    $vals[] = trim($parts[1]);
                }
            }
            if (!empty($cols)) {
                $sql = "INSERT {$ignore}INTO {$table} (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
            }
        }

        // Replace MySQL functions outside string literals/backticks
        $sql = $this->replaceOutsideQuotes($sql);

        return $sql;
    }

    /**
     * Splits SQL string on a delimiter only at parenthesis depth 0 and outside quotes/backticks.
     */
    private function splitTopLevel($str, $delimiter, $limit = 0) {
        $parts = array();
        $len = strlen($str);
        $buf = '';
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $str[$i];
            $next = ($i + 1 < $len) ? $str[$i + 1] : '';

            if ($ch === "'" && !$inDouble && !$inBacktick) {
                if ($inSingle && $next === "'") {
                    $buf .= "''";
                    $i++;
                    continue;
                }
                if (!$this->isBackslashEscaped($str, $i)) {
                    $inSingle = !$inSingle;
                }
            } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
                if ($inDouble && $next === '"') {
                    $buf .= '""';
                    $i++;
                    continue;
                }
                if (!$this->isBackslashEscaped($str, $i)) {
                    $inDouble = !$inDouble;
                }
            } elseif ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            } elseif (!$inSingle && !$inDouble && !$inBacktick) {
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    if ($depth > 0) $depth--;
                } elseif ($ch === $delimiter && $depth === 0) {
                    if ($limit > 0 && count($parts) + 1 >= $limit) {
                        $buf .= substr($str, $i);
                        break;
                    }
                    $parts[] = $buf;
                    $buf = '';
                    continue;
                }
            }
            $buf .= $ch;
        }
        $parts[] = $buf;
        return $parts;
    }

    private function isBackslashEscaped($str, $index) {
        $bs = 0;
        $j = $index - 1;
        while ($j >= 0 && $str[$j] === '\\') {
            $bs++;
            $j--;
        }
        return ($bs % 2) === 1;
    }

    private function replaceOutsideQuotes($sql) {
        $len = strlen($sql);
        $out = '';
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if ($ch === "'" && !$inDouble && !$inBacktick) {
                // Convert MySQL-style backslash escapes inside strings if encountered
                if ($inSingle && $next === "'") {
                    $out .= "''";
                    $i++;
                    continue;
                }
                $inSingle = !$inSingle;
                $out .= $ch;
                continue;
            }

            if ($inSingle && $ch === '\\') {
                if ($next === "'") {
                    $out .= "''";
                    $i++;
                    continue;
                }
                if ($next === '"') {
                    $out .= '"';
                    $i++;
                    continue;
                }
                if ($next === '\\') {
                    $out .= '\\';
                    $i++;
                    continue;
                }
            }

            if ($ch === '"' && !$inSingle && !$inBacktick) {
                $inDouble = !$inDouble;
                $out .= $ch;
                continue;
            }
            if ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
                $out .= $ch;
                continue;
            }

            if ($inSingle || $inDouble || $inBacktick) {
                $out .= $ch;
                continue;
            }

            // Check function/keyword tokens outside quotes
            $prevChar = ($i > 0) ? $sql[$i - 1] : '';
            $isBoundaryBefore = ($prevChar === '' || !preg_match('/[a-zA-Z0-9_]/', $prevChar));

            if ($isBoundaryBefore) {
                $rest = substr($sql, $i);

                if (preg_match('/^RAND\s*\(\s*\)/i', $rest, $m)) {
                    $out .= 'RANDOM()';
                    $i += strlen($m[0]) - 1;
                    continue;
                }

                if (preg_match('/^VERSION\s*\(\s*\)/i', $rest, $m)) {
                    $out .= "'Cloudflare D1'";
                    $i += strlen($m[0]) - 1;
                    continue;
                }

                if (preg_match('/^NOW\s*\(\s*\)/i', $rest, $m)) {
                    $out .= 'CURRENT_TIMESTAMP';
                    $i += strlen($m[0]) - 1;
                    continue;
                }

                if (preg_match('/^UNIX_TIMESTAMP\s*\(/i', $rest, $m)) {
                    $openPos = $i + strlen($m[0]) - 1;
                    $closePos = $this->findMatchingParen($sql, $openPos);
                    if ($closePos !== false) {
                        $inner = trim(substr($sql, $openPos + 1, $closePos - $openPos - 1));
                        if ($inner === '') {
                            $out .= "CAST(strftime('%s', 'now') AS INTEGER)";
                        } else {
                            $innerTranslated = $this->replaceOutsideQuotes($inner);
                            $out .= "CAST(strftime('%s', {$innerTranslated}) AS INTEGER)";
                        }
                        $i = $closePos;
                        continue;
                    }
                }

                if (preg_match('/^CONCAT\s*\(/i', $rest, $m)) {
                    $openPos = $i + strlen($m[0]) - 1;
                    $closePos = $this->findMatchingParen($sql, $openPos);
                    if ($closePos !== false) {
                        $inner = substr($sql, $openPos + 1, $closePos - $openPos - 1);
                        $args = $this->splitTopLevel($inner, ',');
                        $translatedArgs = array();
                        foreach ($args as $arg) {
                            $translatedArgs[] = $this->replaceOutsideQuotes(trim($arg));
                        }
                        $out .= '(' . implode(' || ', $translatedArgs) . ')';
                        $i = $closePos;
                        continue;
                    }
                }
            }

            $out .= $ch;
        }

        return $out;
    }

    private function findMatchingParen($str, $openPos) {
        $len = strlen($str);
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;

        for ($i = $openPos; $i < $len; $i++) {
            $ch = $str[$i];
            $next = ($i + 1 < $len) ? $str[$i + 1] : '';

            if ($ch === "'" && !$inDouble && !$inBacktick) {
                if ($inSingle && $next === "'") {
                    $i++;
                    continue;
                }
                if (!$this->isBackslashEscaped($str, $i)) {
                    $inSingle = !$inSingle;
                }
            } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
                if (!$this->isBackslashEscaped($str, $i)) {
                    $inDouble = !$inDouble;
                }
            } elseif ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            } elseif (!$inSingle && !$inDouble && !$inBacktick) {
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                    if ($depth === 0) {
                        return $i;
                    }
                }
            }
        }
        return false;
    }
}
?>
