<?php
/**
 * API opcional en PHP para consultar los datos de Wiki Loves Earth Colombia 2026
 * 
 * Endpoints:
 * - api.php?action=puntos [&region=Andina] [&departamento=Antioquia] [&autor=Supertita]
 * - api.php?action=regiones
 * - api.php?action=departamentos
 * - api.php?action=stats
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
 * Resuelve la ruta del archivo según la edición seleccionada (con fallback a la raíz de data/).
 */
function resolveEditionFile($dataDir, $edition, $editionFilename, $fallbackFilename) {
    $editionPath = $dataDir . '/' . $edition . '/' . $editionFilename;
    if (file_exists($editionPath)) {
        return $editionPath;
    }
    return $dataDir . '/' . $fallbackFilename;
}

switch ($action) {
    case 'editions':
        $editions = array_map('strval', range(2026, 2010));
        echo json_encode([
            'primary' => '2026',
            'editions' => $editions
        ], JSON_UNESCAPED_UNICODE);
        break;

    case 'stats':
        $file = resolveEditionFile($dataDir, $edition, 'wlm_stats.json', 'wle_colombia_stats.json');
        if (file_exists($file)) {
            readfile($file);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Estadísticas no encontradas']);
        }
        break;

    case 'puntos':
    default:
        $file = resolveEditionFile($dataDir, $edition, 'wlm_puntos.geojson', 'wle_colombia_puntos.geojson');
        if (!file_exists($file)) {
            http_response_code(404);
            echo json_encode(['error' => 'Datos de puntos no encontrados']);
            exit;
        }

        // Si no hay filtros por GET, servir el archivo directamente de forma ultra rápida
        $region = isset($_GET['region']) ? trim($_GET['region']) : '';
        $departamento = isset($_GET['departamento']) ? trim($_GET['departamento']) : '';
        $autor = isset($_GET['autor']) ? trim($_GET['autor']) : '';
        $country = isset($_GET['country']) ? trim($_GET['country']) : '';
        $bbox = isset($_GET['bbox']) ? trim($_GET['bbox']) : '';

        if (empty($region) && empty($departamento) && empty($autor) && empty($country) && empty($bbox)) {
            readfile($file);
            exit;
        }

        $bboxCoords = null;
        if (!empty($bbox)) {
            $parts = array_map('floatval', explode(',', $bbox));
            if (count($parts) === 4) {
                $bboxCoords = $parts; // [minLon, minLat, maxLon, maxLat]
            }
        }

        // Filtrar en PHP
        $geojson = json_decode(file_get_contents($file), true);
        if (!$geojson || !isset($geojson['features'])) {
            http_response_code(500);
            echo json_encode(['error' => 'Error al decodificar GeoJSON']);
            exit;
        }

        $filtered = array_filter($geojson['features'], function ($feature) use ($region, $departamento, $autor, $country, $bboxCoords) {
            $props = $feature['properties'] ?? [];
            if (!empty($region) && strcasecmp($props['region'] ?? '', $region) !== 0) {
                return false;
            }
            if (!empty($departamento) && strcasecmp($props['departamento'] ?? '', $departamento) !== 0) {
                return false;
            }
            if (!empty($autor) && strcasecmp($props['autor'] ?? '', $autor) !== 0) {
                return false;
            }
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
