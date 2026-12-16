<?php
/**
 * Cloudflare D1 HTTP API Client for PHP.
 *
 * Supports:
 * 1) Direct Cloudflare D1 REST API using CLOUDFLARE_ACCOUNT_ID, CLOUDFLARE_API_TOKEN, D1_DATABASE_ID.
 * 2) Optional Cloudflare Worker proxy using D1_API_URL and D1_API_SECRET.
 */

class D1Result
{
    /** @var array<int, array<string, mixed>> */
    private array $rows;
    private int $cursor = 0;
    public int $num_rows;

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function __construct(array $rows = [])
    {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
    }

    public function fetch_assoc(): ?array
    {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fetch_all(): array
    {
        return $this->rows;
    }
}

class D1Client
{
    private string $accountId;
    private string $apiToken;
    private string $databaseId;
    private string $workerUrl;
    private string $workerSecret;

    public string $error = '';
    public int $lastInsertId = 0;
    public int $affectedRows = 0;

    public function __construct(
        string $accountId,
        string $apiToken,
        string $databaseId,
        string $workerUrl = '',
        string $workerSecret = ''
    ) {
        $this->accountId = trim($accountId);
        $this->apiToken = trim($apiToken);
        $this->databaseId = trim($databaseId);
        $this->workerUrl = rtrim(trim($workerUrl), '/');
        $this->workerSecret = trim($workerSecret);
    }

    public function isConfigured(): bool
    {
        if ($this->workerUrl !== '') {
            return true;
        }
        return $this->accountId !== '' && $this->apiToken !== '' && $this->databaseId !== '';
    }

    /**
     * Execute SQL statement against Cloudflare D1.
     *
     * @param string $sql
     * @param array<int, mixed> $params
     * @return D1Result|bool
     */
    public function query(string $sql, array $params = [])
    {
        $this->error = '';
        $this->affectedRows = 0;

        if (!$this->isConfigured()) {
            $this->error = 'Cloudflare D1 credentials are not configured.';
            error_log('[D1Client] ' . $this->error);
            return $this->isReadQuery($sql) ? new D1Result([]) : false;
        }

        $payload = ['sql' => $sql];
        if (!empty($params)) {
            $payload['params'] = array_values($params);
        }

        if ($this->workerUrl !== '') {
            $url = $this->workerUrl . '/query';
            $headers = [
                'Content-Type: application/json',
                'Accept: application/json',
            ];
            if ($this->workerSecret !== '') {
                $headers[] = 'Authorization: Bearer ' . $this->workerSecret;
                $headers[] = 'X-API-Secret: ' . $this->workerSecret;
            }
        } else {
            $url = sprintf(
                'https://api.cloudflare.com/client/v4/accounts/%s/d1/database/%s/query',
                rawurlencode($this->accountId),
                rawurlencode($this->databaseId)
            );
            $headers = [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer ' . $this->apiToken,
            ];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            $this->error = 'Failed to initialize cURL.';
            error_log('[D1Client] ' . $this->error);
            return false;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            $this->error = 'D1 request failed: ' . $curlErr;
            error_log('[D1Client] ' . $this->error);
            return false;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->error = "Invalid D1 JSON response (HTTP $httpCode)";
            error_log('[D1Client] ' . $this->error);
            return false;
        }

        if ($httpCode >= 400 || empty($decoded['success'])) {
            $errMsgs = [];
            if (!empty($decoded['errors']) && is_array($decoded['errors'])) {
                foreach ($decoded['errors'] as $e) {
                    if (is_array($e) && isset($e['message'])) {
                        $errMsgs[] = $e['message'];
                    } elseif (is_string($e)) {
                        $errMsgs[] = $e;
                    }
                }
            }
            if (!empty($decoded['error'])) {
                $errMsgs[] = (string)$decoded['error'];
            }
            $this->error = $errMsgs ? implode('; ', $errMsgs) : "D1 query failed (HTTP $httpCode)";
            error_log('[D1Client] ' . $this->error);
            return false;
        }

        $first = $decoded['result'][0] ?? $decoded['result'] ?? [];
        if (isset($first['meta']) && is_array($first['meta'])) {
            $this->lastInsertId = (int)($first['meta']['last_row_id'] ?? 0);
            $this->affectedRows = (int)($first['meta']['changes'] ?? 0);
        }

        if ($this->isReadQuery($sql)) {
            $rows = $first['results'] ?? [];
            return new D1Result(is_array($rows) ? $rows : []);
        }

        return true;
    }

    public function ping(): bool
    {
        $res = $this->query('SELECT 1 AS ok');
        if (!$res instanceof D1Result) {
            return false;
        }
        $row = $res->fetch_assoc();
        return isset($row['ok']) && (int)$row['ok'] === 1;
    }

    private function isReadQuery(string $sql): bool
    {
        $trimmed = ltrim($sql);
        return (bool)preg_match('/^(SELECT|PRAGMA|WITH|EXPLAIN)\b/i', $trimmed);
    }
}
