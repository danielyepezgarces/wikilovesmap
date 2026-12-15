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
    $statsFile = "$dataDir/wle_colombia_stats.json";
    $stats = file_exists($statsFile) ? json_decode(file_get_contents($statsFile), true) : [
        'total_fotos' => 2387,
        'fotos_con_gps' => 906,
        'fotos_sin_gps' => 1481,
        'total_autores' => 74,
        'conteo_regiones' => [],
        'conteo_departamentos' => [],
        'top_autores' => []
    ];
}

$totalFotos = number_format($stats['total_fotos'] ?? ($isWikidiaInitial ? 0 : 2387));
$fotosGps = number_format($stats['fotos_con_gps'] ?? ($isWikidiaInitial ? 0 : 906));
$fotosSinGps = number_format($stats['fotos_sin_gps'] ?? ($isWikidiaInitial ? 0 : 1481));
$totalAutores = number_format($stats['total_autores'] ?? ($isWikidiaInitial ? 0 : 74));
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
$hostUrl = 'https://wle-colombia.toolforge.org';
if ($isWikidiaInitial) {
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
    $pageTitle = 'Wiki Loves Earth Colombia 2026 - Mapa Interactivo y Biodiversidad';
    $pageDesc = 'Visualizador cartográfico y explorador de fotografías georreferenciadas de la biodiversidad de Colombia por regiones naturales y departamentos.';
    $pageUrl = $hostUrl . '/';
    $pageImage = $hostUrl . '/biodiversidad_esfera.png';
    $pageImageWidth = '720';
    $pageImageHeight = '720';
    $pageImageType = 'image/png';
    $pageImageAlt = 'Biodiversidad Esfera - Wiki Loves Earth Colombia 2026';
    $faviconImg = 'biodiversidad_esfera.png';
    $keywords = 'Wiki Loves Earth, WLE Colombia 2026, Wikimedia Commons, Biodiversidad Colombia, Mapa Interactivo, Fotografía de Naturaleza, IGAC, DANE';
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
  <meta name="apple-mobile-web-app-title" id="app-title" content="<?= $isWikidiaInitial ? 'WikiDía 2026' : 'WLE Colombia' ?>">

  <!-- Favicons -->
  <link rel="icon" id="app-favicon" type="image/png" href="<?= htmlspecialchars($faviconImg) ?>">
  <link rel="apple-touch-icon" id="app-apple-icon" href="<?= htmlspecialchars($faviconImg) ?>">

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
  <button id="mobile-sidebar-toggle" class="mobile-toggle-btn" aria-label="Abrir panel de filtros">
    <i class="fa-solid fa-filter"></i> <span>Filtros</span>
  </button>

  <!-- Mobile Backdrop Overlay -->
  <div id="sidebar-backdrop" class="sidebar-backdrop"></div>

  <div id="app-layout">
    <!-- Sidebar / Filter Panel -->
    <aside id="sidebar" role="region" aria-label="Filtros y Estadísticas">
      <!-- Header -->
      <header class="sidebar-header">
        <div class="brand-badge">
          <div class="brand-icon">
            <img id="brand-logo" src="<?= $isWikidiaInitial ? 'logo_wikidia.png' : 'https://upload.wikimedia.org/wikipedia/commons/c/ca/Biodiversidad_esfera.png' ?>" alt="<?= $isWikidiaInitial ? 'Logo WikiDía 2026' : 'Biodiversidad Esfera' ?>">
          </div>
          <div class="brand-titles">
            <h1 id="brand-title"><?= $isWikidiaInitial ? 'WikiDía <span class="year-tag" style="background:#4f46e5;">2026</span>' : 'Wiki Loves Monuments <span class="year-tag" id="brand-year-tag">2026</span>' ?></h1>
            <p id="brand-subtitle"><?= $isWikidiaInitial ? 'Caminata Casa Museo Quinta de Bolívar' : 'Patrimonio Cultural Mundial · Mapa Interactivo' ?></p>
          </div>
        </div>
        <!-- Mobile Close Button (inside header, preventing any header overlap) -->
        <button id="sidebar-close-btn" class="sidebar-close-btn" aria-label="Cerrar panel de filtros">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </header>

      <!-- Selector de Edición WLM (2026 Primaria + Ediciones Anteriores) -->
      <?php $selectedYear = isset($_GET['edition']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['edition']) : '2026'; ?>
      <div class="edition-year-bar" style="padding: 10px 16px 0; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
        <label for="edition-year-select" style="font-size: 0.78rem; font-weight: 600; color: #94a3b8; white-space: nowrap;">
          <i class="fa-solid fa-calendar-days"></i> Edición:
        </label>
        <select id="edition-year-select" class="select-control" style="flex: 1; padding: 6px 10px; font-size: 0.82rem;" aria-label="Seleccionar edición de Wiki Loves Monuments">
          <option value="2026" <?= $selectedYear === '2026' ? 'selected' : '' ?>>2026 (Edición Principal)</option>
          <option value="2025" <?= $selectedYear === '2025' ? 'selected' : '' ?>>2025</option>
          <option value="2024" <?= $selectedYear === '2024' ? 'selected' : '' ?>>2024</option>
          <option value="2023" <?= $selectedYear === '2023' ? 'selected' : '' ?>>2023</option>
          <option value="all" <?= $selectedYear === 'all' ? 'selected' : '' ?>>Todas las ediciones</option>
        </select>
      </div>

      <!-- Selector de Edición: WLE/WLM vs WikiDía 2026 -->
      <div class="edition-tabs">
        <button id="tab-wle" type="button" class="tab-btn <?= $isWikidiaInitial ? '' : 'active' ?>" style="<?= $isWikidiaInitial ? 'background:transparent; color:#94a3b8;' : '' ?>" onclick="switchEdition('wle')" title="Catálogo Nacional Wiki Loves Earth Colombia">
          <i class="fa-solid fa-leaf"></i> <span>WLE Colombia</span>
        </button>
        <button id="tab-wikidia" type="button" class="tab-btn <?= $isWikidiaInitial ? 'active' : '' ?>" style="<?= $isWikidiaInitial ? 'background:#4f46e5; color:#ffffff;' : '' ?>" onclick="switchEdition('wikidia')" title="Edición Especial WikiDía 2026 - Caminata Quinta de Bolívar">
          <i class="fa-solid fa-camera-retro"></i> <span>WikiDía 2026</span>
        </button>
      </div>

      <!-- Banner Informativo WikiDía 2026 (Quinta de Bolívar) -->
      <div id="wikidia-banner" class="wikidia-banner <?= $isWikidiaInitial ? '' : 'hidden' ?>" style="margin:12px 16px 0; background:linear-gradient(135deg, rgba(81,69,245,0.18), rgba(244,122,197,0.18)); border:1px solid #6366f1; border-radius:10px; padding:12px; font-size:12px; line-height:1.5;">
        <div style="font-weight:700; color:#c7d2fe; margin-bottom:4px; display:flex; align-items:center; justify-content:space-between;">
          <span><i class="fa-solid fa-landmark"></i> Caminata Quinta de Bolívar</span>
          <button id="btn-sync-wikidia" style="background:#4f46e5; border:none; color:#fff; font-size:11px; padding:4px 9px; border-radius:5px; cursor:pointer; font-weight:600;" title="Sincronizar con Commons"><i class="fa-solid fa-rotate"></i> Sincronizar</button>
        </div>
        <p style="margin:0 0 8px 0; color:#e2e8f0; font-size:11.5px;" id="wikidia-banner-text">
          Esperando que los participantes suban fotos a Wikimedia Commons. Al sincronizar, aparecerán geolocalizadas aquí en la Quinta de Bolívar.
        </p>
        <div style="display:flex; justify-content:space-between; align-items:center; font-size:11px;">
          <a href="https://commons.wikimedia.org/wiki/Category:Caminata_fotogr%C3%A1fica_en_el_Museo_Quinta_de_Bol%C3%ADvar" target="_blank" rel="noopener" style="color:#38bdf8; text-decoration:none; font-weight:600;"><i class="fa-solid fa-arrow-up-right-from-square"></i> Ver Categoría</a>
          <span id="wikidia-sync-status" style="color:#94a3b8; font-size:10.5px;">Actualizado</span>
        </div>
      </div>

      <!-- Quick Stats (Pre-renderizados en PHP) -->
      <div class="stats-summary">
        <div class="stat-item">
          <span class="stat-num" id="stat-total-photos"><?= htmlspecialchars($totalFotos) ?></span>
          <span class="stat-label">Total Fotos</span>
        </div>
        <div class="stat-item">
          <span class="stat-num" id="stat-gps-photos"><?= htmlspecialchars($fotosGps) ?></span>
          <span class="stat-label">En Mapa</span>
        </div>
        <div class="stat-item">
          <span class="stat-num" id="stat-authors"><?= htmlspecialchars($totalAutores) ?></span>
          <span class="stat-label">Autores</span>
        </div>
      </div>

      <!-- Scrollable Body -->
      <div class="sidebar-body">
        
        <!-- Search -->
        <div class="form-group">
          <label for="search-input" class="section-label">
            <span>Buscar Monumento / País / Autor</span>
          </label>
          <div class="search-box">
            <i class="fa-solid fa-magnifying-glass search-icon"></i>
            <input type="text" id="search-input" class="input-control" placeholder="Ej: Catedral, Colombia, BIC..." autocomplete="off">
            <button id="clear-search-btn" class="clear-search-btn" title="Limpiar búsqueda"><i class="fa-solid fa-xmark"></i></button>
          </div>
        </div>

        <!-- Filter by Natural Region (Filtros Facetados Dinámicos) -->
        <div class="form-group <?= $isWikidiaInitial ? 'hidden' : '' ?>" id="group-filter-region">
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
            <span>País / Territorio</span>
          </label>
          <select id="filter-country" class="select-control">
            <option value="all">Todos los Países</option>
          </select>
        </div>

        <!-- Filter by Monument Type & Grouping -->
        <div class="form-group" id="group-filter-monument-type">
          <label for="filter-monument-type" class="section-label">
            <span>Tipo de Monumento</span>
          </label>
          <select id="filter-monument-type" class="select-control">
            <option value="all">Todos los Tipos</option>
          </select>
          <label style="display:flex; align-items:center; gap:8px; margin-top:8px; font-size:0.8rem; color:#cbd5e1; cursor:pointer;">
            <input type="checkbox" id="toggle-group-monuments" checked>
            <span>Agrupar fotos por monumento</span>
          </label>
        </div>

        <!-- Filter by Department -->
        <div class="form-group <?= $isWikidiaInitial ? 'hidden' : '' ?>" id="group-filter-department">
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
            <span>Fotógrafo / Usuario Wikimedia</span>
          </label>
          <select id="filter-author" class="select-control">
            <option value="all">Todos los Fotógrafos (<?= htmlspecialchars($totalFotos) ?>)</option>
            <?php 
            if (!empty($stats['top_autores'])) {
                foreach ($stats['top_autores'] as $autor) {
                    echo '<option value="' . htmlspecialchars($autor['autor']) . '">' . htmlspecialchars($autor['autor']) . ' (' . htmlspecialchars(number_format($autor['total'])) . ')</option>';
                }
            }
            ?>
          </select>
        </div>

        <!-- Layer Toggles (Exclusivos) -->
        <div class="form-group <?= $isWikidiaInitial ? 'hidden' : '' ?>" id="group-carto-layers">
          <div class="section-label">
            <span>Capas Cartográficas</span>
          </div>
          <div class="layer-toggles">
            <button id="toggle-regions-layer" class="layer-btn active" title="Activar polígonos de las 6 regiones naturales">
              <i class="fa-solid fa-layer-group"></i> 6 Regiones
            </button>
            <button id="toggle-depts-layer" class="layer-btn" title="Activar límites de los 33 departamentos">
              <i class="fa-solid fa-map-location-dot"></i> 33 Departamentos
            </button>
          </div>
        </div>

        <!-- Export to Excel Button -->
        <div class="form-group">
          <button id="export-excel-btn" class="btn-export-excel" title="Descargar datos filtrados en formato Excel (.xlsx)">
            <i class="fa-solid fa-file-excel"></i>
            <span id="export-btn-label">Exportar a Excel (.xlsx)</span>
            <span id="export-count-badge" class="export-badge"><?= htmlspecialchars($fotosGps) ?></span>
          </button>
        </div>

        <!-- Photos Gallery Preview -->
        <div class="photo-gallery-preview">
          <div class="section-label">
            <span>Explorador de Fotos</span>
            <span id="filtered-count-badge" class="badge-count">Cargando...</span>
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
          Web diseñada por <a href="https://meta.wikimedia.org/wiki/User:Danielyepezgarces" target="_blank" rel="noopener noreferrer">Daniel Yepez Garces</a> para <a href="https://co.wikimedia.org/" target="_blank" rel="noopener noreferrer">Wikimedia Colombia</a>
        </div>
        <div style="display:flex; justify-content:space-between;">
          <span>Datos: <a href="https://commons.wikimedia.org/wiki/Commons:Wiki_Loves_Earth_2026_in_Colombia" target="_blank" rel="noopener noreferrer">WLE Colombia</a></span>
          <span>Cartografía: IGAC / DANE</span>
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

      <!-- Map Legend -->
      <div class="map-legend <?= $isWikidiaInitial ? 'hidden' : '' ?>" id="map-legend">
        <div class="legend-title">
          <span>Regiones Naturales</span>
        </div>
        <div class="legend-items">
          <div class="legend-row">
            <span class="legend-color-box" style="background: var(--reg-andina);"></span>
            <span>Región Andina</span>
          </div>
          <div class="legend-row">
            <span class="legend-color-box" style="background: var(--reg-caribe);"></span>
            <span>Región Caribe</span>
          </div>
          <div class="legend-row">
            <span class="legend-color-box" style="background: var(--reg-pacifica);"></span>
            <span>Región Pacífica</span>
          </div>
          <div class="legend-row">
            <span class="legend-color-box" style="background: var(--reg-orinoquia);"></span>
            <span>Región Orinoquía</span>
          </div>
          <div class="legend-row">
            <span class="legend-color-box" style="background: var(--reg-amazonia);"></span>
            <span>Región Amazonía</span>
          </div>
          <div class="legend-row">
            <span class="legend-color-box" style="background: var(--reg-insular);"></span>
            <span>Región Insular</span>
          </div>
        </div>
      </div>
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

  <!-- App Application JS -->
  <script src="js/app.js?v=<?= file_exists("$baseDir/js/app.js") ? filemtime("$baseDir/js/app.js") : '1' ?>"></script>
</body>
</html>
