<?php
require __DIR__ . '/../config/app.php';
require ROOT . '/config/google.php';
function reject(string $key): never
{
    throw new DomainException($key);
}
$config = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
if (isset($argv[1])) {
    $config['config'] = $argv[1];
}
$key = openssl_pkey_new($config);
if (!$key) {
    throw new RuntimeException('Test RSA key generation failed');
}
$details = openssl_pkey_get_details($key)['rsa'];
$b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$jwks = [
    'keys' => [
        [
            'kid' => 'fixture',
            'kty' => 'RSA',
            'alg' => 'RS256',
            'n' => $b64($details['n']),
            'e' => $b64($details['e']),
        ],
    ],
];
$claims = [
    'iss' => 'https://accounts.google.com',
    'aud' => 'fixture-client',
    'sub' => '123',
    'exp' => time() + 60,
    'email' => 'teacher@example.invalid',
    'email_verified' => true,
    'nonce' => 'fixture-nonce',
];
function signedFixture(array $claims): string
{
    global $key;
    return Firebase\JWT\JWT::encode($claims, $key, 'RS256', 'fixture');
}
if (verifyGoogleToken(signedFixture($claims), $jwks, 'fixture-nonce', 'fixture-client')['sub'] !== '123') {
    exit(1);
}
foreach (
    ['iss' => 'invalid', 'aud' => 'other', 'exp' => time() - 60, 'email_verified' => false, 'nonce' => 'different']
    as $k => $v
) {
    try {
        verifyGoogleToken(signedFixture([$k => $v] + $claims), $jwks, 'fixture-nonce', 'fixture-client');
        throw new RuntimeException("Unexpected $k acceptance");
    } catch (DomainException $e) {
    }
}
echo "PASS signed OIDC fixture and issuer, audience, expiry, nonce, verified-email checks\n";
