<?php
declare(strict_types=1);
$todas   = (string)($_GET['todas'] ?? '');
$alguna  = (string)($_GET['alguna'] ?? '');
$ninguna = (string)($_GET['ninguna'] ?? '');
$frase   = (string)($_GET['frase'] ?? '');
$campo   = (string)($_GET['campo'] ?? '_texto_');
?>
<section class="card avanzada-box">
  <h2>Búsqueda avanzada (Booleana)</h2>
  <p class="hint">Combina operadores <code>AND</code>, <code>OR</code>, <code>NOT</code> y frases exactas.</p>
  <form method="get" action="index.php" class="avanzada-form">
    <input type="hidden" name="vista" value="avanzada">

    <div class="field-row">
      <label for="todas">Todas estas palabras (<code>AND</code>):</label>
      <input type="text" id="todas" name="todas" value="<?= htmlspecialchars($todas, ENT_QUOTES, 'UTF-8') ?>" placeholder="ej. motor busqueda indice">
    </div>

    <div class="field-row">
      <label for="alguna">Cualquiera de estas palabras (<code>OR</code>):</label>
      <input type="text" id="alguna" name="alguna" value="<?= htmlspecialchars($alguna, ENT_QUOTES, 'UTF-8') ?>" placeholder="ej. automovil coche vehiculo">
    </div>

    <div class="field-row">
      <label for="ninguna">Ninguna de estas palabras (<code>NOT</code>):</label>
      <input type="text" id="ninguna" name="ninguna" value="<?= htmlspecialchars($ninguna, ENT_QUOTES, 'UTF-8') ?>" placeholder="ej. publicidad suscripcion">
    </div>

    <div class="field-row">
      <label for="frase">Frase exacta (<code>"..."</code>):</label>
      <input type="text" id="frase" name="frase" value="<?= htmlspecialchars($frase, ENT_QUOTES, 'UTF-8') ?>" placeholder="ej. recuperacion de informacion">
    </div>

    <div class="field-row">
      <label for="campo">Buscar en:</label>
      <select id="campo" name="campo">
        <option value="_texto_" <?= $campo === '_texto_' ? 'selected' : '' ?>>Título y contenido (_texto_)</option>
        <option value="titulo" <?= $campo === 'titulo' ? 'selected' : '' ?>>Solo título</option>
        <option value="contenido" <?= $campo === 'contenido' ? 'selected' : '' ?>>Solo contenido</option>
      </select>
    </div>

    <div class="actions">
      <button type="submit" class="btn-primary">Ejecutar búsqueda booleana</button>
      <a href="index.php" class="btn-secondary">Volver a búsqueda simple</a>
    </div>
  </form>
</section>