<?php
require __DIR__ . '/db.php';

/* evita que o navegador exiba versao antiga em cache (ex.: pré-preenchimento da estação) */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

/* resolve a chave da sequência de numeração a partir de Especie/Categoria.
   Equino e Muar têm sequência única; Asinino é separado por categoria;
   Asinino - Compra Macho não recebe numeração (retorna null). */
function chaveNumeracao($especie, $categoria) {
    if ($especie === 'Equino') return 'Equino';
    if ($especie === 'Muar')   return 'Muar';
    if ($especie === 'Asinino' && $categoria && $categoria !== 'Compra Macho') {
        return 'Asinino:' . $categoria;
    }
    return null;
}

/* ── ação: exclusão ─────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'delete') {
    $id = trim($_POST['AnimalID'] ?? '');
    if ($id) {
        db()->prepare("DELETE FROM Dim_Animal WHERE AnimalID=?")->execute([$id]);
    }
    header('Location: index.php');
    exit;
}

/* ── ação: salvar (insert ou update) ────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'save') {
    $novo = empty(trim($_POST['AnimalID'] ?? ''));
    $id   = $novo
        ? 'AN-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8))
        : trim($_POST['AnimalID']);

    // Campos de texto
    $campos = ['Nome','Especie','Sexo','Nascimento','Registro','Numero',
               'Pai','AvoPaterno','Mae','AvoMaterno','MaeNumero',
               'Pelagem','Caracteristicas','LocalAtual','Situacao',
               'Procedencia','ProcedenciaMaterna','SugestaoVenda',
               'Classificacao','GrauSangue','Categoria',
               'Domador','DataDoma','ClassifDoma','LocalDoma',
               'DataMorte','CausaMorte','DataVenda','LocalVenda','ValorVenda','Status'];

    $dados = ['AnimalID' => $id];
    foreach ($campos as $c) {
        $dados[$c] = trim($_POST[$c] ?? '');
    }
    $dados['Vendido']      = !empty($_POST['Vendido'])      ? 'Sim' : '';
    $dados['AptoEstacao']  = !empty($_POST['AptoEstacao'])  ? 'S'   : '';

    // Campos de identidade/genealogia sempre em maiúsculo, seguindo o padrão do restante da base
    $camposMaiusculo = ['Nome','Registro','Numero','Pai','AvoPaterno','Mae','AvoMaterno',
                        'MaeNumero','Pelagem','GrauSangue','Procedencia','ProcedenciaMaterna'];
    foreach ($camposMaiusculo as $c) {
        $dados[$c] = mb_strtoupper($dados[$c], 'UTF-8');
    }

    // Deriva AnoNascimento e IdadeAnos / FaixaEtaria
    $nasc = $dados['Nascimento'];
    if ($nasc && preg_match('/^\d{4}/', $nasc, $m)) {
        $dados['AnoNascimento'] = (int)$m[0];
        $fim = $dados['DataMorte'] ?: date('Y-m-d');
        $anos = round((strtotime($fim) - strtotime($nasc)) / (365.25 * 86400), 1);
        $dados['IdadeAnos'] = max(0, $anos);
        $dados['FaixaEtaria'] = match(true) {
            $anos < 1  => '0-1 (Potro)',
            $anos < 3  => '1-3 (Jovem)',
            $anos < 8  => '3-8 (Adulto)',
            $anos < 15 => '8-15 (Maduro)',
            default    => '15+ (Idoso)',
        };
    }

    // Auto-espécie pela regra de cruzamento
    if (!empty($dados['Pai']) && !empty($dados['Mae'])) {
        function normEsp($s) {
            $s = strtoupper(trim(preg_replace('/\s*\(.*?\)/', '', $s)));
            $map = ['Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','É'=>'E','Ê'=>'E',
                    'Í'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ú'=>'U','Ç'=>'C',
                    'á'=>'A','à'=>'A','â'=>'A','ã'=>'A','é'=>'E','ê'=>'E',
                    'í'=>'I','ó'=>'O','ô'=>'O','õ'=>'O','ú'=>'U','ç'=>'C'];
            $s = strtr($s, $map);
            $pos = strpos($s, ' - ');
            return trim($pos !== false ? substr($s, 0, $pos) : $s);
        }
        $paiNome = normEsp($dados['Pai']);
        $maeNome = normEsp($dados['Mae']);
        $espPai  = val("SELECT Especie FROM Dim_Animal WHERE UPPER(Nome)=? LIMIT 1", [$paiNome]);
        $espMae  = val("SELECT Especie FROM Dim_Animal WHERE UPPER(Nome)=? LIMIT 1", [$maeNome]);
        if (in_array($espPai,['Equino','Asinino']) && in_array($espMae,['Equino','Asinino'])) {
            $dados['Especie'] = ($espPai==='Equino'&&$espMae==='Equino') ? 'Equino'
                              : ($espPai==='Asinino'&&$espMae==='Asinino' ? 'Asinino' : 'Muar');
        }
    }

    if ($novo) {
        $cols = implode(',', array_map(fn($k)=>"`$k`", array_keys($dados)));
        $phs  = implode(',', array_fill(0, count($dados), '?'));
        db()->prepare("INSERT INTO Dim_Animal ($cols) VALUES ($phs)")->execute(array_values($dados));
    } else {
        $sets = implode(',', array_map(fn($k)=>"`$k`=?", array_keys(array_filter($dados, fn($k)=>$k!=='AnimalID', ARRAY_FILTER_USE_KEY))));
        $vals = array_values(array_filter($dados, fn($k)=>$k!=='AnimalID', ARRAY_FILTER_USE_KEY));
        $vals[] = $id;
        db()->prepare("UPDATE Dim_Animal SET $sets WHERE AnimalID=?")->execute($vals);
    }

    // Avança a sequência de numeração da categoria, se o número usado for maior que o último registrado
    $chaveSeq = chaveNumeracao($dados['Especie'], $dados['Categoria']);
    if ($chaveSeq && ctype_digit($dados['Numero'])) {
        db()->prepare("UPDATE Dim_SequenciaNumeracao SET UltimoNumero=?, UltimoAnimal=? WHERE Chave=? AND UltimoNumero<?")
            ->execute([(int)$dados['Numero'], $dados['Nome'], $chaveSeq, (int)$dados['Numero']]);
    }

    // Deriva a temporada de um evento a partir da data (jul→jun): mês>=7 → AAAA/AAAA+1, senão (AAAA-1)/AAAA
    $tempEvento = function($d) {
        if (!$d || strlen($d) < 7) return '';
        $y = (int)substr($d,0,4); $mo = (int)substr($d,5,2);
        return $mo >= 7 ? $y.'/'.($y+1) : ($y-1).'/'.$y;
    };

    // Se Morto, registra ocorrência de Morte (timeline + bloqueio na carta da temporada da morte). Evita duplicar.
    if ($dados['Situacao'] === 'Morto') {
        $jaTem = val("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE AnimalID=? AND TipoOcorrencia IN ('Morte','Morte Produto','Morte Matriz')", [$id]);
        if (!$jaTem) {
            db()->prepare("INSERT INTO Fato_Ocorrencias (AnimalID,AnimalNome,Especie,Temporada,TipoOcorrencia,DataOcorrencia,Descricao,Origem) VALUES (?,?,?,?,'Morte',?,?,'Ficha do Animal')")
                ->execute([$id, $dados['Nome'], $dados['Especie'], $tempEvento($dados['DataMorte']), $dados['DataMorte'] ?: null, $dados['CausaMorte'] ?: 'Óbito registrado']);
        }
    }

    // Se Vendido, registra ocorrência de Venda (timeline + bloqueio na carta da temporada da venda). Evita duplicar.
    if ($dados['Situacao'] === 'Vendido') {
        $jaTem = val("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE AnimalID=? AND TipoOcorrencia='Venda'", [$id]);
        if (!$jaTem) {
            $descVenda = $dados['LocalVenda'] ?: 'Venda registrada';
            db()->prepare("INSERT INTO Fato_Ocorrencias (AnimalID,AnimalNome,Especie,Temporada,TipoOcorrencia,DataOcorrencia,Descricao,Origem) VALUES (?,?,?,?,'Venda',?,?,'Ficha do Animal')")
                ->execute([$id, $dados['Nome'], $dados['Especie'], $tempEvento($dados['DataVenda']), $dados['DataVenda'] ?: null, $descVenda]);
        }
    }

    header('Location: animal.php?id=' . urlencode($id));
    exit;
}

/* ── carrega dados para edição (GET) ────────────────────────────────── */
$id = trim($_GET['id'] ?? '');
$a  = $id ? (row("SELECT * FROM Dim_Animal WHERE AnimalID=?", [$id]) ?: []) : [];
$novo = empty($a);
/* pré-preenchimento via GET (usado pelo botão Lançar Nascimento da temporada) */
if ($novo) {
    if (!empty($_GET['pai']))        $a['Pai']        = strtoupper(trim($_GET['pai']));
    if (!empty($_GET['mae']))        $a['Mae']        = strtoupper(trim($_GET['mae']));
    if (!empty($_GET['nascimento'])) $a['Nascimento'] = trim($_GET['nascimento']);
    if (!empty($_GET['especie']))    $a['Especie']    = trim($_GET['especie']);
    if (!empty($_GET['sexo']))       $a['Sexo']       = trim($_GET['sexo']);
    if (!empty($_GET['pelagem']))    $a['Pelagem']    = trim($_GET['pelagem']);
    if (!empty($_GET['grausangue'])) $a['GrauSangue'] = trim($_GET['grausangue']);

    /* avô paterno/materno e nº da mãe, buscados nas fichas dos pais já cadastrados */
    if (!empty($a['Mae'])) {
        $mMae = !empty($_GET['maeid'])
            ? row("SELECT Pai, Numero FROM Dim_Animal WHERE AnimalID=?", [$_GET['maeid']])
            : row("SELECT Pai, Numero FROM Dim_Animal WHERE Nome=? ORDER BY rowid LIMIT 1", [$a['Mae']]);
        if ($mMae) {
            if (!empty($mMae['Pai']))    $a['AvoMaterno'] = $mMae['Pai'];
            if (!empty($mMae['Numero'])) $a['MaeNumero']  = $mMae['Numero'];
        }
    }
    if (!empty($a['Pai'])) {
        $mPai = row("SELECT Pai FROM Dim_Animal WHERE Nome=? ORDER BY rowid LIMIT 1", [$a['Pai']]);
        if (!empty($mPai['Pai'])) $a['AvoPaterno'] = $mPai['Pai'];
    }
}
$titulo = $novo ? 'Novo Animal' : 'Editar — ' . htmlspecialchars($a['Nome'] ?? '', ENT_QUOTES);

/* sequências de numeração por Especie/Categoria, para sugerir o próximo número no formulário */
$sequencias = rows("SELECT * FROM Dim_SequenciaNumeracao");

function fld($a, $key) { return htmlspecialchars($a[$key] ?? '', ENT_QUOTES); }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $titulo ?> — Maragogipe</title>
<link rel="stylesheet" href="style.css">
</head>
<body>

<header>
  <div class="monogram">M</div>
  <div class="wrap">
    <div class="brand">
      <img src="logo.png" alt="Agropecuária Maragogipe" class="brand-logo">
      <div style="margin-left:auto;"><div class="sub" style="text-align:right;"><?= $novo ? 'Cadastrar Animal' : 'Editar Animal' ?></div></div>
    </div>
  </div>
</header>

<div class="wrap" style="padding-top:26px; padding-bottom:60px;">
  <a class="back" href="index.php">&#8962; Início</a>
  <a class="back" href="<?= $novo ? 'index.php' : 'animal.php?id='.urlencode($id) ?>">&larr; Voltar</a>

  <form method="post" action="animal_form.php" id="frmAnimal">
    <input type="hidden" name="_action" value="save">
    <input type="hidden" name="AnimalID" value="<?= fld($a,'AnimalID') ?>">

    <!-- ── IDENTIDADE ──────────────────────────────────────────────── -->
    <div class="section-title">Identidade</div>
    <div class="form-grid">

      <div class="form-group span2">
        <label>Nome *</label>
        <input type="text" name="Nome" value="<?= fld($a,'Nome') ?>" required placeholder="Nome completo do animal" style="text-transform:uppercase">
      </div>

      <div class="form-group">
        <label>Espécie</label>
        <select name="Especie" id="fldEspecie">
          <?php foreach(['Equino','Asinino','Muar'] as $op): ?>
          <option value="<?= $op ?>" <?= ($a['Especie']??'')===$op?'selected':'' ?>><?= $op ?></option>
          <?php endforeach; ?>
        </select>
        <span class="form-hint">Será recalculada automaticamente se os pais estiverem cadastrados</span>
      </div>

      <div class="form-group">
        <label>Sexo</label>
        <select name="Sexo" id="fldSexo">
          <option value="">—</option>
          <option value="M" <?= ($a['Sexo']??'')==='M'?'selected':'' ?>>Macho</option>
          <option value="F" <?= ($a['Sexo']??'')==='F'?'selected':'' ?>>Fêmea</option>
        </select>
      </div>

      <div class="form-group">
        <label>Categoria</label>
        <select name="Categoria" id="fldCategoria">
          <option value="">—</option>
          <option value="Recria Fêmea" <?= ($a['Categoria']??'')==='Recria Fêmea'?'selected':'' ?>>Recria Fêmea (nascida na fazenda)</option>
          <option value="Recria Macho" <?= ($a['Categoria']??'')==='Recria Macho'?'selected':'' ?>>Recria Macho (nascido na fazenda)</option>
          <option value="Compra Fêmea" <?= ($a['Categoria']??'')==='Compra Fêmea'?'selected':'' ?>>Compra Fêmea (comprada)</option>
          <option value="Compra Macho" <?= ($a['Categoria']??'')==='Compra Macho'?'selected':'' ?>>Compra Macho (comprado)</option>
        </select>
        <span class="form-hint">Usada para sugerir o próximo número da sequência (Asinino)</span>
      </div>

      <div class="form-group">
        <label>Apto para Estação</label>
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-top:6px">
          <input type="checkbox" name="AptoEstacao" value="S" <?= ($a['AptoEstacao']??'')==='S'?'checked':'' ?> style="width:16px;height:16px;accent-color:#8fd400">
          <span style="font-size:.85rem;color:var(--white)">
            <?php if(($a['Sexo']??'')==='M'): ?>Usar como Reprodutor<?php elseif(($a['Sexo']??'')==='F'): ?>Usar como Matriz<?php else: ?>Incluir nas Estações<?php endif; ?>
          </span>
        </label>
        <span class="form-hint">Somente animais marcados aparecem para seleção nas estações</span>
      </div>

      <div class="form-group">
        <label>Nascimento</label>
        <input type="date" name="Nascimento" value="<?= fld($a,'Nascimento') ?>">
      </div>

      <div class="form-group">
        <label>Situação</label>
        <select name="Situacao">
          <?php foreach(['Ativo/Plantel','Inativo','Vendido','Morto'] as $op): ?>
          <option value="<?= $op ?>" <?= ($a['Situacao']??'')===$op?'selected':'' ?>><?= $op ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Registro</label>
        <input type="text" name="Registro" value="<?= fld($a,'Registro') ?>" placeholder="Nº de registro">
      </div>

      <div class="form-group">
        <label>Número</label>
        <input type="text" name="Numero" id="fldNumero" value="<?= fld($a,'Numero') ?>" placeholder="Número interno">
        <div id="numSeqInfo" style="display:none;margin-top:6px;font-size:.78rem;color:var(--muted);align-items:center;gap:8px;flex-wrap:wrap">
          <span id="numSeqTxt"></span>
          <button type="button" id="numSeqBtn" class="btn-secondary" style="padding:3px 10px;font-size:.76rem"></button>
        </div>
      </div>

      <div class="form-group">
        <label>Local Atual</label>
        <input type="text" name="LocalAtual" value="<?= fld($a,'LocalAtual') ?>" placeholder="Pasto, baia, fazenda…">
      </div>

      <div class="form-group">
        <label>Pelagem</label>
        <input type="text" name="Pelagem" value="<?= fld($a,'Pelagem') ?>" placeholder="Ex: Ruão, Alazão, Tordilho…">
      </div>

      <div class="form-group">
        <label>Grau de Sangue</label>
        <input type="text" name="GrauSangue" value="<?= fld($a,'GrauSangue') ?>" placeholder="Ex: PC, PS, 1/2, 3/4…">
      </div>

      <div class="form-group">
        <label>Classificação do Animal</label>
        <select name="Classificacao">
          <?php foreach(['' => '—', 'OT' => 'OT — Ótimo', 'MB' => 'MB — Muito Bom', 'B+' => 'B+ — Bom+', 'B' => 'B — Bom', 'B-' => 'B- — Bom-', 'R' => 'R — Regular', 'F' => 'F — Fraco'] as $val => $label): ?>
          <option value="<?= $val ?>" <?= ($a['Classificacao']??'')===$val?'selected':'' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group span2">
        <label>Características</label>
        <textarea name="Caracteristicas" rows="2" placeholder="Marcas, sinais distintos…"><?= fld($a,'Caracteristicas') ?></textarea>
      </div>

      <div class="form-group">
        <label>Procedência</label>
        <input type="text" name="Procedencia" value="<?= fld($a,'Procedencia') ?>">
      </div>

      <div class="form-group">
        <label>Sugestão de Venda</label>
        <input type="text" name="SugestaoVenda" value="<?= fld($a,'SugestaoVenda') ?>" placeholder="Ex: R$ 15.000">
      </div>

    </div>

    <!-- ── GENEALOGIA ──────────────────────────────────────────────── -->
    <div class="section-title">Genealogia</div>
    <div class="form-grid">

      <div class="form-group">
        <label>Pai</label>
        <input type="text" name="Pai" value="<?= fld($a,'Pai') ?>" placeholder="Nome do pai" style="text-transform:uppercase" class="autocomplete-animal">
      </div>

      <div class="form-group">
        <label>Avô Paterno</label>
        <input type="text" name="AvoPaterno" value="<?= fld($a,'AvoPaterno') ?>" placeholder="Nome do avô paterno" style="text-transform:uppercase">
      </div>

      <div class="form-group">
        <label>Mãe</label>
        <input type="text" name="Mae" value="<?= fld($a,'Mae') ?>" placeholder="Nome da mãe" style="text-transform:uppercase" class="autocomplete-animal">
      </div>

      <div class="form-group">
        <label>Avô Materno</label>
        <input type="text" name="AvoMaterno" value="<?= fld($a,'AvoMaterno') ?>" placeholder="Nome do avô materno" style="text-transform:uppercase">
      </div>

      <div class="form-group">
        <label>Nº da Mãe</label>
        <input type="text" name="MaeNumero" value="<?= fld($a,'MaeNumero') ?>">
      </div>

      <div class="form-group">
        <label>Procedência Materna</label>
        <input type="text" name="ProcedenciaMaterna" value="<?= fld($a,'ProcedenciaMaterna') ?>">
      </div>

    </div>

    <!-- ── DOMA ────────────────────────────────────────────────────── -->
    <div class="section-title">Doma e Manejo</div>
    <div class="form-grid">

      <div class="form-group">
        <label>Domador</label>
        <input type="text" name="Domador" value="<?= fld($a,'Domador') ?>">
      </div>

      <div class="form-group">
        <label>Data da Doma</label>
        <input type="date" name="DataDoma" value="<?= fld($a,'DataDoma') ?>">
      </div>

      <div class="form-group">
        <label>Classificação da Doma</label>
        <input type="text" name="ClassifDoma" value="<?= fld($a,'ClassifDoma') ?>" placeholder="Ex: Boa, Muito Boa, Regular…">
      </div>

      <div class="form-group">
        <label>Local da Doma</label>
        <input type="text" name="LocalDoma" value="<?= fld($a,'LocalDoma') ?>">
      </div>

    </div>

    <!-- ── VENDA ───────────────────────────────────────────────────── -->
    <div class="section-title">Venda</div>
    <div class="form-grid">

      <div class="form-group">
        <label class="check-label">
          <input type="checkbox" name="Vendido" value="1" <?= !empty($a['Vendido'])&&$a['Vendido']==='Sim'?'checked':'' ?>>
          <span>Animal vendido</span>
        </label>
      </div>

      <div class="form-group">
        <label>Data da Venda</label>
        <input type="date" name="DataVenda" value="<?= fld($a,'DataVenda') ?>">
      </div>

      <div class="form-group">
        <label>Local / Destino da Venda</label>
        <input type="text" name="LocalVenda" value="<?= fld($a,'LocalVenda') ?>">
      </div>

      <div class="form-group">
        <label>Valor da Venda (R$)</label>
        <input type="text" inputmode="decimal" name="ValorVenda" value="<?= fld($a,'ValorVenda') ?>" placeholder="Ex: 15000">
      </div>

    </div>

    <!-- ── ÓBITO ───────────────────────────────────────────────────── -->
    <div class="section-title">Óbito</div>
    <div class="form-grid">

      <div class="form-group">
        <label>Data do Óbito</label>
        <input type="date" name="DataMorte" value="<?= fld($a,'DataMorte') ?>">
      </div>

      <div class="form-group">
        <label>Causa da Morte</label>
        <input type="text" name="CausaMorte" value="<?= fld($a,'CausaMorte') ?>" placeholder="Causa, diagnóstico…">
      </div>

    </div>

    <!-- ── AÇÕES ───────────────────────────────────────────────────── -->
    <div class="form-actions">
      <button type="submit" class="btn-primary">
        <?= $novo ? '＋ Cadastrar Animal' : '✔ Salvar Alterações' ?>
      </button>
      <a href="<?= $novo ? 'index.php' : 'animal.php?id='.urlencode($id) ?>" class="btn-secondary">Cancelar</a>
    </div>

  </form>

  <!-- ── EXCLUSÃO (só para edição) ──────────────────────────────── -->
  <?php if (!$novo): ?>
  <div style="margin-top:60px; border-top:1px solid var(--line); padding-top:30px;">
    <div class="section-title" style="color:var(--red)">Zona de Perigo</div>
    <div class="panel" style="border-color:rgba(232,90,90,.3);">
      <p style="color:var(--muted); font-size:14px; margin-bottom:16px;">
        A exclusão é permanente e remove o animal do banco de dados. Registros de reprodução e ocorrências
        vinculados a este animal <strong>não</strong> são removidos automaticamente.
      </p>
      <button class="btn-danger" onclick="confirmarExclusao()">Excluir este animal</button>
    </div>
  </div>

  <form id="frmDelete" method="post" action="animal_form.php" style="display:none">
    <input type="hidden" name="_action" value="delete">
    <input type="hidden" name="AnimalID" value="<?= fld($a,'AnimalID') ?>">
  </form>
  <script>
  function confirmarExclusao() {
    if (confirm('Excluir <?= addslashes($a['Nome'] ?? '') ?>? Esta ação não pode ser desfeita.')) {
      document.getElementById('frmDelete').submit();
    }
  }
  </script>
  <?php endif; ?>

</div>

<footer>Agropecuária Maragogipe &middot; <span class="g">1973</span> &middot; Itaquiraí / MS</footer>

<script>
// Sugestão de próximo número por Espécie/Categoria (Equino e Muar: sequência única; Asinino: por categoria)
(function(){
  var SEQ = <?= json_encode($sequencias) ?>;
  var selEspecie   = document.getElementById('fldEspecie');
  var selCategoria = document.getElementById('fldCategoria');
  var inpNumero    = document.getElementById('fldNumero');
  var box          = document.getElementById('numSeqInfo');
  var txt          = document.getElementById('numSeqTxt');
  var btn          = document.getElementById('numSeqBtn');
  if (!selEspecie || !inpNumero) return;

  function chave() {
    var esp = selEspecie.value, cat = selCategoria.value;
    if (esp === 'Equino') return 'Equino';
    if (esp === 'Muar')   return 'Muar';
    if (esp === 'Asinino') {
      if (!cat) return null;
      if (cat === 'Compra Macho') return 'SEM_NUMERACAO';
      return 'Asinino:' + cat;
    }
    return null;
  }

  function atualizar() {
    var k = chave();
    if (!k) { box.style.display = 'none'; return; }
    if (k === 'SEM_NUMERACAO') {
      box.style.display = 'flex';
      txt.textContent = 'Esta categoria não recebe numeração interna.';
      btn.style.display = 'none';
      return;
    }
    var s = SEQ.find(function(x){ return x.Chave === k; });
    if (!s) { box.style.display = 'none'; return; }
    box.style.display = 'flex';
    btn.style.display = '';
    txt.textContent = 'Último Nº usado: ' + s.UltimoNumero + (s.UltimoAnimal ? ' (' + s.UltimoAnimal + ')' : '');
    var proximo = parseInt(s.UltimoNumero, 10) + 1;
    btn.textContent = 'Usar próximo (' + proximo + ')';
    btn.onclick = function(){ inpNumero.value = proximo; };
  }

  selEspecie.addEventListener('change', atualizar);
  if (selCategoria) selCategoria.addEventListener('change', atualizar);
  atualizar();
})();

// Enter pula para o próximo campo — nunca submete o formulário
(function(){
  var form = document.getElementById('frmAnimal');
  if (!form) return;
  form.addEventListener('keydown', function(e){
    if (e.key !== 'Enter') return;
    var tag = e.target.tagName;
    // textarea: Enter normal (quebra linha)
    if (tag === 'TEXTAREA') return;
    // botão submit: deixa submeter normalmente
    if (tag === 'BUTTON' && e.target.type === 'submit') return;
    e.preventDefault();
    // coleta todos os campos focalizáveis do formulário, na ordem do DOM
    var focusable = Array.from(form.querySelectorAll(
      'input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button[type=submit]'
    ));
    var idx = focusable.indexOf(e.target);
    if (idx >= 0 && idx < focusable.length - 1) {
      focusable[idx + 1].focus();
    }
  });
})();

// Autocomplete para Pai (preenche AvoPaterno com o Pai do pai selecionado)
// Autocomplete para Mãe (preenche AvoMaterno com o Pai da mãe selecionada e MaeNumero com Numero)
(function(){
  var configs = [
    {
      inpName: 'Pai',
      onSelect: function(d){
        // Avô Paterno = Pai do pai
        if (d.pai) setField('AvoPaterno', d.pai);
      }
    },
    {
      inpName: 'Mae',
      onSelect: function(d){
        // Avô Materno = Pai da mãe
        if (d.pai) setField('AvoMaterno', d.pai);
      }
    }
  ];

  function setField(name, value) {
    var el = document.querySelector('[name="'+name+'"]');
    if (el && !el.value.trim()) el.value = value.toUpperCase();
  }

  configs.forEach(function(cfg){
    var inp = document.querySelector('[name="'+cfg.inpName+'"]');
    if (!inp) return;

    var box = document.createElement('div');
    box.className = 'ac-box';
    inp.parentNode.style.position = 'relative';
    inp.parentNode.appendChild(box);

    var timer;
    inp.addEventListener('input', function(){
      clearTimeout(timer);
      var q = inp.value.trim();
      if (q.length < 2) { box.innerHTML = ''; box.style.display = 'none'; return; }
      timer = setTimeout(function(){
        fetch('animal_ac.php?q=' + encodeURIComponent(q))
          .then(function(r){ return r.json(); })
          .then(function(data){
            if (!data.length) { box.style.display = 'none'; return; }
            box.innerHTML = data.map(function(d){
              var sub = d.pai ? ' · avô: '+d.pai : '';
              return '<div class="ac-item" data-nome="'+escH(d.nome)+'" data-pai="'+escH(d.pai||'')+'" data-mae="'+escH(d.mae||'')+'">'
                + escH(d.nome) + ' <span>' + escH(d.especie) + (sub ? '<em style="opacity:.6;font-style:normal">'+escH(sub)+'</em>' : '') + '</span></div>';
            }).join('');
            box.style.display = 'block';
            box.querySelectorAll('.ac-item').forEach(function(item){
              item.addEventListener('mousedown', function(e){
                e.preventDefault();
                inp.value = item.dataset.nome;
                box.style.display = 'none';
                cfg.onSelect({
                  nome: item.dataset.nome,
                  pai:  item.dataset.pai,
                  mae:  item.dataset.mae
                });
              });
            });
          });
      }, 250);
    });
    inp.addEventListener('blur', function(){ setTimeout(function(){ box.style.display='none'; }, 150); });
  });

  function escH(s){ return (s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
})();
</script>
</body>
</html>
