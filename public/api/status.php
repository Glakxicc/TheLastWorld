<?php
// Statut du serveur affiché sur le site (modifiable depuis Discord avec /statut)
// et nombre de joueurs connectés (interrogé par le site, gardé une minute).

declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';

allowMethods('GET');

$status = getSetting('server_status', 'open');
$address = (string) (config()['minecraft_address'] ?? '');
respond(200, [
    'status' => $status,
    'label' => SERVER_STATUSES[$status] ?? $status,
    'address' => $address,
    'players' => $address !== '' ? serverPlayerCount($address) : null,
]);
