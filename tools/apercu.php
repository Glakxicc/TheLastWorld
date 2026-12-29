<?php
// Aperçu local du site avec des données d'exemple : aucune connexion à Discord, au serveur
// Minecraft ni à la vraie base. La vraie API (public/api) n'est jamais exécutée.
// Usage, à la racine du dépôt : php -S localhost:8781 -t public tools/apercu.php

declare(strict_types=1);

require __DIR__ . '/../public/api/lib/form.php';

const APERCU_CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://cdn.discordapp.com https://mc-heads.net; font-src 'self'; connect-src 'self'; media-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

$public = realpath(__DIR__ . '/../public');
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (str_starts_with($path, '/api/')) {
    apercuApi(substr($path, 5), $_SERVER['REQUEST_METHOD']);
    exit;
}

$file = realpath($public . ($path === '/' ? '/index.html' : $path));
$hidden = (bool) preg_match('#/\.#', $path);
if ($hidden || $file === false || !is_file($file) || !str_starts_with($file, $public . '/')) {
    http_response_code(404);
    $file = $public . '/404.html';
}

$types = [
    'html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
    'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
    'woff2' => 'font/woff2', 'mp4' => 'video/mp4', 'webmanifest' => 'application/manifest+json', 'txt' => 'text/plain; charset=utf-8',
    'xml' => 'application/xml', 'jar' => 'application/java-archive',
];
$type = $types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;
if ($type === null) {
    http_response_code(404);
    exit;
}

header("Content-Type: $type");
header('Cache-Control: no-cache');
header('Content-Security-Policy: ' . APERCU_CSP);

// Lecture par morceaux : nécessaire pour avancer dans la vidéo
$size = filesize($file);
$start = 0;
$end = $size - 1;
header('Accept-Ranges: bytes');
if (preg_match('/^bytes=(\d+)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $range) && (int) $range[1] < $size) {
    $start = (int) $range[1];
    $end = $range[2] === '' ? $end : min((int) $range[2], $end);
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    $handle = fopen($file, 'rb');
    fseek($handle, $start);
    for ($left = $end - $start + 1; $left > 0 && !feof($handle); $left -= strlen($chunk)) {
        $chunk = (string) fread($handle, min(65536, $left));
        echo $chunk;
    }
}

// --- API d'exemple ---

function apercuApi(string $route, string $method): void
{
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $loggedIn = ($_COOKIE['apercu'] ?? '') === '1';

    if ($route === 'auth/login.php') {
        setcookie('apercu', '1', ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        header('Location: /pages/dashboard.html');
        return;
    }
    if ($route === 'auth/logout.php') {
        setcookie('apercu', '', ['path' => '/', 'expires' => 1]);
        setcookie('apercu_lie', '', ['path' => '/', 'expires' => 1]);
        apercuJson(['success' => true]);
        return;
    }
    if ($route === 'status.php') {
        apercuJson(['status' => 'closed', 'label' => 'Fermé', 'address' => $loggedIn ? 'exemple.invalid' : '', 'players' => null]);
        return;
    }
    if ($route === 'me.php') {
        apercuJson([
            'loggedIn' => $loggedIn,
            'player' => $loggedIn ? apercuPlayer(isset($_COOKIE['apercu_lie'])) : null,
            'isStaff' => $loggedIn,
            'rank' => $loggedIn ? ['name' => 'Survivant', 'color' => '#e0a030'] : null,
        ]);
        return;
    }
    if ($route === 'posts.php') {
        $categories = explode(',', (string) ($_GET['categories'] ?? 'actus,devlog'));
        apercuJson(['posts' => array_values(array_filter(apercuPosts(), fn ($post) => in_array($post['category'], $categories, true)))]);
        return;
    }
    if ($route === 'formulaire.php' && $method === 'POST') {
        [, $error] = validateFields($body, FORM_FIELDS);
        $error === null ? apercuJson(['success' => true]) : apercuJson(['error' => $error], 400);
        return;
    }
    if (!$loggedIn) {
        apercuJson(['error' => 'Connectez-vous.'], 401);
        return;
    }
    if ($route === 'minecraft/link.php') {
        $linked = $method !== 'DELETE';
        setcookie('apercu_lie', $linked ? '1' : '', ['path' => '/', 'expires' => $linked ? 0 : 1]);
        apercuJson(['player' => apercuPlayer($linked)]);
        return;
    }
    if (in_array($route, ['character.php', 'profile.php'], true)) {
        $player = apercuPlayer(isset($_COOKIE['apercu_lie']));
        $player['minecraft']['skinUrl'] = (string) ($body['skin_url'] ?? '');
        apercuJson(['player' => $player]);
        return;
    }
    if ($route === 'minecraft/inventory.php') {
        apercuJson(apercuInventory());
        return;
    }
    if ($route === 'staff.php') {
        apercuJson(apercuStaff() + ($method === 'POST' ? ['success' => true, 'message' => "Aperçu : rien n'est enregistré."] : []));
        return;
    }
    apercuJson(['error' => "Indisponible dans l'aperçu."], 404);
}

function apercuJson(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function apercuSheet(): array
{
    return [
        'first_name' => 'Camille', 'last_name' => 'Exemple', 'age_character' => '34', 'rp_born' => 'Ville d\'exemple',
        'rp_experience' => 'Texte d\'exemple.', 'rp_story' => 'Histoire d\'exemple, écrite pour l\'aperçu.',
    ];
}

function apercuStats(): array
{
    return [
        'playtimeSeconds' => 152400, 'deaths' => 7, 'mobKills' => 1284, 'playerKills' => 2,
        'lastSeen' => '2026-12-28T20:15:00Z', 'online' => false, 'updatedAt' => '2026-12-28T20:15:00Z',
    ];
}

function apercuPlayer(bool $linked): array
{
    return [
        'username' => 'joueur_exemple', 'displayName' => 'Joueur Exemple', 'avatarUrl' => null,
        'whitelistedAt' => '2026-12-01T10:00:00Z', 'character' => apercuSheet(),
        'minecraft' => [
            'username' => $linked ? 'JoueurExemple' : '', 'uuid' => $linked ? '00000000-0000-0000-0000-000000000000' : '',
            'linkedAt' => $linked ? '2026-12-02T18:30:00Z' : null, 'skinUrl' => '',
        ],
        'stats' => $linked ? apercuStats() : null,
    ];
}

/** Inventaire inventé. Les icônes viennent du jeu déjà téléchargé sur ce Mac (lecture seule), sinon initiales. */
function apercuInventory(): array
{
    $item = fn (int $slot, string $key, string $name, int $amount = 1, ?string $icon = null) => [
        'slot' => $slot, 'type' => strtoupper($key), 'key' => "minecraft:$key", 'name' => $name,
        'amount' => $amount, 'damage' => 0, 'maxDamage' => 0, 'icon' => $icon ?? $key,
    ];
    $worn = fn (array $base, int $damage, int $max, array $enchantments = []) =>
        array_replace($base, ['damage' => $damage, 'maxDamage' => $max], $enchantments ? ['enchantments' => $enchantments] : []);

    $inventory = [
        'health' => 16, 'food' => 13, 'level' => 12, 'heldSlot' => 0,
        // Ordre du jeu : bottes, jambières, plastron, casque
        'armor' => [
            $worn($item(0, 'leather_boots', 'Bottes de marche'), 20, 65),
            $worn($item(1, 'iron_leggings', 'Jambières en fer'), 90, 225),
            $worn($item(2, 'iron_chestplate', 'Plastron en fer'), 60, 240, ['PROTECTION_ENVIRONMENTAL' => 2]),
        ],
        'offhand' => [$item(0, 'filled_map', 'Carte de la zone', 1, 'map_filled')],
        'main' => [
            $worn($item(0, 'iron_sword', 'Lame du survivant'), 110, 250, ['DAMAGE_ALL' => 2]),
            $worn($item(1, 'bow', 'Arc', 1, 'bow_standby'), 200, 384),
            $item(2, 'bread', 'Pain', 6),
            $item(3, 'glass_bottle', 'Fiole vide', 2, 'potion_bottle_empty'),
            $item(8, 'compass', 'Boussole', 1, 'compass_00'),
            $item(9, 'arrow', 'Flèche', 24),
            $item(10, 'iron_ingot', 'Lingot de fer', 11),
            $item(11, 'coal', 'Charbon', 32),
            $item(14, 'apple', 'Pomme', 4),
            $item(18, 'string', 'Ficelle', 9),
            $item(19, 'paper', 'Papier', 3),
            $item(24, 'bone', 'Os', 5),
        ],
        'enderChest' => [
            $item(0, 'gold_ingot', 'Lingot d\'or', 7),
            $item(1, 'book', 'Journal', 1, 'book_normal'),
            $item(4, 'diamond', 'Diamant', 2),
        ],
    ];

    $icons = [];
    $jar = glob(__DIR__ . '/../public/api/data/icons/minecraft-*-client.jar')[0] ?? null;
    $zip = new ZipArchive();
    if ($jar !== null && $zip->open($jar, ZipArchive::RDONLY) === true) {
        foreach (['armor', 'offhand', 'main', 'enderChest'] as $part) {
            foreach ($inventory[$part] as $entry) {
                $png = $zip->getFromName("assets/minecraft/textures/items/{$entry['icon']}.png");
                if ($png !== false) {
                    $icons[$entry['icon']] = 'data:image/png;base64,' . base64_encode($png);
                }
            }
        }
        $zip->close();
    }
    return ['username' => 'JoueurExemple', 'online' => false, 'updatedAt' => '2026-12-28T20:15:00Z', 'inventory' => $inventory, 'icons' => (object) $icons];
}

function apercuPosts(): array
{
    $text = "Ceci est un texte d'exemple, écrit pour l'aperçu. Sur le vrai site, les publications du staff s'affichent ici.\n\nElles gardent leurs retours à la ligne. La liste montre les trois premières lignes, et « Lire la suite » ouvre le texte complet dans une fenêtre.";
    $post = fn (int $id, string $category, string $title, string $date, bool $personal = false) => [
        'id' => $id, 'category' => $category, 'title' => $title, 'content' => $text, 'created_at' => $date, 'personal' => $personal,
    ];
    return [
        $post(6, 'actus', 'Exemple d\'actualité', '2026-12-27T18:00:00Z'),
        $post(5, 'devlog', 'Exemple de devlog', '2026-12-20T18:00:00Z'),
        $post(4, 'actus', 'Exemple avec un titre plus long, pour vérifier le passage à la ligne', '2026-12-12T18:00:00Z'),
        $post(3, 'devlog', 'Autre exemple de devlog', '2026-12-05T18:00:00Z'),
        $post(2, 'membres', 'Exemple d\'annonce membres', '2026-12-22T18:00:00Z'),
        $post(1, 'membres', 'Exemple de message personnel', '2026-12-18T18:00:00Z', true),
    ];
}

function apercuStaff(): array
{
    $player = apercuPlayer(true);
    $stats = apercuStats();
    return [
        'status' => 'closed',
        'statuses' => ['open' => 'Ouvert', 'closed' => 'Fermé'],
        'categories' => ['actus' => 'Actus', 'devlog' => 'DevLogs', 'membres' => 'Annonces membres'],
        'applications' => [[
            'id' => 1, 'username' => 'candidat_exemple', 'createdAt' => '2026-12-28T09:00:00Z',
            'data' => apercuSheet() + ['discord' => 'candidat_exemple', 'discord_id' => '000000000000000000', 'age_irl' => '20', 'illegal' => false, 'staff' => false],
        ]],
        'players' => [[
            'id' => 1, 'username' => $player['username'], 'displayName' => $player['displayName'], 'discordId' => '000000000000000000',
            'character' => 'Camille Exemple', 'connected' => true, 'whitelistedAt' => $player['whitelistedAt'], 'whitelistedBy' => 'Staff Exemple',
            'lastLoginAt' => '2026-12-28T20:00:00Z', 'sheet' => apercuSheet(), 'minecraft' => $player['minecraft'], 'stats' => $stats, 'inventoryUpdatedAt' => '2026-12-28T20:15:00Z',
        ]],
        'serverStats' => [[
            'uuid' => $player['minecraft']['uuid'], 'username' => 'JoueurExemple',
            'account' => ['username' => $player['username'], 'displayName' => $player['displayName'], 'character' => 'Camille Exemple', 'whitelisted' => true],
        ] + $stats],
        'posts' => array_map(fn ($post) => $post + ['author' => 'Staff Exemple', 'createdAt' => $post['created_at'], 'target' => null], apercuPosts()),
    ];
}
