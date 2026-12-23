<?php
// Liaison du compte Minecraft du joueur connecté.
// POST {code} : code affiché par le serveur Minecraft. DELETE : délie le compte.

declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

allowMethods('POST', 'DELETE');
$player = requirePlayer();
$playerId = (int) $player['id'];

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    // Pas de corps : une requête DELETE venant d'un autre site est de toute façon bloquée par CORS
    unlinkMinecraftAccount($playerId);
    respond(200, ['success' => true, 'player' => publicPlayer(findPlayerById($playerId))]);
}

// Limite les essais pour empêcher de deviner le code d'un autre joueur
requireLinkAttemptsLeft($playerId);

$body = readJsonBody();
try {
    linkMinecraftAccount($player, (string) ($body['code'] ?? ''));
} catch (InvalidArgumentException $err) {
    recordLinkFailure($playerId);
    fail(400, $err->getMessage());
}

clearLinkAttempts($playerId);
respond(200, ['success' => true, 'player' => publicPlayer(findPlayerById($playerId))]);
