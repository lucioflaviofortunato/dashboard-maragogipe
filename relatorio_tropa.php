<?php
require __DIR__ . '/db.php';

// Locais cadastrados, para o filtro de retiro — direto do banco (sem invenção).
$locais = array_column(
    rows("SELECT DISTINCT LocalAtual FROM Dim_Animal WHERE LocalAtual IS NOT NULL AND LocalAtual<>'' AND LocalAtual<>'-' ORDER BY LocalAtual"),
    'LocalAtual'
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Relatório de Tropa — Agropecuária Maragogipe</title>
<link rel="stylesheet" href="style.css">
<style>
.section-title { font-size:.72rem;text-transform:uppercase;letter-spacing:.1em;color:var(--amber);font-weight:800;margin:22px 0 12px; }
.vgrid { display:grid;grid-template-columns:repeat(2,1fr);gap:14px; }
.vg { display:flex;flex-direction:column;gap:5px; }
.vg.span2 { grid-column:1/-1; }
.vg label { font-size:.66rem;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);font-weight:700; }
.vg input,.vg select { background:var(--navy-deep);border:1px solid var(--line);border-radius:8px;color:var(--white);padding:10px 13px;font-size:.9rem;box-sizing:border-box;font-family:inherit;width:100%; }
.vg input:focus,.vg select:focus { border-color:var(--amber);outline:none; }
.hint { font-size:.72rem;color:var(--muted);margin-top:4px;line-height:1.5; }
.tropa-actions { display:flex;gap:12px;margin-top:26px;flex-wrap:wrap; }
.btn-tropa { border:none;border-radius:9px;padding:12px 28px;font-weight:800;font-size:.9rem;letter-spacing:.04em;text-transform:uppercase;cursor:pointer; }
.btn-tropa.xlsx { background:#4ddb8b;color:#0a1733; }
.btn-tropa.xlsx:hover { filter:brightness(1.1); }
.btn-tropa.pdf { background:#e85a5a;color:#fff; }
.btn-tropa.pdf:hover { filter:brightness(1.1); }
.preview-box { background:var(--navy-card);border:1px solid var(--line);border-radius:12px;padding:16px 20px;margin-bottom:18px; }
.preview-box b { color:var(--lime); }
@media (max-width:680px){ .vgrid{grid-template-columns:1fr;} }
</style>
</head>
<body>

<header>
  <div class="monogram">M</div>
  <div class="wrap">
    <div class="brand">
      <img src="logo.png" alt="Agropecuária Maragogipe" class="brand-logo">
      <div style="margin-left:auto;"><div class="sub" style="text-align:right;">Relatório de Tropa</div></div>
    </div>
  </div>
</header>

<div class="wrap" style="padding-top:26px; padding-bottom:60px;">
  <a class="back" href="index.php">&#8962; Início</a>

  <div class="preview-box">
    Gera o boletim oficial da tropa (formato impresso/planilha tradicional da fazenda),
    com genealogia, retiro atual e observações de doma/venda/morte de cada animal.
    <br><b>Setor</b> e <b>Tropa</b> são apenas o cabeçalho impresso — quem define quais
    animais entram são os filtros abaixo (espécie, situação e retiro).
  </div>

  <form method="get" action="export.php">
    <input type="hidden" name="tipo" value="tropa">

    <div class="section-title">Cabeçalho do Relatório</div>
    <div class="vgrid">
      <div class="vg">
        <label>Setor</label>
        <input type="text" name="setor" placeholder="Ex: MS, Sede, Lavoura...">
      </div>
      <div class="vg">
        <label>Tropa</label>
        <input type="text" name="tropa" placeholder="Ex: Quarto de Milha, Mangalarga...">
      </div>
    </div>

    <div class="section-title">Quais Animais Entram</div>
    <div class="vgrid">
      <div class="vg">
        <label>Espécie</label>
        <select name="esp">
          <option value="todas">Todas</option>
          <option value="equino">Equinos</option>
          <option value="asinino">Jumentas (Asinino)</option>
          <option value="muar">Muares</option>
        </select>
      </div>
      <div class="vg">
        <label>Situação</label>
        <select name="sit">
          <option value="todos">Todos</option>
          <option value="ativo">Ativo / Plantel</option>
          <option value="inativo">Inativo</option>
          <option value="vendido">Vendido</option>
          <option value="morto">Morto</option>
        </select>
      </div>
      <div class="vg span2">
        <label>Retiro / Local Atual</label>
        <select name="local">
          <option value="todos">Todos</option>
          <?php foreach ($locais as $l): ?>
            <option value="<?= e($l) ?>"><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="hint">O relatório em PDF não comporta listas muito grandes (acima de ~6.000 animais) —
      nesse caso, use o Excel ou refine os filtros acima.</div>

    <div class="tropa-actions">
      <button type="submit" name="fmt" value="xlsx" class="btn-tropa xlsx">&#8681; Gerar Excel</button>
      <button type="submit" name="fmt" value="pdf" formtarget="_blank" class="btn-tropa pdf">&#8681; Gerar PDF</button>
    </div>
  </form>
</div>

<footer>Agropecuária Maragogipe &middot; <span class="g">1973</span> &middot; Itaquiraí / MS</footer>
</body>
</html>
