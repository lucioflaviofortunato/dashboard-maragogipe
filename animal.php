<?php require __DIR__ . '/db.php';
$id = isset($_GET['id']) ? $_GET['id'] : '';
$a = $id ? animal($id) : null;
if (!$a) { header('Location: index.php'); exit; }

/* AJAX: toggle AptoEstacao */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'apto') {
    $val = ($_POST['val'] ?? '') === 'S' ? 'S' : '';
    $pdo = new PDO('sqlite:maragogipe.db');
    $pdo->prepare("UPDATE Dim_Animal SET AptoEstacao=? WHERE AnimalID=?")->execute([$val, $id]);
    header('Content-Type: application/json'); echo '{"ok":true,"val":"'.$val.'"}'; exit;
}
$ocs = ocorrenciasAnimal($id);
$venda = row("SELECT * FROM Fato_VendaDetalhe WHERE AnimalID=?", [$id]) ?: [];
$rep = reproducaoAnimal($id);
$grauSangue = '';
foreach ($rep as $r) { if (!empty($r['GrauSangue'])) { $grauSangue = $r['GrauSangue']; break; } }
$filhos = filhosAnimal($a['Nome'], $a['AnimalID'], $a['Nascimento'], $a['Especie']);
$repMacho = ($a['Sexo'] === 'M') ? reproducaoComoReprodutor($a['Nome']) : [];
$coberturasReprodutor = ($a['Sexo'] === 'M') ? coberturasComoReprodutor($a['Nome']) : [];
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
  <div class="ficha-actions">
    <a class="back" href="index.php" style="margin-bottom:0">&#8962; Início</a>
    <a class="back" href="#" onclick="history.back();return false;" style="margin-bottom:0">&larr; Voltar</a>
    <a class="btn-edit" href="animal_form.php?id=<?= e($a['AnimalID']) ?>">✎ Editar</a>
    <?php $jaVendido = ($a['Situacao']==='Vendido' || ($a['Vendido']??'')==='Sim'); ?>
    <a class="btn-venda" href="venda_form.php?id=<?= e($a['AnimalID']) ?>"><?= $jaVendido ? '&#128181; Editar Venda' : '&#128181; Lançar Venda' ?></a>
    <a class="btn-export pdf" href="export.php?tipo=ficha&amp;id=<?= e($a['AnimalID']) ?>&amp;fmt=pdf" target="_blank" title="Exportar ficha em PDF">&#8681; PDF</a>
  </div>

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
        <?php if (preg_match('/\(crioulo\)/i', ($a['Pai']??'').($a['Mae']??''))): ?><span class="tag" style="background:#5d4037;color:#fff;letter-spacing:.04em">Crioulo</span><?php endif; ?>
        <?php if ($a['Sexo'] === 'M' || $a['Sexo'] === 'F'):
          $aptoLabel = $a['Sexo'] === 'M' ? 'Reprodutor' : 'Matriz';
          $apto = ($a['AptoEstacao'] ?? '') === 'S';
        ?>
        <button id="btnApto" onclick="toggleApto()"
          style="display:inline-flex;align-items:center;gap:5px;padding:4px 11px;border-radius:20px;
            font-size:.68rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;cursor:pointer;
            border:1px solid <?= $apto?'#2e5522':'rgba(255,255,255,.2)' ?>;
            background:<?= $apto?'#1a3318':'transparent' ?>;
            color:<?= $apto?'#8fd400':'var(--muted)' ?>;
            transition:all .2s"
          data-apto="<?= $apto?'S':'' ?>" title="Clique para <?= $apto?'remover':'marcar como' ?> <?= $aptoLabel ?>">
          <span id="aptoIcon"><?= $apto?'&#10003;':'&#9675;' ?></span>
          <?= e($aptoLabel) ?>
        </button>
        <?php endif; ?>
      </div>
      <div class="meta">
        <div><div class="k">Nascimento</div><div class="v"><?= dataBR($a['Nascimento']) ?></div></div>
        <div><div class="k">Idade</div><div class="v"><?= $a['IdadeAnos'] ? str_replace('.',',',$a['IdadeAnos']).' anos' : '—' ?></div></div>
        <div><div class="k">Faixa Etária</div><div class="v"><?= e($a['FaixaEtaria'] ?: '—') ?></div></div>
        <div><div class="k">Pelagem</div><div class="v"><?= e($a['Pelagem'] ?: '—') ?></div></div>
        <div><div class="k">Classificação</div><div class="v"><?= e($a['Classificacao'] ?: '—') ?></div></div>
        <?php $gsExib = ($a['GrauSangue'] ?? '') ?: $grauSangue; ?>
        <div><div class="k">Grau de Sangue</div><div class="v"><?= $gsExib ? e($gsExib) : '—' ?></div></div>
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
  <?php if (true): ?>
  <div class="section-title">Doma e Manejo</div>
  <div class="grid2">
    <div class="panel">
      <table class="data">
        <tr><th>Domador</th><td><?= e($a['Domador'] ?: '—') ?></td></tr>
        <tr><th>Data da Doma</th><td><?= dataBR($a['DataDoma']) ?></td></tr>
        <tr><th>Local da Doma</th><td><?= e($a['LocalDoma'] ?: '—') ?></td></tr>
        <tr><th>Classif. da Doma</th><td><?= e($a['ClassifDoma'] ?: '—') ?></td></tr>
      </table>
    </div>
    <div class="panel">
      <table class="data">
        <tr><th>Situação Atual</th><td><?= e($a['Situacao']) ?></td></tr>
        <tr><th>Local Atual</th><td style="color:var(--lime)"><?= e($a['LocalAtual'] ?: '—') ?></td></tr>
        <?php if ($a['Vendido']=='Sim' || $a['Situacao']==='Vendido'): ?>
        <tr><th>Data da Venda</th><td><?= dataBR($a['DataVenda']) ?></td></tr>
        <?php if (!empty($venda['NotaFiscal'])): ?>
        <tr><th>Nota Fiscal</th><td style="color:var(--amber);font-weight:700"><?= e($venda['NotaFiscal']) ?></td></tr>
        <?php endif; ?>
        <tr><th>Comprador</th><td><?= e($venda['Comprador'] ?: $a['LocalVenda'] ?: '—') ?></td></tr>
        <?php if (!empty($venda['CompradorDoc'])): ?>
        <tr><th>CPF / CNPJ</th><td><?= e($venda['CompradorDoc']) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($venda['CompradorContato'])): ?>
        <tr><th>Contato</th><td><?= e($venda['CompradorContato']) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($venda['CompradorEndereco'])): ?>
        <tr><th>Endereço</th><td><?= e($venda['CompradorEndereco']) ?></td></tr>
        <?php endif; ?>
        <?php $valVenda = $venda['Valor'] ?: $a['ValorVenda']; if (!empty($valVenda)): ?>
        <tr><th>Valor da Venda</th><td style="color:#4fc3f7;font-weight:700">R$ <?= e($valVenda) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($venda['CondicoesPagamento'])): ?>
        <tr><th>Pagamento</th><td><?= e($venda['CondicoesPagamento']) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($venda['ArquivoNF'])): ?>
        <tr><th>NF (anexo)</th><td><a href="<?= e($venda['ArquivoNF']) ?>" target="_blank" style="color:#4fc3f7;font-weight:700;text-decoration:none">&#128206; Abrir Nota Fiscal</a></td></tr>
        <?php endif; ?>
        <?php if (!empty($venda['Observacao'])): ?>
        <tr><th>Observações</th><td style="color:var(--muted)"><?= e($venda['Observacao']) ?></td></tr>
        <?php endif; ?>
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

  <!-- HISTÓRICO DE COBERTURAS COMO REPRODUTOR -->
  <?php if ($coberturasReprodutor): ?>
  <div class="section-title">Coberturas como Reprodutor — <?= count($coberturasReprodutor) ?> registro(s)</div>
  <div class="panel" style="overflow-x:auto">
    <table class="data">
      <thead><tr><th>Temporada</th><th>Matriz</th><th>Cobertura</th><th>DG</th><th>Parto</th><th>Sexo Cria</th><th>Pelagem Cria</th><th>Grau Sangue</th><th>Filho Cadastrado</th><th>Obs</th></tr></thead>
      <tbody>
      <?php
      $tempAnterior = null;
      foreach ($coberturasReprodutor as $c):
        $mudouTemp = $c['Temporada'] !== $tempAnterior;
        $tempAnterior = $c['Temporada'];
        $dg = $c['DiagnosticoGestacao'] ?? '';
        $dgLabel = match($dg) { 'P'=>'P','N'=>'N','A'=>'A','V'=>'ND', default=>($dg?:' ND') };
        $dgClass = match($dg) { 'P'=>'P','N'=>'N','A'=>'A', default=>'ND' };
      ?>
        <?php if ($mudouTemp): ?>
        <tr style="background:rgba(255,255,255,.03)">
          <td colspan="10" style="font-size:.62rem;text-transform:uppercase;letter-spacing:.1em;color:var(--amber);padding:5px 10px;font-weight:800"><?= e($c['Temporada']) ?></td>
        </tr>
        <?php endif; ?>
        <tr>
          <td></td>
          <td style="font-weight:700;color:var(--white)">
            <?= $c['MatrizAnimalID']
              ? '<a href="animal.php?id='.e($c['MatrizAnimalID']).'" style="color:var(--white);text-decoration:none">'.e($c['NomeMatriz']).'</a>'
              : e($c['NomeMatriz'] ?: '—') ?>
          </td>
          <td><?= dataBR($c['DataCobertura']) ?></td>
          <td><span class="pill <?= $dgClass ?>"><?= $dgLabel ?></span></td>
          <td><?= dataBR($c['DataParto']) ?></td>
          <td><?= $c['SexoCria'] ? ($c['SexoCria']==='M'?'Macho':'Fêmea') : '—' ?></td>
          <td style="color:var(--muted)"><?= e($c['PelagemCria'] ?: '—') ?></td>
          <td style="color:var(--muted)"><?= e($c['GrauSangueCria'] ?: '—') ?></td>
          <td>
            <?php if ($c['FilhoAnimalID']): ?>
              <a href="animal.php?id=<?= e($c['FilhoAnimalID']) ?>" style="color:var(--lime);font-weight:700;text-decoration:none">
                <?= e($c['FilhoNome']) ?>
                <span style="color:var(--muted);font-weight:400"> · <?= $c['FilhoSexo']==='M'?'Macho':'Fêmea' ?> <?= $c['FilhoAno']?'('.$c['FilhoAno'].')':'' ?></span>
              </a>
            <?php elseif ($c['DataParto']): ?>
              <span style="color:var(--muted);font-style:italic;font-size:.8rem">não cadastrado</span>
            <?php else: ?>
              <span style="color:var(--muted)">—</span>
            <?php endif; ?>
          </td>
          <td style="color:var(--muted);font-size:.8rem"><?= e($c['NotaRodape'] ?: '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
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
<script>
function toggleApto() {
  const btn  = document.getElementById('btnApto');
  const icon = document.getElementById('aptoIcon');
  const atual = btn.dataset.apto === 'S';
  const novo  = atual ? '' : 'S';
  fetch('animal.php?id=<?= urlencode($id) ?>', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({acao:'apto', val:novo})
  }).then(r=>r.json()).then(d => {
    if (!d.ok) return;
    btn.dataset.apto = novo;
    if (novo === 'S') {
      btn.style.background='#1a3318'; btn.style.color='#8fd400';
      btn.style.border='1px solid #2e5522';
      icon.innerHTML='&#10003;';
      btn.title=btn.title.replace('marcar como','remover');
    } else {
      btn.style.background='transparent'; btn.style.color='var(--muted)';
      btn.style.border='1px solid rgba(255,255,255,.2)';
      icon.innerHTML='&#9675;';
      btn.title=btn.title.replace('remover','marcar como');
    }
  });
}
</script>

</body>
</html>
