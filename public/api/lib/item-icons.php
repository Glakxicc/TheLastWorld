<?php
// Icônes des objets de l'inventaire (panneau staff), tirées des fichiers du jeu.
//
// Sources, de la plus prioritaire à la moins prioritaire :
//   1. modpack/resourcepacks/*.zip et modpack/mods/*.jar : les fichiers que le launcher installe
//      chez les joueurs (même dossier modpack/ du site) ;
//   2. le jeu Minecraft lui-même (client.jar de la version du launcher), téléchargé une seule fois
//      depuis les serveurs de Mojang, comme le fait le launcher. Désactivable dans config.php.
//
// Pour un objet « modid:nom », on lit son modèle (assets/modid/models/item/nom.json), on suit ses
// « parent » et on garde sa texture : layer0 (objet plat) ou une face (bloc). Résultat mis en cache
// dans data/icons/ et envoyé au navigateur en data: URI (aucune requête de plus, aucun service tiers).

declare(strict_types=1);

const ICONS_DIR = DATA_DIR . '/icons';
const ICON_MAX_MODEL_DEPTH = 8;
const ICON_MAX_BYTES = 65536;
const ICON_VANILLA_RETRY = 3600; // secondes entre deux essais de téléchargement du jeu
const MOJANG_VERSION_MANIFEST = 'https://piston-meta.mojang.com/mc/game/version_manifest_v2.json';

// Textures d'un modèle de bloc, par ordre de préférence pour représenter l'objet
const ICON_BLOCK_FACES = ['layer0', 'all', 'front', 'side', 'end', 'top', 'cross', 'texture', 'plant', 'crop', 'rail', 'pane', 'particle'];

// Noms Bukkit 1.12 différents du nom de registre du jeu (données envoyées par un plugin < 1.4.0)
const ICON_BUKKIT_ALIASES = [
    'WOOD' => 'planks', 'LOG_2' => 'log2', 'LEAVES_2' => 'leaves2', 'WEB' => 'web', 'LONG_GRASS' => 'tallgrass',
    'YELLOW_FLOWER' => 'dandelion', 'RED_ROSE' => 'red_flower', 'STEP' => 'stone_slab', 'WOOD_STEP' => 'wooden_slab',
    'SMOOTH_BRICK' => 'stonebrick', 'SMOOTH_STAIRS' => 'stone_brick_stairs', 'COBBLESTONE_STAIRS' => 'stone_stairs',
    'WOOD_STAIRS' => 'oak_stairs', 'WORKBENCH' => 'crafting_table', 'BURNING_FURNACE' => 'furnace',
    'SOIL' => 'farmland', 'SNOW_BLOCK' => 'snow', 'SNOW' => 'snow_layer', 'IRON_FENCE' => 'iron_bars',
    'THIN_GLASS' => 'glass_pane', 'MELON_BLOCK' => 'melon_block', 'NETHER_FENCE' => 'nether_brick_fence',
    'ENDER_STONE' => 'end_stone', 'ENDER_PORTAL_FRAME' => 'end_portal_frame', 'PISTON_BASE' => 'piston',
    'PISTON_STICKY_BASE' => 'sticky_piston', 'TRAP_DOOR' => 'trapdoor', 'HARD_CLAY' => 'hardened_clay',
    'STAINED_CLAY' => 'stained_hardened_clay', 'ENCHANTMENT_TABLE' => 'enchanting_table',
    'IRON_PLATE' => 'heavy_weighted_pressure_plate', 'GOLD_PLATE' => 'light_weighted_pressure_plate',
    'STONE_PLATE' => 'stone_pressure_plate', 'WOOD_PLATE' => 'wooden_pressure_plate', 'WOOD_BUTTON' => 'wooden_button',
    'SULPHUR' => 'gunpowder', 'SEEDS' => 'wheat_seeds', 'CARROT_ITEM' => 'carrot', 'POTATO_ITEM' => 'potato',
    'RAW_FISH' => 'fish', 'COOKED_FISH' => 'cooked_fish', 'RAW_BEEF' => 'beef', 'RAW_CHICKEN' => 'chicken',
    'PORK' => 'porkchop', 'GRILLED_PORK' => 'cooked_porkchop', 'INK_SACK' => 'dye', 'WATCH' => 'clock',
    'EXP_BOTTLE' => 'experience_bottle', 'FIREBALL' => 'fire_charge', 'BOOK_AND_QUILL' => 'writable_book',
    'SNOW_BALL' => 'snowball', 'SKULL_ITEM' => 'skull', 'EMPTY_MAP' => 'map', 'MAP' => 'filled_map',
    'NETHER_STALK' => 'nether_wart', 'SPECKLED_MELON' => 'speckled_melon', 'MUSHROOM_SOUP' => 'mushroom_stew',
    'BOAT' => 'oak_boat', 'STORAGE_MINECART' => 'chest_minecart', 'POWERED_MINECART' => 'furnace_minecart',
    'EXPLOSIVE_MINECART' => 'tnt_minecart', 'COMMAND_MINECART' => 'command_block_minecart',
    'WOOD_DOOR' => 'oak_door', 'REDSTONE_COMPARATOR' => 'comparator', 'DIODE' => 'repeater',
    'CARROT_STICK' => 'carrot_on_a_stick', 'LEASH' => 'lead', 'FIREWORK' => 'fireworks',
    'FIREWORK_CHARGE' => 'firework_charge', 'NETHER_BRICK_ITEM' => 'netherbrick', 'CLAY_BRICK' => 'brick',
    'BREWING_STAND_ITEM' => 'brewing_stand', 'CAULDRON_ITEM' => 'cauldron', 'FLOWER_POT_ITEM' => 'flower_pot',
    'SUGAR_CANE' => 'reeds', 'TOTEM' => 'totem', 'MONSTER_EGG' => 'spawn_egg',
    'EYE_OF_ENDER' => 'ender_eye', 'BED' => 'bed', 'CAKE' => 'cake', 'IRON_DOOR' => 'iron_door',
    'GOLD_RECORD' => 'record_13', 'GREEN_RECORD' => 'record_cat', 'MOB_SPAWNER' => 'mob_spawner',
    'MONSTER_EGGS' => 'monster_egg', 'HUGE_MUSHROOM_1' => 'brown_mushroom_block', 'HUGE_MUSHROOM_2' => 'red_mushroom_block',
];

const ICON_COLORS = ['white', 'orange', 'magenta', 'light_blue', 'yellow', 'lime', 'pink', 'gray', 'silver', 'cyan',
    'purple', 'blue', 'brown', 'green', 'red', 'black'];
const ICON_WOODS = ['oak', 'spruce', 'birch', 'jungle', 'acacia', 'dark_oak'];

/**
 * Modèle d'objet propre à une variante (métadonnée) du jeu de base : en 1.12, la laine blanche et la
 * laine rouge sont un même objet « minecraft:wool » avec deux modèles « white_wool » et « red_wool ».
 */
function vanillaVariantModel(string $name, int $meta): ?string
{
    $color = ICON_COLORS[$meta & 15];
    $wood = ICON_WOODS[$meta] ?? null;
    $pick = fn (array $names) => $names[$meta] ?? null;

    return match ($name) {
        'wool', 'carpet', 'stained_glass', 'stained_glass_pane', 'stained_hardened_clay', 'concrete',
        'concrete_powder' => "{$color}_$name",
        'dye' => 'dye_' . array_reverse(ICON_COLORS)[$meta & 15],
        'planks', 'sapling', 'wooden_slab' => $wood ? "{$wood}_" . ($name === 'wooden_slab' ? 'slab' : $name) : null,
        'log', 'leaves' => (ICON_WOODS[$meta & 3]) . "_$name",
        'log2', 'leaves2' => (['acacia', 'dark_oak'][$meta & 1]) . '_' . rtrim($name, '2'),
        'stone' => $pick(['stone', 'granite', 'granite_smooth', 'diorite', 'diorite_smooth', 'andesite', 'andesite_smooth']),
        'dirt' => $pick(['dirt', 'coarse_dirt', 'podzol']),
        'sand' => $pick(['sand', 'red_sand']),
        'sandstone' => $pick(['sandstone', 'chiseled_sandstone', 'smooth_sandstone']),
        'red_sandstone' => $pick(['red_sandstone', 'chiseled_red_sandstone', 'smooth_red_sandstone']),
        'stonebrick' => $pick(['stonebrick', 'mossy_stonebrick', 'cracked_stonebrick', 'chiseled_stonebrick']),
        'stone_slab' => $pick(['stone_slab', 'sandstone_slab', 'oak_slab', 'cobblestone_slab', 'brick_slab',
            'stone_brick_slab', 'nether_brick_slab', 'quartz_slab']),
        'red_flower' => $pick(['poppy', 'blue_orchid', 'allium', 'houstonia', 'red_tulip', 'orange_tulip',
            'white_tulip', 'pink_tulip', 'oxeye_daisy']),
        'tallgrass' => $pick(['dead_bush', 'tall_grass', 'fern']),
        'coal' => $pick(['coal', 'charcoal']),
        'golden_apple' => 'golden_apple',
        'fish' => $pick(['cod', 'salmon', 'clownfish', 'pufferfish']),
        'cooked_fish' => $pick(['cooked_cod', 'cooked_salmon']),
        'sponge' => $pick(['sponge', 'sponge_wet']),
        'prismarine' => $pick(['prismarine', 'prismarine_bricks', 'dark_prismarine']),
        'quartz_block' => $pick(['quartz_block', 'chiseled_quartz_block', 'quartz_column']),
        'cobblestone_wall' => $pick(['cobblestone_wall', 'mossy_cobblestone_wall']),
        'anvil' => $pick(['anvil_intact', 'anvil_slightly_damaged', 'anvil_very_damaged']),
        'monster_egg' => $pick(['stone_monster_egg', 'cobblestone_monster_egg', 'stone_brick_monster_egg',
            'mossy_brick_monster_egg', 'cracked_brick_monster_egg', 'chiseled_brick_monster_egg']),
        'boat' => 'oak_boat',
        'wooden_door' => 'oak_door',
        'totem_of_undying' => 'totem',
        'yellow_flower' => 'dandelion',
        'potion' => 'bottle_drinkable',
        'splash_potion' => 'bottle_splash',
        'lingering_potion' => 'bottle_lingering',
        default => null,
    };
}

/** Nom de registre probable d'un type Bukkit (ex. GOLD_SWORD → minecraft:golden_sword). */
function registryNameFromBukkit(string $type): string
{
    $type = strtoupper($type);
    if (isset(ICON_BUKKIT_ALIASES[$type])) {
        return 'minecraft:' . ICON_BUKKIT_ALIASES[$type];
    }
    $name = strtolower($type);
    $name = preg_replace('/^gold_(sword|axe|pickaxe|spade|hoe|helmet|chestplate|leggings|boots|barding)$/', 'golden_$1', $name);
    $name = preg_replace('/^wood_(sword|axe|pickaxe|spade|hoe)$/', 'wooden_$1', $name);
    $name = preg_replace('/_spade$/', '_shovel', $name);
    return 'minecraft:' . $name;
}

/**
 * Ajoute les icônes à un inventaire : chaque objet reçoit « icon » (identifiant), et la réponse
 * une table « icons » identifiant → data:image/png. Ne lève jamais d'erreur : sans icône, le
 * navigateur affiche les initiales de l'objet.
 */
function attachItemIcons(array $inventory): array
{
    $icons = [];
    try {
        $resolver = new ItemIconResolver();
        foreach (['main', 'armor', 'offhand', 'enderChest'] as $part) {
            if (!isset($inventory[$part]) || !is_array($inventory[$part])) {
                continue;
            }
            foreach ($inventory[$part] as $index => $item) {
                if (!is_array($item) || !isset($item['type'])) {
                    continue;
                }
                $iconId = $resolver->iconFor($item);
                if ($iconId === null) {
                    continue;
                }
                $inventory[$part][$index]['icon'] = $iconId;
                $icons[$iconId] ??= $resolver->dataUri($iconId);
            }
        }
    } catch (Throwable $err) {
        error_log('item-icons.php : ' . $err->getMessage());
    }
    return ['inventory' => $inventory, 'icons' => array_filter($icons)];
}

final class ItemIconResolver
{
    /** @var list<string> fichiers sources (zip/jar), du plus prioritaire au moins prioritaire */
    private array $sources = [];
    /** @var array<string, int> chemin dans les archives => index de la source */
    private array $index = [];
    /** @var array<int, ZipArchive> */
    private array $open = [];
    private string $cacheDir;

    public function __construct()
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('extension PHP zip absente : icônes désactivées');
        }
        if (!is_dir(ICONS_DIR)) {
            mkdir(ICONS_DIR, 0700, true);
        }
        $this->sources = $this->findSources();
        $signature = sha1(implode('|', array_map(fn ($file) => $file . ':' . filesize($file) . ':' . filemtime($file), $this->sources)));
        $this->cacheDir = ICONS_DIR . '/cache-' . substr($signature, 0, 16);
        $this->loadIndex($signature);
    }

    /** Identifiant d'icône d'un objet de l'inventaire, ou null si aucune texture n'est trouvée. */
    public function iconFor(array $item): ?string
    {
        $meta = ((int) ($item['maxDamage'] ?? 0)) > 0 ? 0 : max(0, (int) ($item['damage'] ?? 0));
        $key = strtolower((string) ($item['key'] ?? ''));
        $candidates = [];

        if (preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/', $key)) {
            $candidates[] = $key;
        } else {
            $type = (string) $item['type'];
            if (!preg_match('/^[A-Z0-9_]{1,64}$/', $type)) {
                return null;
            }
            // Objet moddé sous Mohist : MODID_NOM
            foreach ($this->namespaces() as $namespace) {
                $prefix = strtoupper($namespace) . '_';
                if ($namespace !== 'minecraft' && str_starts_with($type, $prefix)) {
                    $candidates[] = $namespace . ':' . strtolower(substr($type, strlen($prefix)));
                }
            }
            $candidates[] = registryNameFromBukkit($type);
        }

        foreach ($candidates as $candidate) {
            [$namespace, $name] = explode(':', $candidate, 2);
            $models = [];
            if ($namespace === 'minecraft' && ($variant = vanillaVariantModel($name, $meta)) !== null) {
                $models[] = $variant;
            }
            $models[] = $name;
            foreach ($models as $model) {
                $iconId = substr(sha1("$namespace:$model"), 0, 16);
                if (is_file($this->cachePath($iconId))) {
                    return $iconId;
                }
                if (is_file($this->cachePath($iconId) . '.none')) {
                    continue;
                }
                $png = $this->render($namespace, $model);
                if ($png === null) {
                    @touch($this->cachePath($iconId) . '.none');
                    continue;
                }
                file_put_contents($this->cachePath($iconId), $png, LOCK_EX);
                return $iconId;
            }
        }
        return null;
    }

    public function dataUri(string $iconId): ?string
    {
        $png = @file_get_contents($this->cachePath($iconId));
        return $png ? 'data:image/png;base64,' . base64_encode($png) : null;
    }

    // --- Recherche de la texture ---

    private function render(string $namespace, string $model): ?string
    {
        $textures = $this->modelTextures("$namespace:item/$model");
        if ($textures === null) {
            // Pas de modèle : texture du même nom (certains mods n'en ont pas besoin)
            foreach (["$namespace:items/$model", "$namespace:item/$model", "$namespace:blocks/$model", "$namespace:block/$model"] as $texture) {
                if (($png = $this->readTexture($texture)) !== null) {
                    return $this->compose([$png]);
                }
            }
            return null;
        }

        // Objet plat à plusieurs calques (potions, armure en cuir…) : on les superpose
        $layers = [];
        for ($i = 0; isset($textures["layer$i"]); $i++) {
            if (($png = $this->readTexture($this->resolveReference($textures["layer$i"], $textures))) !== null) {
                $layers[] = $png;
            }
        }
        if ($layers) {
            return $this->compose($layers);
        }

        $faces = array_unique([...ICON_BLOCK_FACES, ...array_keys($textures)]);
        foreach ($faces as $face) {
            if (!isset($textures[$face])) {
                continue;
            }
            $texture = $this->resolveReference($textures[$face], $textures);
            if ($texture !== null && ($png = $this->readTexture($texture)) !== null) {
                return $this->compose([$png]);
            }
        }
        return null;
    }

    /** Textures d'un modèle, héritées de ses parents. null si le modèle n'existe pas. */
    private function modelTextures(string $model, int $depth = 0): ?array
    {
        if ($depth > ICON_MAX_MODEL_DEPTH) {
            return [];
        }
        [$namespace, $path] = $this->split($model);
        $json = $this->read("assets/$namespace/models/$path.json");
        if ($json === null) {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }

        $textures = is_array($data['textures'] ?? null) ? array_filter($data['textures'], 'is_string') : [];
        $parent = is_string($data['parent'] ?? null) ? $data['parent'] : '';
        if ($parent !== '' && !str_starts_with($parent, 'builtin/')) {
            // En 1.12, les parents sans espace de noms sont dans celui de l'objet ou dans « minecraft »
            $parentModel = str_contains($parent, ':') ? $parent : "$namespace:$parent";
            $inherited = $this->modelTextures($parentModel, $depth + 1);
            if ($inherited === null && !str_contains($parent, ':')) {
                $inherited = $this->modelTextures("minecraft:$parent", $depth + 1);
            }
            $textures += $inherited ?? [];
        }
        return $textures;
    }

    /** « #all » → valeur de la texture « all » (références en chaîne). */
    private function resolveReference(string $value, array $textures): ?string
    {
        for ($i = 0; str_starts_with($value, '#') && $i < 8; $i++) {
            $value = $textures[substr($value, 1)] ?? '';
        }
        return $value === '' || str_starts_with($value, '#') ? null : $value;
    }

    private function readTexture(?string $texture): ?string
    {
        if ($texture === null) {
            return null;
        }
        [$namespace, $path] = $this->split($texture);
        $png = $this->read("assets/$namespace/textures/$path.png");
        return $png !== null && str_starts_with($png, "\x89PNG") && strlen($png) <= ICON_MAX_BYTES ? $png : null;
    }

    /** Superpose les calques et garde la première image des textures animées (bande verticale). */
    private function compose(array $layers): string
    {
        if (!function_exists('imagecreatefromstring')) {
            return $layers[0];
        }
        $canvas = null;
        $size = 0;
        foreach ($layers as $png) {
            $image = @imagecreatefromstring($png);
            if ($image === false) {
                continue;
            }
            $width = imagesx($image);
            if ($canvas === null) {
                $size = $width;
                $canvas = imagecreatetruecolor($size, $size);
                imagealphablending($canvas, false);
                imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
                imagealphablending($canvas, true);
            }
            imagecopyresampled($canvas, $image, 0, 0, 0, 0, $size, $size, $width, min($width, imagesy($image)));
        }
        if ($canvas === null) {
            return $layers[0];
        }
        imagesavealpha($canvas, true);
        ob_start();
        imagepng($canvas, null, 9);
        return (string) ob_get_clean();
    }

    // --- Archives ---

    /** @return array{0: string, 1: string} */
    private function split(string $location): array
    {
        [$namespace, $path] = str_contains($location, ':') ? explode(':', $location, 2) : ['minecraft', $location];
        // Jamais de « .. » ni de caractères inattendus dans un chemin lu depuis un modèle
        if (!preg_match('/^[a-z0-9_.-]+$/', $namespace) || !preg_match('#^[a-z0-9_./-]+$#', $path) || str_contains($path, '..')) {
            return ['invalid', 'invalid'];
        }
        return [$namespace, $path];
    }

    private function read(string $path): ?string
    {
        $source = $this->index[$path] ?? null;
        if ($source === null) {
            return null;
        }
        $zip = $this->open[$source] ??= $this->openZip($this->sources[$source]);
        if ($zip === null) {
            return null;
        }
        $data = $zip->getFromName($path);
        return $data === false ? null : $data;
    }

    private function openZip(string $file): ?ZipArchive
    {
        $zip = new ZipArchive();
        return $zip->open($file, ZipArchive::RDONLY) === true ? $zip : null;
    }

    private function namespaces(): array
    {
        static $namespaces = null;
        if ($namespaces === null) {
            $namespaces = [];
            foreach (array_keys($this->index) as $path) {
                $namespaces[explode('/', $path, 3)[1] ?? ''] = true;
            }
            $namespaces = array_keys(array_filter($namespaces));
            // Les plus longs d'abord : « modid_extra » avant « modid »
            usort($namespaces, fn ($a, $b) => strlen($b) <=> strlen($a));
        }
        return $namespaces;
    }

    private function cachePath(string $iconId): string
    {
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0700, true);
        }
        return "$this->cacheDir/$iconId.png";
    }

    /** Fichiers du modpack (packs de ressources puis mods), puis le jeu de base. */
    private function findSources(): array
    {
        $sources = [];
        foreach (['resourcepacks/*.zip', 'mods/*.jar'] as $pattern) {
            $files = glob(MODPACK_DIR . '/' . $pattern) ?: [];
            sort($files);
            array_push($sources, ...$files);
        }
        $vanilla = vanillaClientJar();
        if ($vanilla !== null) {
            $sources[] = $vanilla;
        }
        return $sources;
    }

    /** Index des modèles et textures de toutes les sources, reconstruit quand elles changent. */
    private function loadIndex(string $signature): void
    {
        $file = ICONS_DIR . '/index.json';
        $saved = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($saved) && ($saved['signature'] ?? '') === $signature) {
            $this->index = $saved['index'];
            return;
        }

        // Sources modifiées : l'ancien cache d'icônes ne sert plus
        foreach (glob(ICONS_DIR . '/cache-*', GLOB_ONLYDIR) ?: [] as $dir) {
            if ($dir !== $this->cacheDir) {
                array_map('unlink', glob("$dir/*") ?: []);
                @rmdir($dir);
            }
        }

        $index = [];
        foreach ($this->sources as $number => $source) {
            $zip = $this->openZip($source);
            if ($zip === null) {
                continue;
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (!isset($index[$name])
                    && preg_match('#^assets/[a-z0-9_.-]+/(models/(item|block)s?/.+\.json|textures/.+\.png)$#', $name)) {
                    $index[$name] = $number;
                }
            }
            $zip->close();
        }
        $this->index = $index;
        file_put_contents($file, json_encode(['signature' => $signature, 'index' => $index]), LOCK_EX);
    }
}

/**
 * client.jar de la version du launcher (config launcher.minecraft_version), téléchargé depuis Mojang
 * à la première demande et vérifié avec son empreinte SHA-1. null si indisponible ou désactivé.
 */
function vanillaClientJar(): ?string
{
    $config = config();
    if (($config['inventory_icons']['vanilla'] ?? true) === false) {
        return null;
    }
    $version = (string) ($config['launcher']['minecraft_version'] ?? '1.12.2');
    if (!preg_match('/^[0-9][0-9a-z.\-]{0,15}$/', $version)) {
        return null;
    }
    $file = ICONS_DIR . "/minecraft-$version-client.jar";
    if (is_file($file)) {
        return $file;
    }

    // Échec récent : on ne réessaie pas à chaque ouverture d'inventaire
    $marker = "$file.failed";
    if (is_file($marker) && time() - filemtime($marker) < ICON_VANILLA_RETRY) {
        return null;
    }

    $fetch = function (string $url, int $timeout): ?string {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        return is_string($body) && $status === 200 ? $body : null;
    };

    $manifest = json_decode((string) $fetch(MOJANG_VERSION_MANIFEST, 10), true);
    $versionUrl = null;
    foreach ($manifest['versions'] ?? [] as $entry) {
        if (($entry['id'] ?? '') === $version) {
            $versionUrl = (string) $entry['url'];
        }
    }
    $client = null;
    if ($versionUrl !== null && preg_match('#^https://piston-meta\.mojang\.com/#', $versionUrl)) {
        $client = json_decode((string) $fetch($versionUrl, 10), true)['downloads']['client'] ?? null;
    }
    $jar = is_array($client) && preg_match('#^https://piston-data\.mojang\.com/#', (string) ($client['url'] ?? ''))
        ? $fetch((string) $client['url'], 60)
        : null;

    if ($jar === null || sha1($jar) !== ($client['sha1'] ?? '')) {
        error_log("item-icons.php : téléchargement du jeu $version impossible");
        @touch($marker);
        return null;
    }
    file_put_contents($file, $jar, LOCK_EX);
    @unlink($marker);
    return $file;
}
