<?php require __DIR__ . '/db.php';
$est   = isset($_GET['est'])  ? $_GET['est']          : 'todas';
$esp   = isset($_GET['esp'])  ? strtolower($_GET['esp']) : 'todas';
$ind   = indicadores($est);
$termo = isset($_GET['q'])    ? trim($_GET['q'])       : '';
$resultados = $termo !== ''   ? buscarAnimais($termo)  : [];
$loc         = porLocal($est);
$ocTipos     = ocorrenciasPorTipo($est);
$topRep      = topReprodutores($est);
$prenEq      = prenhezTemporada('Equino');
$prenAs      = prenhezTemporada('Asinino');
$prEq        = prenhezEspecie('Equino',  $est);
$prAs        = prenhezEspecie('Asinino', $est);
$repMarquee  = reprodutoresPrenhez($est, $esp);
// lista de animais só quando estação + espécie selecionadas
$listaEstacao = ($est !== 'todas' && $esp !== 'todas') ? animaisEstacao($est, $esp) : [];
$maxLoc  = $loc    ? max(array_column($loc,    'n')) : 1;
$maxOc   = $ocTipos? max(array_column($ocTipos,'n')) : 1;
$maxRep  = $topRep ? max(array_column($topRep, 'n')) : 1;
$listaEst = estacoes();
$tagClass = ['Ativo/Plantel'=>'plantel','Vendido'=>'vendido','Morto'=>'morto','Inativo'=>'inativo'];
$selLabel = ($est==='todas') ? 'TODAS AS ESTAÇÕES' : 'ESTAÇÃO '.$est;
$espLabel = ['equino'=>'Equinos','asinino'=>'Jumentas','muar'=>'Muares','todas'=>''];

// helpers de link mantendo todos os parâmetros ativos
function lnkEst($e,$termo,$atual,$esp){
    $alvo=($e===$atual)?'todas':$e;
    $q=$termo!==''?'&q='.urlencode($termo):'';
    $e2=$esp!=='todas'?'&esp='.urlencode($esp):'';
    return 'index.php?est='.urlencode($alvo).$q.$e2;
}
function lnkEsp($esp,$est,$termo){
    $q=$termo!==''?'&q='.urlencode($termo):'';
    $e=$est!=='todas'?'&est='.urlencode($est):'';
    return 'index.php?esp='.urlencode($esp).$e.$q;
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
      </div>
    </div>
    <div class="tagline">Painel de Controle &middot; Reprodução e Manejo de Equídeos &middot; Itaquiraí / MS</div>
    <!-- FILTRO DE ESPÉCIE -->
    <div class="esp-filter">
      <span class="esp-label">Raça</span>
      <div class="esp-chips">
        <?php foreach(['todas'=>'Todas','equino'=>'Equinos','asinino'=>'Jumentas','muar'=>'Muares'] as $k=>$v): ?>
          <a class="esp-chip <?= $esp===$k?'active':'' ?>" href="<?= lnkEsp($k,$est,$termo) ?>"><?= $v ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</header>

<!-- SIDEBAR DE ESTAÇÕES -->
<div class="sidebar" id="sidebar">
  <div class="sidebar-panel">
    <div class="sidebar-inner">
      <div class="sidebar-title">Estação</div>
      <a class="s-chip todas <?= $est==='todas'?'active':'' ?>" href="<?= lnkEst('todas',$termo,$est,$esp) ?>">Todas</a>
      <div class="s-divider"></div>
      <?php foreach ($listaEst as $e2): ?>
        <a class="s-chip <?= $est===$e2?'active':'' ?>" href="<?= lnkEst($e2,$termo,$est,$esp) ?>"><?= e($e2) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="sidebar-tab">ESTAÇÃO</div>
</div>

<div class="wrap">

  <!-- BUSCA -->
  <div class="search-box" style="margin-top:28px; margin-bottom:8px;">
    <form method="get" action="index.php">
      <input type="hidden" name="est" value="<?= e($est) ?>">
      <input type="text" name="q" placeholder="Buscar por nome, registro ou número do animal..." value="<?= e($termo) ?>">
      <button type="submit">Buscar</button>
    </form>
    <?php if ($termo !== ''): ?>
      <?php if ($resultados): ?>
        <div style="margin-top:16px; color:var(--muted); font-size:12px; letter-spacing:1px;"><?= count($resultados) ?> RESULTADO(S) PARA "<?= e(maiusc($termo)) ?>"</div>
        <div class="results">
          <?php foreach ($resultados as $r): $tc = $tagClass[$r['Situacao']] ?? 'inativo'; ?>
          <a class="res-card" href="animal.php?id=<?= e($r['AnimalID']) ?>&est=<?= e($est) ?>">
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

  <div class="section-title">Indicadores &middot; <span style="color:var(--lime)"><?= e($selLabel) ?></span></div>
  <div class="cards">
    <div class="card accent">
      <div class="label"><?= $ind['porTemp'] ? 'Animais na Estação' : 'Rebanho Total' ?></div>
      <div class="value lime"><?= number_format($ind['total'],0,',','.') ?></div>
      <div class="foot"><?= $ind['porTemp'] ? 'com atividade na temporada' : $ind['equinos'].' equinos &middot; '.$ind['asininos'].' asininos &middot; '.$ind['muares'].' muares' ?></div>
      <div class="corner">M</div>
    </div>
    <div class="card">
      <div class="label">Matrizes Cobertas</div>
      <div class="value"><?= number_format($ind['matrizes'],0,',','.') ?></div>
      <div class="foot"><?= number_format($ind['coberturas'],0,',','.') ?> coberturas</div>
    </div>
    <div class="card accent">
      <div class="label">Prenhez &middot; Equídeos</div>
      <div class="value lime"><?= str_replace('.',',',$prEq['taxa']) ?><span class="unit">%</span></div>
      <div class="foot"><?= $prEq['prenhes'] ?> prenhes de <?= $prEq['total'] ?> coberturas</div>
    </div>
    <div class="card accent">
      <div class="label">Prenhez &middot; Jumentas</div>
      <div class="value lime"><?= str_replace('.',',',$prAs['taxa']) ?><span class="unit">%</span></div>
      <div class="foot"><?= $prAs['prenhes'] ?> prenhes de <?= $prAs['total'] ?> coberturas</div>
    </div>
    <div class="card">
      <div class="label">Gestação Média</div>
      <div class="value"><?= $ind['gestacao'] ?: '—' ?><span class="unit"> dias</span></div>
      <div class="foot"><?= number_format($ind['partos'],0,',','.') ?> partos</div>
    </div>
  </div>

  <div class="cards" style="margin-top:16px;">
    <div class="card">
      <div class="label">Abortos</div>
      <div class="value" style="color:var(--amber)"><?= $ind['abortos'] ?></div>
    </div>
    <div class="card">
      <div class="label">Natimortos</div>
      <div class="value" style="color:var(--amber)"><?= $ind['natimortos'] ?></div>
    </div>
    <div class="card">
      <div class="label">Óbitos</div>
      <div class="value" style="color:var(--red)"><?= $ind['mortes'] ?></div>
    </div>
    <div class="card">
      <div class="label">Vendas</div>
      <div class="value"><?= number_format($ind['vendas'],0,',','.') ?></div>
      <div class="foot">animais na estação</div>
    </div>
  </div>

  <!-- MARQUEE DE REPRODUTORES (estilo CNN) -->
  <?php if ($repMarquee): ?>
  <div class="marquee-wrap">
    <div class="marquee-tag">Reprodutores<?= $ind['porTemp'] ? ' '.e($est) : '' ?><?= ($esp!=='todas') ? ' · '.e($espLabel[$esp]) : '' ?></div>
    <div class="marquee">
      <div class="marquee-track">
        <?php for ($i=0; $i<2; $i++): // duplica para loop contínuo ?>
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

  <!-- LISTA DE ANIMAIS DA ESTAÇÃO (só aparece quando estação + espécie selecionadas) -->
  <?php if ($listaEstacao): ?>
  <div class="section-title" style="margin-top:28px;">
    Animais da Estação &middot; <span style="color:var(--lime)"><?= e($est) ?></span>
    &middot; <span style="color:var(--lime)"><?= e($espLabel[$esp] ?? $esp) ?></span>
    <span style="margin-left:auto;font-size:11px;color:var(--muted);font-weight:400;"><?= count($listaEstacao) ?> animais</span>
  </div>
  <div class="est-table">
    <div class="est-head">
      <div>Nome</div><div>Nº</div><div>Reprodutor</div>
      <div>Cobertura</div><div>DG</div><div>Prev. Parto</div>
      <div>Parto</div><div>Cria</div><div>Gest.(dias)</div><div>Local</div>
    </div>
    <?php foreach ($listaEstacao as $i => $an):
      $dg = $an['DiagnosticoGestacao'] ?? '';
      $dgCor = $dg==='P' ? 'color:var(--lime)' : ($dg==='V' ? 'color:var(--red)' : 'color:var(--muted)');
    ?>
    <a class="est-row <?= $i%2===0?'alt':'' ?>" href="animal.php?id=<?= e($an['AnimalID']) ?>&est=<?= e($est) ?>">
      <div class="est-nome"><?= e($an['Nome']) ?></div>
      <div><?= e($an['Numero'] ?: '—') ?></div>
      <div><?= e($an['Reprodutor'] ?: '—') ?></div>
      <div><?= $an['DataCobertura'] ? dataBR($an['DataCobertura']) : '—' ?></div>
      <div style="<?= $dgCor ?>;font-weight:700"><?= e($dg ?: '—') ?></div>
      <div><?= $an['PrevParto'] ? dataBR($an['PrevParto']) : '—' ?></div>
      <div><?= $an['DataParto'] ? dataBR($an['DataParto']) : '—' ?></div>
      <div><?= e($an['SexoCria'] ?: '—') ?></div>
      <div><?= $an['GestacaoDias'] ? (int)$an['GestacaoDias'] : '—' ?></div>
      <div><?= e($an['LocalAtual'] ?: '—') ?></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="section-title">Distribuição &middot; <?= e($selLabel) ?></div>
  <div class="grid2">
    <div class="panel">
      <h3>Por Localidade (Retiro)</h3>
      <?php if($loc): foreach ($loc as $l): $pct = round(100*$l['n']/$maxLoc); ?>
      <div class="bar-row">
        <div class="bl"><?= e($l['LocalAtual']) ?></div>
        <div class="bt"><div class="bf" style="width:<?= max($pct,8) ?>%"><?= $l['n'] ?></div></div>
      </div>
      <?php endforeach; else: ?><div class="empty">Sem dados nesta estação.</div><?php endif; ?>
    </div>
    <div class="panel">
      <h3>Ocorrências por Tipo</h3>
      <?php if($ocTipos): foreach ($ocTipos as $o): $pct=round(100*$o['n']/$maxOc); ?>
      <div class="bar-row">
        <div class="bl"><?= e($o['TipoOcorrencia']) ?></div>
        <div class="bt"><div class="bf" style="width:<?= max($pct,8) ?>%"><?= $o['n'] ?></div></div>
      </div>
      <?php endforeach; else: ?><div class="empty">Sem ocorrências nesta estação.</div><?php endif; ?>
    </div>
  </div>

  <div class="grid2" style="margin-top:18px;">
    <div class="panel">
      <h3>Prenhez por Temporada — Equinos</h3>
      <?php foreach ($prenEq as $p): $isSel = ($p['Temporada']===$est); ?>
      <div class="bar-row">
        <div class="bl" style="<?= $isSel?'color:var(--lime);font-weight:700':'' ?>"><?= e($p['Temporada']) ?></div>
        <div class="bt"><div class="bf" style="width:<?= max(round($p['taxa']),8) ?>%; <?= $isSel?'box-shadow:0 0 0 2px var(--lime)':'' ?>"><?= str_replace('.',',',$p['taxa']) ?>%</div></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="panel">
      <h3>Prenhez por Temporada — Jumentas</h3>
      <?php if (empty($prenAs) && $ind['porTemp']): ?>
        <div class="empty" style="font-size:13px; padding:20px 0;">
          Temporada <strong><?= e($est) ?></strong> não possui registros de cobertura de jumentas na planilha de origem.
        </div>
      <?php else: ?>
        <?php foreach ($prenAs as $p): $isSel = ($p['Temporada']===$est); ?>
        <div class="bar-row">
          <div class="bl" style="<?= $isSel?'color:var(--lime);font-weight:700':'' ?>"><?= e($p['Temporada']) ?></div>
          <div class="bt"><div class="bf" style="width:<?= max(round($p['taxa']),8) ?>%; <?= $isSel?'box-shadow:0 0 0 2px var(--lime)':'' ?>"><?= str_replace('.',',',$p['taxa']) ?>%</div></div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>


</div>

<footer>Agropecuária Maragogipe &middot; <span class="g">1973</span> &middot; Painel de Equídeos &middot; Itaquiraí / MS</footer>
<script>
(function(){
  var sb=document.getElementById('sidebar');
  if(!sb) return;
  var timer=null;
  sb.addEventListener('mouseenter',function(){
    clearTimeout(timer); sb.classList.add('open');
  });
  sb.addEventListener('mouseleave',function(){
    timer=setTimeout(function(){ sb.classList.remove('open'); },400);
  });
  sb.addEventListener('mouseenter',function(){
    var active=sb.querySelector('.s-chip.active');
    if(active) setTimeout(function(){ active.scrollIntoView({block:'nearest',behavior:'smooth'}); },260);
  });
})();
</script>
<script>
// Velocidade constante do marquee (pixels por segundo fixos),
// independente de quantos reprodutores há na estação.
(function(){
  var track = document.querySelector('.marquee-track');
  if (!track) return;
  var VEL = 70; // pixels por segundo — ajuste aqui se quiser mais rápido/lento
  function ajusta(){
    var largura = track.scrollWidth / 2; // metade, pois o conteúdo é duplicado
    var dur = Math.max(largura / VEL, 12); // mínimo 12s para listas curtas
    track.style.animationDuration = dur.toFixed(1) + 's';
  }
  ajusta();
  window.addEventListener('resize', ajusta);
})();
</script>
<script>
// Só rola até a busca quando o usuário acabou de pesquisar (há termo E veio do formulário).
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
</body>
</html>
