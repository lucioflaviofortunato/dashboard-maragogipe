<?php
require __DIR__ . '/db.php';
$pdo = new PDO('sqlite:maragogipe.db');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/* evita que o navegador exiba versao antiga em cache */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$id = intval($_GET['id'] ?? 0);
if (!$id) { header('Location: temporada_nova.php'); exit; }
$est = $pdo->query("SELECT * FROM Dim_Temporada WHERE TemporadaID=$id")->fetch(PDO::FETCH_ASSOC);
if (!$est) { header('Location: temporada_nova.php'); exit; }

$aberta = ($est['Fechada'] ?? '') !== 'S';   /* true = pode editar */

$msg = ''; $msgType = '';

/* ── AJAX: atualizar celula ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'upd') {
    if (!$aberta) { header('Content-Type: application/json'); echo '{"ok":false}'; exit; }
    $mid  = $_POST['mid']     ?? '';
    $rep  = $_POST['rep']     ?? '';
    $col  = $_POST['col']     ?? '';
    $val  = trim($_POST['val'] ?? '');
    $ok   = ['DataCobertura','DiagnosticoGestacao','DataParto','SexoCria','PelagemCria',
             'GestacaoDias','PrevParto','NotaRodape','Reprodutor'];
    if ($mid && $rep && in_array($col, $ok)) {
        if (in_array($col, ['DataCobertura','DataParto','PrevParto'])
            && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $val, $m)) {
            $val = "$m[3]-$m[2]-$m[1]";
        }
        if ($col === 'DiagnosticoGestacao') {
            $res = ['P'=>'Prenhe','V'=>'Vazia','ND'=>'Nao diagnosticado',
                    'A'=>'Aborto','N'=>'Natimorto'][$val] ?? 'Nao diagnosticado';
            $pdo->prepare("UPDATE Fato_Reproducao SET DiagnosticoGestacao=?,Resultado=? WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
                ->execute([$val, $res, $mid, $est['Temporada'], $rep]);
            /* registra ocorrencia para Aborto / Natimorto */
            if (in_array($val, ['A','N'])) {
                $tipo = $val === 'A' ? 'Aborto' : 'Natimorto';
                $row  = $pdo->prepare("SELECT Nome FROM Dim_Animal WHERE AnimalID=?");
                $row->execute([$mid]); $an = $row->fetchColumn();
                $rowR = $pdo->prepare("SELECT DataCobertura FROM Fato_Reproducao WHERE MatrizID=? AND Temporada=? AND Reprodutor=?");
                $rowR->execute([$mid, $est['Temporada'], $rep]); $dataCob = $rowR->fetchColumn() ?: date('Y-m-d');
                $desc = ($val==='A'?'Abortou':'Natimorto').($dataCob?' — cobertura em '.br($dataCob):'');
                $ex   = $pdo->prepare("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE AnimalID=? AND Temporada=? AND TipoOcorrencia=?");
                $ex->execute([$mid, $est['Temporada'], $tipo]);
                if (!$ex->fetchColumn()) {
                    $pdo->prepare("INSERT INTO Fato_Ocorrencias (AnimalID,AnimalNome,Especie,Temporada,TipoOcorrencia,DataOcorrencia,Descricao,Origem)
                        VALUES (?,?,?,?,?,?,?,'Nota temporada')")
                        ->execute([$mid, $an, $est['Especie'], $est['Temporada'], $tipo, $dataCob, $desc]);
                }
            }
        } elseif ($col === 'Reprodutor') {
            /* troca reprodutor: UPDATE + DataCobertura limpa PrevParto */
            $novoRep = $val;
            $pdo->prepare("UPDATE Fato_Reproducao SET Reprodutor=? WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
                ->execute([$novoRep, $mid, $est['Temporada'], $rep]);
        } else {
            $pdo->prepare("UPDATE Fato_Reproducao SET $col=? WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
                ->execute([$val, $mid, $est['Temporada'], $rep]);
        }
    }
    header('Content-Type: application/json'); echo '{"ok":true}'; exit;
}

/* ── POST: adicionar linha ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'add') {
    if (!$aberta) { $msg = 'Esta estação está fechada e não permite alterações.'; $msgType = 'erro'; }
    $mid = trim($_POST['matriz_id']      ?? '');
    $rep = trim($_POST['reprodutor']     ?? '');
    $cob = trim($_POST['data_cobertura'] ?? '');
    $dg  = trim($_POST['dg']             ?? 'ND');

    if (!$mid || !$rep) { $msg = 'Selecione a matriz e informe o reprodutor.'; $msgType = 'erro'; }
    else {
        if ($cob && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $cob, $m)) $cob = "$m[3]-$m[2]-$m[1]";
        $prev = '';
        if ($cob) {
            $dias = ['Equino'=>340,'Asinino'=>365,'Muar'=>350][$est['Especie']] ?? 340;
            $prev = date('Y-m-d', strtotime($cob." +{$dias} days"));
        }
        $res = ['P'=>'Prenhe','V'=>'Vazia','ND'=>'Nao diagnosticado'][$dg] ?? 'Nao diagnosticado';
        $a = $pdo->query("SELECT Nome,Numero,Registro,Pelagem FROM Dim_Animal WHERE AnimalID=".$pdo->quote($mid))->fetch(PDO::FETCH_ASSOC);
        if ($a) {
            $dup = $pdo->prepare("SELECT COUNT(*) FROM Fato_Reproducao WHERE MatrizID=? AND Temporada=? AND Reprodutor=?");
            $dup->execute([$mid, $est['Temporada'], $rep]);
            if ($dup->fetchColumn()) { $msg = 'Esta matriz ja esta cadastrada com este reprodutor.'; $msgType = 'erro'; }
            else {
                $pdo->prepare("INSERT INTO Fato_Reproducao (MatrizID,Especie,Temporada,MatrizNome,MatrizNumero,MatrizRegistro,DataCobertura,Reprodutor,DiagnosticoGestacao,PrevParto,Resultado,PelagemMatriz) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$mid,$est['Especie'],$est['Temporada'],$a['Nome'],$a['Numero'],$a['Registro'],$cob?:null,$rep,$dg,$prev?:null,$res,$a['Pelagem']]);
                $msg = $a['Nome'].' adicionada.'; $msgType = 'ok';
            }
        }
    }
}

/* ── AJAX: lançar ocorrência ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'ocorrencia') {
    if (!$aberta) { header('Content-Type: application/json'); echo '{"ok":false,"msg":"Estacao fechada"}'; exit; }
    $mid  = trim($_POST['mid']  ?? '');
    $tipo = trim($_POST['tipo'] ?? '');
    $data = trim($_POST['data'] ?? '');
    $desc = trim($_POST['desc'] ?? '');
    if ($mid && $tipo) {
        if ($data && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $data, $m)) $data = "$m[3]-$m[2]-$m[1]";
        $rowA = $pdo->prepare("SELECT Nome,Especie FROM Dim_Animal WHERE AnimalID=?");
        $rowA->execute([$mid]); $an = $rowA->fetch(PDO::FETCH_ASSOC);
        $pdo->prepare("INSERT INTO Fato_Ocorrencias (AnimalID,AnimalNome,Especie,Temporada,TipoOcorrencia,DataOcorrencia,Descricao,Origem)
            VALUES (?,?,?,?,?,?,?,'Carta de Monta')")
            ->execute([$mid, $an['Nome'] ?? '', $est['Especie'], $est['Temporada'], $tipo, $data ?: null, $desc]);
        if ($tipo === 'Morte') {
            $pdo->prepare("UPDATE Dim_Animal SET Situacao='Morto', DataMorte=?, CausaMorte=? WHERE AnimalID=?")
                ->execute([$data ?: null, $desc, $mid]);
        }
        header('Content-Type: application/json'); echo '{"ok":true}'; exit;
    }
    header('Content-Type: application/json'); echo '{"ok":false}'; exit;
}

/* ── POST: remover linha ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'del') {
    if (!$aberta) { $msg = 'Esta estação está fechada e não permite alterações.'; $msgType = 'erro'; }
    $mid = trim($_POST['mid'] ?? ''); $rep = trim($_POST['rep'] ?? '');
    if ($mid && $rep) {
        $pdo->prepare("DELETE FROM Fato_Reproducao WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
            ->execute([$mid,$est['Temporada'],$rep]);
        $msg = 'Linha removida.'; $msgType = 'ok';
    }
}

/* ── dados ── */
$linhas = $pdo->prepare("SELECT r.*,a.AnimalID aid FROM Fato_Reproducao r LEFT JOIN Dim_Animal a ON a.AnimalID=r.MatrizID WHERE r.Temporada=? AND r.Especie=? ORDER BY r.Reprodutor,r.MatrizNome");
$linhas->execute([$est['Temporada'],$est['Especie']]);
$linhas = $linhas->fetchAll(PDO::FETCH_ASSOC);

$ids_ja = array_column($linhas,'MatrizID');
$ph = $ids_ja ? implode(',',array_fill(0,count($ids_ja),'?')) : "'__x__'";
$stF = $pdo->prepare("SELECT AnimalID,Nome,Numero FROM Dim_Animal WHERE Sexo='F' AND Especie=? AND Situacao='Ativo/Plantel' AND AptoEstacao='S'".($ids_ja?" AND AnimalID NOT IN ($ph)":'')." ORDER BY Nome");
$stF->execute(array_merge([$est['Especie']],$ids_ja));
$femeas = $stF->fetchAll(PDO::FETCH_ASSOC);

$repList = $pdo->query("SELECT Nome,Especie FROM Dim_Animal WHERE Sexo='M' AND Situacao='Ativo/Plantel' AND AptoEstacao='S' ORDER BY Especie,Nome")->fetchAll(PDO::FETCH_ASSOC);

$total  = count($linhas);
$pren   = count(array_filter($linhas, fn($r) => $r['DiagnosticoGestacao']==='P'));
$partos = count(array_filter($linhas, fn($r) => !empty($r['DataParto'])));
$taxa   = $total > 0 ? round(100*$pren/$total,1) : 0;

$copiadas = intval($_GET['copiadas'] ?? 0);
if ($copiadas > 0) { $msg = "$copiadas matrizes copiadas com sucesso."; $msgType = 'ok'; }

/* matrizes bloqueadas = animal já marcado como Morto em Dim_Animal */
$stMortas = $pdo->prepare("
    SELECT DISTINCT r.MatrizID, a.DataMorte
    FROM Fato_Reproducao r
    JOIN Dim_Animal a ON a.AnimalID = r.MatrizID
    WHERE r.Temporada = ? AND r.Especie = ? AND a.Situacao = 'Morto'
");
$stMortas->execute([$est['Temporada'], $est['Especie']]);
$mortasSet = [];
foreach ($stMortas->fetchAll(PDO::FETCH_ASSOC) as $mm) {
    $dm = $mm['DataMorte']; $tempMorte = '';
    if ($dm && strlen($dm) >= 7) {
        $y = (int)substr($dm,0,4); $mo = (int)substr($dm,5,2);
        $tempMorte = $mo >= 7 ? $y.'/'.($y+1) : ($y-1).'/'.$y;
    }
    if ($tempMorte === '' || strcmp($est['Temporada'], $tempMorte) >= 0) {
        $mortasSet[$mm['MatrizID']] = true;
    }
}

function br($d) { if(!$d||strlen($d)<10)return''; [$y,$m,$dia]=explode('-',substr($d,0,10)); return "$dia/$m/$y"; }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($est['Temporada']) ?> - <?= e($est['Especie']) ?></title>
<link rel="stylesheet" href="style.css">
<style>
.chips { display:inline-flex;align-items:center;padding:3px 10px;border-radius:20px;
  font-size:.68rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase; }
.chips.Equino  { background:#1a3a5c;color:#63b3ed;border:1px solid #2a5080; }
.chips.Asinino { background:#3d2e0a;color:#e8b54a;border:1px solid #6b4e12; }
.chips.Muar    { background:#1a3318;color:#8fd400;border:1px solid #2e5522; }

/* stats */
.stats { display:flex;gap:14px;margin:18px 0;flex-wrap:wrap; }
.stat { background:var(--navy-card);border:1px solid var(--line);border-radius:10px;padding:13px 20px;text-align:center;min-width:90px; }
.stat .sv { font-size:1.6rem;font-weight:900;color:var(--white);line-height:1; }
.stat .sk { font-size:.63rem;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin-top:3px; }
.stat.hl .sv { color:var(--lime); }

/* add row */
.add-card { background:var(--navy-card);border:1px solid var(--line);border-radius:10px;padding:15px 18px;margin-bottom:18px; }
.add-card h3 { margin:0 0 12px;font-size:.7rem;text-transform:uppercase;letter-spacing:.09em;color:var(--amber); }
.add-row { display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end; }
.af { display:flex;flex-direction:column;gap:4px; }
.af label { font-size:.66rem;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);font-weight:700; }
.af input,.af select { background:var(--navy-deep);border:1px solid var(--line);border-radius:7px;
  color:var(--white);padding:8px 11px;font-size:.86rem;box-sizing:border-box; }
.af input:focus,.af select:focus { border-color:var(--amber);outline:none; }
.af-nome { flex:2;min-width:180px; }
.af-rep  { flex:2;min-width:180px; }
.af-cob  { width:125px; }
.af-dg   { width:115px; }
.btn-add { background:var(--amber);color:#000;border:none;border-radius:7px;
  padding:8px 18px;font-weight:800;font-size:.86rem;cursor:pointer;white-space:nowrap;align-self:flex-end; }
.btn-add:hover { opacity:.88; }

/* autocomplete */
.ac-w { position:relative; }
.ac-d { position:absolute;top:100%;left:0;right:0;background:var(--navy-card-2);
  border:1px solid var(--amber);border-top:none;border-radius:0 0 8px 8px;
  z-index:400;max-height:200px;overflow-y:auto;display:none; }
.ac-d div { padding:8px 12px;cursor:pointer;font-size:.84rem;display:flex;align-items:center;gap:8px; }
.ac-d div:hover { background:rgba(232,181,74,.12);color:var(--amber); }
.ac-num { font-size:.7rem;color:var(--muted); }

/* tabela */
.tbl-wrap { overflow-x:auto;border-radius:10px;border:1px solid var(--line); }
table.t { width:100%;border-collapse:collapse;font-size:.83rem; }
table.t th { padding:9px 11px;text-align:left;font-size:.63rem;text-transform:uppercase;
  letter-spacing:.07em;color:var(--muted);border-bottom:1px solid var(--line);
  background:var(--navy-card);white-space:nowrap; }
table.t td { padding:8px 11px;border-bottom:1px solid rgba(29,48,87,.5);vertical-align:middle; }
table.t tr:last-child td { border-bottom:none; }
table.t tr:hover td { background:rgba(255,255,255,.016); }
.td-a { color:var(--white);text-decoration:none;font-weight:700; }
.td-a:hover { color:var(--amber); }

/* DG select */
.dg { background:var(--navy-deep);border:1px solid var(--line);border-radius:5px;
  color:var(--white);padding:4px 7px;font-size:.78rem;font-weight:700;cursor:pointer;width:100%; }
.dg:focus { border-color:var(--amber);outline:none; }
.dg.P { color:var(--lime);border-color:rgba(143,212,0,.4);background:rgba(143,212,0,.07); }
.dg.V { color:var(--red);border-color:rgba(232,90,90,.4);background:rgba(232,90,90,.07); }
.dg.A { color:#f97316;border-color:rgba(249,115,22,.4);background:rgba(249,115,22,.07); }
.dg.N,.dg.ND { color:var(--muted); }

.sel-s { background:var(--navy-deep);border:1px solid var(--line);border-radius:5px;
  color:var(--white);padding:4px 7px;font-size:.8rem; }
.sel-s:focus { border-color:var(--amber);outline:none; }

/* editavel */
.ed { display:inline-block;min-width:16px;border-radius:4px;padding:2px 5px;cursor:text; }
.ed:hover { background:rgba(255,255,255,.07); }
.ed:focus { background:rgba(232,181,74,.1);border:1px solid var(--amber);outline:none;border-radius:4px; }
.ed.ok { background:rgba(143,212,0,.14)!important; }

/* reprodutor inline edit */
.rep-cell { position:relative;display:flex;align-items:center;gap:5px; }
.rep-txt { font-size:.82rem;cursor:pointer;border-radius:4px;padding:2px 4px; }
.rep-txt:hover { background:rgba(255,255,255,.07); }
.rep-inp { display:none;background:var(--navy-deep);border:1px solid var(--amber);border-radius:5px;
  color:var(--white);padding:4px 8px;font-size:.82rem;width:160px; }
.rep-inp:focus { outline:none; }
.rep-drop { position:absolute;top:100%;left:0;background:var(--navy-card-2);
  border:1px solid var(--amber);border-top:none;border-radius:0 0 8px 8px;
  z-index:500;max-height:180px;overflow-y:auto;display:none;min-width:200px; }
.rep-drop div { padding:7px 11px;cursor:pointer;font-size:.82rem;display:flex;align-items:center;gap:7px; }
.rep-drop div:hover { background:rgba(232,181,74,.12);color:var(--amber); }

/* botao nascimento */
.btn-nasc { display:inline-flex;align-items:center;justify-content:center;
  width:20px;height:20px;border-radius:4px;background:#1a3318;
  border:1px solid #2e5522;cursor:pointer;
  text-decoration:none;position:relative;transition:background .15s;flex-shrink:0; }
.btn-nasc:hover { background:rgba(143,212,0,.3);border-color:var(--lime); }
.btn-nasc::after { content:'';display:block;width:9px;height:9px;border-radius:2px;background:#8fd400; }
.btn-nasc .tooltip { position:absolute;bottom:calc(100%+5px);left:50%;transform:translateX(-50%);
  background:#0d1d35;border:1px solid var(--line);border-radius:5px;
  color:var(--white);font-size:.7rem;white-space:nowrap;padding:4px 9px;
  pointer-events:none;opacity:0;transition:opacity .15s; }
.btn-nasc:hover .tooltip { opacity:1; }

/* botao ocorrência (vermelho, mesmo formato do btn-nasc) */
.btn-ocor { display:inline-flex;align-items:center;justify-content:center;
  width:20px;height:20px;border-radius:4px;background:rgba(232,90,90,.12);
  border:1px solid rgba(232,90,90,.35);cursor:pointer;
  position:relative;transition:background .15s;flex-shrink:0;
  padding:0;margin:0;box-sizing:border-box;line-height:1; }
.btn-ocor:hover { background:rgba(232,90,90,.3);border-color:var(--red); }
.btn-ocor .dot { display:block;width:9px;height:9px;border-radius:2px;background:#e85a5a;flex-shrink:0; }
.btn-ocor .tooltip { position:absolute;bottom:calc(100%+5px);left:50%;transform:translateX(-50%);
  background:#0d1d35;border:1px solid var(--line);border-radius:5px;
  color:var(--white);font-size:.7rem;white-space:nowrap;padding:4px 9px;
  pointer-events:none;opacity:0;transition:opacity .15s; }
.btn-ocor:hover .tooltip { opacity:1; }

/* linha bloqueada (morte registrada) */
tr.bloqueada td { background:rgba(232,90,90,.06)!important;border-bottom-color:rgba(232,90,90,.15)!important; }
tr.bloqueada .ed { pointer-events:none;cursor:default;color:var(--muted); }
tr.bloqueada .dg, tr.bloqueada .sel-s, tr.bloqueada .rep-inp { pointer-events:none;opacity:.55; }
tr.bloqueada .btn-rep-edit, tr.bloqueada .btn-nasc, tr.bloqueada .btn-ocor, tr.bloqueada .btn-d { display:none!important; }
.tag-obito { display:inline-block;font-size:.58rem;font-weight:800;letter-spacing:.06em;
  text-transform:uppercase;color:var(--red);border:1px solid rgba(232,90,90,.4);
  border-radius:4px;padding:1px 5px;margin-left:4px;vertical-align:middle; }

/* modal ocorrência */
.modal-bg { display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:900;
  align-items:center;justify-content:center; }
.modal-bg.open { display:flex; }
.modal { background:var(--navy-card);border:1px solid rgba(232,90,90,.35);border-radius:12px;
  padding:28px;min-width:340px;max-width:480px;width:90%;box-shadow:0 8px 40px rgba(0,0,0,.6); }
.modal h2 { margin:0 0 6px;font-size:.85rem;color:var(--red);text-transform:uppercase;letter-spacing:.1em; }
.modal .modal-animal { color:var(--white);font-weight:800;font-size:.95rem;margin-bottom:2px; }
.modal .modal-temp  { color:var(--muted);font-size:.72rem;margin-bottom:18px; }
.modal label { display:block;font-size:.63rem;text-transform:uppercase;letter-spacing:.07em;
  color:var(--muted);font-weight:700;margin-bottom:4px;margin-top:14px; }
.modal label:first-of-type { margin-top:0; }
.modal select,.modal input,.modal textarea { width:100%;background:var(--navy-deep);
  border:1px solid var(--line);border-radius:7px;color:var(--white);
  padding:8px 11px;font-size:.86rem;box-sizing:border-box;font-family:inherit; }
.modal select:focus,.modal input:focus,.modal textarea:focus { border-color:var(--red);outline:none; }
.modal textarea { resize:vertical;min-height:72px; }
.modal-actions { display:flex;gap:10px;margin-top:22px;justify-content:flex-end; }
.btn-ocor-save { background:var(--red);color:#fff;border:none;border-radius:7px;
  padding:9px 22px;font-weight:800;font-size:.86rem;cursor:pointer; }
.btn-ocor-save:hover { opacity:.85; }
.btn-modal-cancel { background:none;border:1px solid var(--line);color:var(--muted);
  border-radius:7px;padding:9px 16px;font-size:.86rem;cursor:pointer; }
.btn-modal-cancel:hover { border-color:var(--white);color:var(--white); }

/* icone editar reprodutor */
.btn-rep-edit { background:none;border:none;color:var(--muted);cursor:pointer;
  font-size:.72rem;padding:2px 4px;border-radius:3px;line-height:1; }
.btn-rep-edit:hover { color:var(--amber);background:rgba(232,181,74,.1); }

/* del */
.btn-d { background:none;border:none;color:var(--muted);cursor:pointer;
  font-size:.85rem;padding:3px 7px;border-radius:4px; }
.btn-d:hover { color:var(--red);background:rgba(232,90,90,.1); }

.msg { padding:10px 15px;border-radius:8px;margin-top:12px;font-weight:600;font-size:.85rem; }
.msg.ok   { background:rgba(143,212,0,.1);border:1px solid var(--lime);color:var(--lime); }
.msg.erro { background:rgba(232,90,90,.1);border:1px solid var(--red);color:var(--red); }

.empty { text-align:center;padding:48px;color:var(--muted); }
</style>
</head>
<body>
<header>
  <div class="monogram">M</div>
  <div class="wrap">
    <div class="brand">
      <img src="logo.png" alt="Maragogipe" class="brand-logo">
      <div style="margin-left:auto">
        <div style="font-weight:800;font-size:1rem;color:var(--white)">
          <?= e($est['Temporada']) ?>
          <span class="chips <?= e($est['Especie']) ?>" style="margin-left:8px;vertical-align:middle"><?= e($est['Especie']) ?></span>
        </div>
        <div class="sub" style="text-align:right;margin-top:2px">Gestao da Estacao</div>
      </div>
    </div>
  </div>
</header>

<div class="wrap" style="padding-top:22px;">
  <a class="back" href="index.php">&#8962; Início</a>
  <a class="back" href="temporada_nova.php">&larr; Estacoes</a>
  <a class="btn-export xlsx" href="export.php?tipo=estacao&amp;id=<?= (int)$id ?>&amp;fmt=xlsx" title="Exportar para Excel">&#8681; Excel</a>
  <a class="btn-export pdf" href="export.php?tipo=estacao&amp;id=<?= (int)$id ?>&amp;fmt=pdf" target="_blank" title="Exportar para PDF">&#8681; PDF</a>
  <?php if ($msg): ?><div class="msg <?= $msgType ?>"><?= e($msg) ?></div><?php endif; ?>

  <div class="stats">
    <div class="stat"><div class="sv"><?= $total ?></div><div class="sk">Matrizes</div></div>
    <div class="stat hl"><div class="sv"><?= $pren ?></div><div class="sk">Prenhes</div></div>
    <div class="stat"><div class="sv"><?= $total-$pren ?></div><div class="sk">Vazias/ND</div></div>
    <div class="stat"><div class="sv"><?= $taxa ?>%</div><div class="sk">Taxa</div></div>
    <div class="stat"><div class="sv"><?= $partos ?></div><div class="sk">Partos</div></div>
  </div>

  <?php if (!$aberta): ?>
  <div style="display:flex;align-items:center;gap:10px;background:rgba(232,90,90,.07);border:1px solid rgba(232,90,90,.3);border-radius:8px;padding:10px 16px;margin-bottom:16px;">
    <span style="color:var(--red);font-size:1rem">&#128274;</span>
    <span style="color:var(--red);font-size:.82rem;font-weight:700;letter-spacing:.04em">ESTAÇÃO FECHADA — visualização somente leitura</span>
  </div>
  <?php endif; ?>

  <!-- INCLUIR -->
  <?php if ($aberta): ?>
  <div class="add-card">
    <h3>+ Incluir Matriz</h3>
    <form method="post" onsubmit="return valAdd()">
      <input type="hidden" name="acao" value="add">
      <input type="hidden" name="matriz_id" id="midH">
      <div class="add-row">
        <div class="af af-nome">
          <label>Matriz *</label>
          <div class="ac-w">
            <input type="text" id="acM" placeholder="Buscar femea..." autocomplete="off">
            <div class="ac-d" id="dropM"></div>
          </div>
        </div>
        <div class="af af-rep">
          <label>Reprodutor *</label>
          <div class="ac-w">
            <input type="text" id="acR" name="reprodutor" placeholder="Buscar reprodutor..." autocomplete="off">
            <div class="ac-d" id="dropR"></div>
          </div>
        </div>
        <div class="af af-cob">
          <label>Cobertura</label>
          <input type="text" name="data_cobertura" id="inpC" placeholder="dd/mm/aaaa" maxlength="10">
        </div>
        <div class="af af-dg">
          <label>Diagnostico</label>
          <select name="dg">
            <option value="ND">Nao diag.</option>
            <option value="P">Prenhe</option>
            <option value="V">Vazia</option>
          </select>
        </div>
        <button type="submit" class="btn-add">Incluir</button>
      </div>
    </form>
  </div>
  <?php endif; /* $aberta */ ?>

  <!-- TABELA -->
  <?php if (empty($linhas)): ?>
    <div class="empty">
      <div style="font-size:2rem;margin-bottom:10px">&#128040;</div>
      <div>Nenhuma matriz incluida ainda.</div>
      <div style="font-size:.8rem;margin-top:6px">Use o campo acima para adicionar animais.</div>
    </div>
  <?php else: ?>
  <div class="tbl-wrap">
    <table class="t">
      <thead>
        <tr>
          <th>N&ordm;</th>
          <th>Matriz</th>
          <th>Pelagem</th>
          <th>Reprodutor</th>
          <th>Cobertura</th>
          <th>DG</th>
          <th>Prev. Parto</th>
          <th>Data Parto</th>
          <th>Sexo Cria</th>
          <th>Pelagem Cria</th>
          <th style="width:70px"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($linhas as $l):
            $dg  = $l['DiagnosticoGestacao'] ?? 'ND';
            $mid = $l['MatrizID'];
            $rep = $l['Reprodutor'];
            $maeNome = $l['MatrizNome'];
            $bloqueada = isset($mortasSet[$mid]);
            /* link lançar nascimento */
            $urlNasc = 'animal_form.php?pai='.urlencode($rep).'&mae='.urlencode($maeNome).'&maeid='.urlencode($mid).'&especie='.urlencode($est['Especie']);
            if (!empty($l['DataParto']))      $urlNasc .= '&nascimento='.urlencode($l['DataParto']);
            if (!empty($l['SexoCria']))       $urlNasc .= '&sexo='.urlencode($l['SexoCria']);
            if (!empty($l['PelagemCria']))    $urlNasc .= '&pelagem='.urlencode($l['PelagemCria']);
            if (!empty($l['GrauSangueCria'])) $urlNasc .= '&grausangue='.urlencode($l['GrauSangueCria']);
        ?>
        <tr data-mid="<?= e($mid) ?>"<?= $bloqueada ? ' class="bloqueada"' : '' ?>>
          <td style="color:var(--muted);font-size:.76rem"><?= e($l['MatrizNumero']?:'-') ?></td>
          <td>
            <?php if($l['aid']): ?><a class="td-a" href="animal.php?id=<?= e($l['aid']) ?>"><?= e($l['MatrizNome']) ?></a><?php else: echo e($l['MatrizNome']); endif; ?>
            <?php if($bloqueada): ?><span class="tag-obito">&#8224; Óbito</span><?php endif; ?>
          </td>
          <td style="color:var(--muted);font-size:.76rem"><?= e($l['PelagemMatriz']?:'-') ?></td>
          <td>
            <div class="rep-cell" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>">
              <span class="rep-txt"><?= e($rep) ?></span>
              <?php if ($aberta && !$bloqueada): ?>
              <button class="btn-rep-edit" title="Alterar reprodutor" onclick="abrirRepEdit(this)">&#9998;</button>
              <input class="rep-inp" type="text" placeholder="Buscar reprodutor..." autocomplete="off">
              <div class="rep-drop"></div>
              <?php endif; ?>
            </div>
          </td>
          <td><?php if ($aberta && !$bloqueada): ?><span class="ed" contenteditable="true" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="DataCobertura"><?= e(br($l['DataCobertura'])) ?></span><?php else: ?><span style="color:var(--muted);font-size:.82rem"><?= e(br($l['DataCobertura'])?:'-') ?></span><?php endif; ?></td>
          <td>
            <?php if ($aberta && !$bloqueada): ?>
            <select class="dg <?= $dg ?>" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="DiagnosticoGestacao">
              <option value="ND" <?= $dg==='ND'?'selected':'' ?>>ND</option>
              <option value="P"  <?= $dg==='P' ?'selected':'' ?>>Prenhe</option>
              <option value="V"  <?= $dg==='V' ?'selected':'' ?>>Vazia</option>
              <option value="A"  <?= $dg==='A' ?'selected':'' ?>>Aborto</option>
              <option value="N"  <?= $dg==='N' ?'selected':'' ?>>Natimorto</option>
            </select>
            <?php else: ?>
            <span class="pill <?= $dg ?>" style="font-size:.75rem"><?= e(['P'=>'Prenhe','V'=>'Vazia','A'=>'Aborto','N'=>'Natimorto','ND'=>'ND'][$dg]??$dg) ?></span>
            <?php endif; ?>
          </td>
          <td style="color:var(--muted);font-size:.77rem"><?= e(br($l['PrevParto'])?:'-') ?></td>
          <td><?php if ($aberta && !$bloqueada): ?><span class="ed" contenteditable="true" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="DataParto"><?= e(br($l['DataParto'])) ?></span><?php else: ?><span style="color:var(--muted);font-size:.82rem"><?= e(br($l['DataParto'])?:'-') ?></span><?php endif; ?></td>
          <td>
            <?php if ($aberta && !$bloqueada): ?>
            <select class="sel-s" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="SexoCria">
              <option value=""  <?= !$l['SexoCria']?'selected':'' ?>>-</option>
              <option value="M" <?= $l['SexoCria']==='M'?'selected':'' ?>>Macho</option>
              <option value="F" <?= $l['SexoCria']==='F'?'selected':'' ?>>Femea</option>
            </select>
            <?php else: ?><span style="color:var(--muted);font-size:.82rem"><?= e($l['SexoCria']?:'-') ?></span><?php endif; ?>
          </td>
          <td><?php if ($aberta && !$bloqueada): ?><span class="ed" contenteditable="true" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="PelagemCria"><?= e($l['PelagemCria']?:'') ?></span><?php else: ?><span style="color:var(--muted);font-size:.82rem"><?= e($l['PelagemCria']?:'-') ?></span><?php endif; ?></td>
          <td style="white-space:nowrap">
            <div style="display:flex;gap:4px;align-items:center">
              <?php if ($aberta && !$bloqueada): ?>
              <!-- Lançar nascimento -->
              <a class="btn-nasc" href="<?= $urlNasc ?>">
                <span class="tooltip">Lancar Nascimento</span>
              </a>
              <?php endif; ?>
              <?php if ($aberta && !$bloqueada): ?>
              <!-- Lançar ocorrência -->
              <button class="btn-ocor" type="button"
                data-mid="<?= e($mid) ?>" data-nome="<?= e($maeNome) ?>"
                onclick="abrirOcor(this.dataset.mid, this.dataset.nome)">
                <span class="dot"></span>
                <span class="tooltip">Lancar Ocorrencia</span>
              </button>
              <!-- Remover linha -->
              <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Remover esta linha?')">
                <input type="hidden" name="acao" value="del">
                <input type="hidden" name="mid"  value="<?= e($mid) ?>">
                <input type="hidden" name="rep"  value="<?= e($rep) ?>">
                <button type="submit" class="btn-d" title="Remover">&#10005;</button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- ── MODAL OCORRÊNCIA ── -->
<div class="modal-bg" id="modalOcor">
  <div class="modal">
    <h2>&#9888; Lançar Ocorrência</h2>
    <div class="modal-animal" id="ocorNomeDisp"></div>
    <div class="modal-temp">Temporada: <?= e($est['Temporada']) ?> · <?= e($est['Especie']) ?></div>

    <label>Tipo de Ocorrência *</label>
    <select id="ocorTipo">
      <option value="">— selecione —</option>
      <option value="Morte">Morte</option>
      <option value="Doença">Doença</option>
      <option value="Lesão">Lesão</option>
      <option value="Acidente">Acidente</option>
      <option value="Fuga / Escapada">Fuga / Escapada</option>
      <option value="Outro">Outro</option>
    </select>

    <label>Data da Ocorrência</label>
    <input type="text" id="ocorData" placeholder="dd/mm/aaaa" maxlength="10" autocomplete="off">

    <label id="ocorDescLabel">Descrição / Causa</label>
    <textarea id="ocorDesc" placeholder="Descreva a ocorrência..."></textarea>

    <div class="modal-actions">
      <button class="btn-modal-cancel" type="button" onclick="fecharOcor()">Cancelar</button>
      <button class="btn-ocor-save"   type="button" onclick="salvarOcor()">Registrar</button>
    </div>
  </div>
</div>

<script>
const FEMEAS  = <?= json_encode($femeas) ?>;
const REPLIST = <?= json_encode($repList) ?>;
const ESP     = <?= json_encode($est['Especie']) ?>;
const PID     = <?= $id ?>;

/* autocomplete generico (para o formulario de inclusao) */
function ac(inpId, dropId, lista, keyF, renderFn, onSelect) {
  const inp  = document.getElementById(inpId);
  const drop = document.getElementById(dropId);
  inp.addEventListener('input', function() {
    const q = this.value.trim().toLowerCase();
    if (!q) { drop.style.display='none'; return; }
    const r = lista.filter(d => d[keyF].toLowerCase().includes(q)).slice(0,25);
    if (!r.length) { drop.style.display='none'; return; }
    drop.innerHTML = r.map(renderFn).join('');
    drop.style.display = 'block';
  });
  drop.addEventListener('click', e => {
    const d = e.target.closest('[data-val]');
    if (!d) return;
    onSelect(d, inp);
    drop.style.display = 'none';
  });
  document.addEventListener('click', e => {
    if (!inp.contains(e.target) && !drop.contains(e.target)) drop.style.display = 'none';
  });
}

ac('acM','dropM', FEMEAS,'Nome',
  f => `<div data-val="${f.Nome}" data-id="${f.AnimalID}">${f.Nome}${f.Numero?' <span class="ac-num">N\xba'+f.Numero+'</span>':''}</div>`,
  (d,inp) => { inp.value = d.dataset.val; document.getElementById('midH').value = d.dataset.id; }
);

ac('acR','dropR', REPLIST,'Nome',
  r => `<div data-val="${r.Nome}" style="${r.Especie!==ESP?'opacity:.5':''}">
          ${r.Nome}
          <span class="chips ${r.Especie}" style="font-size:.58rem;padding:2px 7px">${r.Especie}</span>
        </div>`,
  (d,inp) => { inp.value = d.dataset.val; }
);

/* mascara data */
document.getElementById('inpC').addEventListener('input', function() {
  let v = this.value.replace(/\D/g,'');
  if(v.length>2) v=v.slice(0,2)+'/'+v.slice(2);
  if(v.length>5) v=v.slice(0,5)+'/'+v.slice(5,9);
  this.value = v;
});

function valAdd() {
  if (!document.getElementById('midH').value) { alert('Selecione uma matriz da lista.'); return false; }
  if (!document.getElementById('acR').value.trim()) { alert('Informe o reprodutor.'); return false; }
  return true;
}

/* salvar celula via AJAX */
function salvar(mid,rep,col,val) {
  return fetch('temporada_gestao.php?id='+PID, {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({acao:'upd',mid,rep,col,val})
  }).then(r=>r.json());
}

/* edicao inline (data, pelagem) */
document.querySelectorAll('.ed').forEach(el => {
  el.addEventListener('blur', function() {
    salvar(this.dataset.mid,this.dataset.rep,this.dataset.col,this.textContent.trim());
    this.classList.add('ok');
    setTimeout(()=>this.classList.remove('ok'),700);
  });
  el.addEventListener('keydown', e => {
    if (e.key==='Enter') { e.preventDefault(); e.target.blur(); }
    if (e.key==='Escape') document.getSelection().removeAllRanges();
  });
});

/* DG e SexoCria */
document.querySelectorAll('.dg,.sel-s').forEach(sel => {
  sel.addEventListener('change', function() {
    if (this.classList.contains('dg')) {
      const v = this.value;
      this.className = 'dg '+v;
      /* confirmacao para aborto / natimorto */
      if (v === 'A' || v === 'N') {
        const tipo = v === 'A' ? 'Aborto' : 'Natimorto';
        if (!confirm('Confirmar registro de ' + tipo + '? Isso sera lancado como ocorrencia da estacao.')) {
          this.value = 'ND'; this.className = 'dg ND'; return;
        }
      }
    }
    salvar(this.dataset.mid,this.dataset.rep,this.dataset.col,this.value);
  });
});

/* ── editar reprodutor inline ── */
function abrirRepEdit(btn) {
  const cell = btn.closest('.rep-cell');
  const txt  = cell.querySelector('.rep-txt');
  const inp  = cell.querySelector('.rep-inp');
  const drop = cell.querySelector('.rep-drop');

  txt.style.display  = 'none';
  btn.style.display  = 'none';
  inp.style.display  = 'block';
  inp.value = txt.textContent.trim();
  inp.focus();

  function filtrar() {
    const q = inp.value.trim().toLowerCase();
    if (!q) { drop.style.display='none'; return; }
    const r = REPLIST.filter(d => d.Nome.toLowerCase().includes(q)).slice(0,20);
    if (!r.length) { drop.style.display='none'; return; }
    drop.innerHTML = r.map(d =>
      `<div data-val="${d.Nome}" style="${d.Especie!==ESP?'opacity:.5':''}">
        ${d.Nome}
        <span class="chips ${d.Especie}" style="font-size:.58rem;padding:2px 7px">${d.Especie}</span>
      </div>`
    ).join('');
    drop.style.display = 'block';
  }

  inp.addEventListener('input', filtrar);

  drop.addEventListener('click', function(e) {
    const d = e.target.closest('[data-val]');
    if (!d) return;
    const novoRep = d.dataset.val;
    const mid = cell.dataset.mid;
    const repAnt = cell.dataset.rep;
    drop.style.display = 'none';
    salvar(mid, repAnt, 'Reprodutor', novoRep).then(() => {
      /* atualiza UI sem reload */
      txt.textContent = novoRep;
      cell.dataset.rep = novoRep;
      /* atualiza todos os data-rep na mesma linha */
      const tr = cell.closest('tr');
      tr.querySelectorAll('[data-rep]').forEach(el => el.dataset.rep = novoRep);
      /* atualiza href do botao nascimento */
      const btnN = tr.querySelector('.btn-nasc');
      if (btnN) {
        const u = new URL(btnN.href, location.href);
        u.searchParams.set('pai', novoRep);
        btnN.href = u.pathname + '?' + u.searchParams.toString();
      }
    });
    fecharRepEdit(cell);
  });

  function fecharRepEdit(c) {
    const t = c.querySelector('.rep-txt');
    const i = c.querySelector('.rep-inp');
    const b = c.querySelector('.btn-rep-edit');
    const dr = c.querySelector('.rep-drop');
    t.style.display = '';
    b.style.display = '';
    i.style.display = 'none';
    dr.style.display = 'none';
    i.removeEventListener('input', filtrar);
  }

  inp.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') fecharRepEdit(cell);
  });

  inp.addEventListener('blur', function() {
    setTimeout(() => {
      if (!drop.matches(':hover')) fecharRepEdit(cell);
    }, 150);
  });
}

/* fecha dropdowns de reprodutor ao clicar fora */
document.addEventListener('click', function(e) {
  document.querySelectorAll('.rep-cell').forEach(cell => {
    if (!cell.contains(e.target)) {
      const inp = cell.querySelector('.rep-inp');
      if (inp.style.display === 'block') {
        const txt = cell.querySelector('.rep-txt');
        const btn = cell.querySelector('.btn-rep-edit');
        txt.style.display = '';
        btn.style.display = '';
        inp.style.display = 'none';
        cell.querySelector('.rep-drop').style.display = 'none';
      }
    }
  });
});

/* ── MODAL OCORRÊNCIA ── */
let _ocorMid = null, _ocorNome = null;

function abrirOcor(mid, nome) {
  _ocorMid = mid; _ocorNome = nome;
  document.getElementById('ocorNomeDisp').textContent = nome;
  document.getElementById('ocorTipo').value = '';
  document.getElementById('ocorData').value = '';
  document.getElementById('ocorDesc').value = '';
  document.getElementById('ocorDescLabel').textContent = 'Descrição / Causa';
  document.getElementById('modalOcor').classList.add('open');
  setTimeout(() => document.getElementById('ocorTipo').focus(), 50);
}

function fecharOcor() {
  document.getElementById('modalOcor').classList.remove('open');
  _ocorMid = null;
}

/* fecha ao clicar no fundo */
document.getElementById('modalOcor').addEventListener('click', function(e) {
  if (e.target === this) fecharOcor();
});

/* ajusta label da descrição conforme tipo */
document.getElementById('ocorTipo').addEventListener('change', function() {
  const label = document.getElementById('ocorDescLabel');
  label.textContent = this.value === 'Morte' ? 'Causa da Morte' : 'Descrição / Causa';
  document.getElementById('ocorDesc').placeholder =
    this.value === 'Morte' ? 'Causa, diagnóstico, veterinário...' : 'Descreva a ocorrência...';
});

/* máscara de data */
document.getElementById('ocorData').addEventListener('input', function() {
  let v = this.value.replace(/\D/g, '');
  if (v.length > 2) v = v.slice(0,2) + '/' + v.slice(2);
  if (v.length > 5) v = v.slice(0,5) + '/' + v.slice(5,9);
  this.value = v;
});

function salvarOcor() {
  const tipo = document.getElementById('ocorTipo').value;
  const data = document.getElementById('ocorData').value;
  const desc = document.getElementById('ocorDesc').value.trim();
  if (!tipo) { alert('Selecione o tipo de ocorrência.'); return; }
  if (tipo === 'Morte') {
    if (!confirm('Registrar MORTE para ' + _ocorNome + '?\n\nO animal será atualizado para Situação "Morto" e a linha ficará bloqueada para edição.')) return;
  }
  /* captura antes de fecharOcor() zerar as variáveis */
  const midAtual  = _ocorMid;
  const nomeAtual = _ocorNome;
  fetch('temporada_gestao.php?id=' + PID, {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: new URLSearchParams({acao:'ocorrencia', mid:midAtual, tipo, data, desc})
  })
  .then(r => {
    if (!r.ok) throw new Error('HTTP ' + r.status);
    return r.json();
  })
  .then(res => {
    if (!res.ok) { alert('Erro ao registrar ocorrência.'); return; }
    fecharOcor();
    if (tipo === 'Morte') {
      const tr = document.querySelector('tr[data-mid="' + midAtual + '"]');
      if (tr) {
        tr.classList.add('bloqueada');
        const tdNome = tr.cells[1];
        if (tdNome && !tdNome.querySelector('.tag-obito')) {
          const tag = document.createElement('span');
          tag.className = 'tag-obito';
          tag.innerHTML = '&#8224; Óbito';
          tdNome.appendChild(tag);
        }
      }
    }
  })
  .catch(err => alert('Erro de comunicação com o servidor: ' + err.message));
}
</script>
</body>
</html>
