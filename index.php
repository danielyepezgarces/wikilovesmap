<?php
/**
 * Wiki Loves Earth Colombia 2026 - Mapa Interactivo y Explorador de Biodiversidad
 * Aplicación Web Full PHP Vanilla
 * 
 * Diseñado por Daniel Yepez Garces (User:Danielyepezgarces) para Wikimedia Colombia
 */

// Cabeceras de seguridad y rendimiento
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

$baseDir = __DIR__;
$dataDir = $baseDir . '/data';

// Manejador de endpoints de API en PHP Vanilla
if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    $api = trim($_GET['api']);
    switch ($api) {
        case 'stats':
            if (file_exists("$dataDir/wle_colombia_stats.json")) {
                readfile("$dataDir/wle_colombia_stats.json");
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Estadísticas no encontradas']);
            }
            exit;

        case 'puntos':
            if (file_exists("$dataDir/wle_colombia_puntos.geojson")) {
                readfile("$dataDir/wle_colombia_puntos.geojson");
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Puntos no encontrados']);
            }
            exit;

        case 'regiones':
            if (file_exists("$dataDir/colombia_regiones.geojson")) {
                readfile("$dataDir/colombia_regiones.geojson");
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Regiones no encontradas']);
            }
            exit;

        case 'departamentos':
            if (file_exists("$dataDir/colombia_departamentos.geojson")) {
                readfile("$dataDir/colombia_departamentos.geojson");
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Departamentos no encontrados']);
            }
            exit;

        case 'wikidia':
            if (file_exists("$dataDir/wikidia_puntos.geojson")) {
                readfile("$dataDir/wikidia_puntos.geojson");
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Datos de WikiDía aún no sincronizados']);
            }
            exit;

        case 'wikidia_stats':
            if (file_exists("$dataDir/wikidia_stats.json")) {
                readfile("$dataDir/wikidia_stats.json");
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Estadísticas de WikiDía no encontradas']);
            }
            exit;

        case 'sync_wikidia':
            $syncScript = __DIR__ . '/scripts/sync_wikidia.php';
            if (file_exists($syncScript)) {
                ob_start();
                include $syncScript;
                $output = ob_get_clean();
                $stats = file_exists("$dataDir/wikidia_stats.json") 
                    ? json_decode(file_get_contents("$dataDir/wikidia_stats.json"), true) 
                    : [];
                echo json_encode([
                    'status' => 'ok',
                    'message' => 'Sincronización de WikiDía completada',
                    'output' => trim($output),
                    'stats' => $stats
                ], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Script sync_wikidia.php no encontrado']);
            }
            exit;

        case 'export_csv':
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="wle_colombia_2026_' . date('Y-m-d') . '.csv"');
            $output = fopen('php://output', 'w');
            fputs($output, "\xEF\xBB\xBF"); // BOM UTF-8 para compatibilidad con Excel
            fputcsv($output, ['Usuario / Autor', 'Nombre de Archivo', 'Fecha Subida (Hora Colombia COT)', 'Descripción (Español)', 'Ubicación GPS', 'Ver en Mapa', 'Enlace Directo Imagen', 'Página Wikimedia Commons', 'Vista Previa', 'Departamento', 'Región Natural']);
            if (file_exists("$dataDir/wle_colombia_fotos.json")) {
                $photos = json_decode(file_get_contents("$dataDir/wle_colombia_fotos.json"), true);
                foreach ($photos as $p) {
                    fputcsv($output, [
                        $p['autor'] ?? '',
                        $p['nombre'] ?? '',
                        $p['fecha'] ?? '',
                        $p['desc'] ?? '',
                        $p['gps_raw'] ?? '',
                        $p['map_url'] ?? '',
                        $p['img_url'] ?? '',
                        $p['commons_url'] ?? '',
                        $p['thumb_url'] ?? '',
                        $p['departamento'] ?? '',
                        $p['region'] ?? ''
                    ]);
                }
            }
            fclose($output);
            exit;

        default:
            echo json_encode(['status' => 'ok', 'endpoints' => ['stats', 'puntos', 'regiones', 'departamentos', 'export_csv']]);
            exit;
    }
}

// Carga y preprocesamiento de datos del lado del servidor
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$isWikidiaInitial = (isset($_GET['edition']) && $_GET['edition'] === 'wikidia') || strpos($requestUri, '/wikidia') !== false;

if ($isWikidiaInitial) {
    $statsFile = "$dataDir/wikidia_stats.json";
    $stats = file_exists($statsFile) ? json_decode(file_get_contents($statsFile), true) : [
        'total_fotos' => 0,
        'fotos_con_gps' => 0,
        'fotos_sin_gps' => 0,
        'total_autores' => 0,
        'conteo_regiones' => [],
        'conteo_departamentos' => [],
        'top_autores' => []
    ];
} else {
    $selectedYear = isset($_GET['edition']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['edition']) : '2026';
if ($selectedYear === '') {
    $selectedYear = '2026';
}
$statsFile = "$dataDir/$selectedYear/wlm_stats.json";
    $hasLocalStats = file_exists($statsFile);
    $stats = $hasLocalStats ? json_decode(file_get_contents($statsFile), true) : null;
}

$totalFotos = number_format($stats['total_photos'] ?? ($stats['total_fotos'] ?? 0));
$fotosGps = number_format($stats['gps_photos'] ?? ($stats['fotos_con_gps'] ?? ($stats['fotos_gps'] ?? 0)));
$fotosSinGps = number_format($stats['no_gps_photos'] ?? ($stats['fotos_sin_gps'] ?? 0));
$totalAutores = number_format($stats['total_authors'] ?? ($stats['total_autores'] ?? 0));
$totalRegiones = count($stats['conteo_regiones'] ?? []);

$regiones = [
    'Andina' => ['class' => 'dot-andina', 'count' => $stats['conteo_regiones']['Andina'] ?? 683],
    'Pacífica' => ['class' => 'dot-pacifica', 'count' => $stats['conteo_regiones']['Pacífica'] ?? 102],
    'Caribe' => ['class' => 'dot-caribe', 'count' => $stats['conteo_regiones']['Caribe'] ?? 60],
    'Amazonía' => ['class' => 'dot-amazonia', 'count' => $stats['conteo_regiones']['Amazonía'] ?? 39],
    'Orinoquía' => ['class' => 'dot-orinoquia', 'count' => $stats['conteo_regiones']['Orinoquía'] ?? 21],
    'Insular' => ['class' => 'dot-insular', 'count' => $stats['conteo_regiones']['Insular'] ?? 1],
];
?>
<?php
// Metadatos SEO dinámicos según edición
$hostUrl = 'https://wikilovemoments.toolforge.org';
if (false) {
    $pageTitle = 'WikiDía 2026 - Caminata Fotográfica Casa Museo Quinta de Bolívar | Wikimedia Colombia';
    $pageDesc = 'Explora el mapa interactivo y fotografías georreferenciadas de la caminata en la Casa Museo Quinta de Bolívar durante el WikiDía 2026.';
    $pageUrl = $hostUrl . '/wikidia/';
    $pageImage = $hostUrl . '/logo_wikidia.png';
    $pageImageWidth = '1768';
    $pageImageHeight = '1330';
    $pageImageType = 'image/png';
    $pageImageAlt = 'Logo WikiDía 2026 - Caminata Casa Museo Quinta de Bolívar';
    $faviconImg = 'logo_wikidia.png';
    $keywords = 'WikiDía 2026, Quinta de Bolívar, Wikimedia Colombia, Caminata fotográfica, Bogotá, Wikimedia Commons, Mapa Interactivo';
} else {
    $hostUrl = 'https://wikilovesmonuments.toolforge.org';
    $pageTitle = 'Wiki Loves Monuments - Mapa Interactivo Mundial';
    $pageDesc = 'Explorador cartográfico mundial de fotografías georreferenciadas de monumentos y patrimonio cultural en Wiki Loves Monuments.';
    $pageUrl = $hostUrl . '/';
    $pageImage = 'https://upload.wikimedia.org/wikipedia/commons/thumb/c/ca/Wiki_Loves_Monuments_Logo_notext.svg/512px-Wiki_Loves_Monuments_Logo_notext.svg.png';
    $pageImageWidth = '512';
    $pageImageHeight = '512';
    $pageImageType = 'image/png';
    $pageImageAlt = 'Wiki Loves Monuments Logo';
    $faviconImg = 'https://upload.wikimedia.org/wikipedia/commons/c/ca/Wiki_Loves_Monuments_Logo_notext.svg';
    $appleIconImg = 'https://upload.wikimedia.org/wikipedia/commons/thumb/c/ca/Wiki_Loves_Monuments_Logo_notext.svg/180px-Wiki_Loves_Monuments_Logo_notext.svg.png';
    $keywords = 'Wiki Loves Monuments, WLM, Wikimedia Commons, Patrimonio Cultural, Monumentos, Mapa Interactivo';
}
?>
<!DOCTYPE html>
<html lang="es" prefix="og: https://ogp.me/ns#">
<head>
  <base href="/">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title id="meta-title"><?= htmlspecialchars($pageTitle) ?></title>
  <meta name="description" id="meta-desc" content="<?= htmlspecialchars($pageDesc) ?>">
  <meta name="author" content="Daniel Yepez Garces, Wikimedia Colombia">
  <meta name="keywords" id="meta-keywords" content="<?= htmlspecialchars($keywords) ?>">
  <meta name="theme-color" content="#181d24">
  <meta name="color-scheme" content="dark">
  <link rel="canonical" id="meta-canonical" href="<?= htmlspecialchars($pageUrl) ?>">

  <!-- Open Graph / WhatsApp / Telegram / Facebook / LinkedIn / Slack / Discord -->
  <meta property="og:site_name" content="Wikimedia Colombia">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="es_CO">
  <meta property="og:url" id="og-url" content="<?= htmlspecialchars($pageUrl) ?>">
  <meta property="og:title" id="og-title" content="<?= htmlspecialchars($pageTitle) ?>">
  <meta property="og:description" id="og-desc" content="<?= htmlspecialchars($pageDesc) ?>">
  <meta property="og:image" id="og-image" content="<?= htmlspecialchars($pageImage) ?>">
  <meta property="og:image:secure_url" id="og-image-secure" content="<?= htmlspecialchars($pageImage) ?>">
  <meta property="og:image:type" id="og-image-type" content="<?= htmlspecialchars($pageImageType) ?>">
  <meta property="og:image:width" id="og-image-width" content="<?= htmlspecialchars($pageImageWidth) ?>">
  <meta property="og:image:height" id="og-image-height" content="<?= htmlspecialchars($pageImageHeight) ?>">
  <meta property="og:image:alt" id="og-image-alt" content="<?= htmlspecialchars($pageImageAlt) ?>">

  <!-- Twitter / X Card -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:site" content="@WikimediaCo">
  <meta name="twitter:creator" content="@dyepezg">
  <meta name="twitter:url" id="tw-url" content="<?= htmlspecialchars($pageUrl) ?>">
  <meta name="twitter:title" id="tw-title" content="<?= htmlspecialchars($pageTitle) ?>">
  <meta name="twitter:description" id="tw-desc" content="<?= htmlspecialchars($pageDesc) ?>">
  <meta name="twitter:image" id="tw-image" content="<?= htmlspecialchars($pageImage) ?>">
  <meta name="twitter:image:alt" id="tw-image-alt" content="<?= htmlspecialchars($pageImageAlt) ?>">

  <!-- Mobile Web App -->
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" id="app-title" content="<?= $isWikidiaInitial ? 'WikiDía 2026' : 'Wiki Loves Monuments' ?>">

  <!-- Favicons -->
  <link rel="icon" id="app-favicon" type="image/svg+xml" href="<?= htmlspecialchars($faviconImg) ?>">
  <link rel="apple-touch-icon" id="app-apple-icon" href="<?= htmlspecialchars($appleIconImg ?? $faviconImg) ?>">

  <!-- Font Awesome Icons (Toolforge CDNjs con fallback local) -->
  <link rel="stylesheet" href="https://tools-static.wmflabs.org/cdnjs/ajax/libs/font-awesome/6.5.1/css/all.min.css" onerror="this.onerror=null;this.href='vendor/font-awesome/css/all.min.css';" />

  <!-- Leaflet CSS (Toolforge CDNjs con fallback local a vendor/) -->
  <link rel="stylesheet" href="https://tools-static.wmflabs.org/cdnjs/ajax/libs/leaflet/1.9.4/leaflet.css" onerror="this.onerror=null;this.href='vendor/leaflet/leaflet.css';" />
  <!-- Leaflet MarkerCluster CSS (Toolforge CDNjs con fallback local a vendor/) -->
  <link rel="stylesheet" href="https://tools-static.wmflabs.org/cdnjs/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.css" onerror="this.onerror=null;this.href='vendor/leaflet.markercluster/MarkerCluster.css';" />
  <link rel="stylesheet" href="https://tools-static.wmflabs.org/cdnjs/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.Default.css" onerror="this.onerror=null;this.href='vendor/leaflet.markercluster/MarkerCluster.Default.css';" />

  <!-- App Custom Styles -->
  <link rel="stylesheet" href="css/style.css?v=<?= file_exists("$baseDir/css/style.css") ? filemtime("$baseDir/css/style.css") : '1' ?>">
</head>
<body>

  <!-- Mobile Toggle Button (Positioned cleanly beside Leaflet zoom controls) -->
  <button id="mobile-sidebar-toggle" class="mobile-toggle-btn" aria-label="Open filters panel">
    <i class="fa-solid fa-filter"></i> <span data-i18n="filters">Filters</span>
  </button>

  <!-- Mobile Backdrop Overlay -->
  <div id="sidebar-backdrop" class="sidebar-backdrop"></div>

  <div id="app-layout">
    <!-- Sidebar / Filter Panel -->
    <aside id="sidebar" role="region" aria-label="Filters and Statistics">
      <!-- Header -->
      <header class="sidebar-header">
        <div class="brand-badge">
          <div class="brand-icon">
            <img id="brand-logo" src="https://upload.wikimedia.org/wikipedia/commons/c/ca/Wiki_Loves_Monuments_Logo_notext.svg" alt="Wiki Loves Monuments Logo">
          </div>
          <div class="brand-titles">
            <h1 id="brand-title">Wiki Loves Monuments <span class="year-tag" id="brand-year-tag">2026</span></h1>
            <p id="brand-subtitle" data-i18n="subtitle">Global Cultural Heritage Explorer</p>
          </div>
        </div>
        <!-- Mobile Close Button (inside header, preventing any header overlap) -->
        <button id="sidebar-close-btn" class="sidebar-close-btn" aria-label="Close filters panel">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </header>

      <!-- WLM Edition & Language Selector -->
      <?php $selectedYear = isset($_GET['edition']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['edition']) : '2026'; ?>
      <div class="edition-year-bar" style="padding: 10px 16px 0; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
        <label for="edition-year-select" style="font-size: 0.78rem; font-weight: 600; color: #94a3b8; white-space: nowrap;">
          <i class="fa-solid fa-calendar-days"></i> <span data-i18n="edition_label">Edition:</span>
        </label>
        <select id="edition-year-select" class="select-control" style="flex: 1; min-width: 130px; padding: 6px 10px; font-size: 0.82rem;" aria-label="Select Wiki Loves Monuments edition">
          <option value="2026" data-i18n="edition_primary" <?= $selectedYear === '2026' ? 'selected' : '' ?>>2026 (Primary Edition)</option>
          <?php for ($y = 2025; $y >= 2010; $y--): ?>
          <option value="<?= $y ?>" <?= $selectedYear === (string)$y ? 'selected' : '' ?>><?= $y ?></option>
          <?php endfor; ?>
          <option value="all" data-i18n="all_editions" <?= $selectedYear === 'all' ? 'selected' : '' ?>>All editions</option>
        </select>
        <select id="lang-selector" class="select-control" style="width: auto; max-width: 120px; padding: 6px 8px; font-size: 0.8rem;" aria-label="Language"></select>
      </div>

      <!-- Quick Stats -->
      <div class="stats-summary">
        <div class="stat-item">
          <span class="stat-num" id="stat-total-photos"><?= htmlspecialchars($totalFotos) ?></span>
          <span class="stat-label" data-i18n="stat_total_photos">Total Photos</span>
        </div>
        <div class="stat-item">
          <span class="stat-num" id="stat-gps-photos"><?= htmlspecialchars($fotosGps) ?></span>
          <span class="stat-label" data-i18n="stat_on_map">On Map</span>
        </div>
        <div class="stat-item">
          <span class="stat-num" id="stat-authors"><?= htmlspecialchars($totalAutores) ?></span>
          <span class="stat-label" data-i18n="stat_authors">Authors</span>
        </div>
      </div>

      <!-- Scrollable Body -->
      <div class="sidebar-body">
        
        <!-- Search -->
        <div class="form-group">
          <label for="search-input" class="section-label">
            <span data-i18n="search_label">Search Monument / Country / Author</span>
          </label>
          <div class="search-box">
            <i class="fa-solid fa-magnifying-glass search-icon"></i>
            <input type="text" id="search-input" class="input-control" placeholder="e.g. Cathedral, Colombia, Castle..." data-i18n-placeholder="search_placeholder" autocomplete="off">
            <button id="clear-search-btn" class="clear-search-btn" title="Clear"><i class="fa-solid fa-xmark"></i></button>
          </div>
        </div>

        <!-- Filter by Natural Region (hidden in WLM) -->
        <div class="form-group hidden" id="group-filter-region">
          <div class="section-label">
            <span>Filtrar por Región Natural</span>
            <button id="reset-filters-btn" style="background:none; border:none; color:var(--accent); font-size:0.75rem; cursor:pointer;">Limpiar</button>
          </div>
          <div class="region-chips" id="region-chips">
            <button class="chip-btn active" data-region="all">
              <span>Todas</span> <span class="chip-count">(<?= htmlspecialchars($totalFotos) ?>)</span>
            </button>
            <?php foreach ($regiones as $regNombre => $regInfo): ?>
            <button class="chip-btn" data-region="<?= htmlspecialchars($regNombre) ?>">
              <span class="dot-indicator <?= htmlspecialchars($regInfo['class']) ?>"></span>
              <span><?= htmlspecialchars($regNombre) ?></span> <span class="chip-count">(<?= htmlspecialchars($regInfo['count']) ?>)</span>
            </button>
            <?php endforeach; ?>
            <button class="chip-btn" data-region="Sin Región" title="Fotografías sin coordenadas GPS registradas">
              <span class="dot-indicator" style="background:#94a3b8;"></span>
              <span>Sin GPS</span> <span class="chip-count">(<?= htmlspecialchars($fotosSinGps) ?>)</span>
            </button>
          </div>
        </div>

        <!-- Filter by Country (Worldwide WLM) -->
        <div class="form-group" id="group-filter-country">
          <label for="filter-country" class="section-label">
            <span data-i18n="country_label">Country / Territory</span>
          </label>
          <select id="filter-country" class="select-control">
            <option value="all" data-i18n="all_countries">All Countries</option>
          </select>
        </div>

        <!-- Filter by Monument Type & Grouping -->
        <div class="form-group" id="group-filter-monument-type">
          <label for="filter-monument-type" class="section-label">
            <span data-i18n="monument_type_label">Monument Type</span>
          </label>
          <select id="filter-monument-type" class="select-control">
            <option value="all" data-i18n="all_types">All Types</option>
          </select>
          <label style="display:flex; align-items:center; gap:8px; margin-top:8px; font-size:0.8rem; color:#cbd5e1; cursor:pointer;">
            <input type="checkbox" id="toggle-group-monuments" checked>
            <span data-i18n="group_by_monument">Group photos by monument</span>
          </label>
        </div>

        <!-- Filter by Department (hidden in WLM) -->
        <div class="form-group hidden" id="group-filter-department">
          <label for="filter-department" class="section-label">
            <span>Departamento de Colombia</span>
          </label>
          <select id="filter-department" class="select-control">
            <option value="all">Todos los Departamentos (<?= htmlspecialchars($totalFotos) ?>)</option>
            <option value="Sin GPS">Sin Coordenadas GPS (<?= htmlspecialchars($fotosSinGps) ?>)</option>
            <?php 
            if (!empty($stats['conteo_departamentos'])) {
                $sortedDepts = $stats['conteo_departamentos'];
                arsort($sortedDepts);
                foreach ($sortedDepts as $dpt => $count) {
                    if ($dpt !== 'Sin GPS' && $dpt !== 'Desconocido') {
                        echo '<option value="' . htmlspecialchars($dpt) . '">' . htmlspecialchars($dpt) . ' (' . htmlspecialchars($count) . ')</option>';
                    }
                }
            }
            ?>
          </select>
        </div>

        <!-- Filter by Author / Photographer -->
        <div class="form-group">
          <label for="filter-author" class="section-label">
            <span data-i18n="author_label">Photographer / Wikimedia User</span>
          </label>
          <select id="filter-author" class="select-control">
            <option value="all">All Photographers (<?= htmlspecialchars($totalFotos) ?>)</option>
            <?php 
            $topAuthors = $stats['top_authors'] ?? ($stats['top_autores'] ?? []);
            if (!empty($topAuthors)) {
                foreach ($topAuthors as $authorRow) {
                    $authorName = $authorRow['author'] ?? ($authorRow['autor'] ?? '');
                    echo '<option value="' . htmlspecialchars($authorName) . '">' . htmlspecialchars($authorName) . ' (' . htmlspecialchars(number_format($authorRow['total'])) . ')</option>';
                }
            }
            ?>
          </select>
        </div>

        <!-- Layer Toggles (hidden in WLM) -->
        <div class="form-group hidden" id="group-carto-layers">
          <div class="section-label">
            <span>Capas Cartográficas</span>
          </div>
          <div class="layer-toggles">
            <button id="toggle-regions-layer" class="layer-btn hidden" title="Regiones">
              <i class="fa-solid fa-layer-group"></i> 6 Regiones
            </button>
            <button id="toggle-depts-layer" class="layer-btn hidden" title="Departamentos">
              <i class="fa-solid fa-map-location-dot"></i> 33 Departamentos
            </button>
          </div>
        </div>

        <!-- Export to Excel Button -->
        <div class="form-group">
          <button id="export-excel-btn" class="btn-export-excel" title="Download filtered data as Excel (.xlsx)">
            <i class="fa-solid fa-file-excel"></i>
            <span id="export-btn-label" data-i18n="export_excel">Export to Excel (.xlsx)</span>
            <span id="export-count-badge" class="export-badge"><?= htmlspecialchars($fotosGps) ?></span>
          </button>
        </div>

        <!-- Photos Gallery Preview -->
        <div class="photo-gallery-preview">
          <div class="section-label">
            <span data-i18n="photo_explorer">Photo Explorer</span>
            <span id="filtered-count-badge" class="badge-count" data-i18n="loading">Loading...</span>
          </div>
          <div id="gallery-notice-container" class="gallery-notice-container">
            <div id="sidebar-no-gps-notice" class="sidebar-alert-notice hidden">
              <div class="alert-icon"><i class="fa-solid fa-circle-info"></i></div>
              <div class="alert-text">
                <strong id="sidebar-notice-title">Mostrando fotografías sin GPS</strong>
                <p id="sidebar-notice-desc">Estas fotos no cuentan con coordenadas en sus metadatos para posicionarse en el mapa, pero puedes explorarlas aquí y abrirlas en el visor HD.</p>
              </div>
            </div>
          </div>
          <div id="gallery-grid" class="gallery-grid">
            <!-- Dynamically populated -->
          </div>
        </div>

      </div>

      <!-- Footer -->
      <footer class="sidebar-footer">
        <div class="footer-author">
          <span data-i18n="designed_by">Designed by</span> <a href="https://meta.wikimedia.org/wiki/User:Danielyepezgarces" target="_blank" rel="noopener noreferrer">Daniel Yepez Garces</a>
        </div>
        <div style="display:flex; justify-content:space-between;">
          <span><span data-i18n="data_source">Data:</span> <a href="https://commons.wikimedia.org/wiki/Commons:Wiki_Loves_Monuments_2026" target="_blank" rel="noopener noreferrer">Wiki Loves Monuments</a></span>
          <span data-i18n="cartography">Cartography: OpenStreetMap / Wikimedia</span>
        </div>
      </footer>
    </aside>

    <!-- Map Container -->
    <main id="map-container" role="main">
      <div id="map"></div>

      <!-- Aviso centrado sobre el mapa para Desktop -->
      <div id="map-no-gps-notice" class="map-no-gps-notice hidden" role="status">
        <i class="fa-solid fa-circle-info"></i>
        <span id="map-no-gps-text">Mostrando fotos sin coordenadas GPS en la galería lateral</span>
      </div>

      <!-- Map Legend removed in WLM -->
    </main>
  </div>

  <!-- Native Lightbox Modal Dialog -->
  <dialog id="lightbox-dialog" aria-labelledby="lightbox-title">
    <div class="lightbox-content">
      <div class="lightbox-header">
        <h2 id="lightbox-title" style="font-size:1.1rem; font-weight:600;">Detalles de la Fotografía</h2>
        <div style="display:flex; align-items:center; gap:12px;">
          <span id="lightbox-counter" style="font-size:0.8rem; color:var(--text-muted);">1 de 906</span>
          <button onclick="closeLightbox()" class="icon-btn" title="Cerrar (Esc)"><i class="fa-solid fa-xmark"></i></button>
        </div>
      </div>
      <div class="lightbox-body">
        <div class="lightbox-image-view">
          <img id="lightbox-img" src="" alt="Fotografía WLE Colombia" loading="lazy" />
        </div>
        <div class="lightbox-details">
          <div class="detail-row">
            <label>Fotógrafo / Usuario</label>
            <div class="value" id="lightbox-author">-</div>
          </div>
          <div class="detail-row">
            <label>Ubicación</label>
            <div class="value" id="lightbox-location">-</div>
          </div>
          <div class="detail-row">
            <label>Coordenadas GPS</label>
            <div class="value" id="lightbox-coords">-</div>
          </div>
          <div class="detail-row">
            <label>Fecha de Subida (COT)</label>
            <div class="value" id="lightbox-date">-</div>
          </div>
          <div class="detail-row">
            <label>Descripción</label>
            <div class="value" id="lightbox-desc" style="line-height:1.4; font-size:0.85rem;">-</div>
          </div>

          <div style="margin-top:auto; display:flex; flex-direction:column; gap:8px;">
            <a id="lightbox-commons-link" class="btn-popup btn-popup-primary" href="#" target="_blank" rel="noopener noreferrer">
              <i class="fa-solid fa-arrow-up-right-from-square"></i> Ver en Wikimedia Commons
            </a>
            <div style="display:flex; gap:8px;">
              <a id="lightbox-maps-link" class="btn-popup btn-popup-outline" href="#" target="_blank" rel="noopener noreferrer" style="flex:1;">
                <i class="fa-solid fa-location-dot"></i> Google Maps
              </a>
              <a id="lightbox-download-link" class="btn-popup btn-popup-outline" href="#" target="_blank" download style="flex:1;">
                <i class="fa-solid fa-download"></i> Descargar HD
              </a>
            </div>
            <div style="display:flex; justify-content:space-between; margin-top:8px;">
              <button onclick="navigateLightbox(-1)" class="btn-popup btn-popup-outline" style="flex:1; margin-right:4px;">
                <i class="fa-solid fa-chevron-left"></i> Anterior
              </button>
              <button onclick="navigateLightbox(1)" class="btn-popup btn-popup-outline" style="flex:1; margin-left:4px;">
                Siguiente <i class="fa-solid fa-chevron-right"></i>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </dialog>

  <!-- Leaflet JS (Toolforge CDNjs con fallback local) -->
  <script src="https://tools-static.wmflabs.org/cdnjs/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
  <script>window.L || document.write('<script src="vendor/leaflet/leaflet.js"><\/script>')</script>

  <!-- Leaflet MarkerCluster JS (Toolforge CDNjs con fallback local) -->
  <script src="https://tools-static.wmflabs.org/cdnjs/ajax/libs/leaflet.markercluster/1.5.3/leaflet.markercluster.js"></script>
  <script>window.L && L.MarkerClusterGroup || document.write('<script src="vendor/leaflet.markercluster/leaflet.markercluster.js"><\/script>')</script>

  <!-- SheetJS XLSX (Toolforge CDNjs con fallback local) -->
  <script src="https://tools-static.wmflabs.org/cdnjs/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
  <script>window.XLSX || document.write('<script src="vendor/xlsx/xlsx.full.min.js"><\/script>')</script>

  <!-- Pre-cargado ultra ligero de estadísticas en PHP Vanilla -->
  <script>
    window.PHP_STATS = <?= json_encode($stats, JSON_UNESCAPED_UNICODE) ?>;
    window.INITIAL_EDITION = <?= json_encode(isset($_GET['edition']) && $_GET['edition'] === 'wikidia' ? 'wikidia' : null) ?>;
  </script>

  <!-- i18n -->
  <script src="js/i18n.js?v=<?= file_exists("$baseDir/js/i18n.js") ? filemtime("$baseDir/js/i18n.js") : '1' ?>"></script>

  <!-- App Application JS -->
  <script src="js/app.js?v=<?= file_exists("$baseDir/js/app.js") ? filemtime("$baseDir/js/app.js") : '1' ?>"></script>
</body>
</html>
