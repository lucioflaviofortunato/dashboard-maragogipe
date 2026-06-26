<?php require __DIR__ . '/db.php';
$id = isset($_GET['id']) ? $_GET['id'] : '';
$a = $id ? animal($id) : null;
if (!$a) { header('Location: index.php'); exit; }
$ocs = ocorrenciasAnimal($id);
$rep = reproducaoAnimal($id);
$grauSangue = '';
foreach ($rep as $r) { if (!empty($r['GrauSangue'])) { $grauSangue = $r['GrauSangue']; break; } }
$filhos = filhosAnimal($a['Nome'], $a['AnimalID'], $a['Nascimento'], $a['Especie']);
$repMacho = ($a['Sexo'] === 'M') ? reproducaoComoReprodutor($a['Nome']) : [];
$filhosPai = ($a['Sexo'] === 'M') ? filhosComoPai($a['Nome'], $a['AnimalID'], $a['Nascimento']) : [];
$tagClass = ['Ativo/Plantel'=>'plantel','Vendido'=>'vendido','Morto'=>'morto','Inativo'=>'inativo'];
$tc = $tagClass[$a['Situacao']] ?? 'inativo';
function tlClass($tipo){
  $t = minusc($tipo);
  if (strpos($t,'morte')!==false) return 'morte';
  if (strpos($t,'aborto')!==false) return 'aborto';
  if (strpos($t,'natimorto')!==false) return 'natimorto';
  return '';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($a['Nome']) ?> — Maragogipe</title>
<link rel="stylesheet" href="style.css">
</head>
<body>

<header>
  <div class="monogram">M</div>
  <div class="wrap">
    <div class="brand">
      <img src="logo.png" alt="Agropecuária Maragogipe" class="brand-logo">
      <div style="margin-left:auto;"><div class="sub" style="text-align:right;">Ficha do Animal</div></div>
    </div>
  </div>
</header>

<div class="wrap" style="padding-top:26px;">
  <a class="back" href="index.php?<?= (isset($_GET['est'])?'est='.urlencode($_GET['est']):'est=todas') . (isset($_GET['q'])?'&q='.urlencode($_GET['q']):'') ?>">&larr; Voltar à busca</a>

  <!-- CABEÇALHO DA FICHA -->
  <?php $temGrafico = (count($rep) > 0 || count($repMacho) > 0); ?>
  <div class="ficha-head" style="display:grid; grid-template-columns:1fr <?= $temGrafico ? '300px' : '0' ?>; gap:20px; align-items:start;">
    <?php if (!$temGrafico): ?><div class="big-m">M</div><?php endif; ?>
    <div>
      <h2><?= e($a['Nome']) ?></h2>
      <div class="id"><?= e($a['AnimalID']) ?> <?= $a['Registro'] ? '&middot; Reg. '.e($a['Registro']) : '' ?> <?= $a['Numero'] ? '&middot; Nº '.e($a['Numero']) : '' ?></div>
      <div style="margin-top:14px;">
        <span class="tag especie"><?= e($a['Especie']) ?></span>
        <span class="tag <?= $tc ?>"><?= e($a['Situacao']) ?></span>
        <?php if ($a['Sexo']): ?><span class="tag local"><?= $a['Sexo']=='F'?'Fêmea':($a['Sexo']=='M'?'Macho':e($a['Sexo'])) ?></span><?php endif; ?>
      </div>
      <div class="meta">
        <div><div class="k">Nascimento</div><div class="v"><?= dataBR($a['Nascimento']) ?></div></div>
        <div><div class="k">Idade</div><div class="v"><?= $a['IdadeAnos'] ? str_replace('.',',',$a['IdadeAnos']).' anos' : '—' ?></div></div>
        <div><div class="k">Faixa Etária</div><div class="v"><?= e($a['FaixaEtaria'] ?: '—') ?></div></div>
        <?php if ($a['Pelagem']): ?><div><div class="k">Pelagem</div><div class="v"><?= e($a['Pelagem']) ?></div></div><?php endif; ?>
        <?php if ($grauSangue): ?><div><div class="k">Grau de Sangue</div><div class="v"><?= e($grauSangue) ?></div></div><?php endif; ?>
        <?php if ($a['Caracteristicas']): ?><div><div class="k">Características</div><div class="v" style="color:var(--amber)"><?= e($a['Caracteristicas']) ?></div></div><?php endif; ?>
        <?php if (!empty($a['SugestaoVenda'])): ?><div><div class="k">Sugestão de Venda</div><div class="v" style="color:#4fc3f7;font-weight:800"><?= e($a['SugestaoVenda']) ?></div></div><?php endif; ?>
        <div><div class="k">Local Atual</div><div class="v" style="color:var(--lime)"><?= e($a['LocalAtual'] ?: '—') ?></div></div>
        <?php if ($a['Procedencia']): ?><div><div class="k">Procedência</div><div class="v" style="color:var(--muted)"><?= e($a['Procedencia']) ?></div></div><?php endif; ?>
      </div>
    </div>

    <?php if (count($rep) > 0):
      $total_r = count($rep);
      $prenhes = count(array_filter($rep, fn($r) => $r['DiagnosticoGestacao'] === 'P'));
      $taxa = $total_r > 0 ? round(100*$prenhes/$total_r, 1) : 0;
      $labels_js = implode(',', array_map(fn($r) => '"'.substr($r['Temporada'],2,2).'/'.substr($r['Temporada'],7,2).'"', $rep));
      $valores_js = implode(',', array_map(fn($r) => $r['DiagnosticoGestacao']==='P'?'1':'0', $rep));
      $cores_js = implode(',', array_map(fn($r) => $r['DiagnosticoGestacao']==='P'?'"#8fd400"':'"#8295be"', $rep));
      $resultados_js = implode(',', array_map(fn($r) => '"'.e($r['DiagnosticoGestacao']).'"', $rep));
    ?>
    <div style="background:rgba(6,15,36,.7); border:1px solid var(--line); border-radius:12px; padding:14px 16px;">
      <div style="font-size:10px;letter-spacing:2px;text-transform:uppercase;color:var(--lime);font-weight:700;margin-bottom:10px;display:flex;align-items:center;gap:8px;">
        <span style="width:14px;height:2px;background:var(--lime);display:inline-block;"></span>Prenhez por temporada
      </div>
      <div style="display:flex;gap:14px;margin-bottom:10px;">
        <div style="text-align:center;">
          <div style="font-size:20px;font-weight:800;color:var(--lime);"><?= str_replace('.',',',$taxa) ?>%</div>
          <div style="font-size:9px;color:var(--muted);letter-spacing:1px;text-transform:uppercase;">Taxa</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:20px;font-weight:800;color:var(--white);"><?= $prenhes ?></div>
          <div style="font-size:9px;color:var(--muted);letter-spacing:1px;text-transform:uppercase;">Prenhes</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:20px;font-weight:800;color:var(--muted);"><?= $total_r-$prenhes ?></div>
          <div style="font-size:9px;color:var(--muted);letter-spacing:1px;text-transform:uppercase;">Vazias</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:20px;font-weight:800;color:var(--white);"><?= $total_r ?></div>
          <div style="font-size:9px;color:var(--muted);letter-spacing:1px;text-transform:uppercase;">Temporadas</div>
        </div>
      </div>
      <div style="position:relative;height:130px;">
        <canvas id="chartPrenhez" role="img" aria-label="Prenhez de <?= e($a['Nome']) ?> por temporada: <?= $prenhes ?> prenhes em <?= $total_r ?> temporadas"><?= $prenhes ?> prenhes em <?= $total_r ?> temporadas.</canvas>
      </div>
    </div>
    <?php elseif (count($repMacho) > 0):
      $rm_total_cob = array_sum(array_column($repMacho, 'total'));
      $rm_total_pr  = array_sum(array_column($repMacho, 'prenhes'));
      $rm_taxa      = $rm_total_cob > 0 ? round(100*$rm_total_pr/$rm_total_cob, 1) : 0;
      $rm_labels_js = implode(',', array_map(fn($r) => '"'.substr($r['Temporada'],2,2).'/'.substr($r['Temporada'],7,2).'"', $repMacho));
      $rm_taxas_js  = implode(',', array_map(fn($r) => (float)$r['taxa'], $repMacho));
      $rm_totais_js = implode(',', array_map(fn($r) => (int)$r['total'], $repMacho));
      $rm_prenhes_js= implode(',', array_map(fn($r) => (int)$r['prenhes'], $repMacho));
    ?>
    <div style="background:rgba(6,15,36,.7); border:1px solid var(--line); border-radius:12px; padding:14px 16px;">
      <div style="font-size:10px;letter-spacing:2px;text-transform:uppercase;color:#4fc3f7;font-weight:700;margin-bottom:10px;display:flex;align-items:center;gap:8px;">
        <span style="width:14px;height:2px;background:#4fc3f7;display:inline-block;"></span>Taxa de prenhez como reprodutor
      </div>
      <div style="display:flex;gap:14px;margin-bottom:10px;">
        <div style="text-align:center;">
          <div style="font-size:20px;font-weight:800;color:var(--lime);"><?= str_replace('.',',',$rm_taxa) ?>%</div>
          <div style="font-size:9px;color:var(--muted);letter-spacing:1px;text-transform:uppercase;">Taxa geral</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:20px;font-weight:800;color:var(--white);"><?= $rm_total_pr ?></div>
          <div style="font-size:9px;color:var(--muted);letter-spacing:1px;text-transform:uppercase;">Prenhes</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:20px;font-weight:800;color:var(--white);"><?= $rm_total_cob ?></div>
          <div style="font-size:9px;color:var(--muted);letter-spacing:1px;text-transform:uppercase;">Coberturas</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:20px;font-weight:800;color:var(--white);"><?= count($repMacho) ?></div>
          <div style="font-size:9px;color:var(--muted);letter-spacing:1px;text-transform:uppercase;">Estações</div>
        </div>
      </div>
      <div style="position:relative;height:130px;">
        <canvas id="chartReprodutor" role="img" aria-label="Taxa de prenhez de <?= e($a['Nome']) ?> como reprodutor por estação"></canvas>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- GENEALOGIA -->
  <?php
  function genoLink($nome, $id, $extra = '') {
    if (!$nome) return '—';
    if ($id) return '<a class="geno-link" href="animal.php?id='.htmlspecialchars($id, ENT_QUOTES).'">'.htmlspecialchars($nome, ENT_QUOTES).'</a>'.$extra;
    return htmlspecialchars($nome, ENT_QUOTES).$extra;
  }
  ?>
  <div class="section-title">Genealogia</div>
  <div class="genealogia">
    <div class="geneo-box">
      <div class="gt">Linhagem Paterna</div>
      <div class="gn"><?= genoLink($a['Pai'], $a['PaiID']) ?></div>
      <?php if ($a['AvoPaterno']): ?>
        <div class="gp">Avô paterno: <?= genoLink($a['AvoPaterno'], $a['AvoPaternoID']) ?></div>
      <?php endif; ?>
    </div>
    <div class="geneo-box">
      <div class="gt">Linhagem Materna</div>
      <?php if ($a['Mae']): ?>
        <div class="gn"><?= genoLink($a['Mae'], $a['MaeID'], $a['MaeNumero'] ? ' <span style="color:var(--muted);font-weight:400">(nº '.e($a['MaeNumero']).')</span>' : '') ?></div>
        <?php if ($a['AvoMaterno']): ?>
          <div class="gp">Avô materno: <?= genoLink($a['AvoMaterno'], $a['AvoMaternoID']) ?></div>
        <?php endif; ?>
      <?php elseif ($a['ProcedenciaMaterna']): ?>
        <div class="gn" style="color:var(--muted);font-style:italic">Nome não identificado</div>
        <div class="gp">Origem materna: <span style="color:var(--white)"><?= e($a['ProcedenciaMaterna']) ?></span></div>
      <?php else: ?>
        <div class="gn">—</div>
      <?php endif; ?>
    </div>
  </div>

  <!-- DOMA / MANEJO -->
  <?php if ($a['Domador'] || $a['DataDoma'] || $a['ClassifDoma'] || $a['LocalDoma']): ?>
  <div class="section-title">Doma e Manejo</div>
  <div class="grid2">
    <div class="panel">
      <table class="data">
        <tr><th>Domador</th><td><?= e($a['Domador'] ?: '—') ?></td></tr>
        <tr><th>Data da Doma</th><td><?= dataBR($a['DataDoma']) ?></td></tr>
        <tr><th>Local da Doma</th><td><?= e($a['LocalDoma'] ?: '—') ?></td></tr>
        <tr><th>Classificação</th><td><?= e($a['ClassifDoma'] ?: '—') ?></td></tr>
      </table>
    </div>
    <div class="panel">
      <table class="data">
        <tr><th>Situação Atual</th><td><?= e($a['Situacao']) ?></td></tr>
        <tr><th>Local Atual</th><td style="color:var(--lime)"><?= e($a['LocalAtual'] ?: '—') ?></td></tr>
        <?php if ($a['Vendido']=='Sim'): ?>
        <tr><th>Data da Venda</th><td><?= dataBR($a['DataVenda']) ?></td></tr>
        <tr><th>Destino</th><td><?= e($a['LocalVenda'] ?: '—') ?></td></tr>
        <?php endif; ?>
        <?php if ($a['DataMorte']): ?>
        <tr><th>Óbito</th><td style="color:var(--red)"><?= dataBR($a['DataMorte']) ?> — <?= e($a['CausaMorte'] ?: 'causa não informada') ?></td></tr>
        <?php endif; ?>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <!-- HISTÓRICO DE REPRODUÇÃO (se for matriz) -->
  <?php if ($rep): ?>
  <div class="section-title">Histórico Reprodutivo — <?= count($rep) ?> temporada(s)</div>
  <div class="panel">
    <table class="data">
      <thead><tr><th>Temporada</th><th>Cobertura</th><th>Reprodutor</th><th>DG</th><th>Parto</th><th>Cria</th><th>Pelagem Cria</th><th>Grau Sangue</th><th>Gestação</th><th>Observação</th></tr></thead>
      <tbody>
      <?php foreach ($rep as $r): ?>
        <tr>
          <td style="font-weight:700"><?= e($r['Temporada']) ?></td>
          <td><?= dataBR($r['DataCobertura']) ?></td>
          <td><?= e($r['Reprodutor'] ?: '—') ?></td>
          <td><span class="pill <?= e($r['DiagnosticoGestacao']) ?>"><?= e($r['DiagnosticoGestacao']) ?></span></td>
          <td><?= dataBR($r['DataParto']) ?></td>
          <td><?= e($r['SexoCria'] ?: '—') ?></td>
          <td style="color:var(--muted)"><?= e($r['PelagemCria'] ?: '—') ?></td>
          <td style="color:var(--muted)"><?= e($r['GrauSangueCria'] ?: '—') ?></td>
          <td><?= $r['GestacaoDias'] ? $r['GestacaoDias'].' d' : '—' ?></td>
          <td style="color:var(--muted)"><?= e($r['NotaRodape'] ?: '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <!-- FILHOS / PRODUÇÃO (como mãe) -->
  <?php if ($filhos): ?>
  <div class="section-title">Produção (Filhos Registrados) — <?= count($filhos) ?></div>
  <div class="results">
    <?php foreach ($filhos as $f): ?>
    <a class="res-card" href="animal.php?id=<?= e($f['AnimalID']) ?>">
      <div class="rn"><?= e($f['Nome']) ?></div>
      <div class="rm"><?= e($f['Especie']) ?> <?= $f['Sexo']?'&middot; '.($f['Sexo']=='F'?'Fêmea':'Macho'):'' ?> <?= $f['AnoNascimento']?'&middot; '.e($f['AnoNascimento']):'' ?></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- FILHOS / PRODUÇÃO (como pai) -->
  <?php if ($filhosPai): ?>
  <div class="section-title">Produção como Reprodutor (Filhos Registrados) — <?= count($filhosPai) ?></div>
  <div class="results">
    <?php foreach ($filhosPai as $f): ?>
    <a class="res-card" href="animal.php?id=<?= e($f['AnimalID']) ?>">
      <div class="rn"><?= e($f['Nome']) ?></div>
      <div class="rm"><?= e($f['Especie']) ?> <?= $f['Sexo']?'&middot; '.($f['Sexo']=='F'?'Fêmea':'Macho'):'' ?> <?= $f['AnoNascimento']?'&middot; '.e($f['AnoNascimento']):'' ?></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- LINHA DO TEMPO DE OCORRÊNCIAS -->
  <div class="section-title">Linha do Tempo — <?= count($ocs) ?> ocorrência(s)</div>
  <div class="panel">
    <?php if ($ocs): ?>
    <div class="timeline">
      <?php foreach ($ocs as $o): ?>
      <div class="tl-item <?= tlClass($o['TipoOcorrencia']) ?>">
        <div class="tl-date"><?= $o['DataOcorrencia'] ? dataBR($o['DataOcorrencia']) : 'DATA NÃO INFORMADA' ?> <?= $o['Temporada']?' &middot; '.e($o['Temporada']):'' ?></div>
        <div class="tl-type"><?= e($o['TipoOcorrencia']) ?></div>
        <div class="tl-desc"><?= e($o['Descricao'] ?: '') ?> <?= $o['Origem']?'<span style="opacity:.6">— '.e($o['Origem']).'</span>':'' ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty">Nenhuma ocorrência registrada para este animal.</div>
    <?php endif; ?>
  </div>

</div>

<footer>Agropecuária Maragogipe &middot; <span class="g">1973</span> &middot; Itaquiraí / MS</footer>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
<?php if (count($repMacho) > 0): ?>
<script>
(function(){
  var labels=[<?= $rm_labels_js ?>];
  var taxas=[<?= $rm_taxas_js ?>];
  var totais=[<?= $rm_totais_js ?>];
  var prenhes=[<?= $rm_prenhes_js ?>];
  new Chart(document.getElementById('chartReprodutor'),{
    type:'bar',
    data:{labels:labels,datasets:[{
      label:'Taxa %',
      data:taxas,
      backgroundColor:taxas.map(function(t){return t>=60?'#8fd400':t>=40?'#4fc3f7':'#8295be';}),
      borderRadius:3,borderWidth:1
    }]},
    options:{responsive:true,maintainAspectRatio:false,
      plugins:{legend:{display:false},tooltip:{callbacks:{
        label:function(ctx){
          var i=ctx.dataIndex;
          return prenhes[i]+' prenhes / '+totais[i]+' coberturas ('+taxas[i].toFixed(1).replace('.',',')+'%)';
        },
        title:function(i){return 'Estação '+i[0].label;}},
        backgroundColor:'#0f1f42',borderColor:'#1d3057',borderWidth:1,
        titleColor:'#4fc3f7',bodyColor:'#f4f6fb',padding:10}},
      scales:{
        x:{ticks:{color:'#8295be',font:{size:8},maxRotation:45,autoSkip:false},
           grid:{color:'rgba(29,48,87,.4)'}},
        y:{min:0,max:100,ticks:{color:'#8295be',font:{size:8},callback:function(v){return v+'%';}},
           grid:{color:'rgba(29,48,87,.4)'}}}},
    plugins:[{afterDatasetsDraw:function(chart){
      var c=chart.ctx,meta=chart.getDatasetMeta(0);
      meta.data.forEach(function(bar,i){
        c.fillStyle=taxas[i]>=60?'#8fd400':taxas[i]>=40?'#4fc3f7':'#8295be';
        c.font='bold 9px Segoe UI';c.textAlign='center';
        c.fillText(taxas[i].toFixed(0)+'%',bar.x,bar.y-4);
      });
    }}]
  });
})();
</script>
<?php endif; ?>
<?php if (count($rep) > 0): ?>
<script>
(function(){
  var labels=[<?= $labels_js ?>];
  var valores=[<?= $valores_js ?>];
  var cores=[<?= $cores_js ?>];
  var resultados=[<?= $resultados_js ?>];
  new Chart(document.getElementById('chartPrenhez'),{
    type:'bar',
    data:{labels:labels,datasets:[{data:valores,backgroundColor:cores,
      borderColor:cores.map(c=>c==='#8fd400'?'#6ab000':'#556070'),
      borderWidth:1,borderRadius:3}]},
    options:{responsive:true,maintainAspectRatio:false,
      plugins:{legend:{display:false},tooltip:{callbacks:{
        label:function(ctx){return resultados[ctx.dataIndex]==='P'?'✔ Prenhe':'✘ Vazia';},
        title:function(i){return 'Estação '+i[0].label;}},
        backgroundColor:'#0f1f42',borderColor:'#1d3057',borderWidth:1,
        titleColor:'#8fd400',bodyColor:'#f4f6fb',padding:10}},
      scales:{
        x:{ticks:{color:'#8295be',font:{size:8},maxRotation:45,autoSkip:false},
           grid:{color:'rgba(29,48,87,.4)'}},
        y:{display:false,min:0,max:1.4}}},
    plugins:[{afterDatasetsDraw:function(chart){
      var ctx=chart.ctx,meta=chart.getDatasetMeta(0);
      meta.data.forEach(function(bar,i){
        ctx.fillStyle=resultados[i]==='P'?'#8fd400':'#8295be';
        ctx.font='bold 9px Segoe UI';ctx.textAlign='center';
        ctx.fillText(resultados[i],bar.x,bar.y-4);
      });
    }}]
  });
})();
</script>
<?php endif; ?>
</body>
</html>
