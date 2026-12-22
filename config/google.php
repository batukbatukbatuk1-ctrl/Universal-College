<?php
function requireGoogle(): void
{
    if (!envv('GOOGLE_CLIENT_ID') || !envv('GOOGLE_CLIENT_SECRET') || setting('google', 'off') !== 'on') {
        reject('unavailable');
    }
}
function googleAuthUrl(string $state, string $nonce): string
{
    requireGoogle();
    return 'https://accounts.google.com/o/oauth2/v2/auth?' .
        http_build_query([
            'client_id' => envv('GOOGLE_CLIENT_ID'),
            'redirect_uri' => envv('GOOGLE_REDIRECT_URI'),
            'response_type' => 'code',
            'scope' => 'openid email',
            'prompt' => 'select_account',
            'state' => $state,
            'nonce' => $nonce,
        ]);
}
function verifyGoogleToken(string $jwt, array $jwks, string $nonce, string $clientId): array
{
    try {
        $keys = Firebase\JWT\JWK::parseKeySet($jwks, 'RS256');
        $p = (array) Firebase\JWT\JWT::decode($jwt, $keys);
    } catch (Throwable $err) {
        reject('denied');
    }
    if (
        !in_array($p['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true) ||
        ($p['aud'] ?? '') !== $clientId ||
        ($p['exp'] ?? 0) <= time() ||
        ($p['azp'] ?? $clientId) !== $clientId ||
        !hash_equals($nonce, $p['nonce'] ?? '') ||
        !in_array($p['email_verified'] ?? false, [true, 'true'], true) ||
        empty($p['sub']) ||
        !filter_var($p['email'] ?? '', FILTER_VALIDATE_EMAIL)
    ) {
        reject('denied');
    }
    return $p;
}
function exchangeGoogleCode(string $code, string $nonce): array
{
    requireGoogle();
    $http = new GuzzleHttp\Client(['timeout' => 10, 'allow_redirects' => false]);
    $tokens = json_decode(
        (string) $http
            ->post('https://oauth2.googleapis.com/token', [
                'form_params' => [
                    'code' => $code,
                    'client_id' => envv('GOOGLE_CLIENT_ID'),
                    'client_secret' => envv('GOOGLE_CLIENT_SECRET'),
                    'redirect_uri' => envv('GOOGLE_REDIRECT_URI'),
                    'grant_type' => 'authorization_code',
                ],
            ])
            ->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    if (empty($tokens['id_token'])) {
        reject('denied');
    }
    $jwks = json_decode(
        (string) $http->get('https://www.googleapis.com/oauth2/v3/certs')->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    return verifyGoogleToken($tokens['id_token'], $jwks, $nonce, envv('GOOGLE_CLIENT_ID'));
}
