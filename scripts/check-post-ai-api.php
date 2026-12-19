<?php

declare(strict_types=1);

require '/app/vendor/autoload.php';

$token = getenv('POST_AI_API_TOKEN');
if (false === $token || '' === $token) {
    echo "Editorial API connection check skipped (token not configured).\n";
    exit(0);
}

$base = getenv('POST_AI_API_URL');
$url = false === $base ? false : parse_url($base);
if (false === $url || 'https' !== ($url['scheme'] ?? null) || empty($url['host'])
    || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
    || !in_array($url['path'] ?? '', ['', '/'], true)
) {
    echo "Editorial API connection check failed (invalid origin).\n";
    exit(1);
}

try {
    $http = Symfony\Component\HttpClient\HttpClient::create();
    $response = $http->request('GET', rtrim($base, '/').'/api/v1/editorial/preparations/00000000-0000-4000-8000-000000000000', [
        'headers' => ['X-API-Token' => $token, 'Accept' => 'application/json'],
        'timeout' => 3.0,
        'max_duration' => 8.0,
        'max_redirects' => 0,
        'buffer' => false,
    ]);
    $status = $response->getStatusCode();
    if (404 === $status) {
        $content = '';
        foreach ($http->stream($response) as $chunk) {
            $content .= $chunk->getContent();
            if (strlen($content) > 65536) {
                $response->cancel();
                echo "Editorial API connection check failed (response too large).\n";
                exit(1);
            }
        }
        $data = json_decode($content, true);
        if (is_array($data) && 'not_found' === ($data['code'] ?? null)) {
            echo "Editorial API authentication verified (HTTP 404 not_found).\n";
            exit(0);
        }
    } else {
        $response->cancel();
    }
    printf("Editorial API connection check failed (HTTP %d).\n", $status);
} catch (Throwable) {
    echo "Editorial API connection check failed (transport or response error).\n";
}

exit(1);
