<?php
// Le launcher échange le code reçu après la connexion Discord contre sa clé.

declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

allowMethods('POST');
$body = readJsonBody();

$token = exchangeLauncherCode((string) ($body['code'] ?? ''), (string) ($body['verifier'] ?? ''));
if ($token === null) {
    fail(400, 'Connexion expirée : recommencez depuis le launcher.');
}
respond(200, ['success' => true, 'token' => $token]);
