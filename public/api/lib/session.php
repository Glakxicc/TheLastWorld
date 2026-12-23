<?php
// Session du joueur connecté.

declare(strict_types=1);

const SESSION_LIFETIME = 30 * 24 * 3600;
const SESSION_COOKIE = 'tlw_session';

function startSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Dossier propre au site : sur un hébergement mutualisé, le dossier partagé
    // est nettoyé avec une durée bien plus courte.
    $path = DATA_DIR . '/sessions';
    if (!is_dir($path)) {
        mkdir($path, 0700, true);
    }
    session_save_path($path);
    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
    ini_set('session.use_strict_mode', '1');

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    session_name(SESSION_COOKIE);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path' => '/',
        'secure' => sessionCookieSecure(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** En ligne, le cookie n'est jamais envoyé hors HTTPS, même si l'hébergeur ne signale pas HTTPS à PHP. */
function sessionCookieSecure(): bool
{
    return isHttps() || !in_array(PHP_SAPI, ['cli', 'cli-server'], true);
}

/** Le visiteur a déjà un cookie de session (sinon inutile d'en créer un pour lire la session). */
function hasSessionCookie(): bool
{
    return isset($_COOKIE[SESSION_COOKIE]) && is_string($_COOKIE[SESSION_COOKIE]);
}

/** Joueur connecté, ou null. Un joueur retiré de la whitelist est déconnecté. */
function currentPlayer(): ?array
{
    // Visiteur sans cookie : pas de session créée, donc aucun cookie déposé (voir page Cookies)
    if (session_status() !== PHP_SESSION_ACTIVE && !hasSessionCookie()) {
        return null;
    }
    startSession();
    $playerId = $_SESSION['player_id'] ?? null;
    if ($playerId === null) {
        return null;
    }

    $player = findPlayerById((int) $playerId);
    if ($player === null || !$player['whitelisted']) {
        logout();
        return null;
    }
    return $player;
}

function requirePlayer(): array
{
    $player = currentPlayer();
    if ($player === null) {
        fail(401, 'Vous devez être connecté.');
    }
    return $player;
}

function login(int $playerId): void
{
    startSession();
    session_regenerate_id(true);
    $_SESSION['player_id'] = $playerId;
}

function logout(): void
{
    startSession();
    $_SESSION = [];
    session_destroy();
    setcookie(SESSION_COOKIE, '', ['expires' => 1, 'path' => '/', 'secure' => sessionCookieSecure(), 'httponly' => true, 'samesite' => 'Lax']);
}
