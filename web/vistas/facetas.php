<?php
declare(strict_types=1);

/**
 * web/vistas/facetas.php
 * Panel lateral de facetas (categoría y dominio) con filtros activos,
 * contadores de Solr y enlaces para agregar/quitar filtros.
 *
 * Variables esperadas (con respaldo seguro si no se pasan):
 * - $facetasObj (Facetas)
 * - $facetasPorCampo (array<string, array<int, array{valor: string, conteo: int, activa: bool}>>)
 */

if (!isset($facetasObj) || !($facetasObj instanceof Facetas)) {
    $facetasObj = new Facetas($_GET);
}

if (!isset($facetasPorCampo) || !is_array($facetasPorCampo)) {
    $facetasPorCampo = $facetasObj->parsearContadores($solrResponse ?? []);
}

$filtrosActivos = $facetasObj->obtenerFiltrosActivos();
$camposFacetas  = $facetasObj->getCamposFacetas();

$escape = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<aside class="facetas-panel" aria-label="Filtrar resultados" style="width: 260px; padding: 14px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
        <h2 style="margin: 0; font-size: 1.05rem; color: #0f172a;">Refinar búsqueda</h2>
        <?php if (!empty($filtrosActivos)): ?>
            <a href="<?= $escape($facetasObj->urlLimpiarFiltros()) ?>"
               style="font-size: 0.85rem; color: #2563eb; text-decoration: none;">
                Limpiar todo
            </a>
        <?php endif; ?>
    </div>

    <?php if (!empty($filtrosActivos)): ?>
        <div class="filtros-activos" style="margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid #e2e8f0;">
            <div style="font-size: 0.8rem; font-weight: 600; color: #475569; text-transform: uppercase; letter-spacing: 0.03em; margin-bottom: 8px;">
                Filtros activos
            </div>
            <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px;">
                <?php foreach ($filtrosActivos as $activo): ?>
                    <li>
                        <a href="<?= $escape($activo['quitar_url']) ?>"
                           title="Quitar filtro <?= $escape($activo['valor']) ?>"
                           aria-label="Quitar filtro <?= $escape($activo['etiqueta_campo'] . ': ' . $activo['valor']) ?>"
                           style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 8px; font-size: 0.85rem; background: #dbeafe; color: #1e3a8a; border-radius: 999px; text-decoration: none;">
                            <span><strong><?= $escape($activo['etiqueta_campo']) ?>:</strong> <?= $escape($activo['valor']) ?></span>
                            <span aria-hidden="true" style="font-weight: 700;">&times;</span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php foreach ($camposFacetas as $campo => $etiqueta): ?>
        <?php $opciones = $facetasPorCampo[$campo] ?? []; ?>
        <section class="faceta-grupo" style="margin-bottom: 16px;">
            <h3 style="margin: 0 0 8px 0; font-size: 0.95rem; color: #1e293b;">
                <?= $escape($etiqueta) ?>
            </h3>

            <?php if (empty($opciones)): ?>
                <p style="margin: 0; font-size: 0.85rem; color: #64748b;">Sin opciones disponibles.</p>
            <?php else: ?>
                <ul style="list-style: none; margin: 0; padding: 0;">
                    <?php foreach ($opciones as $opcion): ?>
                        <?php
                        $valor  = (string) $opcion['valor'];
                        $conteo = (int) $opcion['conteo'];
                        $activa = !empty($opcion['activa']);
                        $url    = $facetasObj->urlAlternarFiltro($campo, $valor);
                        ?>
                        <li style="margin-bottom: 5px;">
                            <a href="<?= $escape($url) ?>"
                               aria-pressed="<?= $activa ? 'true' : 'false' ?>"
                               style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 5px 8px; border-radius: 6px; font-size: 0.9rem; text-decoration: none; color: <?= $activa ? '#1d4ed8' : '#334155' ?>; background: <?= $activa ? '#eff6ff' : 'transparent' ?>; font-weight: <?= $activa ? '600' : '400' ?>;">
                                <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                    <?= $activa ? '&#10003; ' : '' ?><?= $escape($valor) ?>
                                </span>
                                <span style="font-size: 0.8rem; color: #64748b;">
                                    (<?= $conteo ?>)
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</aside>