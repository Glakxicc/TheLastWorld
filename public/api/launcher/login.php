<?php
// Connexion depuis le launcher : on retient où le renvoyer, puis on passe par la connexion Discord du site.
// Paramètres : port (serveur local du launcher), state, challenge (voir lib/launcher.php).

declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

allowMethods('GET');
startLauncherLogin((int) ($_GET['port'] ?? 0), (string) ($_GET['state'] ?? ''), (string) ($_GET['challenge'] ?? ''));
redirect('/api/auth/login.php');
