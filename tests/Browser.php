<?php

declare(strict_types=1);

/** A tiny HTTP client with its own cookies, like one browser window. Redirects are not followed. */
final class Browser
{
    private string $cookieJar;
    private string $csrf = '';
    public array $last = ['status' => 0, 'headers' => [], 'body' => '', 'location' => ''];

    public function __construct(private string $base)
    {
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'jar');
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    /** POST a form. The CSRF token from the last page is added unless $withCsrf is false. */
    public function post(string $path, array $fields, bool $withCsrf = true): array
    {
        if ($withCsrf) {
            if ($this->csrf === '') {
                $this->get($path === '/' ? '/' : strtok($path, '?'));
            }
            $fields['_csrf'] = $this->csrf;
        }
        return $this->request('POST', $path, $fields);
    }

    public function login(string $email, string $password): array
    {
        $this->get('/');
        return $this->post('/', ['action' => 'login', 'email' => $email, 'password' => $password]);
    }

    private function request(string $method, string $path, ?array $fields = null): array
    {
        $ch = curl_init($this->base . $path);
        $headers = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $hasFile = (bool)array_filter($fields ?? [], static fn($v) => $v instanceof CURLFile);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $hasFile ? $fields : http_build_query($fields ?? []));
        }
        $body = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $body, $m)) {
            $this->csrf = $m[1];
        }
        return $this->last = ['status' => $status, 'headers' => $headers, 'body' => $body, 'location' => $headers['location'] ?? ''];
    }
}
