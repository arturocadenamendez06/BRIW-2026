<?php
declare(strict_types=1);

// Evita que avisos/deprecaciones de PHP (p. ej. en PHP 8.5) se filtren al HTML entregado.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/src/SolrClient.php';
if (file_exists(__DIR__ . '/src/Ortografia.php')) {
    require_once __DIR__ . '/src/Ortografia.php';
}
if (file_exists(__DIR__ . '/src/Facetas.php')) {
    require_once __DIR__ . '/src/Facetas.php';
}

$vista    = (string)($_GET['vista'] ?? 'simple');
$modoRank = ($_GET['rank'] ?? 'ponderado') === 'base' ? 'base' : 'ponderado';
$debug    = isset($_GET['debug']) && $_GET['debug'] === '1';
$page     = max(1, (int)($_GET['page'] ?? 1));

// Construcción de consulta (simple o avanzada booleana R3)
if ($vista === 'avanzada' && (!empty($_GET['todas']) || !empty($_GET['alguna']) || !empty($_GET['ninguna']) || !empty($_GET['frase']))) {
    $q = SolrClient::construirConsultaAvanzada(
        (string)($_GET['todas'] ?? ''),
        (string)($_GET['alguna'] ?? ''),
        (string)($_GET['ninguna'] ?? ''),
        (string)($_GET['frase'] ?? ''),
        (string)($_GET['campo'] ?? '_texto_')
    );
} else {
    $q = trim((string)($_GET['q'] ?? ''));
}

// Filtros de faceta (R7, P4): contrato único categoria[]/dominio[] -> fq de Solr,
// con lista blanca de campos y escape, resuelto por Facetas::construirFq().
$facetasObj = class_exists('Facetas') ? new Facetas($_GET) : null;
$fqActivos  = $facetasObj !== null ? $facetasObj->construirFq() : [];

$client = new SolrClient($config);
$resultado = null;
$sugerenciaOrtografica = null;
$facetasPorCampo = [];

if ($q !== '') {
    $resultado = $client->search($q, [
        'page'         => $page,
        'rows'         => $config['rows_per_page'],
        'fq'           => $fqActivos,
        'facet'        => true,
        'facet_fields' => ['categoria', 'dominio'],
        'modo_rank'    => $modoRank,
        'debug'        => $debug,
    ]);

    if ($facetasObj !== null) {
        $facetasPorCampo = $facetasObj->parsearContadores(['facet_counts' => $resultado['facet_counts'] ?? []]);
    }

    // R6 (P1): Sugerencia ortográfica cuando hay pocos o cero resultados
    if (class_exists('Ortografia') && ($resultado['numFound'] ?? 0) < 3) {
        $ort = new Ortografia($config['solr_url']);
        $sugerenciaOrtografica = $ort->sugerir($q);
    }
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($config['app_title'], ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="stylesheet" href="assets/estilos.css">
</head>
<body>
  <header class="topbar">
    <div class="container topbar-inner">
      <a href="index.php" class="brand"><?= htmlspecialchars($config['app_title'], ENT_QUOTES, 'UTF-8') ?></a>
      <nav class="topnav">
        <a href="index.php" class="<?= $vista !== 'avanzada' ? 'active' : '' ?>">Búsqueda</a>
        <a href="index.php?vista=avanzada" class="<?= $vista === 'avanzada' ? 'active' : '' ?>">Avanzada (Booleana)</a>
      </nav>
    </div>
  </header>

  <main class="container">
    <section class="search-box">
      <form method="get" action="index.php" class="search-form" autocomplete="off">
        <div class="autocomplete-wrap">
          <input
            type="search"
            id="q"
            name="q"
            style="width: 700px;"
            value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="Busca en español (soporta AND, OR, NOT, &quot;frase exacta&quot;, +obligatorio, -excluido)…"
            maxlength="<?= (int)$config['max_query_len'] ?>"
            required
          >
          <ul id="autocomplete-list" class="autocomplete-list" hidden></ul>
        </div>
        <select name="rank" title="Estrategia de ranking (R4)">
          <option value="ponderado" <?= $modoRank === 'ponderado' ? 'selected' : '' ?>>Ranking ponderado</option>
          <option value="base" <?= $modoRank === 'base' ? 'selected' : '' ?>>Ranking base</option>
        </select>
        <label class="debug-check">
          <input type="checkbox" name="debug" value="1" <?= $debug ? 'checked' : '' ?>> Debug
        </label>
        <button type="submit" class="btn-primary">Buscar</button>
        <?php if ($facetasObj !== null): ?>
          <?php foreach ($facetasObj->camposOcultosParaFormulario() as $campoOculto): ?>
            <input type="hidden" name="<?= htmlspecialchars($campoOculto['name'], ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($campoOculto['value'], ENT_QUOTES, 'UTF-8') ?>">
          <?php endforeach; ?>
        <?php endif; ?>
      </form>
    </section>

    <?php if ($vista === 'avanzada' && $q === ''): ?>
      <?php require __DIR__ . '/vistas/avanzada.php'; ?>
    <?php else: ?>
      <div class="layout-grid">
        <?php if (file_exists(__DIR__ . '/vistas/facetas.php') && $resultado !== null): ?>
          <aside class="sidebar">
            <?php require __DIR__ . '/vistas/facetas.php'; ?>
          </aside>
        <?php endif; ?>

        <section class="main-col">
          <?php if ($resultado !== null): ?>
            <?php require __DIR__ . '/vistas/resultados.php'; ?>
          <?php else: ?>
            <div class="card welcome-card">
              <h2>Motor de Recuperación de Información en Español</h2>
              <p>Prueba operadores booleanos (<code>AND</code>, <code>OR</code>, <code>NOT</code>, <code>"frases"</code>), expansión por sinónimos, corrección ortográfica y snippets resaltados.</p>
              <div class="quick-examples">
                <span>Ejemplos rápidos:</span>
                <a href="index.php?q=inteligencia+artificial">inteligencia artificial</a>
                <a href="index.php?q=%22aprendizaje+automatico%22">"aprendizaje automatico"</a>
                <a href="index.php?q=datos+AND+NOT+privacidad">datos AND NOT privacidad</a>
              </div>
            </div>
          <?php endif; ?>
        </section>
      </div>
    <?php endif; ?>
  </main>

  <?php if (file_exists(__DIR__ . '/assets/autocomplete.js')): ?>
    <script src="assets/autocomplete.js" defer></script>
  <?php endif; ?>
</body>
</html>