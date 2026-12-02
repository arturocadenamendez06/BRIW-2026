<?php
declare(strict_types=1);
/** @var array $resultado */
/** @var ?string $sugerenciaOrtografica */
/** @var array $fqActivos */
/** @var bool $debug */
/** @var string $modoRank */

$q = $resultado['query'] ?? '';
?>

<?php if ($sugerenciaOrtografica !== null): ?>
  <div class="spell-banner">
    ¿Quiso decir:
    <a href="index.php?q=<?= rawurlencode($sugerenciaOrtografica) ?>&rank=<?= rawurlencode($modoRank) ?><?= $debug ? '&debug=1' : '' ?>">
      <strong><?= htmlspecialchars($sugerenciaOrtografica, ENT_QUOTES, 'UTF-8') ?></strong>
    </a>?
  </div>
<?php endif; ?>

<?php if (!empty($resultado['error'])): ?>
  <div class="alert-error">
    <strong>Error en la consulta:</strong> <?= htmlspecialchars((string)$resultado['error'], ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php elseif ($q !== ''): ?>
  <div class="stats-bar">
    <span>
      <strong><?= (int)$resultado['numFound'] ?></strong> resultados para
      <code><?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?></code>
      (<?= (int)$resultado['qTime'] ?> ms · Ranking: <strong><?= htmlspecialchars($modoRank, ENT_QUOTES, 'UTF-8') ?></strong>)
    </span>
    <span class="stats-links">
      <?php
        $otroModo = $modoRank === 'ponderado' ? 'base' : 'ponderado';
        $baseParams = $_GET;
        $baseParams['rank'] = $otroModo;
        unset($baseParams['page']);
      ?>
      <a href="index.php?<?= htmlspecialchars(http_build_query($baseParams), ENT_QUOTES, 'UTF-8') ?>">
        Cambiar a ranking <?= $otroModo ?>
      </a>
      ·
      <?php
        $debugParams = $_GET;
        if ($debug) { unset($debugParams['debug']); } else { $debugParams['debug'] = '1'; }
      ?>
      <a href="index.php?<?= htmlspecialchars(http_build_query($debugParams), ENT_QUOTES, 'UTF-8') ?>">
        <?= $debug ? 'Ocultar debug/score' : 'Ver debug/score' ?>
      </a>
    </span>
  </div>

  <?php if (empty($resultado['docs'])): ?>
    <div class="card empty-state">
      <p>No se encontraron documentos que coincidan con tu consulta.</p>
      <p class="hint">Prueba con sinónimos, menos términos obligatorios o revisa la sugerencia ortográfica.</p>
    </div>
  <?php else: ?>
    <div class="results-list">
      <?php foreach ($resultado['docs'] as $doc): ?>
        <article class="result-item">
          <div class="result-meta-top">
            <span class="badge-cat"><?= htmlspecialchars($doc['categoria'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php if ($doc['dominio'] !== ''): ?>
              <span class="badge-dom"><?= htmlspecialchars($doc['dominio'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php endif; ?>
            <span class="badge-score" title="Puntuación BM25 + Boost">
              score: <?= number_format((float)$doc['score'], 4) ?>
              <?php if ($doc['pagerank'] !== null): ?>
                · PR: <?= number_format((float)$doc['pagerank'], 3) ?>
              <?php endif; ?>
            </span>
          </div>

          <h3 class="result-title">
            <a href="<?= htmlspecialchars($doc['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
              <?= $doc['titulo_html'] ?>
            </a>
          </h3>

          <div class="result-url"><?= htmlspecialchars($doc['url'], ENT_QUOTES, 'UTF-8') ?></div>

          <p class="result-snippet"><?= $doc['snippet_html'] ?></p>

          <?php if ($debug && !empty($doc['explain'])): ?>
            <details class="explain-box" open>
              <summary>Explicación del score (Solr explain)</summary>
              <pre><?= htmlspecialchars((string)$doc['explain'], ENT_QUOTES, 'UTF-8') ?></pre>
            </details>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>

    <?php if ((int)$resultado['totalPages'] > 1): ?>
      <nav class="pagination" aria-label="Paginación">
        <?php
          $current = (int)$resultado['page'];
          $total   = (int)$resultado['totalPages'];
          $startP  = max(1, $current - 3);
          $endP    = min($total, $current + 3);
          for ($p = $startP; $p <= $endP; $p++):
            $pageParams = $_GET;
            $pageParams['page'] = $p;
        ?>
          <a class="page-link <?= $p === $current ? 'active' : '' ?>"
             href="index.php?<?= htmlspecialchars(http_build_query($pageParams), ENT_QUOTES, 'UTF-8') ?>">
            <?= $p ?>
          </a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>