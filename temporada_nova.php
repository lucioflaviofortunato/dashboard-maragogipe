<?php
require __DIR__ . '/db.php';
$pdo = new PDO('sqlite:maragogipe.db');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/* evita que o navegador exiba versao antiga em cache */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$msg = ''; $msgType = '';
$id  = intval($_GET['id'] ?? 0);

/** Converte dd/mm/aa ou dd/mm/aaaa (Data de Cobertura) para AAAA-MM-DD. Retorna null se inválido. */
function parseDataCurta(string $s): ?string {
    $s = trim($s);
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{2})$/', $s, $m)) {
        $ano = (int)$m[3] <= 68 ? 2000 + (int)$m[3] : 1900 + (int)$m[3];
        return sprintf('%04d-%02d-%02d', $ano, $m[2], $m[1]);
    }
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $s, $m)) {
        return "$m[3]-$m[2]-$m[1]";
    }
    return null;
}

/* ════════════════════════════════════════════════════════════
   POST HANDLERS
   ════════════════════════════════════════════════════════════ */

/* ── Criar estação ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'criar') {
    $temporada = trim($_POST['temporada'] ?? '');
    $especie   = trim($_POST['especie']   ?? '');
    $obs       = trim($_POST['observacao']?? '');
    if (!$temporada || !$especie) {
        $msg = 'Informe a temporada e a espécie.'; $msgType = 'erro';
    } elseif (!preg_match('/^\d{4}\/\d{4}$/', $temporada)) {
        $msg = 'Formato inválido. Use AAAA/AAAA.'; $msgType = 'erro';
    } else {
        $ex = $pdo->prepare("SELECT TemporadaID FROM Dim_Temporada WHERE Temporada=? AND Especie=?");
        $ex->execute([$temporada, $especie]);
        if ($row = $ex->fetch()) { header("Location: temporada_nova.php?id={$row['TemporadaID']}"); exit; }
        $pdo->prepare("INSERT INTO Dim_Temporada (Temporada,Especie,DataCriacao,Observacao) VALUES (?,?,?,?)")
            ->execute([$temporada, $especie, date('Y-m-d'), $obs]);
        header("Location: temporada_nova.php?id=" . $pdo->lastInsertId()); exit;
    }
}

/* ── Copiar estação ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'copiar') {
    $novaTemp = trim($_POST['nova_temporada'] ?? '');
    $origTemp = trim($_POST['orig_temporada'] ?? '');
    $especie  = trim($_POST['especie']        ?? '');
    if (!$novaTemp || !$origTemp || !$especie) {
        $msg = 'Dados incompletos para copiar.'; $msgType = 'erro';
    } elseif (!preg_match('/^\d{4}\/\d{4}$/', $novaTemp)) {
        $msg = 'Formato inválido. Use AAAA/AAAA.'; $msgType = 'erro';
    } else {
        $ex = $pdo->prepare("SELECT TemporadaID FROM Dim_Temporada WHERE Temporada=? AND Especie=?");
        $ex->execute([$novaTemp, $especie]);
        if (!($row = $ex->fetch())) {
            $pdo->prepare("INSERT INTO Dim_Temporada (Temporada,Especie,DataCriacao,Observacao) VALUES (?,?,?,?)")
                ->execute([$novaTemp, $especie, date('Y-m-d'), 'Copiada de '.$origTemp]);
            $newId = $pdo->lastInsertId();
        } else { $newId = $row['TemporadaID']; }
        $origem = $pdo->prepare("SELECT DISTINCT MatrizID,MatrizNome,MatrizNumero,MatrizRegistro,Reprodutor,PelagemMatriz FROM Fato_Reproducao WHERE Temporada=? AND Especie=?");
        $origem->execute([$origTemp, $especie]);
        $ins = $pdo->prepare("INSERT OR IGNORE INTO Fato_Reproducao (MatrizID,Especie,Temporada,MatrizNome,MatrizNumero,MatrizRegistro,Reprodutor,DiagnosticoGestacao,Resultado,PelagemMatriz) VALUES (?,?,?,?,?,?,?,'ND','Nao diagnosticado',?)");
        $n = 0;
        foreach ($origem->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $ins->execute([$m['MatrizID'],$especie,$novaTemp,$m['MatrizNome'],$m['MatrizNumero'],$m['MatrizRegistro'],$m['Reprodutor'],$m['PelagemMatriz']]);
            $n += $ins->rowCount();
        }
        header("Location: temporada_nova.php?id=$newId&copiadas=$n"); exit;
    }
}

/* ── Excluir estação ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'excluir') {
    $tid  = intval($_POST['tid']     ?? 0);
    $temp = trim($_POST['temporada'] ?? '');
    $esp  = trim($_POST['especie']   ?? '');
    if ($tid && $temp && $esp) {
        $pdo->prepare("DELETE FROM Fato_Reproducao WHERE Temporada=? AND Especie=?")->execute([$temp, $esp]);
        $pdo->prepare("DELETE FROM Dim_Temporada WHERE TemporadaID=?")->execute([$tid]);
        header("Location: temporada_nova.php"); exit;
    }
}

/* ── Fechar / Reabrir estação ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'fechar') {
    $tid_f  = intval($_POST['tid'] ?? 0);
    $novoStatus = trim($_POST['status'] ?? 'S');
    if ($tid_f)
        $pdo->prepare("UPDATE Dim_Temporada SET Fechada=? WHERE TemporadaID=?")->execute([$novoStatus, $tid_f]);
    header("Location: temporada_nova.php?id=$tid_f"); exit;
}

/* helper: verifica se estação está fechada (bloqueia upd/add/del) */
function estacaoFechada($pdo, $tid) {
    $r = $pdo->query("SELECT Fechada FROM Dim_Temporada WHERE TemporadaID=".intval($tid))->fetchColumn();
    return $r === 'S';
}

/* ── AJAX: atualizar célula ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'upd') {
    $tid_upd = intval($_POST['tid'] ?? 0);
    if (estacaoFechada($pdo, $tid_upd)) { header('Content-Type: application/json'); echo '{"ok":false,"err":"fechada"}'; exit; }
    $mid = $_POST['mid'] ?? ''; $rep = $_POST['rep'] ?? '';
    $col = $_POST['col'] ?? ''; $val = trim($_POST['val'] ?? '');
    $dataEvento = trim($_POST['data_evento'] ?? '');
    if ($dataEvento && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $dataEvento, $me))
        $dataEvento = "$me[3]-$me[2]-$me[1]";
    $ok = ['DataCobertura','DiagnosticoGestacao','DataParto','SexoCria','PelagemCria','GestacaoDias','PrevParto','NotaRodape','Reprodutor'];
    $prevPartoBR = null;
    if ($mid && $rep && in_array($col, $ok)) {
        $estRow = $pdo->query("SELECT * FROM Dim_Temporada WHERE TemporadaID=$tid_upd")->fetch(PDO::FETCH_ASSOC);
        $tempVal = $estRow['Temporada'] ?? '';
        $espVal  = $estRow['Especie']   ?? '';
        if ($col === 'DataCobertura') {
            $parsed = parseDataCurta($val);
            if ($parsed !== null) $val = $parsed;
        } elseif (in_array($col, ['DataParto','PrevParto'])
            && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $val, $m)) {
            $val = "$m[3]-$m[2]-$m[1]";
        } elseif ($col === 'PelagemCria') {
            $val = maiusc($val);
        }
        if ($col === 'DataCobertura') {
            // Previsão de parto = data de cobertura + 365 dias, recalculada a cada edição.
            $prev = $val ? date('Y-m-d', strtotime($val . ' +365 days')) : null;
            $pdo->prepare("UPDATE Fato_Reproducao SET DataCobertura=?, PrevParto=? WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
                ->execute([$val ?: null, $prev, $mid, $tempVal, $rep]);
            $prevPartoBR = $prev ? implode('/', array_reverse(explode('-', $prev))) : '';
        } elseif ($col === 'DiagnosticoGestacao') {
            $res = ['P'=>'Prenhe','V'=>'Vazia','ND'=>'Nao diagnosticado','A'=>'Aborto','N'=>'Natimorto'][$val] ?? 'Nao diagnosticado';
            $pdo->prepare("UPDATE Fato_Reproducao SET DiagnosticoGestacao=?,Resultado=? WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
                ->execute([$val,$res,$mid,$tempVal,$rep]);
            if (in_array($val, ['A','N'])) {
                $tipo = $val==='A'?'Aborto':'Natimorto';
                $an   = $pdo->prepare("SELECT Nome FROM Dim_Animal WHERE AnimalID=?"); $an->execute([$mid]); $an = $an->fetchColumn();
                /* usa data_evento se fornecida, senão DataCobertura */
                if ($dataEvento) {
                    $dataOco = $dataEvento;
                    $pdo->prepare("UPDATE Fato_Reproducao SET DataParto=? WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
                        ->execute([$dataEvento,$mid,$tempVal,$rep]);
                } else {
                    $dataOco = $pdo->prepare("SELECT DataCobertura FROM Fato_Reproducao WHERE MatrizID=? AND Temporada=? AND Reprodutor=?");
                    $dataOco->execute([$mid,$tempVal,$rep]); $dataOco = $dataOco->fetchColumn() ?: date('Y-m-d');
                }
                /* registra ocorrência (evita duplicata) */
                $ex = $pdo->prepare("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE AnimalID=? AND Temporada=? AND TipoOcorrencia=?");
                $ex->execute([$mid,$tempVal,$tipo]);
                if (!$ex->fetchColumn()) {
                    $pdo->prepare("INSERT INTO Fato_Ocorrencias (AnimalID,AnimalNome,Especie,Temporada,TipoOcorrencia,DataOcorrencia,Descricao,Origem) VALUES (?,?,?,?,?,?,?,'Nota temporada')")
                        ->execute([$mid,$an,$espVal,$tempVal,$tipo,$dataOco,($val==='A'?'Abortou':'Natimorto')]);
                }
            }
        } elseif ($col === 'Reprodutor') {
            $pdo->prepare("UPDATE Fato_Reproducao SET Reprodutor=? WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
                ->execute([$val,$mid,$tempVal,$rep]);
        } else {
            $pdo->prepare("UPDATE Fato_Reproducao SET $col=? WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")
                ->execute([$val,$mid,$tempVal,$rep]);
        }
    }
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'prevParto' => $prevPartoBR]);
    exit;
}

/* ── POST: adicionar linha ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'add') {
    $tid_add = intval($_POST['tid'] ?? 0);
    if (estacaoFechada($pdo, $tid_add)) { header("Location: temporada_nova.php?id=$tid_add"); exit; }
    $estRow  = $pdo->query("SELECT * FROM Dim_Temporada WHERE TemporadaID=$tid_add")->fetch(PDO::FETCH_ASSOC);
    if ($estRow) {
        $mid = trim($_POST['matriz_id'] ?? ''); $rep = trim($_POST['reprodutor'] ?? '');
        $cob = trim($_POST['data_cobertura'] ?? ''); $dg = trim($_POST['dg'] ?? 'ND');
        if ($mid && $rep) {
            if ($cob) { $parsed = parseDataCurta($cob); if ($parsed !== null) $cob = $parsed; }
            $prev = '';
            // Previsão de parto = data de cobertura + 365 dias.
            if ($cob) { $prev = date('Y-m-d', strtotime($cob . ' +365 days')); }
            $res = ['P'=>'Prenhe','V'=>'Vazia','ND'=>'Nao diagnosticado'][$dg]??'Nao diagnosticado';
            $a = $pdo->prepare("SELECT Nome,Numero,Registro,Pelagem FROM Dim_Animal WHERE AnimalID=?"); $a->execute([$mid]); $a = $a->fetch(PDO::FETCH_ASSOC);
            if ($a) {
                $dup = $pdo->prepare("SELECT COUNT(*) FROM Fato_Reproducao WHERE MatrizID=? AND Temporada=? AND Reprodutor=?");
                $dup->execute([$mid,$estRow['Temporada'],$rep]);
                if (!$dup->fetchColumn()) {
                    $pdo->prepare("INSERT INTO Fato_Reproducao (MatrizID,Especie,Temporada,MatrizNome,MatrizNumero,MatrizRegistro,DataCobertura,Reprodutor,DiagnosticoGestacao,PrevParto,Resultado,PelagemMatriz) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
                        ->execute([$mid,$estRow['Especie'],$estRow['Temporada'],$a['Nome'],$a['Numero'],$a['Registro'],$cob?:null,$rep,$dg,$prev?:null,$res,$a['Pelagem']]);
                    $msg = $a['Nome'].' adicionada.'; $msgType = 'ok';
                } else { $msg = 'Matriz já cadastrada com este reprodutor.'; $msgType = 'erro'; }
            }
        } else { $msg = 'Selecione a matriz e informe o reprodutor.'; $msgType = 'erro'; }
    }
    header("Location: temporada_nova.php?id=$tid_add"); exit;
}

/* ── POST: remover linha ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'del') {
    $tid_del = intval($_POST['tid'] ?? 0);
    if (estacaoFechada($pdo, $tid_del)) { header("Location: temporada_nova.php?id=$tid_del"); exit; }
    $mid = trim($_POST['mid'] ?? ''); $rep = trim($_POST['rep'] ?? '');
    $tempRow = $pdo->query("SELECT Temporada FROM Dim_Temporada WHERE TemporadaID=$tid_del")->fetchColumn();
    if ($mid && $rep && $tempRow)
        $pdo->prepare("DELETE FROM Fato_Reproducao WHERE MatrizID=? AND Temporada=? AND Reprodutor=?")->execute([$mid,$tempRow,$rep]);
    header("Location: temporada_nova.php?id=$tid_del"); exit;
}

/* ── AJAX: lançar ocorrência ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'ocorrencia') {
    $tid_oc = intval($_POST['tid'] ?? 0);
    if (estacaoFechada($pdo, $tid_oc)) { header('Content-Type: application/json'); echo '{"ok":false,"err":"fechada"}'; exit; }
    $estRow = $pdo->query("SELECT * FROM Dim_Temporada WHERE TemporadaID=$tid_oc")->fetch(PDO::FETCH_ASSOC);
    $mid  = trim($_POST['mid']  ?? '');
    $tipo = trim($_POST['tipo'] ?? '');
    $data = trim($_POST['data'] ?? '');
    $desc = trim($_POST['desc'] ?? '');
    if ($estRow && $mid && $tipo) {
        if ($data && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $data, $m)) $data = "$m[3]-$m[2]-$m[1]";
        $rowA = $pdo->prepare("SELECT Nome FROM Dim_Animal WHERE AnimalID=?");
        $rowA->execute([$mid]); $anNome = $rowA->fetchColumn();
        $pdo->prepare("INSERT INTO Fato_Ocorrencias (AnimalID,AnimalNome,Especie,Temporada,TipoOcorrencia,DataOcorrencia,Descricao,Origem) VALUES (?,?,?,?,?,?,?,'Carta de Monta')")
            ->execute([$mid, $anNome ?: '', $estRow['Especie'], $estRow['Temporada'], $tipo, $data ?: null, $desc]);
        if ($tipo === 'Morte') {
            $pdo->prepare("UPDATE Dim_Animal SET Situacao='Morto', DataMorte=?, CausaMorte=? WHERE AnimalID=?")
                ->execute([$data ?: null, $desc, $mid]);
        } elseif ($tipo === 'Venda') {
            $pdo->prepare("UPDATE Dim_Animal SET Situacao='Vendido', Vendido='Sim', DataVenda=?, LocalVenda=?, LocalAtual='-' WHERE AnimalID=?")
                ->execute([$data ?: null, $desc, $mid]);
        }
        header('Content-Type: application/json'); echo '{"ok":true}'; exit;
    }
    header('Content-Type: application/json'); echo '{"ok":false}'; exit;
}

/* ════════════════════════════════════════════════════════════
   DADOS
   ════════════════════════════════════════════════════════════ */

/* Garante que toda combinação Temporada+Especie de Fato_Reproducao tenha entrada em Dim_Temporada */
$pdo->exec("
    INSERT OR IGNORE INTO Dim_Temporada (Temporada, Especie, DataCriacao)
    SELECT DISTINCT Temporada, Especie, DATE('now')
    FROM Fato_Reproducao
    WHERE Temporada IS NOT NULL AND Temporada<>'' AND Especie IS NOT NULL AND Especie<>''
");

/* Última temporada e próxima sugerida */
$ultimaTemp = $pdo->query("SELECT MAX(Temporada) FROM Fato_Reproducao")->fetchColumn() ?: '2025/2026';
preg_match('/(\d{4})\/(\d{4})/', $ultimaTemp, $tm);
$proxTemp = $tm ? ($tm[1]+1).'/'.($tm[2]+1) : '';
$temporadasExist = $pdo->query("SELECT DISTINCT Temporada FROM Fato_Reproducao ORDER BY Temporada DESC")->fetchAll(PDO::FETCH_COLUMN);

/* Todas as estações (sidebar) */
$todasEst = $pdo->query("
    SELECT t.TemporadaID, t.Temporada, t.Especie, t.Observacao, t.Fechada,
        COUNT(r.MatrizID) qtd,
        SUM(CASE WHEN r.DiagnosticoGestacao='P' THEN 1 ELSE 0 END) prenhes,
        SUM(CASE WHEN r.DataParto IS NOT NULL AND r.DataParto<>'' THEN 1 ELSE 0 END) partos,
        ROUND(100.0*SUM(CASE WHEN r.DiagnosticoGestacao='P' THEN 1 ELSE 0 END)/NULLIF(COUNT(r.MatrizID),0),0) taxa
    FROM Dim_Temporada t
    LEFT JOIN Fato_Reproducao r ON r.Temporada=t.Temporada AND r.Especie=t.Especie
    GROUP BY t.TemporadaID
    ORDER BY t.Temporada DESC, t.Especie
")->fetchAll(PDO::FETCH_ASSOC);

/* Marquee de reprodutores */
function marqueeRep($pdo, $tempVal = null, $espVal = null) {
    $where = "WHERE Reprodutor IS NOT NULL AND Reprodutor<>''";
    if ($tempVal) $where .= " AND Temporada=" . $pdo->quote($tempVal);
    if ($espVal)  $where .= " AND Especie="   . $pdo->quote($espVal);
    return $pdo->query("
        SELECT Reprodutor,
            COUNT(*) total,
            SUM(CASE WHEN DiagnosticoGestacao='P' THEN 1 ELSE 0 END) prenhes,
            ROUND(100.0*SUM(CASE WHEN DiagnosticoGestacao='P' THEN 1 ELSE 0 END)/COUNT(*),0) taxa
        FROM Fato_Reproducao $where
        GROUP BY Reprodutor HAVING COUNT(*)>=1 ORDER BY total DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

/* Estação selecionada */
$estSel = null; $linhas = []; $femeas = []; $repList = []; $mortasSet = [];
$total = 0; $pren = 0; $partos_n = 0; $taxa_n = 0; $fechada = false;
$copiadas = intval($_GET['copiadas'] ?? 0);

if ($id) {
    $estSel = $pdo->query("SELECT * FROM Dim_Temporada WHERE TemporadaID=$id")->fetch(PDO::FETCH_ASSOC);
    if ($estSel) {
        $fechada = ($estSel['Fechada'] ?? '') === 'S';
        $stL = $pdo->prepare("SELECT r.*,a.AnimalID aid FROM Fato_Reproducao r LEFT JOIN Dim_Animal a ON a.AnimalID=r.MatrizID WHERE r.Temporada=? AND r.Especie=? ORDER BY r.Reprodutor,r.MatrizNome");
        $stL->execute([$estSel['Temporada'],$estSel['Especie']]); $linhas = $stL->fetchAll(PDO::FETCH_ASSOC);
        /* matrizes mortas OU vendidas → linha bloqueada SOMENTE a partir da temporada do evento.
           $mortasSet[MatrizID] = 'obito' | 'venda' */
        $stM = $pdo->prepare("SELECT DISTINCT r.MatrizID, a.Situacao, a.Vendido, a.DataMorte, a.DataVenda
                              FROM Fato_Reproducao r JOIN Dim_Animal a ON a.AnimalID=r.MatrizID
                              WHERE r.Temporada=? AND r.Especie=? AND (a.Situacao IN ('Morto','Vendido') OR a.Vendido='Sim')");
        $stM->execute([$estSel['Temporada'],$estSel['Especie']]);
        $mortasSet = [];
        $tempDoEvento = function($d){
            if (!$d || strlen($d) < 7) return '';
            $y = (int)substr($d,0,4); $mo = (int)substr($d,5,2);
            return $mo >= 7 ? $y.'/'.($y+1) : ($y-1).'/'.$y; /* temporada vai de jul a jun */
        };
        foreach ($stM->fetchAll(PDO::FETCH_ASSOC) as $mm) {
            $venda = ($mm['Situacao'] === 'Vendido' || $mm['Vendido'] === 'Sim');
            $tempEvento = $tempDoEvento($venda ? $mm['DataVenda'] : $mm['DataMorte']);
            /* marca só na temporada do evento e nas posteriores; sem data → marca (sem como saber) */
            if ($tempEvento === '' || strcmp($estSel['Temporada'], $tempEvento) >= 0) {
                $mortasSet[$mm['MatrizID']] = $venda ? 'venda' : 'obito';
            }
        }
        $total    = count($linhas);
        $pren     = count(array_filter($linhas, fn($r)=>$r['DiagnosticoGestacao']==='P'));
        $partos_n = count(array_filter($linhas, fn($r)=>!empty($r['DataParto'])));
        $taxa_n   = $total>0 ? round(100*$pren/$total,1) : 0;
        $ids_ja   = array_column($linhas,'MatrizID');
        $ph       = $ids_ja ? implode(',',array_fill(0,count($ids_ja),'?')) : "'__x__'";
        $stF = $pdo->prepare("SELECT AnimalID,Nome,Numero FROM Dim_Animal WHERE Sexo='F' AND Especie=? AND Situacao='Ativo/Plantel' AND AptoEstacao='S'".($ids_ja?" AND AnimalID NOT IN ($ph)":'')." ORDER BY Nome");
        $stF->execute(array_merge([$estSel['Especie']],$ids_ja)); $femeas = $stF->fetchAll(PDO::FETCH_ASSOC);
        $repList = $pdo->query("SELECT Nome,Especie FROM Dim_Animal WHERE Sexo='M' AND Situacao='Ativo/Plantel' AND AptoEstacao='S' ORDER BY Especie,Nome")->fetchAll(PDO::FETCH_ASSOC);
        if ($copiadas > 0) { $msg = "$copiadas matrizes copiadas com sucesso."; $msgType = 'ok'; }
    } else { $id = 0; }
}

function br($d) { if(!$d||strlen($d)<10)return''; [$y,$m,$dia]=explode('-',substr($d,0,10)); return"$dia/$m/$y"; }
function chipEsp($esp) {
    return match($esp) {
        'Equino'  => '<span class="chip chip-eq">Equino</span>',
        'Asinino' => '<span class="chip chip-as">Asinino</span>',
        'Muar'    => '<span class="chip chip-mu">Muar</span>',
        default   => '<span class="chip">'.htmlspecialchars($esp,ENT_QUOTES).'</span>',
    };
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Estações — Maragogipe</title>
<link rel="stylesheet" href="style.css">
<style>
/* chips */
.chip { display:inline-flex;align-items:center;padding:2px 9px;border-radius:20px;
  font-size:.63rem;font-weight:800;letter-spacing:.07em;text-transform:uppercase;flex-shrink:0; }
.chip-eq { background:#1a3a5c;color:#63b3ed;border:1px solid #2a5080; }
.chip-as { background:#3d2e0a;color:#e8b54a;border:1px solid #6b4e12; }
.chip-mu { background:#1a3318;color:#8fd400;border:1px solid #2e5522; }

/* ── SIDEBAR ── usa as classes globais do style.css ── */
/* Ajuste: sidebar de estações nesta página usa texto menor */
.sidebar .s-chip { font-size:.72rem; padding:5px 10px; }

/* ── PAINEL PRINCIPAL ── */
.main-panel { margin-left:46px; padding-top:22px; padding-bottom:60px; }

/* ── top bar ── */
.top-bar { display:flex;align-items:center;gap:10px;margin-bottom:22px;flex-wrap:wrap; }
.top-bar h1 { margin:0;font-size:1rem;font-weight:900;color:var(--white);letter-spacing:.02em; }

/* ── cards de criação ── */
.form-panel { background:var(--navy-card);border:1px solid var(--line);border-radius:12px;
  margin-bottom:16px;overflow:hidden; }
.form-panel-head { display:flex;align-items:center;gap:10px;padding:13px 18px;cursor:pointer;user-select:none; }
.form-panel-head h2 { margin:0;font-size:.75rem;text-transform:uppercase;letter-spacing:.1em;color:var(--amber);font-weight:800; }
.fp-arr { margin-left:auto;color:var(--muted);font-size:.7rem;transition:transform .2s; }
.fp-arr.open { transform:rotate(180deg); }
.form-panel-body { padding:0 18px 18px;display:none; }
.form-panel-body.open { display:block; }
.fg { display:flex;flex-direction:column;gap:4px;margin-bottom:12px; }
.fg label { font-size:.67rem;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);font-weight:700; }
.fg input,.fg select,.fg textarea { background:var(--navy-deep);border:1px solid var(--line);border-radius:7px;
  color:var(--white);padding:9px 12px;font-size:.87rem;width:100%;box-sizing:border-box; }
.fg input:focus,.fg select:focus,.fg textarea:focus { border-color:var(--amber);outline:none; }
.fg-row { display:flex;gap:12px;flex-wrap:wrap; }
.fg-row .fg { flex:1;min-width:140px; }
.btn-p { background:var(--amber);color:#000;font-weight:800;border:none;border-radius:7px;
  padding:10px 22px;font-size:.85rem;cursor:pointer;text-transform:uppercase;letter-spacing:.05em; }
.btn-p:hover { opacity:.88; }
.btn-s { background:var(--navy-card-2);color:var(--white);font-weight:700;border:1px solid var(--line);
  border-radius:7px;padding:10px 22px;font-size:.85rem;cursor:pointer; }
.btn-s:hover { border-color:var(--lime);color:var(--lime); }

/* ── largura expandida para a página de estações ── */
body { --page-max: 1700px; }
.wrap { max-width:var(--page-max) !important; padding:0 32px !important; }

/* ── grid de cards de estações ── */
.est-grid { display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:14px;margin-top:22px; }
.est-card { background:var(--navy-card);border:1px solid var(--line);border-radius:13px;
  padding:18px 22px;display:flex;flex-direction:column;gap:12px;transition:border-color .18s; }
.est-card:hover { border-color:rgba(255,255,255,.14); }
.est-card-head { display:flex;align-items:center;gap:12px; }
.est-temp { font-size:1.05rem;font-weight:900;color:var(--white);flex:1; }
.est-obs  { font-size:.72rem;color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
.est-stats { display:flex;gap:0;border:1px solid var(--line);border-radius:8px;overflow:hidden; }
.est-stat { flex:1;text-align:center;padding:10px 6px;border-right:1px solid var(--line); }
.est-stat:last-child { border-right:none; }
.est-stat .sv { font-size:1.1rem;font-weight:900;color:var(--white);line-height:1; }
.est-stat .sk { font-size:.58rem;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);margin-top:3px; }
.est-stat.hl .sv { color:var(--lime); }
.taxa-bar { height:4px;background:rgba(255,255,255,.07);border-radius:2px;overflow:hidden; }
.taxa-fill { height:100%;border-radius:2px; }
.est-actions { display:flex;gap:8px;align-items:center; }
.btn-abrir { flex:1;display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.05);border:1px solid var(--line);border-radius:7px;
  color:var(--white);font-size:.8rem;font-weight:700;padding:8px 14px;
  text-decoration:none;transition:all .15s; }
.btn-abrir:hover,.btn-abrir.active { border-color:var(--amber);color:var(--amber);background:rgba(232,181,74,.07); }
.btn-excluir { background:none;border:1px solid rgba(232,90,90,.2);border-radius:7px;
  color:var(--muted);cursor:pointer;padding:8px 13px;font-size:.9rem;transition:all .15s;flex-shrink:0; }
.btn-excluir:hover { background:rgba(232,90,90,.1);border-color:var(--red);color:var(--red); }
.ano-sep { grid-column:1/-1;font-size:.62rem;text-transform:uppercase;letter-spacing:.12em;
  color:var(--muted);padding:8px 0 2px;border-top:1px solid var(--line);margin-top:6px; }
.ano-sep:first-child { border-top:none;margin-top:0; }

/* ── painel de gestão ── */
.gest-head { display:flex;align-items:center;gap:12px;margin-bottom:18px;flex-wrap:wrap; }
.gest-title { font-size:1.1rem;font-weight:900;color:var(--white); }
.btn-fechar { background:none;border:1px solid var(--line);border-radius:6px;color:var(--muted);
  padding:6px 13px;font-size:.78rem;font-weight:700;cursor:pointer;text-decoration:none;
  transition:all .15s; }
.btn-fechar:hover { border-color:var(--red);color:var(--red); }
.btn-del-est { background:none;border:1px solid rgba(232,90,90,.25);border-radius:6px;
  color:var(--muted);cursor:pointer;padding:6px 13px;font-size:.78rem;font-weight:700;transition:all .15s; }
.btn-del-est:hover { background:rgba(232,90,90,.1);border-color:var(--red);color:var(--red); }

/* stats */
.stats { display:flex;gap:14px;margin-bottom:20px;flex-wrap:wrap; }
.stat { background:var(--navy-card);border:1px solid var(--line);border-radius:10px;padding:13px 24px;text-align:center;min-width:90px; }
.stat .sv { font-size:1.7rem;font-weight:900;color:var(--white);line-height:1; }
.stat .sk { font-size:.62rem;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin-top:4px; }
.stat.hl .sv { color:var(--lime); }

/* add card */
.add-card { background:var(--navy-card);border:1px solid var(--line);border-radius:10px;padding:13px 16px;margin-bottom:16px; }
.add-card h3 { margin:0 0 10px;font-size:.66rem;text-transform:uppercase;letter-spacing:.09em;color:var(--amber); }
.add-row { display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end; }
.af { display:flex;flex-direction:column;gap:3px; }
.af label { font-size:.62rem;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);font-weight:700; }
.af input,.af select { background:var(--navy-deep);border:1px solid var(--line);border-radius:6px;
  color:var(--white);padding:7px 10px;font-size:.82rem;box-sizing:border-box; }
.af input:focus,.af select:focus { border-color:var(--amber);outline:none; }
.btn-add { background:var(--amber);color:#000;border:none;border-radius:6px;
  padding:8px 16px;font-weight:800;font-size:.82rem;cursor:pointer;white-space:nowrap;align-self:flex-end; }
.btn-add:hover { opacity:.88; }

/* autocomplete */
.ac-w { position:relative; }
.ac-d { position:absolute;top:100%;left:0;right:0;background:var(--navy-card-2);
  border:1px solid var(--amber);border-top:none;border-radius:0 0 8px 8px;
  z-index:400;max-height:190px;overflow-y:auto;display:none; }
.ac-d div { padding:7px 11px;cursor:pointer;font-size:.82rem;display:flex;align-items:center;gap:7px; }
.ac-d div:hover { background:rgba(232,181,74,.12);color:var(--amber); }

/* tabela */
.tbl-wrap { overflow-x:auto;border-radius:10px;border:1px solid var(--line); }
table.t { width:100%;border-collapse:collapse;font-size:.85rem; }
table.t th { padding:10px 13px;text-align:left;font-size:.62rem;text-transform:uppercase;
  letter-spacing:.07em;color:var(--muted);border-bottom:1px solid var(--line);
  background:var(--navy-card);white-space:nowrap; }
table.t td { padding:9px 13px;border-bottom:1px solid rgba(29,48,87,.5);vertical-align:middle; }
table.t tr:last-child td { border-bottom:none; }
table.t tr:hover td { background:rgba(255,255,255,.016); }
.td-a { color:var(--white);text-decoration:none;font-weight:700; }
.td-a:hover { color:var(--amber); }
.dg { background:var(--navy-deep);border:1px solid var(--line);border-radius:5px;
  color:var(--white);padding:3px 6px;font-size:.76rem;font-weight:700;cursor:pointer;width:100%; }
.dg:focus { border-color:var(--amber);outline:none; }
.dg.P { color:var(--lime);border-color:rgba(143,212,0,.4);background:rgba(143,212,0,.07); }
.dg.V { color:var(--red);border-color:rgba(232,90,90,.4);background:rgba(232,90,90,.07); }
.dg.A { color:#f97316;border-color:rgba(249,115,22,.4);background:rgba(249,115,22,.07); }
.dg.N,.dg.ND { color:var(--muted); }
.dg:disabled { opacity:.6;cursor:default; }

/* painel de confirmação de ocorrência (Aborto/Natimorto) — aparece junto do seletor DG */
.dg-confirm { display:none;align-items:center;gap:4px;margin-top:5px; }
.dg-confirm.open { display:flex; }
.dg-confirm-data { width:78px;background:var(--navy-deep);border:1px solid rgba(249,115,22,.5);
  border-radius:5px;color:var(--white);padding:3px 6px;font-size:.72rem;box-sizing:border-box; }
.dg-confirm-data:focus { border-color:var(--amber);outline:none; }
.btn-dg-confirmar { background:#fff;color:var(--navy-deep);border:none;border-radius:5px;
  width:22px;height:22px;font-size:.8rem;font-weight:900;cursor:pointer;flex-shrink:0;
  display:inline-flex;align-items:center;justify-content:center;line-height:1; }
.btn-dg-confirmar:hover { background:var(--lime); }
.btn-dg-cancelar { background:none;border:1px solid var(--line);color:var(--muted);
  border-radius:5px;width:22px;height:22px;font-size:.85rem;cursor:pointer;flex-shrink:0;
  display:inline-flex;align-items:center;justify-content:center;line-height:1; }
.btn-dg-cancelar:hover { border-color:var(--red);color:var(--red); }

.sel-s { background:var(--navy-deep);border:1px solid var(--line);border-radius:5px;color:var(--white);padding:3px 6px;font-size:.78rem; }
.sel-s:focus { border-color:var(--amber);outline:none; }
.ed { display:inline-block;min-width:14px;border-radius:4px;padding:2px 4px;cursor:text; }
.ed:hover { background:rgba(255,255,255,.07); }
.ed:focus { background:rgba(232,181,74,.1);border:1px solid var(--amber);outline:none; }
.ed.ok { background:rgba(143,212,0,.14)!important; }
.rep-cell { position:relative;display:flex;align-items:center;gap:4px; }
.rep-txt { font-size:.82rem;cursor:pointer;border-radius:4px;padding:2px 4px; }
.rep-txt:hover { background:rgba(255,255,255,.07); }
.rep-inp { display:none;background:var(--navy-deep);border:1px solid var(--amber);border-radius:5px;color:var(--white);padding:3px 7px;font-size:.8rem;width:150px; }
.rep-inp:focus { outline:none; }
.rep-drop { position:absolute;top:100%;left:0;background:var(--navy-card-2);border:1px solid var(--amber);
  border-top:none;border-radius:0 0 8px 8px;z-index:500;max-height:160px;overflow-y:auto;display:none;min-width:180px; }
.rep-drop div { padding:6px 10px;cursor:pointer;font-size:.8rem;display:flex;align-items:center;gap:6px; }
.rep-drop div:hover { background:rgba(232,181,74,.12);color:var(--amber); }
.btn-rep { background:none;border:none;color:var(--muted);cursor:pointer;font-size:.7rem;padding:2px 3px;border-radius:3px; }
.btn-rep:hover { color:var(--amber);background:rgba(232,181,74,.1); }
.btn-nasc { display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;
  border-radius:3px;background:#1a3318;border:1px solid #2e5522;cursor:pointer;text-decoration:none;
  position:relative;flex-shrink:0; }
.btn-nasc:hover { background:rgba(143,212,0,.3);border-color:var(--lime); }
.btn-nasc::after { content:'';display:block;width:8px;height:8px;border-radius:2px;background:#8fd400; }
.btn-nasc .tt { position:absolute;bottom:calc(100%+4px);left:50%;transform:translateX(-50%);
  background:#0d1d35;border:1px solid var(--line);border-radius:4px;color:var(--white);
  font-size:.66rem;white-space:nowrap;padding:3px 8px;pointer-events:none;opacity:0;transition:opacity .15s;z-index:600; }
.btn-nasc:hover .tt { opacity:1; }
.btn-d { background:none;border:none;color:var(--muted);cursor:pointer;font-size:.8rem;padding:2px 6px;border-radius:4px; }
.btn-d:hover { color:var(--red);background:rgba(232,90,90,.1); }
.msg { padding:10px 14px;border-radius:8px;margin-bottom:16px;font-weight:600;font-size:.84rem; }
.msg.ok   { background:rgba(143,212,0,.1);border:1px solid var(--lime);color:var(--lime); }
.msg.erro { background:rgba(232,90,90,.1);border:1px solid var(--red);color:var(--red); }
.empty-panel { text-align:center;padding:48px;color:var(--muted);border:1px dashed var(--line);border-radius:10px; }

/* botão ocorrência (vermelho, mesmo formato do btn-nasc) */
.btn-ocor { display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;
  border-radius:3px;background:rgba(232,90,90,.12);border:1px solid rgba(232,90,90,.35);
  cursor:pointer;position:relative;flex-shrink:0;padding:0;margin:0;box-sizing:border-box;line-height:1;vertical-align:middle; }
.btn-ocor:hover { background:rgba(232,90,90,.3);border-color:var(--red); }
.btn-ocor .dot { display:block;width:8px;height:8px;border-radius:2px;background:#e85a5a;flex-shrink:0; }
.btn-ocor .tt { position:absolute;bottom:calc(100%+4px);left:50%;transform:translateX(-50%);
  background:#0d1d35;border:1px solid var(--line);border-radius:4px;color:var(--white);
  font-size:.66rem;white-space:nowrap;padding:3px 8px;pointer-events:none;opacity:0;transition:opacity .15s;z-index:600; }
.btn-ocor:hover .tt { opacity:1; }

/* linha bloqueada (óbito registrado) */
tr.bloqueada td { background:rgba(232,90,90,.07)!important;border-bottom-color:rgba(232,90,90,.15)!important; }
tr.bloqueada .ed { pointer-events:none;cursor:default;color:var(--muted); }
tr.bloqueada .btn-nasc,tr.bloqueada .btn-ocor,tr.bloqueada .btn-d,tr.bloqueada .btn-rep { display:none!important; }
.tag-obito { display:inline-block;font-size:.56rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;
  color:var(--red);border:1px solid rgba(232,90,90,.4);border-radius:4px;padding:1px 5px;margin-left:5px;vertical-align:middle; }

/* linha vendida (mesmo tratamento do óbito, em azul) */
tr.vendida td { background:rgba(79,195,247,.07)!important;border-bottom-color:rgba(79,195,247,.15)!important; }
tr.vendida .ed { pointer-events:none;cursor:default;color:var(--muted); }
tr.vendida .btn-nasc,tr.vendida .btn-ocor,tr.vendida .btn-d,tr.vendida .btn-rep { display:none!important; }
.tag-vendido { display:inline-block;font-size:.56rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;
  color:#4fc3f7;border:1px solid rgba(79,195,247,.4);border-radius:4px;padding:1px 5px;margin-left:5px;vertical-align:middle; }

/* modal ocorrência */
.modal-bg { display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:900;align-items:center;justify-content:center; }
.modal-bg.open { display:flex; }
.modal { background:var(--navy-card);border:1px solid rgba(232,90,90,.35);border-radius:12px;
  padding:28px;min-width:340px;max-width:480px;width:90%;box-shadow:0 8px 40px rgba(0,0,0,.6); }
.modal h2 { margin:0 0 6px;font-size:.85rem;color:var(--red);text-transform:uppercase;letter-spacing:.1em; }
.modal .modal-animal { color:var(--white);font-weight:800;font-size:.95rem;margin-bottom:2px; }
.modal .modal-temp { color:var(--muted);font-size:.72rem;margin-bottom:18px; }
.modal label { display:block;font-size:.63rem;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);font-weight:700;margin-bottom:4px;margin-top:14px; }
.modal label:first-of-type { margin-top:0; }
.modal select,.modal input,.modal textarea { width:100%;background:var(--navy-deep);border:1px solid var(--line);
  border-radius:7px;color:var(--white);padding:8px 11px;font-size:.86rem;box-sizing:border-box;font-family:inherit; }
.modal select:focus,.modal input:focus,.modal textarea:focus { border-color:var(--red);outline:none; }
.modal textarea { resize:vertical;min-height:72px; }
.modal-actions { display:flex;gap:10px;margin-top:22px;justify-content:flex-end; }
.btn-ocor-save { background:var(--red);color:#fff;border:none;border-radius:7px;padding:9px 22px;font-weight:800;font-size:.86rem;cursor:pointer; }
.btn-ocor-save:hover { opacity:.85; }
.btn-modal-cancel { background:none;border:1px solid var(--line);color:var(--muted);border-radius:7px;padding:9px 16px;font-size:.86rem;cursor:pointer; }
.btn-modal-cancel:hover { border-color:var(--white);color:var(--white); }
</style>
</head>
<body>

<header>
  <div class="monogram">M</div>
  <div class="wrap">
    <div class="brand">
      <img src="logo.png" alt="Maragogipe" class="brand-logo">
      <div style="margin-left:auto">
        <div style="font-weight:900;font-size:1rem;color:var(--white)">Estações de Reprodução</div>
        <div class="sub" style="text-align:right;margin-top:2px">Agropecuária Maragogipe</div>
      </div>
    </div>
  </div>
</header>

<div class="wrap" style="padding-top:16px;">
  <a class="back" href="index.php">&#8962; Início</a>
</div>

<!-- ═══════════════ SIDEBAR ESQUERDA ═══════════════ -->
<div class="sidebar" id="sidebar">
  <div class="sidebar-panel">
    <div class="sidebar-inner">
      <div class="sidebar-title">Estações</div>
      <a class="s-chip todas <?= !$id?'active':'' ?>" href="temporada_nova.php">Todas</a>
      <div class="s-divider"></div>
      <?php
      $anoSep = '';
      foreach ($todasEst as $e2):
        $anoE = substr($e2['Temporada'],0,4);
        if ($anoE !== $anoSep): $anoSep = $anoE; ?>
          <div style="font-size:.57rem;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);padding:8px 10px 3px;font-weight:700"><?= $anoE ?>/<?= (int)$anoE+1 ?></div>
        <?php endif; ?>
        <a class="s-chip <?= $id===$e2['TemporadaID']?'active':'' ?>"
           href="temporada_nova.php?id=<?= $e2['TemporadaID'] ?>"
           title="<?= e($e2['Temporada']) ?> · <?= e($e2['Especie']) ?> · <?= $e2['qtd'] ?> matrizes">
          <?= e($e2['Temporada']) ?>
          <span style="font-size:.55rem;opacity:.7;margin-left:4px"><?= strtoupper(substr($e2['Especie'],0,2)) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="sidebar-tab">ESTAÇÃO</div>
</div>

<!-- ═══════════════ SIDEBAR DIREITA (caneta / crosshair) ═══════════════ -->
<div class="sidebar-right" id="sidebarR">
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

<!-- ═══════════════ CONTEÚDO PRINCIPAL ═══════════════ -->
<div class="wrap main-panel">

  <?php if ($msg): ?><div class="msg <?= $msgType ?>"><?= e($msg) ?></div><?php endif; ?>

  <?php if ($id && $estSel): ?>
  <!-- ══════════ PAINEL DE GESTÃO DA ESTAÇÃO ══════════ -->

  <div class="gest-head">
    <div class="gest-title">
      <?= chipEsp($estSel['Especie']) ?>
      <span style="margin-left:8px"><?= e($estSel['Temporada']) ?></span>
    </div>
    <?php if ($fechada): ?>
      <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:20px;
        font-size:.62rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;
        background:rgba(232,90,90,.12);border:1px solid rgba(232,90,90,.35);color:var(--red)">
        &#128274; ENCERRADA
      </span>
    <?php endif; ?>
    <?php if ($estSel['Observacao']): ?>
      <span style="font-size:.75rem;color:var(--muted)"><?= e($estSel['Observacao']) ?></span>
    <?php endif; ?>
    <div style="margin-left:auto;display:flex;gap:8px;align-items:center">
      <a class="btn-export xlsx" href="export.php?tipo=estacao&amp;id=<?= (int)$id ?>&amp;fmt=xlsx" title="Exportar para Excel">&#8681; Excel</a>
      <a class="btn-export pdf" href="export.php?tipo=estacao&amp;id=<?= (int)$id ?>&amp;fmt=pdf" target="_blank" title="Exportar para PDF">&#8681; PDF</a>
      <!-- Fechar / Reabrir estação -->
      <?php if (!$fechada): ?>
        <form method="post" onsubmit="return confirm('Encerrar a estação <?= addslashes(e($estSel['Temporada'])) ?>?\n\nApós o encerramento nenhum dado poderá ser alterado.\n\nContinuar?')">
          <input type="hidden" name="acao"   value="fechar">
          <input type="hidden" name="tid"    value="<?= $id ?>">
          <input type="hidden" name="status" value="S">
          <button type="submit" class="btn-del-est" style="border-color:rgba(232,181,74,.3);color:var(--amber)">&#128274; Encerrar Estação</button>
        </form>
      <?php else: ?>
        <form method="post" onsubmit="return confirm('Reabrir a estação <?= addslashes(e($estSel['Temporada'])) ?> para edição?')">
          <input type="hidden" name="acao"   value="fechar">
          <input type="hidden" name="tid"    value="<?= $id ?>">
          <input type="hidden" name="status" value="">
          <button type="submit" class="btn-del-est" style="border-color:rgba(143,212,0,.3);color:var(--lime)">&#128275; Reabrir Estação</button>
        </form>
      <?php endif; ?>
      <?php if (!$fechada): ?>
      <form method="post" onsubmit="return confirm('Excluir a estação <?= addslashes(e($estSel['Temporada'])) ?> (<?= addslashes(e($estSel['Especie'])) ?>)?\n\n<?= $total ?> registro(s) de reprodução serão removidos.\n\nEsta ação não pode ser desfeita.')">
        <input type="hidden" name="acao"      value="excluir">
        <input type="hidden" name="tid"       value="<?= $id ?>">
        <input type="hidden" name="temporada" value="<?= e($estSel['Temporada']) ?>">
        <input type="hidden" name="especie"   value="<?= e($estSel['Especie']) ?>">
        <button type="submit" class="btn-del-est">&#128465; Excluir</button>
      </form>
      <?php endif; ?>
      <a class="btn-fechar" href="temporada_nova.php">&#10005; Fechar</a>
    </div>
  </div>

  <!-- Stats -->
  <div class="stats">
    <div class="stat"><div class="sv"><?= $total ?></div><div class="sk">Matrizes</div></div>
    <div class="stat hl"><div class="sv"><?= $pren ?></div><div class="sk">Prenhes</div></div>
    <div class="stat"><div class="sv"><?= $total-$pren ?></div><div class="sk">Vazias/ND</div></div>
    <div class="stat"><div class="sv"><?= $taxa_n ?>%</div><div class="sk">Taxa</div></div>
    <div class="stat"><div class="sv"><?= $partos_n ?></div><div class="sk">Partos</div></div>
  </div>

  <?php $mqRep = marqueeRep($pdo, $estSel['Temporada'], $estSel['Especie']); if ($mqRep): ?>
  <div class="marquee-wrap" style="margin-bottom:18px">
    <div class="marquee-tag">Reprodutores &middot; <?= e($estSel['Temporada']) ?></div>
    <div class="marquee"><div class="marquee-track" id="mqTrack">
      <?php for ($i=0;$i<2;$i++): foreach($mqRep as $rm): $cor=$rm['taxa']>=70?'alta':($rm['taxa']>=40?'media':'baixa'); ?>
        <span class="mq-item">
          <span class="mq-nome"><?= e($rm['Reprodutor']) ?></span>
          <span class="mq-taxa <?= $cor ?>"><?= (int)$rm['taxa'] ?>%</span>
          <span class="mq-det"><?= $rm['prenhes'] ?>/<?= $rm['total'] ?></span>
          <span class="mq-sep">•</span>
        </span>
      <?php endforeach; endfor; ?>
    </div></div>
  </div>
  <?php endif; ?>

  <!-- Incluir matriz -->
  <?php if ($fechada): ?>
  <div class="add-card" style="opacity:.45;pointer-events:none;user-select:none">
    <h3 style="color:var(--red)">&#128274; Estação encerrada — edição bloqueada</h3>
  </div>
  <?php else: ?>
  <div class="add-card">
    <h3>+ Incluir Matriz</h3>
    <form method="post" onsubmit="return valAdd()">
      <input type="hidden" name="acao" value="add">
      <input type="hidden" name="tid"  value="<?= $id ?>">
      <input type="hidden" name="matriz_id" id="midH">
      <div class="add-row">
        <div class="af" style="flex:2;min-width:160px">
          <label>Matriz *</label>
          <div class="ac-w">
            <input type="text" id="acM" placeholder="Buscar fêmea..." autocomplete="off">
            <div class="ac-d" id="dropM"></div>
          </div>
        </div>
        <div class="af" style="flex:2;min-width:160px">
          <label>Reprodutor *</label>
          <div class="ac-w">
            <input type="text" id="acR" name="reprodutor" placeholder="Buscar reprodutor..." autocomplete="off">
            <div class="ac-d" id="dropR"></div>
          </div>
        </div>
        <div class="af" style="width:118px">
          <label>Cobertura</label>
          <input type="text" name="data_cobertura" id="inpC" placeholder="dd/mm/aa" maxlength="8">
        </div>
        <div class="af" style="width:108px">
          <label>Diagnóstico</label>
          <select name="dg">
            <option value="ND">Não diag.</option>
            <option value="P">Prenhe</option>
            <option value="V">Vazia</option>
          </select>
        </div>
        <button type="submit" class="btn-add">Incluir</button>
      </div>
    </form>
  </div>
  <?php endif; /* fim else (!$fechada) para add-card */?>

  <!-- Tabela -->
  <?php if (empty($linhas)): ?>
    <div class="empty-panel">
      <div style="font-size:2rem;margin-bottom:10px">&#128040;</div>
      <div>Nenhuma matriz incluída ainda.</div>
    </div>
  <?php else: ?>
  <div class="tbl-wrap">
    <table class="t">
      <thead><tr>
        <th>Nº</th><th>Matriz</th><th>Pelagem</th><th>Reprodutor</th>
        <th>Cobertura</th><th>DG</th><th>Prev. Parto</th><th>Data Parto</th>
        <th>Sexo Cria</th><th>Pelagem Cria</th><th style="width:60px"></th>
      </tr></thead>
      <tbody>
      <?php foreach ($linhas as $l):
        $dg       = $l['DiagnosticoGestacao'] ?? 'ND';
        $mid      = $l['MatrizID'];
        $rep      = $l['Reprodutor'];
        $nascido  = !empty($l['DataParto']);
        $evento   = $mortasSet[$mid] ?? '';            /* '' | 'obito' | 'venda' */
        $morta    = $evento !== '';
        $bloq     = $fechada || $nascido || $morta;    /* bloqueia edição se fechada, com parto, morta ou vendida */
        $clsLinha = $evento === 'venda' ? 'vendida' : ($evento === 'obito' ? 'bloqueada' : '');
        $urlNasc  = 'animal_form.php?pai='.urlencode($rep).'&mae='.urlencode($l['MatrizNome']).'&maeid='.urlencode($mid).'&especie='.urlencode($estSel['Especie']);
        if ($nascido)                     $urlNasc .= '&nascimento='.urlencode($l['DataParto']);
        if (!empty($l['SexoCria']))       $urlNasc .= '&sexo='.urlencode($l['SexoCria']);
        if (!empty($l['PelagemCria']))    $urlNasc .= '&pelagem='.urlencode($l['PelagemCria']);
        if (!empty($l['GrauSangueCria'])) $urlNasc .= '&grausangue='.urlencode($l['GrauSangueCria']);
        $trStyle = $morta ? '' : ($nascido ? 'background:rgba(143,212,0,.08);border-left:3px solid var(--lime)' : ($fechada ? 'opacity:.75' : ''));
      ?>
      <tr<?= $clsLinha ? ' class="'.$clsLinha.'"' : '' ?> data-mid="<?= e($mid) ?>"<?= $trStyle ? ' style="'.$trStyle.'"' : '' ?>>
        <td style="color:var(--muted);font-size:.73rem"><?= e($l['MatrizNumero']?:'-') ?></td>
        <td><?php if($l['aid']): ?><a class="td-a" href="animal.php?id=<?= e($l['aid']) ?>"><?= e($l['MatrizNome']) ?></a><?php else: echo e($l['MatrizNome']); endif; ?><?php if($evento==='obito'): ?> <span class="tag-obito">&#8224; Óbito</span><?php elseif($evento==='venda'): ?> <span class="tag-vendido">&#8594; Vendido</span><?php endif; ?></td>
        <td style="color:var(--muted);font-size:.73rem"><?= e($l['PelagemMatriz']?:'-') ?></td>
        <td>
          <div class="rep-cell" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>">
            <span class="rep-txt"><?= e($rep) ?></span>
            <?php if (!$bloq): ?>
            <button class="btn-rep" title="Alterar reprodutor" onclick="abrirRep(this)">&#9998;</button>
            <input class="rep-inp" type="text" placeholder="Buscar..." autocomplete="off">
            <div class="rep-drop"></div>
            <?php endif; ?>
          </div>
        </td>
        <td><?php if(!$bloq): ?><span class="ed" contenteditable="true" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="DataCobertura"><?= e(br($l['DataCobertura'])) ?></span><?php else: ?><span style="color:var(--muted);font-size:.8rem"><?= e(br($l['DataCobertura'])?:'-') ?></span><?php endif; ?></td>
        <td>
          <?php if(!$bloq): ?>
          <select class="dg <?= $dg ?>" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="DiagnosticoGestacao" data-prev="<?= e($dg) ?>">
            <option value="ND" <?= $dg==='ND'?'selected':'' ?>>ND</option>
            <option value="P"  <?= $dg==='P' ?'selected':'' ?>>Prenhe</option>
            <option value="V"  <?= $dg==='V' ?'selected':'' ?>>Vazia</option>
            <option value="A"  <?= $dg==='A' ?'selected':'' ?>>Aborto</option>
            <option value="N"  <?= $dg==='N' ?'selected':'' ?>>Natimorto</option>
          </select>
          <div class="dg-confirm">
            <input type="text" class="dg-confirm-data" placeholder="dd/mm/aaaa" maxlength="10">
            <button type="button" class="btn-dg-confirmar" title="Confirmar ocorrência">&#10003;</button>
            <button type="button" class="btn-dg-cancelar" title="Cancelar">&times;</button>
          </div>
          <?php else: ?>
          <span class="dg <?= $dg ?>" style="display:inline-block;pointer-events:none;border-radius:5px;padding:3px 8px;font-size:.76rem;font-weight:700"><?= e($dg) ?></span>
          <?php endif; ?>
        </td>
        <td style="color:var(--muted);font-size:.75rem" class="prev-parto" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>"><?= e(br($l['PrevParto'])?:'-') ?></td>
        <td><?php if(!$bloq): ?><span class="ed" contenteditable="true" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="DataParto"><?= e(br($l['DataParto'])) ?></span><?php else: ?><span style="color:var(--muted);font-size:.8rem"><?= e(br($l['DataParto'])?:'-') ?></span><?php endif; ?></td>
        <td>
          <?php if(!$bloq): ?>
          <select class="sel-s" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="SexoCria">
            <option value=""  <?= !$l['SexoCria']?'selected':'' ?>>-</option>
            <option value="M" <?= $l['SexoCria']==='M'?'selected':'' ?>>Macho</option>
            <option value="F" <?= $l['SexoCria']==='F'?'selected':'' ?>>Femea</option>
          </select>
          <?php else: ?><span style="color:var(--muted);font-size:.8rem"><?= e($l['SexoCria']?:'-') ?></span><?php endif; ?>
        </td>
        <td><?php if(!$bloq): ?><span class="ed" contenteditable="true" data-mid="<?= e($mid) ?>" data-rep="<?= e($rep) ?>" data-col="PelagemCria"><?= e($l['PelagemCria']?:'') ?></span><?php else: ?><span style="color:var(--muted);font-size:.8rem"><?= e($l['PelagemCria']?:'-') ?></span><?php endif; ?></td>
        <td style="white-space:nowrap">
          <a class="btn-nasc" href="<?= $urlNasc ?>"><span class="tt">Lançar Nascimento</span></a>
          <?php if (!$fechada): ?>
          <button class="btn-ocor" type="button" data-mid="<?= e($mid) ?>" data-nome="<?= e($l['MatrizNome']) ?>" onclick="abrirOcor(this.dataset.mid,this.dataset.nome)">
            <span class="dot"></span><span class="tt">Lançar Ocorrência</span>
          </button>
          <?php endif; ?>
          <?php if (!$fechada): ?>
          <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Remover esta linha?')">
            <input type="hidden" name="acao" value="del">
            <input type="hidden" name="tid"  value="<?= $id ?>">
            <input type="hidden" name="mid"  value="<?= e($mid) ?>">
            <input type="hidden" name="rep"  value="<?= e($rep) ?>">
            <button type="submit" class="btn-d" title="Remover">&#10005;</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php else: ?>
  <!-- ══════════ PAINEL DE LISTAGEM / CRIAÇÃO ══════════ -->

  <div class="top-bar">
    <h1>Estações de Reprodução</h1>
    <div style="margin-left:auto;display:flex;gap:8px">
      <button class="btn-s" onclick="toggleFP('panelCopiar')">&#10560; Copiar</button>
      <button class="btn-p" onclick="toggleFP('panelCriar')">＋ Nova Estação</button>
    </div>
  </div>
  <a class="back" href="index.php" style="display:inline-block;margin-bottom:18px">&larr; Painel</a>

  <?php $mqAll = marqueeRep($pdo); if ($mqAll): ?>
  <div class="marquee-wrap" style="margin-bottom:20px">
    <div class="marquee-tag">Reprodutores</div>
    <div class="marquee"><div class="marquee-track">
      <?php for ($i=0;$i<2;$i++): foreach($mqAll as $rm): $cor=$rm['taxa']>=70?'alta':($rm['taxa']>=40?'media':'baixa'); ?>
        <span class="mq-item">
          <span class="mq-nome"><?= e($rm['Reprodutor']) ?></span>
          <span class="mq-taxa <?= $cor ?>"><?= (int)$rm['taxa'] ?>%</span>
          <span class="mq-det"><?= $rm['prenhes'] ?>/<?= $rm['total'] ?></span>
          <span class="mq-sep">•</span>
        </span>
      <?php endforeach; endfor; ?>
    </div></div>
  </div>
  <?php endif; ?>

  <!-- Criar -->
  <div class="form-panel" id="panelCriar">
    <div class="form-panel-head" onclick="toggleFP('panelCriar')">
      <h2>＋ Criar Nova Estação</h2>
      <span class="fp-arr" id="arrCriar">&#9660;</span>
    </div>
    <div class="form-panel-body" id="bodyPanelCriar">
      <form method="post">
        <input type="hidden" name="acao" value="criar">
        <div class="fg-row">
          <div class="fg"><label>Temporada *</label>
            <input type="text" name="temporada" id="inpTempCriar" value="<?= e($proxTemp) ?>" placeholder="Ex: 2026/2027" maxlength="9" autocomplete="off"></div>
          <div class="fg"><label>Espécie *</label>
            <select name="especie">
              <option value="">Selecione...</option>
              <option value="Equino">Equino</option>
              <option value="Asinino">Asinino</option>
              <option value="Muar">Muar</option>
            </select></div>
          <div class="fg" style="flex:2"><label>Observação</label>
            <input type="text" name="observacao" placeholder="Opcional..."></div>
        </div>
        <button type="submit" class="btn-p">Criar Estação &rarr;</button>
      </form>
    </div>
  </div>

  <!-- Copiar -->
  <div class="form-panel" id="panelCopiar">
    <div class="form-panel-head" onclick="toggleFP('panelCopiar')">
      <h2>&#10560; Copiar Estação Existente</h2>
      <span class="fp-arr" id="arrCopiar">&#9660;</span>
    </div>
    <div class="form-panel-body" id="bodyPanelCopiar">
      <form method="post">
        <input type="hidden" name="acao" value="copiar">
        <div class="fg-row">
          <div class="fg"><label>Copiar de *</label>
            <select name="orig_temporada">
              <option value="">Origem...</option>
              <?php foreach ($temporadasExist as $t): ?>
                <option value="<?= e($t) ?>" <?= $t===$ultimaTemp?'selected':'' ?>><?= e($t) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="fg"><label>Nova Temporada *</label>
            <input type="text" name="nova_temporada" id="inpTempCopiar" value="<?= e($proxTemp) ?>" placeholder="Ex: 2026/2027" maxlength="9"></div>
          <div class="fg"><label>Espécie *</label>
            <select name="especie">
              <option value="">Selecione...</option>
              <option value="Equino">Equino</option>
              <option value="Asinino">Asinino</option>
              <option value="Muar">Muar</option>
            </select></div>
        </div>
        <p style="font-size:.76rem;color:var(--muted);margin:0 0 12px">Matrizes e reprodutores serão copiados com diagnóstico zerado (ND).</p>
        <button type="submit" class="btn-s">&#10560; Copiar Matrizes &rarr;</button>
      </form>
    </div>
  </div>

  <!-- Cards de estações -->
  <?php if (empty($todasEst)): ?>
    <div class="empty-panel" style="margin-top:24px">
      <div style="font-size:2.2rem;margin-bottom:10px">&#128040;</div>
      <p>Nenhuma estação cadastrada ainda.<br>Use o botão <strong>Nova Estação</strong> acima.</p>
    </div>
  <?php else: ?>
  <div style="font-size:.63rem;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);margin-top:24px;margin-bottom:14px;font-weight:700">
    <?= count($todasEst) ?> estação(ões) cadastrada(s)
  </div>
  <div class="est-grid">
    <?php $anoAtual = '';
    foreach ($todasEst as $est): $anoEst = substr($est['Temporada'],0,4);
      if ($anoEst !== $anoAtual): $anoAtual = $anoEst; ?>
        <div class="ano-sep"><?= $anoEst ?> / <?= (int)$anoEst+1 ?></div>
      <?php endif; ?>
      <div class="est-card">
        <div class="est-card-head">
          <?= chipEsp($est['Especie']) ?>
          <div style="flex:1">
            <div style="display:flex;align-items:center;gap:7px">
              <span class="est-temp" style="flex:none"><?= e($est['Temporada']) ?></span>
              <?php if (($est['Fechada']??'') === 'S'): ?>
                <span style="font-size:.55rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;padding:2px 7px;border-radius:20px;background:rgba(232,90,90,.12);border:1px solid rgba(232,90,90,.3);color:var(--red);white-space:nowrap">Encerrada</span>
              <?php else: ?>
                <span style="font-size:.55rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;padding:2px 7px;border-radius:20px;background:rgba(143,212,0,.1);border:1px solid rgba(143,212,0,.25);color:var(--lime);white-space:nowrap">Aberta</span>
              <?php endif; ?>
            </div>
            <?php if ($est['Observacao']): ?><div class="est-obs"><?= e($est['Observacao']) ?></div><?php endif; ?>
          </div>
        </div>
        <div class="est-stats">
          <div class="est-stat"><div class="sv"><?= (int)$est['qtd'] ?></div><div class="sk">Matrizes</div></div>
          <div class="est-stat hl"><div class="sv"><?= (int)$est['prenhes'] ?></div><div class="sk">Prenhes</div></div>
          <div class="est-stat"><div class="sv"><?= (int)$est['partos'] ?></div><div class="sk">Partos</div></div>
          <div class="est-stat"><div class="sv"><?= $est['taxa']!==null?(int)$est['taxa'].'%':'—' ?></div><div class="sk">Taxa</div></div>
        </div>
        <?php if ($est['taxa']!==null && $est['qtd']>0): ?>
        <div class="taxa-bar"><div class="taxa-fill" style="width:<?= min(100,(int)$est['taxa']) ?>%;background:<?= (int)$est['taxa']>=60?'var(--lime)':((int)$est['taxa']>=40?'#4fc3f7':'var(--amber)') ?>"></div></div>
        <?php endif; ?>
        <div class="est-actions">
          <a class="btn-abrir" href="temporada_nova.php?id=<?= $est['TemporadaID'] ?>">Abrir Gestão &rsaquo;</a>
          <form method="post" style="display:contents"
                onsubmit="return confirm('Excluir a estação <?= addslashes(e($est['Temporada'])) ?> (<?= addslashes(e($est['Especie'])) ?>)?\n\n<?= (int)$est['qtd'] ?> registro(s) serão removidos.\n\nEsta ação não pode ser desfeita.')">
            <input type="hidden" name="acao"      value="excluir">
            <input type="hidden" name="tid"       value="<?= $est['TemporadaID'] ?>">
            <input type="hidden" name="temporada" value="<?= e($est['Temporada']) ?>">
            <input type="hidden" name="especie"   value="<?= e($est['Especie']) ?>">
            <button type="submit" class="btn-excluir" title="Excluir estação">&#128465;</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php endif; ?>
</div><!-- /wrap -->

<?php if ($id && $estSel): ?>
<!-- ── MODAL OCORRÊNCIA ── -->
<div class="modal-bg" id="modalOcor">
  <div class="modal">
    <h2>&#9888; Lançar Ocorrência</h2>
    <div class="modal-animal" id="ocorNomeDisp"></div>
    <div class="modal-temp">Temporada: <?= e($estSel['Temporada']) ?> · <?= e($estSel['Especie']) ?></div>

    <label>Tipo de Ocorrência *</label>
    <select id="ocorTipo">
      <option value="">— selecione —</option>
      <option value="Morte">Morte</option>
      <option value="Venda">Venda</option>
      <option value="Doença">Doença</option>
      <option value="Lesão">Lesão</option>
      <option value="Acidente">Acidente</option>
      <option value="Fuga / Escapada">Fuga / Escapada</option>
      <option value="Outro">Outro</option>
    </select>

    <label id="ocorDataLabel">Data da Ocorrência</label>
    <input type="text" id="ocorData" placeholder="dd/mm/aaaa" maxlength="10" autocomplete="off">

    <label id="ocorDescLabel">Descrição / Causa</label>
    <textarea id="ocorDesc" placeholder="Descreva a ocorrência..."></textarea>

    <div id="ocorVendaHint" style="display:none;background:rgba(79,195,247,.08);border:1px solid rgba(79,195,247,.3);border-radius:8px;padding:11px 14px;color:#4fc3f7;font-size:.82rem;line-height:1.45">
      Você será levado à tela de <strong>Lançamento de Venda</strong>, onde poderá cadastrar o comprador, o número da NF, o valor e anexar a Nota Fiscal.
    </div>

    <div class="modal-actions">
      <button class="btn-modal-cancel" type="button" onclick="fecharOcor()">Cancelar</button>
      <button class="btn-ocor-save" id="ocorSaveBtn" type="button" onclick="salvarOcor()">Registrar</button>
    </div>
  </div>
</div>
<?php endif; ?>

<footer>Agropecuária Maragogipe &middot; <span class="g">1973</span> &middot; Itaquiraí / MS</footer>

<!-- ═══════════════════ SCRIPTS ═══════════════════ -->
<script>
/* sidebar esquerda hover */
(function(){
  var sb=document.getElementById('sidebar');
  if(!sb) return;
  var timer=null;
  sb.addEventListener('mouseenter',function(){ clearTimeout(timer); sb.classList.add('open'); });
  sb.addEventListener('mouseleave',function(){ timer=setTimeout(function(){ sb.classList.remove('open'); },400); });
  sb.addEventListener('mouseenter',function(){
    var active=sb.querySelector('.s-chip.active');
    if(active) setTimeout(function(){ active.scrollIntoView({block:'nearest',behavior:'smooth'}); },260);
  });
})();

/* sidebar direita hover */
(function(){
  var sbR=document.getElementById('sidebarR');
  if(!sbR) return;
  var timerR=null;
  sbR.addEventListener('mouseenter',function(){ clearTimeout(timerR); sbR.classList.add('open'); });
  sbR.addEventListener('mouseleave',function(){ timerR=setTimeout(function(){ sbR.classList.remove('open'); },400); });
})();

/* crosshair */
(function(){
  var hLine=document.getElementById('crosshairH'),vLine=document.getElementById('crosshairV'),label=document.getElementById('crosshairLabel');
  if(!hLine) return;
  var active=false;
  document.getElementById('btnCrosshair').addEventListener('click',function(){
    active=!active; this.classList.toggle('sr-btn-active',active);
    hLine.style.display=active?'block':'none'; vLine.style.display=active?'block':'none'; label.style.display=active?'block':'none';
    document.body.style.cursor=active?'none':'';
  });
  document.addEventListener('mousemove',function(e){
    if(!active) return;
    hLine.style.top=e.clientY+'px'; vLine.style.left=e.clientX+'px';
    var lx=e.clientX+14,ly=e.clientY-28;
    if(lx+90>window.innerWidth) lx=e.clientX-100;
    if(ly<0) ly=e.clientY+10;
    label.style.left=lx+'px'; label.style.top=ly+'px'; label.textContent=e.clientX+' × '+e.clientY;
  });
})();

/* caneta (calibrada: position:fixed + devicePixelRatio) */
(function(){
  var canvas=document.getElementById('drawCanvas'); if(!canvas) return;
  var ctx=canvas.getContext('2d'),penActive=false,drawing=false,penColor='#8fd400',penSize=2;
  var penOpts=document.getElementById('penOpts');
  var dpr=window.devicePixelRatio||1;
  function resize(){
    var w=window.innerWidth,h=window.innerHeight;
    var img=canvas.toDataURL();
    canvas.width=Math.round(w*dpr); canvas.height=Math.round(h*dpr);
    canvas.style.width=w+'px'; canvas.style.height=h+'px';
    ctx.scale(dpr,dpr);
    var i=new Image(); i.onload=function(){ctx.drawImage(i,0,0,w,h);}; i.src=img;
  }
  window.addEventListener('resize',resize);
  requestAnimationFrame(function(){requestAnimationFrame(resize);});
  function pos(e){ var r=canvas.getBoundingClientRect(); return {x:e.clientX-r.left,y:e.clientY-r.top}; }
  function posT(t){ var r=canvas.getBoundingClientRect(); return {x:t.clientX-r.left,y:t.clientY-r.top}; }
  function stroke(){ ctx.strokeStyle=penColor; ctx.lineWidth=penSize; ctx.lineCap='round'; ctx.lineJoin='round'; ctx.stroke(); }
  document.getElementById('btnPen').addEventListener('click',function(){
    penActive=!penActive; this.classList.toggle('sr-btn-active',penActive);
    canvas.style.pointerEvents=penActive?'auto':'none';
    penOpts.style.display=penActive?'block':'none';
    document.body.classList.toggle('pen-mode',penActive);
  });
  document.getElementById('btnClear').addEventListener('click',function(){ ctx.clearRect(0,0,canvas.width/dpr,canvas.height/dpr); });
  document.querySelectorAll('.sr-color').forEach(function(btn){ btn.addEventListener('click',function(){ document.querySelectorAll('.sr-color').forEach(function(b){b.classList.remove('active');}); this.classList.add('active'); penColor=this.dataset.color; }); });
  document.querySelectorAll('.sr-size').forEach(function(btn){ btn.addEventListener('click',function(){ document.querySelectorAll('.sr-size').forEach(function(b){b.classList.remove('active');}); this.classList.add('active'); penSize=parseInt(this.dataset.size); }); });
  canvas.addEventListener('mousedown',  function(e){ if(!penActive)return; drawing=true; var p=pos(e); ctx.beginPath(); ctx.moveTo(p.x,p.y); });
  canvas.addEventListener('mousemove',  function(e){ if(!penActive||!drawing)return; var p=pos(e); ctx.lineTo(p.x,p.y); stroke(); });
  canvas.addEventListener('mouseup',    function(){drawing=false;});
  canvas.addEventListener('mouseleave', function(){drawing=false;});
  canvas.addEventListener('touchstart', function(e){ if(!penActive)return; e.preventDefault(); drawing=true; var p=posT(e.touches[0]); ctx.beginPath(); ctx.moveTo(p.x,p.y); },{passive:false});
  canvas.addEventListener('touchmove',  function(e){ if(!penActive||!drawing)return; e.preventDefault(); var p=posT(e.touches[0]); ctx.lineTo(p.x,p.y); stroke(); },{passive:false});
  canvas.addEventListener('touchend',   function(){drawing=false;});
})();

/* marquee velocidade */
(function(){
  document.querySelectorAll('.marquee-track').forEach(function(track){
    var largura=track.scrollWidth/2, dur=Math.max(largura/70,12);
    track.style.animationDuration=dur.toFixed(1)+'s';
  });
  window.addEventListener('resize',function(){
    document.querySelectorAll('.marquee-track').forEach(function(track){
      var largura=track.scrollWidth/2, dur=Math.max(largura/70,12);
      track.style.animationDuration=dur.toFixed(1)+'s';
    });
  });
})();

/* painéis colapsáveis */
function toggleFP(id) {
  var body = document.getElementById('body'+id.charAt(0).toUpperCase()+id.slice(1));
  var arr  = document.getElementById('arr'+id.replace('panel','').charAt(0).toUpperCase()+id.replace('panel','').slice(1));
  if (!body) return;
  var open = body.classList.toggle('open');
  if (arr) arr.classList.toggle('open', open);
}

/* máscara AAAA/AAAA */
['inpTempCriar','inpTempCopiar'].forEach(function(id){
  var el=document.getElementById(id); if(!el) return;
  el.addEventListener('input',function(){
    var v=this.value.replace(/\D/g,'');
    if(v.length>4) v=v.slice(0,4)+'/'+v.slice(4,8);
    this.value=v;
  });
});
<?php if ($msgType==='erro'): ?>toggleFP('panelCriar');<?php endif; ?>
</script>

<?php if ($id && $estSel): ?>
<script>
const FEMEAS  = <?= json_encode($femeas) ?>;
const REPLIST = <?= json_encode($repList) ?>;
const ESP     = <?= json_encode($estSel['Especie']) ?>;
const PID     = <?= $id ?>;

/* autocomplete genérico */
function ac(inpId,dropId,lista,keyF,renderFn,onSel){
  var inp=document.getElementById(inpId), drop=document.getElementById(dropId);
  inp.addEventListener('input',function(){
    var q=this.value.trim().toLowerCase();
    if(!q){drop.style.display='none';return;}
    var r=lista.filter(d=>d[keyF].toLowerCase().includes(q)).slice(0,25);
    if(!r.length){drop.style.display='none';return;}
    drop.innerHTML=r.map(renderFn).join(''); drop.style.display='block';
  });
  drop.addEventListener('click',e=>{var d=e.target.closest('[data-val]');if(!d)return;onSel(d,inp);drop.style.display='none';});
  document.addEventListener('click',e=>{if(!inp.contains(e.target)&&!drop.contains(e.target))drop.style.display='none';});
}
ac('acM','dropM',FEMEAS,'Nome',
  f=>`<div data-val="${f.Nome}" data-id="${f.AnimalID}">${f.Nome}${f.Numero?' <span style="font-size:.7rem;color:var(--muted)">Nº${f.Numero}</span>':''}</div>`,
  (d,inp)=>{inp.value=d.dataset.val;document.getElementById('midH').value=d.dataset.id;}
);
ac('acR','dropR',REPLIST,'Nome',
  r=>`<div data-val="${r.Nome}" style="${r.Especie!==ESP?'opacity:.5':''}">${r.Nome}<span style="font-size:.62rem;color:var(--muted);margin-left:6px">${r.Especie}</span></div>`,
  (d,inp)=>{inp.value=d.dataset.val;}
);

/* máscara data cobertura: dd/mm/aa */
var inpC=document.getElementById('inpC');
if(inpC) inpC.addEventListener('input',function(){
  var v=this.value.replace(/\D/g,'');
  if(v.length>2) v=v.slice(0,2)+'/'+v.slice(2);
  if(v.length>5) v=v.slice(0,5)+'/'+v.slice(5,7);
  this.value=v;
});

function valAdd(){
  if(!document.getElementById('midH').value){alert('Selecione uma matriz da lista.');return false;}
  if(!document.getElementById('acR').value.trim()){alert('Informe o reprodutor.');return false;}
  return true;
}

/* salvar via AJAX */
function salvar(mid,rep,col,val,dataEvento){
  var params={acao:'upd',tid:PID,mid,rep,col,val};
  if(dataEvento) params.data_evento=dataEvento;
  return fetch('temporada_nova.php?id='+PID,{
    method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:new URLSearchParams(params)
  }).then(r=>r.json());
}

/* posiciona o cursor no fim de um campo contenteditable */
function caretParaFim(el){
  var range=document.createRange(); range.selectNodeContents(el); range.collapse(false);
  var sel=window.getSelection(); sel.removeAllRanges(); sel.addRange(range);
}

/* máscara de data (insere "/" automaticamente) nos campos editáveis da tabela */
function mascararDataEd(el,digitosAno){
  el.addEventListener('input',function(){
    var v=this.textContent.replace(/\D/g,'').slice(0,4+digitosAno);
    if(v.length>2) v=v.slice(0,2)+'/'+v.slice(2);
    if(v.length>5) v=v.slice(0,5)+'/'+v.slice(5);
    if(this.textContent!==v){ this.textContent=v; caretParaFim(this); }
  });
}
document.querySelectorAll('.ed[data-col="DataCobertura"]').forEach(el=>mascararDataEd(el,2));
document.querySelectorAll('.ed[data-col="DataParto"]').forEach(el=>mascararDataEd(el,4));

/* maiúsculas automáticas nos campos de texto livre da tabela */
document.querySelectorAll('.ed[data-col="PelagemCria"]').forEach(el=>{
  el.addEventListener('input',function(){
    var maiusc=this.textContent.toUpperCase();
    if(this.textContent!==maiusc){ this.textContent=maiusc; caretParaFim(this); }
  });
});

/* edição inline */
document.querySelectorAll('.ed').forEach(el=>{
  el.addEventListener('blur',function(){
    var mid=this.dataset.mid, rep=this.dataset.rep, col=this.dataset.col, el2=this;
    salvar(mid,rep,col,this.textContent.trim()).then(function(resp){
      /* Data de Cobertura recalcula a Previsão de Parto (+365 dias) */
      if (col==='DataCobertura' && resp && 'prevParto' in resp) {
        var cel = document.querySelector('.prev-parto[data-mid="'+CSS.escape(mid)+'"][data-rep="'+CSS.escape(rep)+'"]');
        if (cel) cel.textContent = resp.prevParto || '-';
      }
    });
    this.classList.add('ok'); setTimeout(()=>this.classList.remove('ok'),700);
  });
  el.addEventListener('keydown',e=>{
    if(e.key==='Enter'){e.preventDefault();e.target.blur();}
    if(e.key==='Escape')document.getSelection().removeAllRanges();
  });
});

/* máscara de data (dd/mm/aaaa) no painel de confirmação de ocorrência */
document.querySelectorAll('.dg-confirm-data').forEach(function(inp){
  inp.addEventListener('input',function(){
    var v=this.value.replace(/\D/g,'').slice(0,8);
    if(v.length>2) v=v.slice(0,2)+'/'+v.slice(2);
    if(v.length>5) v=v.slice(0,5)+'/'+v.slice(5);
    this.value=v;
  });
  inp.addEventListener('keydown',function(e){
    if(e.key==='Enter'){ e.preventDefault(); this.closest('.dg-confirm').querySelector('.btn-dg-confirmar').click(); }
    if(e.key==='Escape'){ e.preventDefault(); this.closest('.dg-confirm').querySelector('.btn-dg-cancelar').click(); }
  });
});

/* Abre o painel de confirmação (data + botão branco) quando DG vira Aborto/Natimorto.
   Só salva no banco e lança a ocorrência quando o usuário clica em Confirmar. */
function abrirConfirmacaoDg(sel, v){
  var wrap = sel.parentElement.querySelector('.dg-confirm');
  var inp  = wrap.querySelector('.dg-confirm-data');
  var pad  = n=>String(n).padStart(2,'0'); var hoje=new Date();
  inp.value = pad(hoje.getDate())+'/'+pad(hoje.getMonth()+1)+'/'+hoje.getFullYear();
  wrap.classList.add('open');
  sel.disabled = true;
  inp.focus();

  var btnOk  = wrap.querySelector('.btn-dg-confirmar');
  var btnCan = wrap.querySelector('.btn-dg-cancelar');

  function fechar(){
    wrap.classList.remove('open');
    sel.disabled = false;
    btnOk.onclick = null; btnCan.onclick = null;
  }

  btnCan.onclick = function(){
    sel.value = sel.dataset.prev || 'ND';
    sel.className = 'dg ' + sel.value;
    fechar();
  };
  btnOk.onclick = function(){
    var dataEvt = inp.value.trim();
    if(!/^\d{2}\/\d{2}\/\d{4}$/.test(dataEvt)){
      alert('Formato de data inválido. Use dd/mm/aaaa.'); inp.focus(); return;
    }
    sel.className = 'dg ' + v; sel.dataset.prev = v;
    salvar(sel.dataset.mid, sel.dataset.rep, sel.dataset.col, v, dataEvt).then(function(){
      /* dispara todo o processo normal: grava DG, cria a ocorrência no banco
         e atualiza a Data Parto exibida na linha */
      var tr = sel.closest('tr');
      if (tr) { var dp = tr.querySelector('.ed[data-col="DataParto"]'); if (dp) dp.textContent = dataEvt; }
    });
    fechar();
  };
}

/* DG e SexoCria */
document.querySelectorAll('.dg,.sel-s').forEach(sel=>{
  sel.addEventListener('change',function(){
    if(this.classList.contains('dg')){
      var v=this.value;
      if(v==='A'||v==='N'){
        abrirConfirmacaoDg(this, v);
        return; /* aguarda o clique em Confirmar */
      }
      this.className='dg '+v; this.dataset.prev=v;
    }
    salvar(this.dataset.mid,this.dataset.rep,this.dataset.col,this.value);
  });
});

/* editar reprodutor inline */
function abrirRep(btn){
  var cell=btn.closest('.rep-cell');
  var txt=cell.querySelector('.rep-txt'),inp=cell.querySelector('.rep-inp'),drop=cell.querySelector('.rep-drop');
  txt.style.display='none'; btn.style.display='none';
  inp.style.display='block'; inp.value=txt.textContent.trim(); inp.focus();
  function filtrar(){
    var q=inp.value.trim().toLowerCase();
    if(!q){drop.style.display='none';return;}
    var r=REPLIST.filter(d=>d.Nome.toLowerCase().includes(q)).slice(0,20);
    if(!r.length){drop.style.display='none';return;}
    drop.innerHTML=r.map(d=>`<div data-val="${d.Nome}" style="${d.Especie!==ESP?'opacity:.5':''}">${d.Nome}<span style="font-size:.62rem;color:var(--muted);margin-left:6px">${d.Especie}</span></div>`).join('');
    drop.style.display='block';
  }
  inp.addEventListener('input',filtrar);
  drop.addEventListener('click',function(e){
    var d=e.target.closest('[data-val]'); if(!d) return;
    var novoRep=d.dataset.val, mid=cell.dataset.mid, repAnt=cell.dataset.rep;
    salvar(mid,repAnt,'Reprodutor',novoRep).then(()=>{
      txt.textContent=novoRep; cell.dataset.rep=novoRep;
      var tr=cell.closest('tr');
      tr.querySelectorAll('[data-rep]').forEach(el=>el.dataset.rep=novoRep);
      var btnN=tr.querySelector('.btn-nasc');
      if(btnN){var u=new URL(btnN.href,location.href);u.searchParams.set('pai',novoRep);btnN.href=u.pathname+'?'+u.searchParams.toString();}
    });
    fecharRep(cell);
  });
  function fecharRep(c){
    c.querySelector('.rep-txt').style.display='';
    c.querySelector('.btn-rep').style.display='';
    c.querySelector('.rep-inp').style.display='none';
    c.querySelector('.rep-drop').style.display='none';
    inp.removeEventListener('input',filtrar);
  }
  inp.addEventListener('keydown',e=>{if(e.key==='Escape')fecharRep(cell);});
  inp.addEventListener('blur',()=>setTimeout(()=>{if(!drop.matches(':hover'))fecharRep(cell);},150));
}

document.addEventListener('click',function(e){
  document.querySelectorAll('.rep-cell').forEach(cell=>{
    if(!cell.contains(e.target)){
      var inp=cell.querySelector('.rep-inp');
      if(inp&&inp.style.display==='block'){
        cell.querySelector('.rep-txt').style.display='';
        cell.querySelector('.btn-rep').style.display='';
        inp.style.display='none';
        cell.querySelector('.rep-drop').style.display='none';
      }
    }
  });
});

/* ── MODAL OCORRÊNCIA ── */
var _ocorMid=null,_ocorNome=null;
function abrirOcor(mid,nome){
  _ocorMid=mid; _ocorNome=nome;
  document.getElementById('ocorNomeDisp').textContent=nome;
  document.getElementById('ocorTipo').value='';
  document.getElementById('ocorData').value='';
  document.getElementById('ocorDesc').value='';
  document.getElementById('ocorDescLabel').textContent='Descrição / Causa';
  /* reseta o estado "Venda" (campos visíveis, botão padrão) */
  ['ocorDataLabel','ocorData','ocorDescLabel','ocorDesc'].forEach(function(idEl){ document.getElementById(idEl).style.display=''; });
  document.getElementById('ocorVendaHint').style.display='none';
  document.getElementById('ocorSaveBtn').textContent='Registrar';
  document.getElementById('modalOcor').classList.add('open');
  setTimeout(function(){document.getElementById('ocorTipo').focus();},50);
}
function fecharOcor(){ document.getElementById('modalOcor').classList.remove('open'); _ocorMid=null; }
document.getElementById('modalOcor').addEventListener('click',function(e){ if(e.target===this) fecharOcor(); });
document.getElementById('ocorTipo').addEventListener('change',function(){
  var venda = this.value==='Venda';
  /* Venda usa a tela completa: esconde data/descrição e mostra aviso */
  ['ocorDataLabel','ocorData','ocorDescLabel','ocorDesc'].forEach(function(idEl){
    document.getElementById(idEl).style.display = venda ? 'none' : '';
  });
  document.getElementById('ocorVendaHint').style.display = venda ? 'block' : 'none';
  document.getElementById('ocorSaveBtn').textContent = venda ? 'Lançar Venda →' : 'Registrar';
  if(!venda){
    var lbl='Descrição / Causa', ph='Descreva a ocorrência...';
    if(this.value==='Morte'){ lbl='Causa da Morte'; ph='Causa, diagnóstico, veterinário...'; }
    document.getElementById('ocorDescLabel').textContent=lbl;
    document.getElementById('ocorDesc').placeholder=ph;
  }
});
document.getElementById('ocorData').addEventListener('input',function(){
  var v=this.value.replace(/\D/g,'');
  if(v.length>2)v=v.slice(0,2)+'/'+v.slice(2);
  if(v.length>5)v=v.slice(0,5)+'/'+v.slice(5,9);
  this.value=v;
});
function salvarOcor(){
  var tipo=document.getElementById('ocorTipo').value;
  var data=document.getElementById('ocorData').value;
  var desc=document.getElementById('ocorDesc').value.trim();
  if(!tipo){alert('Selecione o tipo de ocorrência.');return;}
  /* Venda → tela completa de lançamento (cadastro do comprador + NF + anexo) */
  if(tipo==='Venda'){ window.location.href='venda_form.php?id='+encodeURIComponent(_ocorMid)+'&ret='+encodeURIComponent('temporada_nova.php?id='+PID); return; }
  if(tipo==='Morte'){ if(!confirm('Registrar MORTE para '+_ocorNome+'?\n\nO animal será atualizado para Situação "Morto" e a linha ficará bloqueada para edição.')) return; }
  var midAtual=_ocorMid;
  fetch('temporada_nova.php?id='+PID,{
    method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:new URLSearchParams({acao:'ocorrencia',tid:PID,mid:midAtual,tipo:tipo,data:data,desc:desc})
  })
  .then(function(r){ if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
  .then(function(res){
    if(!res.ok){ alert('Erro ao registrar ocorrência.'); return; }
    fecharOcor();
    if(tipo==='Morte' || tipo==='Venda'){
      var venda=tipo==='Venda';
      var tr=document.querySelector('tr[data-mid="'+midAtual+'"]');
      if(tr){
        tr.classList.add(venda?'vendida':'bloqueada');
        var tdNome=tr.cells[1];
        var tagCls=venda?'tag-vendido':'tag-obito';
        if(tdNome && !tdNome.querySelector('.'+tagCls)){
          var tag=document.createElement('span'); tag.className=tagCls;
          tag.innerHTML=venda?' &#8594; Vendido':' &#8224; Óbito'; tdNome.appendChild(tag);
        }
      }
    } else {
      alert('Ocorrência registrada com sucesso.');
    }
  })
  .catch(function(err){ alert('Erro de comunicação com o servidor: '+err.message); });
}
</script>
<?php endif; ?>

<?php if ($id): ?>
<script>
(function(){
  var tbl = document.querySelector('table.t');
  if (!tbl) return;
  var thead = tbl.querySelector('thead');
  if (!thead) return;

  /* cria o clone fixo */
  var ghost = document.createElement('table');
  ghost.className = 't';
  ghost.style.cssText = 'position:fixed;top:0;left:0;right:0;width:100%;z-index:200;border-collapse:collapse;font-size:.85rem;pointer-events:none;display:none;border-bottom:1px solid var(--line);';
  ghost.appendChild(thead.cloneNode(true));
  document.body.appendChild(ghost);

  function syncWidth(){
    /* alinha cada coluna do ghost com a tabela real */
    var ths = thead.querySelectorAll('th');
    var gths = ghost.querySelectorAll('th');
    var rect = tbl.getBoundingClientRect();
    ghost.style.left = rect.left + 'px';
    ghost.style.width = rect.width + 'px';
    ths.forEach(function(th,i){
      if(gths[i]) gths[i].style.width = th.offsetWidth + 'px';
    });
  }

  function onScroll(){
    var rect = thead.getBoundingClientRect();
    if (rect.bottom < 0) {
      ghost.style.display = '';
      syncWidth();
    } else {
      ghost.style.display = 'none';
    }
  }

  window.addEventListener('scroll', onScroll, {passive:true});
  window.addEventListener('resize', function(){ if(ghost.style.display!=='none') syncWidth(); });
})();
</script>
<?php endif; ?>
</body>
</html>
