<?php
// Conexão e funções de consulta — Agropecuária Maragogipe
function db() {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . __DIR__ . '/maragogipe.db');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }
    return $pdo;
}
function val($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
function rows($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function row($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetch(); }

function estacoes() {
    // Retorna apenas temporadas que têm dados no Fato_Reproducao
    return array_column(rows("SELECT DISTINCT Temporada FROM Fato_Reproducao WHERE Temporada IS NOT NULL ORDER BY Temporada DESC"), 'Temporada');
}
function filtroTemp($est, $col = 'Temporada') {
    return ($est && $est !== 'todas') ? " AND $col = " . db()->quote($est) : "";
}

function indicadores($est = null) {
    $fR = filtroTemp($est); $fO = filtroTemp($est);
    $temPorTemp = ($est && $est !== 'todas');
    if ($temPorTemp) {
        $animaisTemp = (int) val("SELECT COUNT(DISTINCT id) FROM (
            SELECT MatrizID id FROM Fato_Reproducao WHERE 1=1 $fR
            UNION SELECT AnimalID id FROM Fato_Ocorrencias WHERE 1=1 $fO)");
    } else {
        $animaisTemp = (int) val("SELECT COUNT(*) FROM Dim_Animal");
    }
    return [
        'porTemp'    => $temPorTemp,
        'total'      => $animaisTemp,
        'plantel'    => (int) val("SELECT COUNT(*) FROM Dim_Animal WHERE Situacao='Ativo/Plantel'"),
        'equinos'    => (int) val("SELECT COUNT(*) FROM Dim_Animal WHERE Especie='Equino'"),
        'asininos'   => (int) val("SELECT COUNT(*) FROM Dim_Animal WHERE Especie='Asinino'"),
        'muares'     => (int) val("SELECT COUNT(*) FROM Dim_Animal WHERE Especie='Muar'"),
        'matrizes'   => (int) val("SELECT COUNT(DISTINCT MatrizID) FROM Fato_Reproducao WHERE 1=1 $fR"),
        'coberturas' => (int) val("SELECT COUNT(*) FROM Fato_Reproducao WHERE 1=1 $fR"),
        'prenhez'    => round((float) (val("SELECT 100.0*SUM(CASE WHEN DiagnosticoGestacao='P' THEN 1 ELSE 0 END)/NULLIF(COUNT(*),0) FROM Fato_Reproducao WHERE 1=1 $fR") ?: 0), 1),
        'gestacao'   => round((float) (val("SELECT AVG(GestacaoDias) FROM Fato_Reproducao WHERE GestacaoDias>250 AND GestacaoDias<400 $fR") ?: 0), 0),
        'partos'     => (int) val("SELECT COUNT(*) FROM Fato_Reproducao WHERE DataParto IS NOT NULL AND DataParto<>'' $fR"),
        'abortos'    => (int) val("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE TipoOcorrencia='Aborto' $fO"),
        'natimortos' => (int) val("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE TipoOcorrencia='Natimorto' $fO"),
        'mortes'     => (int) val("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE TipoOcorrencia IN ('Morte','Morte Produto','Morte Matriz') $fO"),
        'vendas'     => (int) val("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE TipoOcorrencia='Venda' $fO"),
        'domas'      => (int) val("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE TipoOcorrencia='Doma' $fO"),
        'valorVendas'=> (float) (val("SELECT SUM(Valor) FROM Fato_Vendas WHERE Valor IS NOT NULL") ?: 0),
    ];
}

function porLocal($est = null) {
    if ($est && $est !== 'todas') {
        return rows("SELECT d.LocalAtual, COUNT(*) n FROM Dim_Animal d
            WHERE d.LocalAtual IS NOT NULL AND d.LocalAtual<>''
            AND d.AnimalID IN (
                SELECT MatrizID FROM Fato_Reproducao WHERE Temporada=?
                UNION SELECT AnimalID FROM Fato_Ocorrencias WHERE Temporada=?)
            GROUP BY d.LocalAtual ORDER BY n DESC", [$est, $est]);
    }
    return rows("SELECT LocalAtual, COUNT(*) n FROM Dim_Animal WHERE LocalAtual IS NOT NULL AND LocalAtual<>'' GROUP BY LocalAtual ORDER BY n DESC");
}
function ocorrenciasPorTipo($est = null) {
    $f = filtroTemp($est);
    return rows("SELECT TipoOcorrencia, COUNT(*) n FROM Fato_Ocorrencias WHERE 1=1 $f GROUP BY TipoOcorrencia ORDER BY n DESC");
}

// taxa de prenhez por espécie na estação (ou geral)
function prenhezEspecie($especie, $est = null) {
    $f = filtroTemp($est);
    $tot = (int) val("SELECT COUNT(*) FROM Fato_Reproducao WHERE Especie=? $f", [$especie]);
    if ($tot === 0) return ['taxa'=>0, 'prenhes'=>0, 'total'=>0];
    $pr = (int) val("SELECT COUNT(*) FROM Fato_Reproducao WHERE Especie=? AND DiagnosticoGestacao='P' $f", [$especie]);
    return ['taxa'=>round(100.0*$pr/$tot,1), 'prenhes'=>$pr, 'total'=>$tot];
}

// reprodutores da estação com sua taxa de prenhez (para o marquee)
function reprodutoresPrenhez($est = null, $esp = null) {
    $f = filtroTemp($est);
    $fEsp = ($esp && $esp !== 'todas') ? " AND Especie = " . db()->quote(ucfirst(strtolower($esp))) : "";
    return rows("SELECT Reprodutor,
                   COUNT(*) total,
                   SUM(CASE WHEN DiagnosticoGestacao='P' THEN 1 ELSE 0 END) prenhes,
                   ROUND(100.0*SUM(CASE WHEN DiagnosticoGestacao='P' THEN 1 ELSE 0 END)/COUNT(*),0) taxa
                 FROM Fato_Reproducao
                 WHERE Reprodutor IS NOT NULL AND Reprodutor<>'' $f $fEsp
                 GROUP BY Reprodutor
                 HAVING COUNT(*) >= 2
                 ORDER BY total DESC", []);
}
function prenhezTemporada($especie) {
    return rows("SELECT Temporada, [TaxaPrenhez_%] taxa, Matrizes, Partos FROM Resumo_Temporada WHERE Especie=? AND CAST(SUBSTR(Temporada,1,4) AS INT)>=2018 ORDER BY Temporada", [$especie]);
}
function topReprodutores($est = null) {
    $f = filtroTemp($est);
    return rows("SELECT Reprodutor, COUNT(*) n FROM Fato_Reproducao WHERE Reprodutor IS NOT NULL AND Reprodutor<>'' $f GROUP BY Reprodutor ORDER BY n DESC LIMIT 8");
}

function buscarAnimais($termo) {
    $t = '%' . $termo . '%';
    return rows("SELECT AnimalID, Nome, Especie, Sexo, IdadeAnos, Situacao, LocalAtual, Registro
                 FROM Dim_Animal WHERE Nome LIKE ? OR Registro LIKE ? OR Numero LIKE ?
                 ORDER BY Nome LIMIT 60", [$t, $t, $t]);
}
function animalIdPorNome($nome) {
    if (!$nome) return null;
    return val("SELECT AnimalID FROM Dim_Animal WHERE Nome=? LIMIT 1", [$nome]) ?: null;
}
function animal($id) {
    $a = row("SELECT * FROM Dim_Animal WHERE AnimalID=?", [$id]);
    if (!$a) return null;
    $a['PaiID']        = animalIdPorNome($a['Pai']);
    $a['MaeID']        = animalIdPorNome($a['Mae']);
    $a['AvoPaternoID'] = animalIdPorNome($a['AvoPaterno']);
    $a['AvoMaternoID'] = animalIdPorNome($a['AvoMaterno']);
    return $a;
}
function reproducaoComoReprodutor($nome) {
    if (!$nome) return [];
    return rows("SELECT Temporada,
                   COUNT(*) total,
                   SUM(CASE WHEN DiagnosticoGestacao='P' THEN 1 ELSE 0 END) prenhes,
                   ROUND(100.0*SUM(CASE WHEN DiagnosticoGestacao='P' THEN 1 ELSE 0 END)/COUNT(*),1) taxa
                 FROM Fato_Reproducao
                 WHERE Reprodutor=?
                 GROUP BY Temporada
                 ORDER BY Temporada", [$nome]);
}
function ocorrenciasAnimal($id) {
    return rows("SELECT TipoOcorrencia, DataOcorrencia, Descricao, Temporada, Origem
                 FROM Fato_Ocorrencias WHERE AnimalID=?
                 ORDER BY CASE WHEN DataOcorrencia IS NULL OR DataOcorrencia='' THEN 1 ELSE 0 END, DataOcorrencia", [$id]);
}
function reproducaoAnimal($id) {
    return rows("SELECT Temporada, DataCobertura, Reprodutor, DiagnosticoGestacao, Resultado,
                 PrevParto, DataParto, SexoCria, GestacaoDias, NotaRodape,
                 GrauSangue, PelagemCria, GrauSangueCria
                 FROM Fato_Reproducao WHERE MatrizID=? ORDER BY Temporada", [$id]);
}
function filhosAnimal($nome, $aid, $nascimento, $especie) {
    if (!$nome) return [];
    $ano_min = $nascimento ? (intval(substr($nascimento,0,4)) + 1) : 0;
    $nomeNorm = normalizaTexto($nome);
    $todos = rows("SELECT AnimalID, Nome, Especie, Sexo, AnoNascimento, Mae FROM Dim_Animal
                   WHERE Mae IS NOT NULL AND Mae <> '' AND AnimalID != ?
                   AND (AnoNascimento IS NULL OR AnoNascimento >= ?)", [$aid, $ano_min]);
    $filhos = [];
    foreach ($todos as $f) {
        $maeBase = preg_replace('/\s*-\s*.*$/u', '', $f['Mae']);
        if (normalizaTexto($maeBase) === $nomeNorm) {
            $filhos[] = $f;
        }
    }
    usort($filhos, fn($a,$b) => ($a['AnoNascimento'] ?? 0) <=> ($b['AnoNascimento'] ?? 0));
    return $filhos;
}
function filhosComoPai($nome, $aid, $nascimento) {
    if (!$nome) return [];
    $ano_min = $nascimento ? (intval(substr($nascimento,0,4)) + 1) : 0;
    $nomeNorm = normalizaTexto($nome);
    $todos = rows("SELECT AnimalID, Nome, Especie, Sexo, AnoNascimento, Pai FROM Dim_Animal
                   WHERE Pai IS NOT NULL AND Pai <> '' AND AnimalID != ?
                   AND (AnoNascimento IS NULL OR AnoNascimento >= ?)", [$aid, $ano_min]);
    $filhos = [];
    foreach ($todos as $f) {
        $paiBase = preg_replace('/\s*-\s*.*$/u', '', $f['Pai']);
        if (normalizaTexto($paiBase) === $nomeNorm) {
            $filhos[] = $f;
        }
    }
    usort($filhos, fn($a,$b) => ($a['AnoNascimento'] ?? 0) <=> ($b['AnoNascimento'] ?? 0));
    return $filhos;
}

// Remove acentos e normaliza para comparação
function normalizaTexto($s) {
    $s = function_exists('mb_strtoupper') ? mb_strtoupper(trim($s), 'UTF-8') : strtoupper(trim($s));
    $map = ['á'=>'A','à'=>'A','â'=>'A','ã'=>'A','ä'=>'A','é'=>'E','ê'=>'E','è'=>'E','ë'=>'E',
            'í'=>'I','î'=>'I','ì'=>'I','ï'=>'I','ó'=>'O','ô'=>'O','õ'=>'O','ò'=>'O','ö'=>'O',
            'ú'=>'U','û'=>'U','ù'=>'U','ü'=>'U','ç'=>'C','ñ'=>'N',
            'Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','Ä'=>'A','É'=>'E','Ê'=>'E','È'=>'E','Ë'=>'E',
            'Í'=>'I','Î'=>'I','Ì'=>'I','Ï'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ò'=>'O','Ö'=>'O',
            'Ú'=>'U','Û'=>'U','Ù'=>'U','Ü'=>'U','Ç'=>'C','Ñ'=>'N'];
    $s = strtr($s, $map);
    return preg_replace('/\s+/', ' ', $s);
}

function brl($v) { return ($v===null||$v==='') ? '—' : 'R$ ' . number_format((float)$v, 0, ',', '.'); }
function dataBR($d) {
    if (!$d) return '—';
    $d = substr($d, 0, 10); $p = explode('-', $d);
    return count($p) === 3 ? "{$p[2]}/{$p[1]}/{$p[0]}" : $d;
}
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function maiusc($s) {
    if (function_exists('mb_strtoupper')) return mb_strtoupper($s, 'UTF-8');
    $ac = ['á'=>'Á','à'=>'À','â'=>'Â','ã'=>'Ã','é'=>'É','ê'=>'Ê','í'=>'Í','ó'=>'Ó','ô'=>'Ô','õ'=>'Õ','ú'=>'Ú','ç'=>'Ç'];
    return strtr(strtoupper($s), $ac);
}
function minusc($s) {
    if (function_exists('mb_strtolower')) return mb_strtolower($s, 'UTF-8');
    $ac = ['Á'=>'á','À'=>'à','Â'=>'â','Ã'=>'ã','É'=>'é','Ê'=>'ê','Í'=>'í','Ó'=>'ó','Ô'=>'ô','Õ'=>'õ','Ú'=>'ú','Ç'=>'ç'];
    return strtr(strtolower($s), $ac);
}

// Filtro de espécie para o dashboard
function filtroEspecie($esp) {
    if (!$esp || $esp === 'todas') return '';
    $mapa = ['equino'=>'Equino','asinino'=>'Asinino','muar'=>'Muar'];
    $v = $mapa[strtolower($esp)] ?? null;
    return $v ? " AND Especie=".db()->quote($v) : '';
}

// Lista de animais de uma estação filtrada por espécie
function animaisEstacao($est, $esp) {
    if (!$est || $est === 'todas' || !$esp || $esp === 'todas') return [];
    $mapa = ['equino'=>'Equino','asinino'=>'Asinino','muar'=>'Muar'];
    $espVal = $mapa[strtolower($esp)] ?? null;
    if (!$espVal) return [];
    return rows("SELECT DISTINCT
        a.AnimalID, a.Nome, a.Numero, a.Registro, a.Especie, a.Sexo,
        a.Nascimento, a.IdadeAnos, a.Situacao, a.LocalAtual,
        a.Pelagem, a.Caracteristicas, a.SugestaoVenda,
        r.Reprodutor, r.DiagnosticoGestacao, r.DataCobertura,
        r.PrevParto, r.DataParto, r.SexoCria, r.GestacaoDias
        FROM Fato_Reproducao r
        JOIN Dim_Animal a ON r.MatrizID = a.AnimalID
        WHERE r.Temporada = ? AND a.Especie = ?
        ORDER BY a.Nome", [$est, $espVal]);
}
