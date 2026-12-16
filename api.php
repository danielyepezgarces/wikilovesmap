<?php
/**
 * API en PHP para consultar los datos de Wiki Loves Monuments (por edición o todas)
 * Conectada a Toolforge ToolsDB (MariaDB) con respaldo a archivos JSON/GeoJSON locales.
 *
 * Endpoints:
 * - api.php?action=editions
 * - api.php?action=stats [&edition=2026|all]
 * - api.php?action=puntos [&edition=2026|all] [&country=Colombia] [&bbox=minLon,minLat,maxLon,maxLat]
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$action = isset($_GET['action']) ? $_GET['action'] : 'puntos';
$edition = isset($_GET['edition']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['edition']) : '2026';
if ($edition === '') {
    $edition = '2026';
}
$dataDir = __DIR__ . '/data';

/**
 * Conecta a Toolforge ToolsDB leyendo ~/replica.my.cnf si existe.
 */
function getToolsDbConnection() {
    $dbName = getenv('WLM_DB_NAME') ?: 's58514__wlm';
    $dbHost = getenv('WLM_DB_HOST') ?: 'tools.db.svc.wikimedia.cloud';
    $home = getenv('HOME') ?: (isset($_SERVER['HOME']) ? $_SERVER['HOME'] : '');
    $cnfPath = $home ? rtrim($home, '/') . '/replica.my.cnf' : '';

    if (!$cnfPath || !file_exists($cnfPath)) {
        return null;
    }

    $ini = @parse_ini_file($cnfPath, true);
    $user = $ini['client']['user'] ?? ($ini['user'] ?? '');
    $pass = $ini['client']['password'] ?? ($ini['password'] ?? '');
    if ($user === '' || $pass === '') {
        return null;
    }

    try {
        return new PDO(
            "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Resuelve la ruta del archivo según la edición seleccionada (con fallback a la raíz de data/).
 */
function resolveEditionFile($dataDir, $edition, $editionFilename, $fallbackFilename) {
    $editionPath = $dataDir . '/' . $edition . '/' . $editionFilename;
    if (file_exists($editionPath)) {
        return $editionPath;
    }
    return $dataDir . '/' . $fallbackFilename;
}

$pdo = getToolsDbConnection();

switch ($action) {
    case 'editions':
        $editions = array_map('strval', range(2026, 2010));
        echo json_encode([
            'primary' => '2026',
            'editions' => $editions
        ], JSON_UNESCAPED_UNICODE);
        break;

    case 'stats':
        if ($pdo) {
            $where = $edition === 'all' ? '' : 'WHERE edition = :edition';
            $params = $edition === 'all' ? [] : [':edition' => (int)$edition];

            $stmt = $pdo->prepare("SELECT COUNT(*) AS total_fotos, COUNT(DISTINCT NULLIF(id_monumento, '')) AS total_monumentos, COUNT(DISTINCT autor) AS total_autores FROM wlm_photos {$where}");
            $stmt->execute($params);
            $summary = $stmt->fetch() ?: [];

            $stmtCountries = $pdo->prepare("SELECT country, COUNT(*) AS total FROM wlm_photos {$where} GROUP BY country ORDER BY total DESC");
            $stmtCountries->execute($params);
            $conteoPaises = [];
            foreach ($stmtCountries->fetchAll() as $row) {
                $conteoPaises[$row['country']] = (int)$row['total'];
            }

            $stmtTypes = $pdo->prepare("SELECT tipo_monumento, COUNT(*) AS total FROM wlm_photos {$where} GROUP BY tipo_monumento ORDER BY total DESC");
            $stmtTypes->execute($params);
            $conteoTipos = [];
            foreach ($stmtTypes->fetchAll() as $row) {
                $conteoTipos[$row['tipo_monumento']] = (int)$row['total'];
            }

            $stmtAuthors = $pdo->prepare("SELECT autor, COUNT(*) AS total FROM wlm_photos {$where} GROUP BY autor ORDER BY total DESC LIMIT 100");
            $stmtAuthors->execute($params);
            $topAutores = [];
            foreach ($stmtAuthors->fetchAll() as $row) {
                $topAutores[] = ['autor' => $row['autor'], 'total' => (int)$row['total']];
            }

            $totalFotos = (int)($summary['total_fotos'] ?? 0);
            echo json_encode([
                'edition' => $edition,
                'total_fotos' => $totalFotos,
                'fotos_con_gps' => $totalFotos,
                'fotos_gps' => $totalFotos,
                'fotos_sin_gps' => 0,
                'total_monumentos' => (int)($summary['total_monumentos'] ?? 0),
                'total_autores' => (int)($summary['total_autores'] ?? 0),
                'conteo_paises' => $conteoPaises,
                'conteo_tipos' => $conteoTipos,
                'top_autores' => $topAutores,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $file = resolveEditionFile($dataDir, $edition, 'wlm_stats.json', 'wle_colombia_stats.json');
        if (file_exists($file)) {
            readfile($file);
        } else {
            echo json_encode([
                'edition' => $edition,
                'total_fotos' => 0,
                'fotos_con_gps' => 0,
                'fotos_gps' => 0,
                'fotos_sin_gps' => 0,
                'total_monumentos' => 0,
                'total_autores' => 0,
                'conteo_paises' => [],
                'conteo_tipos' => [],
                'top_autores' => [],
            ], JSON_UNESCAPED_UNICODE);
        }
        break;

    case 'puntos':
    default:
        $country = isset($_GET['country']) ? trim($_GET['country']) : '';
        $bbox = isset($_GET['bbox']) ? trim($_GET['bbox']) : '';
        $bboxCoords = null;
        if (!empty($bbox)) {
            $parts = array_map('floatval', explode(',', $bbox));
            if (count($parts) === 4) {
                $bboxCoords = $parts; // [minLon, minLat, maxLon, maxLat]
            }
        }

        if ($pdo) {
            $clauses = [];
            $params = [];
            if ($edition !== 'all') {
                $clauses[] = 'edition = :edition';
                $params[':edition'] = (int)$edition;
            }
            if ($country !== '' && $country !== 'all') {
                $clauses[] = 'country = :country';
                $params[':country'] = $country;
            }
            if ($bboxCoords !== null) {
                $clauses[] = 'lon BETWEEN :minLon AND :maxLon AND lat BETWEEN :minLat AND :maxLat';
                $params[':minLon'] = $bboxCoords[0];
                $params[':minLat'] = $bboxCoords[1];
                $params[':maxLon'] = $bboxCoords[2];
                $params[':maxLat'] = $bboxCoords[3];
            }

            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25000;
            if ($limit <= 0 || $limit > 50000) {
                $limit = 25000;
            }
            $where = $clauses ? ('WHERE ' . implode(' AND ', $clauses)) : '';
            $stmt = $pdo->prepare("SELECT id, edition, country, id_monumento, nombre_monumento, tipo_monumento, autor, lat, lon, url_commons, miniatura FROM wlm_photos {$where} ORDER BY id DESC LIMIT {$limit}");
            $stmt->execute($params);

            $features = [];
            while ($row = $stmt->fetch()) {
                $features[] = [
                    'type' => 'Feature',
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [(float)$row['lon'], (float)$row['lat']],
                    ],
                    'properties' => [
                        'id' => (int)$row['id'],
                        'edition' => (string)$row['edition'],
                        'country' => $row['country'],
                        'id_monumento' => $row['id_monumento'],
                        'nombre_monumento' => $row['nombre_monumento'],
                        'tipo_monumento' => $row['tipo_monumento'],
                        'autor' => $row['autor'],
                        'url_commons' => $row['url_commons'],
                        'miniatura' => $row['miniatura'],
                    ],
                ];
            }

            echo json_encode([
                'type' => 'FeatureCollection',
                'features' => $features,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $file = resolveEditionFile($dataDir, $edition, 'wlm_puntos.geojson', 'wle_colombia_puntos.geojson');
        if (!file_exists($file)) {
            echo json_encode(['type' => 'FeatureCollection', 'features' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (empty($country) && empty($bbox)) {
            readfile($file);
            exit;
        }

        $geojson = json_decode(file_get_contents($file), true);
        if (!$geojson || !isset($geojson['features'])) {
            http_response_code(500);
            echo json_encode(['error' => 'Error al decodificar GeoJSON']);
            exit;
        }

        $filtered = array_filter($geojson['features'], function ($feature) use ($country, $bboxCoords) {
            $props = $feature['properties'] ?? [];
            if (!empty($country) && strcasecmp($props['country_code'] ?? ($props['country'] ?? ''), $country) !== 0) {
                return false;
            }
            if ($bboxCoords !== null && isset($feature['geometry']['coordinates'])) {
                $coords = $feature['geometry']['coordinates'];
                $lon = floatval($coords[0]);
                $lat = floatval($coords[1]);
                if ($lon < $bboxCoords[0] || $lon > $bboxCoords[2] || $lat < $bboxCoords[1] || $lat > $bboxCoords[3]) {
                    return false;
                }
            }
            return true;
        });

        echo json_encode([
            'type' => 'FeatureCollection',
            'features' => array_values($filtered)
        ], JSON_UNESCAPED_UNICODE);
        break;
}
?>
