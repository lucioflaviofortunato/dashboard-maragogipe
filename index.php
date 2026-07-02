<?php require __DIR__ . '/db.php';

/* AJAX: dados para gráfico de evolução */
if (isset($_GET['ajax_evolucao'])) {
    $metrica = preg_replace('/[^a-z_]/', '', $_GET['ajax_evolucao']);
    $espAjax = isset($_GET['esp']) && $_GET['esp'] !== 'todas' ? ucfirst(strtolower($_GET['esp'])) : null;
    $labels  = ['total'=>'Rebanho','plantel'=>'Plantel Ativo','coberturas'=>'Coberturas','matrizes'=>'Matrizes',
                 'prenhez'=>'Taxa de Prenhez (%)','partos'=>'Partos','gestacao'=>'Gestação Média (dias)',
                 'abortos'=>'Abortos','natimortos'=>'Natimortos','mortes'=>'Óbitos','vendas'=>'Vendas','domas'=>'Domas'];
    $dados = evolucaoIndicador($metrica, $espAjax);
    header('Content-Type: application/json');
    echo json_encode(['label'=>$labels[$metrica]??$metrica,'dados'=>$dados]);
    exit;
}

$esp   = isset($_GET['esp'])  ? strtolower($_GET['esp'])  : 'todas';
$sit   = isset($_GET['sit'])  ? strtolower($_GET['sit'])  : 'todos';
$termo = isset($_GET['q'])    ? trim($_GET['q'])           : '';
$pag   = max(1, (int)($_GET['pag'] ?? 1));
$porPag = 120;

$ind        = indicadores(null, $esp !== 'todas' ? ucfirst($esp) : null);
$resultados = $termo !== '' ? buscarAnimais($termo) : [];
$loc        = porLocal();
$ocTipos    = ocorrenciasPorTipo();
$prenEq     = prenhezTemporada('Equino');
$prenAs     = prenhezTemporada('Asinino');
$prEq       = prenhezEspecie('Equino');
$prAs       = prenhezEspecie('Asinino');
$repMarquee = reprodutoresPrenhez(null, $esp);

$listaEspecie = ($esp !== 'todas') ? animaisEspecie($esp, $sit, $pag, $porPag) : [];
$totaisSitEsp = ($esp !== 'todas') ? contagemEspecie($esp) : [];

$maxLoc = $loc     ? max(array_column($loc,     'n')) : 1;
$maxOc  = $ocTipos ? max(array_column($ocTipos, 'n')) : 1;

$tagClass = ['Ativo/Plantel'=>'plantel','Vendido'=>'vendido','Morto'=>'morto','Inativo'=>'inativo'];
$espLabel = ['equino'=>'Equinos','asinino'=>'Jumentas','muar'=>'Muares','todas'=>''];

function lnkEsp($esp, $termo) {
    $q = $termo !== '' ? '&q=' . urlencode($termo) : '';
    return 'index.php?esp=' . urlencode($esp) . $q;
}
function lnkSit($s, $esp, $termo) {
    $p = ['sit' => $s];
    if ($esp !== 'todas') $p['esp'] = $esp;
    if ($termo !== '')    $p['q']   = $termo;
    return 'index.php?' . http_build_query($p);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Agropecuária Maragogipe — Painel de Equídeos</title>
<link rel="stylesheet" href="style.css">
</head>
<body>

<header>
  <div class="monogram">M</div>
  <div class="wrap">
    <div class="brand">
      <img src="logo.png" alt="Agropecuária Maragogipe" class="brand-logo">
      <div style="margin-left:auto; text-align:right;">
        <div class="year">1973</div>
        <div class="kw"><span class="g">PRIME</span> &middot; FUTURO &middot; <span class="g">HERANÇA</span></div>
        <div style="margin-top:14px; display:flex; justify-content:flex-end; gap:10px;">
          <a class="btn-novo" href="temporada_nova.php" style="background:rgba(143,212,0,.15);color:var(--lime);border:1px solid rgba(143,212,0,.3);display:inline-flex;align-items:center;gap:7px"><svg width="15" height="15" viewBox="0 0 15 15" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="1" y="2.5" width="13" height="11.5" rx="2" stroke="currentColor" stroke-width="1.3"/><line x1="1" y1="6" x2="14" y2="6" stroke="currentColor" stroke-width="1.3"/><line x1="5" y1="1" x2="5" y2="4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><line x1="10" y1="1" x2="10" y2="4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg> Estações</a>
          <a class="btn-novo" href="animal_form.php">＋ Cadastrar Animal</a>
          <a class="btn-novo" href="relatorio_tropa.php" style="background:rgba(232,90,90,.12);color:#ff8a7a;border:1px solid rgba(232,90,90,.3)">&#8681; Relatório de Tropa</a>
        </div>
      </div>
    </div>
    <div class="tagline">Painel de Controle &middot; Reprodução e Manejo de Equídeos &middot; Itaquiraí / MS</div>
    <!-- FILTRO DE ESPÉCIE -->
    <div class="esp-filter">
      <span class="esp-label">Raça</span>
      <div class="esp-chips">
        <?php foreach(['todas'=>'Todas','equino'=>'Equinos','asinino'=>'Jumentas','muar'=>'Muares'] as $k=>$v): ?>
          <a class="esp-chip <?= $esp===$k?'active':'' ?>" href="<?= lnkEsp($k,$termo) ?>"><?= $v ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</header>

<!-- SIDEBAR DE ANÁLISE (direita) -->
<div class="sidebar-right" id="sidebarRight">
  <div class="sr-panel">
    <div class="sr-inner">
      <div class="sidebar-title">Ferramentas</div>

      <button class="sr-btn" id="btnCrosshair" title="Mira (Crosshair)">
        <svg width="22" height="22" viewBox="0 0 22 22" fill="none">
          <circle cx="11" cy="11" r="8" stroke="currentColor" stroke-width="1.5"/>
          <line x1="11" y1="1" x2="11" y2="5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
          <line x1="11" y1="17" x2="11" y2="21" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
          <line x1="1" y1="11" x2="5" y2="11" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
          <line x1="17" y1="11" x2="21" y2="11" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
          <circle cx="11" cy="11" r="2" fill="currentColor"/>
        </svg>
        <span>Crosshair</span>
      </button>

      <div class="s-divider"></div>

      <button class="sr-btn" id="btnPen" title="Modo Caneta">
        <svg width="22" height="22" viewBox="0 0 22 22" fill="none">
          <path d="M15.5 2.5 L19.5 6.5 L7 19 L3 19 L3 15 Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
          <line x1="13" y1="5" x2="17" y2="9" stroke="currentColor" stroke-width="1.5"/>
        </svg>
        <span>Caneta</span>
      </button>

      <div class="sr-pen-opts" id="penOpts">
        <div class="sr-label">Cor</div>
        <div class="sr-colors">
          <button class="sr-color active" data-color="#8fd400" style="background:#8fd400" title="Verde"></button>
          <button class="sr-color" data-color="#ff4757" style="background:#ff4757" title="Vermelho"></button>
          <button class="sr-color" data-color="#4fc3f7" style="background:#4fc3f7" title="Azul"></button>
          <button class="sr-color" data-color="#ffd700" style="background:#ffd700" title="Amarelo"></button>
          <button class="sr-color" data-color="#ffffff" style="background:#ffffff" title="Branco"></button>
        </div>
        <div class="sr-label" style="margin-top:10px">Espessura</div>
        <div class="sr-sizes">
          <button class="sr-size active" data-size="2" title="Fina"><span style="width:2px;height:14px;background:currentColor;display:block;margin:auto;border-radius:2px"></span></button>
          <button class="sr-size" data-size="4" title="Média"><span style="width:4px;height:14px;background:currentColor;display:block;margin:auto;border-radius:2px"></span></button>
          <button class="sr-size" data-size="8" title="Grossa"><span style="width:8px;height:14px;background:currentColor;display:block;margin:auto;border-radius:2px"></span></button>
        </div>
        <button class="sr-clear" id="btnClear">Limpar desenho</button>
      </div>
    </div>
  </div>
  <div class="sr-tab">ANÁLISE</div>
</div>

<!-- Canvas de anotação -->
<canvas id="drawCanvas"></canvas>
<div id="crosshairH"></div>
<div id="crosshairV"></div>
<div id="crosshairLabel"></div>

<div class="wrap">

  <!-- BUSCA + AÇÕES -->
  <div class="search-box" style="margin-top:28px; margin-bottom:8px;">
    <form method="get" action="index.php">
      <input type="text" name="q" placeholder="Buscar por nome, registro ou número do animal..." value="<?= e($termo) ?>">
      <button type="submit">Buscar</button>
      <button type="button" class="btn-limpar" onclick="limparBusca()">Limpar</button>
    </form>

    <?php if ($termo !== ''): ?>
      <?php if ($resultados): ?>
        <div style="margin-top:16px; color:var(--muted); font-size:12px; letter-spacing:1px;"><?= count($resultados) ?> RESULTADO(S) PARA "<?= e(maiusc($termo)) ?>"</div>
        <div class="results">
          <?php foreach ($resultados as $r): $tc = $tagClass[$r['Situacao']] ?? 'inativo'; ?>
          <a class="res-card" href="animal.php?id=<?= e($r['AnimalID']) ?>">
            <div class="rn"><?= e($r['Nome']) ?></div>
            <div class="rm"><?= e($r['Registro'] ?: 'sem registro') ?> <?= $r['IdadeAnos'] ? '&middot; '.str_replace('.',',',$r['IdadeAnos']).' anos' : '' ?></div>
            <div class="tags">
              <span class="tag especie"><?= e($r['Especie']) ?></span>
              <span class="tag <?= $tc ?>"><?= e($r['Situacao']) ?></span>
              <?php if ($r['LocalAtual']): ?><span class="tag local"><?= e($r['LocalAtual']) ?></span><?php endif; ?>
            </div>
          </a>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="empty">Nenhum animal encontrado para "<?= e($termo) ?>".</div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <!-- LISTA POR ESPÉCIE -->
  <?php if ($esp !== 'todas'): ?>
  <?php
    $sitOpts  = ['todos'=>'Todos','ativo'=>'Ativos','inativo'=>'Inativos','vendido'=>'Vendidos','morto'=>'Mortos'];
    $totalPag = $totaisSitEsp[$sit] ?? $totaisSitEsp['todos'] ?? 0;
    $numPags  = max(1, (int)ceil($totalPag / $porPag));
  ?>
  <div class="section-title" style="margin-top:28px;">
    <?= e($espLabel[$esp] ?? ucfirst($esp)) ?>
    <span style="margin-left:auto; font-size:11px; color:var(--muted); font-weight:400;"><?= number_format($totalPag,0,',','.') ?> animais</span>
    <a class="btn-export xlsx" href="export.php?tipo=inventario&amp;esp=<?= e($esp) ?>&amp;sit=<?= e($sit) ?>&amp;fmt=xlsx" title="Exportar inventário para Excel">&#8681; Excel</a>
    <a class="btn-export pdf" href="export.php?tipo=inventario&amp;esp=<?= e($esp) ?>&amp;sit=<?= e($sit) ?>&amp;fmt=pdf" target="_blank" title="Exportar inventário para PDF">&#8681; PDF</a>
  </div>

  <div class="sit-tabs">
    <?php foreach ($sitOpts as $sk => $sl): $cnt = $totaisSitEsp[$sk] ?? 0; ?>
    <a class="sit-tab <?= $sit===$sk?'active':'' ?>" href="<?= lnkSit($sk,$esp,$termo) ?>">
      <?= $sl ?>
      <?php if ($cnt): ?><span class="sit-count"><?= number_format($cnt,0,',','.') ?></span><?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if ($listaEspecie): ?>
  <div class="esp-animal-grid">
    <?php foreach ($listaEspecie as $an): $tc = $tagClass[$an['Situacao']] ?? 'inativo'; ?>
    <a class="res-card" href="animal.php?id=<?= e($an['AnimalID']) ?>">
      <div class="rn"><?= e($an['Nome']) ?></div>
      <div class="rm">
        <?= e($an['Registro'] ?: ($an['Numero'] ?: 'sem registro')) ?>
        <?= $an['IdadeAnos'] ? ' &middot; '.number_format((float)$an['IdadeAnos'],1,',','').' anos' : ($an['AnoNascimento'] ? ' &middot; '.$an['AnoNascimento'] : '') ?>
        <?= $an['Sexo'] ? ' &middot; '.($an['Sexo']==='M'?'Macho':'Fêmea') : '' ?>
      </div>
      <div class="tags">
        <span class="tag <?= $tc ?>"><?= e($an['Situacao']) ?></span>
        <?php if ($an['LocalAtual']): ?><span class="tag local"><?= e($an['LocalAtual']) ?></span><?php endif; ?>
        <?php if ($an['Pelagem']): ?><span class="tag" style="background:rgba(255,255,255,.06); color:var(--muted)"><?= e($an['Pelagem']) ?></span><?php endif; ?>
      </div>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if ($numPags > 1): ?>
  <div class="paginacao">
    <?php if ($pag > 1): ?>
      <a class="pag-btn" href="<?= lnkSit($sit,$esp,$termo) ?>&pag=<?= $pag-1 ?>">&larr; Anterior</a>
    <?php endif; ?>
    <span class="pag-info">Página <?= $pag ?> de <?= $numPags ?></span>
    <?php if ($pag < $numPags): ?>
      <a class="pag-btn" href="<?= lnkSit($sit,$esp,$termo) ?>&pag=<?= $pag+1 ?>">Próxima &rarr;</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php else: ?>
  <div class="empty">Nenhum animal nesta situação.</div>
  <?php endif; ?>

  <div style="height:32px"></div>
  <?php endif; ?>

  <!-- INDICADORES -->
  <?php
  $espFiltro = $ind['espFiltro'] ?? null;
  $labelEsp  = $espFiltro ? strtoupper($espLabel[strtolower($espFiltro)] ?? $espFiltro) : 'REBANHO TOTAL';
  $isMuar    = $espFiltro === 'Muar';
  ?>
  <div class="section-title">Indicadores &middot; <span style="color:var(--lime)"><?= $labelEsp ?></span>
    <a class="btn-export xlsx" style="margin-left:auto" href="export.php?tipo=indicadores&amp;esp=<?= e($esp) ?>&amp;fmt=xlsx" title="Exportar indicadores para Excel">&#8681; Excel</a>
    <a class="btn-export pdf" href="export.php?tipo=indicadores&amp;esp=<?= e($esp) ?>&amp;fmt=pdf" target="_blank" title="Exportar indicadores para PDF">&#8681; PDF</a>
  </div>
  <div class="cards">

    <!-- Card principal: total da seleção -->
    <div class="card accent" data-card="total" style="cursor:pointer">
      <div class="label"><?= $espFiltro ? e($espLabel[strtolower($espFiltro)] ?? $espFiltro) : 'Rebanho Total' ?></div>
      <div class="value lime"><?= number_format($ind['total'],0,',','.') ?></div>
      <?php if (!$espFiltro): ?>
      <div class="foot"><?= $ind['equinos'] ?> equinos &middot; <?= $ind['asininos'] ?> asininos &middot; <?= $ind['muares'] ?> muares</div>
      <?php else: ?>
      <div class="foot"><?= number_format($ind['plantel'],0,',','.') ?> no plantel ativo</div>
      <?php endif; ?>
      <div class="corner">M</div>
    </div>

    <?php if (!$espFiltro): ?>
    <div class="card" data-card="plantel" style="cursor:pointer">
      <div class="label">Plantel Ativo</div>
      <div class="value"><?= number_format($ind['plantel'],0,',','.') ?></div>
      <div class="foot">animais Ativo/Plantel</div>
    </div>
    <?php endif; ?>

    <div class="card" data-card="matrizes" style="cursor:pointer">
      <div class="label">Matrizes Cobertas</div>
      <div class="value"><?= number_format($ind['matrizes'],0,',','.') ?></div>
      <div class="foot"><?= number_format($ind['coberturas'],0,',','.') ?> coberturas totais</div>
    </div>

    <?php if (!$espFiltro): ?>
      <div class="card accent" data-card="prenhez" style="cursor:pointer">
        <div class="label">Prenhez &middot; Equídeos</div>
        <div class="value lime"><?= str_replace('.',',',$prEq['taxa']) ?><span class="unit">%</span></div>
        <div class="foot"><?= $prEq['prenhes'] ?> prenhes de <?= $prEq['total'] ?> coberturas</div>
      </div>
      <div class="card accent" data-card="prenhez" style="cursor:pointer">
        <div class="label">Prenhez &middot; Jumentas</div>
        <div class="value lime"><?= str_replace('.',',',$prAs['taxa']) ?><span class="unit">%</span></div>
        <div class="foot"><?= $prAs['prenhes'] ?> prenhes de <?= $prAs['total'] ?> coberturas</div>
      </div>
    <?php else: ?>
      <div class="card accent" data-card="prenhez" style="cursor:pointer">
        <div class="label">Taxa de Prenhez</div>
        <div class="value lime"><?= str_replace('.',',',$ind['prenhez']) ?><span class="unit">%</span></div>
        <div class="foot"><?= $ind['matrizes'] ?> matrizes &middot; <?= $ind['partos'] ?> partos</div>
      </div>
    <?php endif; ?>

    <?php if (!$isMuar): ?>
    <div class="card" data-card="gestacao" style="cursor:pointer">
      <div class="label">Gestação Média</div>
      <div class="value"><?= $ind['gestacao'] ?: '—' ?><span class="unit"> dias</span></div>
      <div class="foot"><?= number_format($ind['partos'],0,',','.') ?> partos registrados</div>
    </div>
    <?php endif; ?>

  </div>

  <div class="cards" style="margin-top:16px;">
    <div class="card" data-card="abortos" style="cursor:pointer">
      <div class="label">Abortos</div>
      <div class="value" style="color:var(--amber)"><?= $ind['abortos'] ?></div>
    </div>
    <div class="card" data-card="natimortos" style="cursor:pointer">
      <div class="label">Natimortos</div>
      <div class="value" style="color:var(--amber)"><?= $ind['natimortos'] ?></div>
    </div>
    <div class="card" data-card="mortes" style="cursor:pointer">
      <div class="label">Óbitos</div>
      <div class="value" style="color:var(--red)"><?= $ind['mortes'] ?></div>
    </div>
    <div class="card" data-card="vendas" style="cursor:pointer">
      <div class="label">Vendas</div>
      <div class="value"><?= number_format($ind['vendas'],0,',','.') ?></div>
    </div>
    <?php if (!$isMuar): ?>
    <div class="card" data-card="domas" style="cursor:pointer">
      <div class="label">Domas</div>
      <div class="value"><?= number_format($ind['domas'],0,',','.') ?></div>
    </div>
    <?php endif; ?>
    <?php if (!$espFiltro): ?>
    <div class="card">
      <div class="label">Valor em Vendas</div>
      <div class="value" style="font-size:1.2rem"><?= brl($ind['valorVendas']) ?></div>
    </div>
    <?php endif; ?>
  </div>

  <!-- MARQUEE DE REPRODUTORES -->
  <?php if ($repMarquee): ?>
  <div class="marquee-wrap">
    <div class="marquee-tag">Reprodutores<?= ($esp!=='todas') ? ' · '.e($espLabel[$esp]) : '' ?></div>
    <div class="marquee">
      <div class="marquee-track">
        <?php for ($i=0; $i<2; $i++): ?>
          <?php foreach ($repMarquee as $rm): $cor = $rm['taxa']>=70?'alta':($rm['taxa']>=40?'media':'baixa'); ?>
            <span class="mq-item">
              <span class="mq-nome"><?= e($rm['Reprodutor']) ?></span>
              <span class="mq-taxa <?= $cor ?>"><?= (int)$rm['taxa'] ?>%</span>
              <span class="mq-det"><?= $rm['prenhes'] ?>/<?= $rm['total'] ?></span>
              <span class="mq-sep">•</span>
            </span>
          <?php endforeach; ?>
        <?php endfor; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- DISTRIBUIÇÃO -->
  <div class="section-title">Distribuição</div>
  <div class="grid2">
    <div class="panel">
      <h3>Por Localidade (Retiro)</h3>
      <?php if($loc): foreach ($loc as $l): $pct = round(100*$l['n']/$maxLoc); ?>
      <div class="bar-row">
        <div class="bl"><?= e($l['LocalAtual']) ?></div>
        <div class="bt"><div class="bf" style="width:<?= max($pct,8) ?>%"><?= $l['n'] ?></div></div>
      </div>
      <?php endforeach; else: ?><div class="empty">Sem dados.</div><?php endif; ?>
    </div>
    <div class="panel">
      <h3>Ocorrências por Tipo</h3>
      <?php if($ocTipos): foreach ($ocTipos as $o): $pct=round(100*$o['n']/$maxOc); ?>
      <div class="bar-row">
        <div class="bl"><?= e($o['TipoOcorrencia']) ?></div>
        <div class="bt"><div class="bf" style="width:<?= max($pct,8) ?>%"><?= $o['n'] ?></div></div>
      </div>
      <?php endforeach; else: ?><div class="empty">Sem ocorrências.</div><?php endif; ?>
    </div>
  </div>

  <div class="grid2" style="margin-top:18px;">
    <div class="panel">
      <h3>Prenhez por Temporada — Equinos</h3>
      <?php foreach ($prenEq as $p): ?>
      <div class="bar-row">
        <div class="bl"><?= e($p['Temporada']) ?></div>
        <div class="bt"><div class="bf" style="width:<?= max(round($p['taxa']),8) ?>%"><?= str_replace('.',',',$p['taxa']) ?>%</div></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="panel">
      <h3>Prenhez por Temporada — Jumentas</h3>
      <?php if ($prenAs): foreach ($prenAs as $p): ?>
      <div class="bar-row">
        <div class="bl"><?= e($p['Temporada']) ?></div>
        <div class="bt"><div class="bf" style="width:<?= max(round($p['taxa']),8) ?>%"><?= str_replace('.',',',$p['taxa']) ?>%</div></div>
      </div>
      <?php endforeach; else: ?>
        <div class="empty" style="font-size:13px; padding:20px 0;">Sem registros de cobertura de jumentas.</div>
      <?php endif; ?>
    </div>
  </div>

</div>

<footer>Agropecuária Maragogipe &middot; <span class="g">1973</span> &middot; Painel de Equídeos &middot; Itaquiraí / MS</footer>

<script>
(function(){
  var track = document.querySelector('.marquee-track');
  if (!track) return;
  var VEL = 70;
  function ajusta(){
    var largura = track.scrollWidth / 2;
    var dur = Math.max(largura / VEL, 12);
    track.style.animationDuration = dur.toFixed(1) + 's';
  }
  ajusta();
  window.addEventListener('resize', ajusta);
})();
</script>
<script>
// ── SIDEBAR DIREITA ──────────────────────────────────────────────────────────
(function(){
  var sb = document.getElementById('sidebarRight');
  if (!sb) return;
  var timer = null;
  sb.addEventListener('mouseenter', function(){ clearTimeout(timer); sb.classList.add('open'); });
  sb.addEventListener('mouseleave', function(){ timer = setTimeout(function(){ sb.classList.remove('open'); }, 400); });
})();

// ── CROSSHAIR ────────────────────────────────────────────────────────────────
(function(){
  var hLine = document.getElementById('crosshairH');
  var vLine = document.getElementById('crosshairV');
  var label = document.getElementById('crosshairLabel');
  if (!hLine) return;
  var active = false;
  document.getElementById('btnCrosshair').addEventListener('click', function(){
    active = !active;
    this.classList.toggle('sr-btn-active', active);
    hLine.style.display = active ? 'block' : 'none';
    vLine.style.display = active ? 'block' : 'none';
    label.style.display = active ? 'block' : 'none';
    document.body.style.cursor = active ? 'none' : '';
  });
  document.addEventListener('mousemove', function(e){
    if (!active) return;
    hLine.style.top  = e.clientY + 'px';
    vLine.style.left = e.clientX + 'px';
    var lx = e.clientX + 14, ly = e.clientY - 28;
    if (lx + 90 > window.innerWidth) lx = e.clientX - 100;
    if (ly < 0) ly = e.clientY + 10;
    label.style.left = lx + 'px';
    label.style.top  = ly + 'px';
    label.textContent = e.clientX + ' × ' + e.clientY;
  });
  document.addEventListener('mouseleave', function(){ if (!active) return; hLine.style.display='none'; vLine.style.display='none'; label.style.display='none'; });
  document.addEventListener('mouseenter', function(){ if (!active) return; hLine.style.display='block'; vLine.style.display='block'; label.style.display='block'; });
})();

// ── CANETA ───────────────────────────────────────────────────────────────────
(function(){
  var canvas = document.getElementById('drawCanvas');
  if (!canvas) return;
  var ctx = canvas.getContext('2d');
  var penActive = false, drawing = false, penColor = '#8fd400', penSize = 2;
  var penOpts = document.getElementById('penOpts');
  var dpr = window.devicePixelRatio || 1;

  function resize(){
    var w = window.innerWidth, h = window.innerHeight;
    var img = canvas.toDataURL();
    canvas.width  = Math.round(w * dpr);
    canvas.height = Math.round(h * dpr);
    canvas.style.width  = w + 'px';
    canvas.style.height = h + 'px';
    ctx.scale(dpr, dpr);
    var i = new Image(); i.onload = function(){ ctx.drawImage(i, 0, 0, w, h); }; i.src = img;
  }
  window.addEventListener('resize', resize);
  requestAnimationFrame(function(){ requestAnimationFrame(resize); });

  function pos(e){ var r=canvas.getBoundingClientRect(); return {x:e.clientX-r.left, y:e.clientY-r.top}; }
  function posT(t){ var r=canvas.getBoundingClientRect(); return {x:t.clientX-r.left, y:t.clientY-r.top}; }
  function stroke(){ ctx.strokeStyle=penColor; ctx.lineWidth=penSize; ctx.lineCap='round'; ctx.lineJoin='round'; ctx.stroke(); }

  document.getElementById('btnPen').addEventListener('click', function(){
    penActive = !penActive;
    this.classList.toggle('sr-btn-active', penActive);
    canvas.style.pointerEvents = penActive ? 'auto' : 'none';
    penOpts.style.display = penActive ? 'block' : 'none';
    document.body.classList.toggle('pen-mode', penActive);
  });
  document.getElementById('btnClear').addEventListener('click', function(){
    ctx.clearRect(0, 0, canvas.width / dpr, canvas.height / dpr);
  });
  document.querySelectorAll('.sr-color').forEach(function(btn){
    btn.addEventListener('click', function(){
      document.querySelectorAll('.sr-color').forEach(function(b){ b.classList.remove('active'); });
      this.classList.add('active'); penColor = this.dataset.color;
    });
  });
  document.querySelectorAll('.sr-size').forEach(function(btn){
    btn.addEventListener('click', function(){
      document.querySelectorAll('.sr-size').forEach(function(b){ b.classList.remove('active'); });
      this.classList.add('active'); penSize = parseInt(this.dataset.size);
    });
  });
  canvas.addEventListener('mousedown',  function(e){ if(!penActive)return; drawing=true; var p=pos(e); ctx.beginPath(); ctx.moveTo(p.x,p.y); });
  canvas.addEventListener('mousemove',  function(e){ if(!penActive||!drawing)return; var p=pos(e); ctx.lineTo(p.x,p.y); stroke(); });
  canvas.addEventListener('mouseup',    function(){ drawing=false; });
  canvas.addEventListener('mouseleave', function(){ drawing=false; });
  canvas.addEventListener('touchstart', function(e){ if(!penActive)return; e.preventDefault(); drawing=true; var p=posT(e.touches[0]); ctx.beginPath(); ctx.moveTo(p.x,p.y); },{passive:false});
  canvas.addEventListener('touchmove',  function(e){ if(!penActive||!drawing)return; e.preventDefault(); var p=posT(e.touches[0]); ctx.lineTo(p.x,p.y); stroke(); },{passive:false});
  canvas.addEventListener('touchend',   function(){ drawing=false; });
})();
</script>
<script>
/* ── Limpar busca ── */
function limparBusca(){
  var inp = document.querySelector('.search-box input[name=q]');
  if (inp) inp.value = '';
  /* se uma busca foi submetida (URL tem q=), recarrega limpo para remover os resultados */
  if (new URLSearchParams(window.location.search).has('q')) {
    window.location.href = 'index.php';
  } else if (inp) {
    inp.focus();
  }
}
</script>
<script>
(function(){
  var params = new URLSearchParams(window.location.search);
  var temBusca = params.get('q') && params.get('q').trim() !== '';
  if (temBusca) {
    var box = document.querySelector('.search-box');
    if (box) box.scrollIntoView({behavior:'instant', block:'start'});
  } else {
    window.scrollTo(0, 0);
  }
})();
</script>

<script>
/* ── Preservar posição ao entrar/sair de ficha de animal ── */
(function(){
  var KEY = 'maragogipe_lista_state';

  /* Ao clicar em qualquer card de animal, salva estado atual */
  document.querySelectorAll('a.res-card, a[href^="animal.php"]').forEach(function(a){
    a.addEventListener('click', function(){
      sessionStorage.setItem(KEY, JSON.stringify({
        url: location.href,
        scrollY: window.scrollY
      }));
    });
  });

  /* Se voltamos de animal.php (referrer), restaura posição */
  var saved = null;
  try { saved = JSON.parse(sessionStorage.getItem(KEY)); } catch(e){}
  if (saved && document.referrer.indexOf('animal.php') !== -1) {
    /* URL pode ter mudado (filtros) — se for a mesma, só rola */
    if (saved.url === location.href) {
      window.scrollTo(0, saved.scrollY);
    } else {
      /* URL diferente — redireciona para a URL salva e depois rola */
      var destScroll = saved.scrollY;
      var destUrl = saved.url;
      if (location.href !== destUrl) {
        sessionStorage.setItem(KEY + '_scroll', destScroll);
        location.replace(destUrl);
        return;
      }
    }
    sessionStorage.removeItem(KEY);
  }

  /* Segunda passagem: após redirect, restaura só o scroll */
  var pendingScroll = sessionStorage.getItem(KEY + '_scroll');
  if (pendingScroll !== null && document.referrer.indexOf('animal.php') !== -1) {
    window.scrollTo(0, parseInt(pendingScroll, 10));
    sessionStorage.removeItem(KEY + '_scroll');
    sessionStorage.removeItem(KEY);
  }
})();
</script>

<!-- Modal gráfico de evolução -->
<div id="evoModal" style="display:none;position:fixed;inset:0;z-index:900;background:rgba(4,10,26,.82);backdrop-filter:blur(4px);align-items:center;justify-content:center">
  <div style="background:var(--navy-card);border:1px solid var(--line);border-radius:14px;padding:28px 28px 20px;width:min(760px,94vw);box-shadow:0 24px 60px rgba(0,0,0,.5);position:relative">
    <button id="evoClose" style="position:absolute;top:14px;right:16px;background:none;border:none;color:var(--muted);font-size:1.3rem;cursor:pointer;line-height:1">&times;</button>
    <div id="evoTitle" style="font-size:.7rem;text-transform:uppercase;letter-spacing:.12em;color:var(--amber);font-weight:800;margin-bottom:16px"></div>
    <div style="position:relative;height:280px"><canvas id="evoCanvas"></canvas></div>
    <div id="evoEmpty" style="display:none;text-align:center;color:var(--muted);padding:60px 0;font-size:.85rem">Sem dados suficientes para exibir o gráfico.</div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
<script>
(function(){
  var modal   = document.getElementById('evoModal');
  var title   = document.getElementById('evoTitle');
  var empty   = document.getElementById('evoEmpty');
  var canvas  = document.getElementById('evoCanvas');
  var espAtual = '<?= addslashes($esp) ?>';
  var chart   = null;

  function openModal(metrica, labelCard) {
    modal.style.display = 'flex';
    title.textContent   = labelCard + ' — Evolução Histórica';
    canvas.style.display = 'none';
    empty.style.display  = 'none';

    var url = 'index.php?ajax_evolucao=' + metrica + (espAtual !== 'todas' ? '&esp=' + espAtual : '');
    fetch(url).then(function(r){ return r.json(); }).then(function(res){
      var dados = res.dados || [];
      if (!dados.length) { empty.style.display=''; return; }

      var labels = dados.map(function(d){ return d.ano; });
      var values = dados.map(function(d){ return parseFloat(d.valor); });

      canvas.style.display = '';
      if (chart) chart.destroy();

      chart = new Chart(canvas, {
        type: 'line',
        data: {
          labels: labels,
          datasets: [{
            label: res.label,
            data: values,
            borderColor: '#8fd400',
            backgroundColor: 'rgba(143,212,0,.08)',
            pointBackgroundColor: '#8fd400',
            pointBorderColor: '#8fd400',
            pointRadius: 4,
            pointHoverRadius: 7,
            borderWidth: 2.5,
            tension: 0.35,
            fill: true
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false },
            tooltip: {
              backgroundColor: 'rgba(6,15,36,.95)',
              borderColor: 'rgba(143,212,0,.3)',
              borderWidth: 1,
              titleColor: '#8fd400',
              bodyColor: '#cdd9f5',
              padding: 10,
              callbacks: {
                title: function(items){ return items[0].label; },
                label: function(item){ return ' ' + item.formattedValue + (metrica==='prenhez'?' %':metrica==='gestacao'?' dias':''); }
              }
            }
          },
          scales: {
            x: {
              ticks: { color: '#8295be', font: { size: 11 } },
              grid:  { color: 'rgba(255,255,255,.05)' }
            },
            y: {
              ticks: { color: '#8295be', font: { size: 11 } },
              grid:  { color: 'rgba(255,255,255,.06)' },
              beginAtZero: true
            }
          }
        }
      });
    });
  }

  document.querySelectorAll('.card[data-card]').forEach(function(card){
    card.addEventListener('click', function(){
      var metrica   = card.getAttribute('data-card');
      var labelCard = card.querySelector('.label')?.textContent?.trim() || metrica;
      openModal(metrica, labelCard);
    });
    card.addEventListener('mouseenter', function(){ this.style.borderColor='rgba(143,212,0,.3)'; });
    card.addEventListener('mouseleave', function(){ this.style.borderColor=''; });
  });

  document.getElementById('evoClose').addEventListener('click', function(){ modal.style.display='none'; });
  modal.addEventListener('click', function(e){ if(e.target===modal) modal.style.display='none'; });
  document.addEventListener('keydown', function(e){ if(e.key==='Escape') modal.style.display='none'; });
})();
</script>
</body>
</html>
