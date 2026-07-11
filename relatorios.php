<?php
// ============================================================
// Motor de relatórios — Agropecuária Maragogipe
// Gera Excel (.xlsx via PhpSpreadsheet) e PDF (via dompdf)
// ------------------------------------------------------------
// Estrutura: funções de DADOS (rel*) devolvem um array padrão
//   ['titulo','subtitulo','colunas','linhas','rodape']
// e os RENDERIZADORES (enviarXlsx / enviarPdfTabela) transformam
// esse array no arquivo correspondente. A ficha individual tem
// renderizador próprio (HTML rico).
// ============================================================

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/db.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Dompdf\Dompdf;
use Dompdf\Options;
use setasign\Fpdi\Fpdi;

const COR_MARINHO = '1B2A4A';   // azul-marinho da identidade
const COR_LIMA    = '8BC34A';   // verde-limão

// dompdf monta toda a tabela em memória, e o custo cresce mais rápido que
// linear com o nº de linhas (medido: ~60MB p/ lote de 250, ~170MB p/ lote de
// 700). Por isso relatórios grandes são divididos em lotes desse tamanho,
// cada um renderizado (e descartado) separadamente, e costurados num único
// PDF via FPDI — o pico de memória fica limitado a um lote (~60-70MB),
// não ao relatório inteiro, mesmo com milhares de linhas.
const LOTE_LINHAS_PDF = 250;

// Teto de segurança: acima disso o tempo de geração (dezenas de lotes em
// sequência) fica longo demais pra uma requisição web (risco de estourar
// timeout de proxy da hospedagem). Orientamos a usar o Excel, que não tem
// essa limitação. 6000 linhas ≈ 35-40s de geração nos testes.
const MAX_LINHAS_PDF = 6000;

// ────────────────────────────────────────────────────────────
// DADOS — cada função devolve o array padrão de relatório
// ────────────────────────────────────────────────────────────

/** Mapeia o diagnóstico de gestação para texto legível. */
function dgTexto($dg) {
    return match (strtoupper((string)$dg)) {
        'P'  => 'Prenhe',
        'V'  => 'Vazia',
        'ND' => '—',
        ''   => '—',
        default => $dg,
    };
}

/** Relatório da estação/temporada reprodutiva (por TemporadaID). */
/** Data curta dd/mm/aa, como no boletim oficial de estação. */
function dataBRCurta(?string $d): string {
    if (!$d) return '';
    $p = explode('-', substr($d, 0, 10));
    return count($p) === 3 ? "{$p[2]}/{$p[1]}/" . substr($p[0], 2, 2) : '';
}

/** Nome popular (fêmea) da espécie, para o texto das notas de ocorrência. */
function nomeEspecieFem(?string $especie): string {
    return ['Equino' => 'Égua', 'Asinino' => 'Jumenta', 'Muar' => 'Mula'][$especie] ?? 'Animal';
}

/** "Pai - Avô Paterno x Avô Materno", omitindo o que não existir. */
function genealogiaCombinada(?string $pai, ?string $avoPaterno, ?string $avoMaterno): string {
    $pai = trim((string)$pai); $avoP = trim((string)$avoPaterno); $avoM = trim((string)$avoMaterno);
    $esq = $avoP ? trim($pai . ($pai ? ' - ' : '') . $avoP) : $pai;
    $full = $avoM ? trim($esq . ($esq ? ' x ' : '') . $avoM) : $esq;
    return $full ?: '—';
}

/** Texto da nota de ocorrência no rodapé do boletim de estação. */
function notaOcorrenciaEstacao(string $especie, string $tipo, ?string $data, ?string $descricao): string {
    $noun = nomeEspecieFem($especie);
    $d = dataBR($data);
    switch ($tipo) {
        case 'Morte': case 'Morte Matriz': case 'Morte Produto':
            $causa = $descricao ? ' - ' . preg_replace('/^.*-\s*/', '', $descricao) : '';
            return "{$noun} Morreu {$d}{$causa}";
        case 'Aborto':
            return "{$noun} abortou {$d}";
        case 'Natimorto':
            return "{$noun} pariu natimorto {$d}";
        case 'Venda':
            $comprador = '';
            if ($descricao && preg_match('/Vendido para ([^·]+)/u', $descricao, $m)) $comprador = ' - ' . trim($m[1]);
            return "{$noun} vendida {$d}{$comprador}";
        default:
            return trim("{$tipo} {$d}" . ($descricao ? " - {$descricao}" : ''));
    }
}

/**
 * Relatório de Estação de Monta — boletim oficial completo:
 * cabeçalho, caixa de reprodutores (totais/prenhez), tabela com genealogia
 * e doma de cada matriz, e notas de ocorrência numeradas no rodapé.
 */
function relEstacao(int $temporadaId, string $setor = 'MS'): ?array {
    $est = row("SELECT TemporadaID, Temporada, Especie FROM Dim_Temporada WHERE TemporadaID=?", [$temporadaId]);
    if (!$est) return null;
    $temporada = $est['Temporada']; $especie = $est['Especie'];

    // Uma linha por matriz: a cobertura mais recente da temporada (campo "Cob. última").
    $rows = rows(
        "SELECT r.*, a.Nascimento, a.IdadeAnos, a.Pai, a.AvoPaterno, a.AvoMaterno
         FROM Fato_Reproducao r
         LEFT JOIN Dim_Animal a ON a.AnimalID = r.MatrizID
         WHERE r.Temporada=? AND r.Especie=?
           AND r.rowid = (
               SELECT r2.rowid FROM Fato_Reproducao r2
               WHERE r2.MatrizID = r.MatrizID AND r2.Temporada = r.Temporada AND r2.Especie = r.Especie
               ORDER BY (r2.DataCobertura IS NULL OR r2.DataCobertura='') ASC, r2.DataCobertura DESC, r2.rowid DESC
               LIMIT 1
           )
         ORDER BY CAST(r.MatrizNumero AS INTEGER), r.MatrizNome",
        [$temporada, $especie]
    );

    // Ocorrências da temporada, viram notas numeradas (*1, *2...) por ordem de data.
    $ocorr = rows(
        "SELECT o.AnimalID, o.TipoOcorrencia, o.DataOcorrencia, o.Descricao
         FROM Fato_Ocorrencias o
         WHERE o.Temporada=? AND o.Especie=?
           AND o.TipoOcorrencia IN ('Morte','Morte Matriz','Morte Produto','Aborto','Natimorto','Venda')
         ORDER BY (o.DataOcorrencia IS NULL OR o.DataOcorrencia=''), o.DataOcorrencia",
        [$temporada, $especie]
    );
    $marcador = []; $notas = []; $n = 1;
    foreach ($ocorr as $o) {
        $marcador[$o['AnimalID']] = $n;
        $notas[] = '*' . $n . ': ' . notaOcorrenciaEstacao($especie, $o['TipoOcorrencia'], $o['DataOcorrencia'], $o['Descricao']);
        $n++;
    }

    $linhas = []; $seq = 1;
    foreach ($rows as $r) {
        $linhas[] = [
            $r['MatrizNumero'] ?: '—',
            maiusc($r['MatrizNome'] ?: '—'),
            $r['MatrizRegistro'] ?: '—',
            dataBRCurta($r['Nascimento']) ?: '—',
            ($r['IdadeAnos'] !== null && $r['IdadeAnos'] !== '') ? (int)$r['IdadeAnos'] : '—',
            $r['PelagemMatriz'] ?: '—',
            maiusc(genealogiaCombinada($r['Pai'], $r['AvoPaterno'], $r['AvoMaterno'])),
            dataBRCurta($r['DataCobertura']) ?: '—',
            maiusc($r['Reprodutor'] ?: '—'),
            dgTexto($r['DiagnosticoGestacao']),
            dataBRCurta($r['PrevParto']) ?: '—',
            dataBRCurta($r['DataParto']) ?: '—',
            $r['SexoCria'] ?: '—',
            $r['PelagemCria'] ?: '—',
            $r['GestacaoDias'] ?: '—',
            (string) $seq,
            isset($marcador[$r['MatrizID']]) ? '*' . $marcador[$r['MatrizID']] : '',
        ];
        $seq++;
    }

    // Caixa de reprodutores: total de coberturas, prenhas e taxa — todos, sem piso mínimo.
    $reprodutores = rows(
        "SELECT Reprodutor, COUNT(*) total,
                SUM(CASE WHEN DiagnosticoGestacao='P' THEN 1 ELSE 0 END) prenhas
         FROM Fato_Reproducao
         WHERE Temporada=? AND Especie=? AND Reprodutor IS NOT NULL AND Reprodutor<>''
         GROUP BY Reprodutor ORDER BY Reprodutor", [$temporada, $especie]
    );
    $semAcasalamento = (int) val(
        "SELECT COUNT(*) FROM Fato_Reproducao WHERE Temporada=? AND Especie=? AND (Reprodutor IS NULL OR Reprodutor='')",
        [$temporada, $especie]
    );
    $totReprodutores = []; $totC = 0; $totP = 0;
    foreach ($reprodutores as $rp) {
        $taxa = $rp['total'] > 0 ? round(100 * $rp['prenhas'] / $rp['total']) : null;
        $totReprodutores[] = [maiusc($rp['Reprodutor']), (int)$rp['total'], (int)$rp['prenhas'], $taxa === null ? '-' : $taxa . ''];
        $totC += (int)$rp['total']; $totP += (int)$rp['prenhas'];
    }
    if ($semAcasalamento > 0) $totReprodutores[] = ['SEM ACASALAMENTO', $semAcasalamento, 0, '-'];
    $taxaGeral = $totC > 0 ? round(100 * $totP / $totC) : 0;

    return [
        'empresa'      => 'AGROPECUARIA MARAGOGIPE LTDA.',
        'setor'        => maiusc($setor ?: '—'),
        'tituloTropa'  => maiusc(nomeEspecieFem($especie)) . 'S CRIA - ' . $temporada,
        'reprodutores' => $totReprodutores,
        'totaisRepro'  => [$totC, $totP, $taxaGeral],
        'colunas'      => ['Nº','Nome','Registro','Nasc.','Idade','Pelagem',
                            'Pai / Avô Paterno / Avô Materno','Cob. (última)','Reprodutor','DG',
                            'Prev. Parto','Data Parto','Sexo','Pelagem','Gestação (dias)','Seq.',''],
        'colCobIdx'    => 7, // índice (0-based) da coluna "Cob. (última)" — onde as notas começam
        'linhas'       => $linhas,
        'notas'        => $notas,
        'rodape'       => 'Maragogipe · gerado em ' . date('d/m/Y H:i') . ' · ' . count($linhas) . ' matriz(es)',
        'arquivo'      => 'estacao_' . str_replace('/', '-', $temporada) . '_' . strtolower($especie),
    ];
}

/** Inventário de animais por espécie e situação. */
function relInventario(string $esp = 'todas', string $sit = 'todos'): array {
    $mapaEsp = ['equino'=>'Equino','asinino'=>'Asinino','muar'=>'Muar'];
    $mapaSit = ['ativo'=>'Ativo/Plantel','inativo'=>'Inativo','vendido'=>'Vendido','morto'=>'Morto'];

    $where = []; $params = [];
    if ($espVal = $mapaEsp[strtolower($esp)] ?? null) { $where[] = "Especie=?";  $params[] = $espVal; }
    if ($sitVal = $mapaSit[strtolower($sit)] ?? null) { $where[] = "Situacao=?";  $params[] = $sitVal; }
    $sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $rows = rows(
        "SELECT Nome, Registro, Numero, Especie, Sexo, AnoNascimento, IdadeAnos,
                Situacao, LocalAtual, Pelagem, Pai, MaeNumero, Mae, GrauSangue, ClassifDoma
         FROM Dim_Animal $sqlWhere ORDER BY Especie, Nome", $params
    );

    $linhas = [];
    foreach ($rows as $a) {
        $linhas[] = [
            maiusc($a['Nome'] ?: '—'),
            $a['Registro'] ?: '—',
            $a['Numero'] ?: '—',
            $a['Especie'] ?: '—',
            $a['Sexo'] ?: '—',
            $a['AnoNascimento'] ? (int)$a['AnoNascimento'] : '—',
            ($a['IdadeAnos'] !== null && $a['IdadeAnos'] !== '') ? number_format((float)$a['IdadeAnos'], 1, ',', '') : '—',
            situacaoCurta($a['Situacao']),
            abreviaLocal($a['LocalAtual']),
            $a['Pelagem'] ?: '—',
            maiusc($a['Pai'] ?: ''),
            $a['MaeNumero'] ?: '—',
            maiusc($a['Mae'] ?: ''),
            $a['GrauSangue'] ?: '—',
            $a['ClassifDoma'] ?: '—',
        ];
    }

    $subEsp = $espVal ?? 'todas as espécies';
    $subSit = $sitVal ?? 'todas as situações';
    return [
        'titulo'    => 'Inventário de Animais',
        'subtitulo' => ucfirst($subEsp) . '  ·  ' . $subSit . '  ·  ' . count($linhas) . ' animal(is)',
        'colunas'   => ['Nome', 'Registro', 'Nº', 'Espécie', 'Sexo', 'Nasc.', 'Idade',
                        'Situação', 'Local', 'Pelagem', 'Pai', 'Mãe Nº', 'Mãe',
                        'Grau Sangue', 'Class. Doma'],
        'linhas'    => $linhas,
        'rodape'    => 'Maragogipe · gerado em ' . date('d/m/Y H:i'),
        'arquivo'   => 'inventario_' . strtolower($esp) . '_' . strtolower($sit),
    ];
}

/** Indicadores do dashboard (resumo numérico) por temporada/espécie. */
function relIndicadores(?string $est = null, ?string $esp = null): array {
    $espVal = ($esp && $esp !== 'todas') ? ucfirst(strtolower($esp)) : null;
    $ind = indicadores($est && $est !== 'todas' ? $est : null, $espVal);

    $linhas = [
        ['Animais (total no filtro)',     (string)$ind['total']],
        ['Plantel ativo',                 (string)$ind['plantel']],
        ['Equinos',                       (string)$ind['equinos']],
        ['Asininos',                      (string)$ind['asininos']],
        ['Muares',                        (string)$ind['muares']],
        ['Matrizes cobertas',             (string)$ind['matrizes']],
        ['Coberturas',                    (string)$ind['coberturas']],
        ['Taxa de prenhez',               number_format($ind['prenhez'], 1, ',', '') . '%'],
        ['Gestação média (dias)',         (string)$ind['gestacao']],
        ['Partos',                        (string)$ind['partos']],
        ['Abortos',                       (string)$ind['abortos']],
        ['Natimortos',                    (string)$ind['natimortos']],
        ['Mortes',                        (string)$ind['mortes']],
        ['Vendas',                        (string)$ind['vendas']],
        ['Domas',                         (string)$ind['domas']],
        ['Valor em vendas',               brl($ind['valorVendas'])],
    ];

    $sub = [];
    $sub[] = ($est && $est !== 'todas') ? 'Temporada: ' . $est : 'Todas as temporadas';
    $sub[] = $espVal ? 'Espécie: ' . $espVal : 'Todas as espécies';

    return [
        'titulo'    => 'Indicadores Gerais',
        'subtitulo' => implode('  ·  ', $sub),
        'colunas'   => ['Indicador', 'Valor'],
        'linhas'    => $linhas,
        'rodape'    => 'Maragogipe · gerado em ' . date('d/m/Y H:i'),
        'arquivo'   => 'indicadores_' . strtolower($est ?: 'todas') . '_' . strtolower($esp ?: 'todas'),
    ];
}

/** Nome curto da situação para tabelas (Ativo/Plantel → Ativo). */
function situacaoCurta(?string $sit): string {
    if (!$sit) return '—';
    return $sit === 'Ativo/Plantel' ? 'Ativo' : $sit;
}

/**
 * Sigla do retiro/local para a coluna FAZ/RET.
 * Tabela extraída do próprio histórico de doma (campo Domador guarda
 * "Fulano (LV)", "Fulano (SD)" etc.) — não é uma abreviação inventada.
 */
function abreviaLocal(?string $local): string {
    if (!$local || $local === '-' ) return '—';
    $mapa = [
        'Retiro Lavoura'        => 'LV',
        'Sede'                  => 'SD',
        'Retiro Casa de Tábua'  => 'CT',
        'Erechim'               => 'ER',
        'Retiro Noventa'        => 'NV',
        'Souza Cue'             => 'SC',
        'Mato Grosso do Sul'    => 'MS',
        'Rio Grande do Sul'     => 'RS',
        'CAA'                   => 'CAA',
        'LV'                    => 'LV',
    ];
    return $mapa[$local] ?? $local;
}

/** Data no formato mês/ano de 2 dígitos (ex.: 12/99), como no relatório de tropa. */
function dataMesAno(?string $d): string {
    if (!$d) return '—';
    $p = explode('-', substr($d, 0, 10));
    return count($p) === 3 ? $p[1] . '/' . substr($p[0], 2, 2) : '—';
}

/**
 * Texto da coluna OBSERVAÇÃO — composto a partir de doma, venda e morte,
 * já que não existe um campo único pronto com essa narrativa.
 */
function observacaoAnimal(array $a): string {
    $partes = [];
    if (!empty($a['Domador'])) {
        $partes[] = 'Domador ' . trim($a['Domador']);
    }
    if (($a['Vendido'] ?? '') === 'Sim') {
        $venda = ($a['Sexo'] ?? '') === 'M' ? 'Vendido' : 'Vendida';
        if (!empty($a['DataVenda'])) $venda .= ' ' . dataBR($a['DataVenda']);
        if (!empty($a['LocalVenda'])) $venda .= ' - ' . $a['LocalVenda'];
        $partes[] = $venda;
    }
    if (!empty($a['DataMorte']) || ($a['Situacao'] ?? '') === 'Morto') {
        $morte = 'Morreu';
        if (!empty($a['DataMorte'])) $morte .= ' ' . dataBR($a['DataMorte']);
        if (!empty($a['CausaMorte'])) $morte .= ' - ' . $a['CausaMorte'];
        $partes[] = $morte;
    }
    return $partes ? implode(' - ', $partes) : '—';
}

/**
 * Relatório de Tropa — formato oficial da fazenda (boletim por setor/tropa).
 * Setor e Tropa são rótulos de texto livre digitados na hora de gerar
 * (não existem como campo no banco); a seleção real dos animais usa os
 * filtros já existentes: espécie, situação e retiro/local atual.
 */
function relTropa(array $f): array {
    $mapaEsp = ['equino' => 'Equino', 'asinino' => 'Asinino', 'muar' => 'Muar'];
    $mapaSit = ['ativo' => 'Ativo/Plantel', 'inativo' => 'Inativo', 'vendido' => 'Vendido', 'morto' => 'Morto'];

    $where = []; $params = [];
    if ($espVal = $mapaEsp[strtolower($f['esp'] ?? '')] ?? null) { $where[] = 'Especie=?';    $params[] = $espVal; }
    if ($sitVal = $mapaSit[strtolower($f['sit'] ?? '')] ?? null) { $where[] = 'Situacao=?';    $params[] = $sitVal; }
    if (!empty($f['local']) && $f['local'] !== 'todos')          { $where[] = 'LocalAtual=?';  $params[] = $f['local']; }
    $sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $rows = rows(
        "SELECT Numero, Nome, Classificacao, Sexo, Nascimento, Pelagem, Pai, MaeNumero, Mae,
                LocalAtual, Domador, Vendido, DataVenda, LocalVenda, DataMorte, CausaMorte,
                ClassifDoma, Situacao
         FROM Dim_Animal $sqlWhere
         ORDER BY CAST(Numero AS INTEGER), Nome", $params
    );

    $linhas = []; $seq = 1;
    foreach ($rows as $a) {
        $linhas[] = [
            $a['Numero'] ?: '—',
            maiusc($a['Nome'] ?: '—'),
            $a['Classificacao'] ?: '—',
            $a['Sexo'] ?: '—',
            dataMesAno($a['Nascimento']),
            $a['Pelagem'] ?: '—',
            maiusc($a['Pai'] ?: ''),
            $a['MaeNumero'] ?: '—',
            maiusc($a['Mae'] ?: ''),
            abreviaLocal($a['LocalAtual']),
            observacaoAnimal($a),
            $a['ClassifDoma'] ?: '—',
            (string) $seq++,
        ];
    }

    $setor = trim($f['setor'] ?? '') ?: '—';
    $tropa = trim($f['tropa'] ?? '') ?: ($espVal ?? 'TODAS');

    return [
        'empresa' => 'AGROPECUÁRIA MARAGOGIPE LTDA.',
        'setor'   => maiusc($setor),
        'tropa'   => maiusc($tropa),
        'colunas' => ['Animal','Nome','Cl','Sexo','Nasc.','Pelagem','Pai','Mãe Nº','Nome','Faz/Ret','Observação','Class. Doma','Seq'],
        'linhas'  => $linhas,
        'rodape'  => 'Maragogipe · gerado em ' . date('d/m/Y H:i') . ' · ' . count($linhas) . ' animal(is)',
        'arquivo' => 'tropa_' . preg_replace('/[^A-Za-z0-9]+/', '_', $tropa) . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', $setor),
    ];
}

// ────────────────────────────────────────────────────────────
// RENDERIZADOR — EXCEL (.xlsx)
// ────────────────────────────────────────────────────────────
function enviarXlsx(array $rel): void {
    $ss = new Spreadsheet();
    $sh = $ss->getActiveSheet();
    $sh->setTitle('Relatório');

    $nCols = count($rel['colunas']);
    $ultimaCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($nCols);

    // Linha 1 — título
    $sh->setCellValue('A1', $rel['titulo']);
    $sh->mergeCells("A1:{$ultimaCol}1");
    $sh->getStyle('A1')->getFont()->setBold(true)->setSize(15)->getColor()->setRGB('FFFFFF');
    $sh->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(COR_MARINHO);
    $sh->getStyle('A1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    $sh->getRowDimension(1)->setRowHeight(26);

    // Linha 2 — subtítulo
    $sh->setCellValue('A2', $rel['subtitulo']);
    $sh->mergeCells("A2:{$ultimaCol}2");
    $sh->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setRGB('555555');

    // Linha 4 — cabeçalho das colunas
    $linhaCab = 4;
    $col = 1;
    foreach ($rel['colunas'] as $titulo) {
        $coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $linhaCab;
        $sh->setCellValueExplicit($coord, $titulo, DataType::TYPE_STRING);
        $col++;
    }
    $faixaCab = "A{$linhaCab}:{$ultimaCol}{$linhaCab}";
    $sh->getStyle($faixaCab)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $sh->getStyle($faixaCab)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('30456E');

    // Dados
    $linha = $linhaCab + 1;
    foreach ($rel['linhas'] as $registro) {
        $col = 1;
        foreach ($registro as $valor) {
            $coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $linha;
            $sh->setCellValueExplicit($coord, (string)$valor, DataType::TYPE_STRING);
            $col++;
        }
        $linha++;
    }

    // Bordas + autosize + zebra
    $ultimaLinha = $linha - 1;
    if ($ultimaLinha >= $linhaCab) {
        $sh->getStyle("A{$linhaCab}:{$ultimaCol}{$ultimaLinha}")
           ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)
           ->getColor()->setRGB('DDDDDD');
    }
    for ($c = 1; $c <= $nCols; $c++) {
        $sh->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
    }
    $sh->freezePane("A" . ($linhaCab + 1));

    baixar(
        $rel['arquivo'] . '.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        function () use ($ss) { (new Xlsx($ss))->save('php://output'); }
    );
}

/**
 * Excel do Relatório de Tropa — boletim oficial preto-e-branco
 * (cabeçalho com nome da empresa, setor e tropa, sem o tema navy/lima do site).
 */
function enviarXlsxTropa(array $rel): void {
    $ss = new Spreadsheet();
    $sh = $ss->getActiveSheet();
    $sh->setTitle('Tropa');

    $nCols = count($rel['colunas']);
    $ultimaCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($nCols);

    $sh->setCellValue('A1', $rel['empresa']);
    $sh->mergeCells("A1:{$ultimaCol}1");
    $sh->getStyle('A1')->getFont()->setBold(true)->setSize(13)->setUnderline(true);
    $sh->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sh->setCellValue('A2', 'SETOR ' . $rel['setor']);
    $sh->mergeCells("A2:{$ultimaCol}2");
    $sh->getStyle('A2')->getFont()->setBold(true)->setSize(11);
    $sh->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sh->setCellValue('A3', 'TROPA ' . $rel['tropa']);
    $sh->mergeCells("A3:{$ultimaCol}3");
    $sh->getStyle('A3')->getFont()->setBold(true)->setSize(11);
    $sh->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $linhaCab = 5;
    $col = 1;
    foreach ($rel['colunas'] as $titulo) {
        $coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $linhaCab;
        $sh->setCellValueExplicit($coord, $titulo, DataType::TYPE_STRING);
        $col++;
    }
    $faixaCab = "A{$linhaCab}:{$ultimaCol}{$linhaCab}";
    $sh->getStyle($faixaCab)->getFont()->setBold(true);
    $sh->getStyle($faixaCab)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
    $sh->getStyle($faixaCab)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $linha = $linhaCab + 1;
    foreach ($rel['linhas'] as $registro) {
        $col = 1;
        foreach ($registro as $valor) {
            $coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $linha;
            $sh->setCellValueExplicit($coord, (string)$valor, DataType::TYPE_STRING);
            $col++;
        }
        $linha++;
    }

    $ultimaLinha = $linha - 1;
    if ($ultimaLinha >= $linhaCab) {
        $sh->getStyle("A{$linhaCab}:{$ultimaCol}{$ultimaLinha}")
           ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)
           ->getColor()->setRGB('000000');
    }
    for ($c = 1; $c <= $nCols; $c++) {
        $sh->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
    }
    $sh->freezePane('A' . ($linhaCab + 1));
    $sh->setShowGridLines(false);

    baixar(
        $rel['arquivo'] . '.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        function () use ($ss) { (new Xlsx($ss))->save('php://output'); }
    );
}

/** Excel do boletim de Estação de Monta — cabeçalho, caixa de reprodutores, tabela e notas. */
function enviarXlsxEstacao(array $rel): void {
    $ss = new Spreadsheet();
    $sh = $ss->getActiveSheet();
    $sh->setTitle('Estação');

    $nCols = count($rel['colunas']);
    $ultimaCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($nCols);
    $colIdx = fn($i) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);

    $sh->setCellValue('A1', $rel['empresa']);
    $sh->getStyle('A1')->getFont()->setBold(true)->setSize(13)->setUnderline(true);
    $sh->setCellValue('A2', 'SETOR ' . $rel['setor']);
    $sh->getStyle('A2')->getFont()->setBold(true)->setSize(11);
    $sh->setCellValue('A3', $rel['tituloTropa']);
    $sh->getStyle('A3')->getFont()->setBold(true)->setSize(11);

    // Caixa de reprodutores (Reprodutores | Qtde | Qtde | %), no canto superior direito.
    $boxColIni = max(1, $nCols - 4);
    $cA = $colIdx($boxColIni); $cB = $colIdx($boxColIni+1); $cC = $colIdx($boxColIni+2);
    $cD = $colIdx($boxColIni+3); $cE = $colIdx($boxColIni+4);
    $sh->setCellValue("{$cA}1", 'Reprodutores');
    $sh->mergeCells("{$cA}1:{$cB}1");
    $sh->setCellValue("{$cC}1", 'Qtde'); $sh->setCellValue("{$cD}1", 'Qtde'); $sh->setCellValue("{$cE}1", '%');
    $rBox = 2;
    foreach ($rel['reprodutores'] as $rp) {
        $sh->setCellValue("{$cA}{$rBox}", $rp[0]); $sh->mergeCells("{$cA}{$rBox}:{$cB}{$rBox}");
        $sh->setCellValue("{$cC}{$rBox}", $rp[1]);
        $sh->setCellValue("{$cD}{$rBox}", $rp[2]);
        $sh->setCellValueExplicit("{$cE}{$rBox}", (string)$rp[3], DataType::TYPE_STRING);
        $rBox++;
    }
    [$totC, $totP, $taxaGeral] = $rel['totaisRepro'];
    $sh->setCellValue("{$cC}{$rBox}", $totC); $sh->setCellValue("{$cD}{$rBox}", $totP);
    $sh->setCellValue("{$cE}{$rBox}", $taxaGeral);
    $sh->getStyle("{$cA}1:{$cE}{$rBox}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    $sh->getStyle("{$cA}1:{$cE}1")->getFont()->setBold(true);
    $sh->getStyle("{$cA}1:{$cE}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
    $sh->getStyle("{$cA}{$rBox}:{$cE}{$rBox}")->getFont()->setBold(true);

    $linhaCab = max($rBox, 3) + 2;
    $col = 1;
    foreach ($rel['colunas'] as $titulo) {
        $sh->setCellValueExplicit($colIdx($col) . $linhaCab, $titulo, DataType::TYPE_STRING);
        $col++;
    }
    $faixaCab = "A{$linhaCab}:{$ultimaCol}{$linhaCab}";
    $sh->getStyle($faixaCab)->getFont()->setBold(true);
    $sh->getStyle($faixaCab)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
    $sh->getStyle($faixaCab)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $linha = $linhaCab + 1;
    foreach ($rel['linhas'] as $registro) {
        $col = 1;
        foreach ($registro as $valor) {
            $sh->setCellValueExplicit($colIdx($col) . $linha, (string)$valor, DataType::TYPE_STRING);
            $col++;
        }
        $linha++;
    }
    $ultimaLinha = $linha - 1;
    if ($ultimaLinha >= $linhaCab) {
        $sh->getStyle("A{$linhaCab}:{$ultimaCol}{$ultimaLinha}")
           ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('000000');
    }

    // Notas de ocorrência, alinhadas à esquerda a partir da coluna "Cob. (última)".
    if ($rel['notas']) {
        $linha += 1;
        $colNotaIni = $colIdx(($rel['colCobIdx'] ?? 0) + 1);
        foreach ($rel['notas'] as $nota) {
            $sh->setCellValue("{$colNotaIni}{$linha}", $nota);
            $sh->mergeCells("{$colNotaIni}{$linha}:{$ultimaCol}{$linha}");
            $sh->getStyle("{$colNotaIni}{$linha}")->getFont()->setBold(true)->setSize(9);
            $sh->getStyle("{$colNotaIni}{$linha}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $linha++;
        }
    }

    for ($c = 1; $c <= $nCols; $c++) $sh->getColumnDimension($colIdx($c))->setAutoSize(true);
    $sh->setShowGridLines(false);

    baixar(
        $rel['arquivo'] . '.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        function () use ($ss) { (new Xlsx($ss))->save('php://output'); }
    );
}

// ────────────────────────────────────────────────────────────
// RENDERIZADOR — PDF (tabela genérica)
// ────────────────────────────────────────────────────────────
function enviarPdfTabela(array $rel, string $orientacao = 'landscape'): void {
    if (count($rel['linhas']) > MAX_LINHAS_PDF) {
        avisoUseExcel(count($rel['linhas']));
        return;
    }
    $th = '';
    foreach ($rel['colunas'] as $c) $th .= '<th>' . e($c) . '</th>';

    $montarHtml = function (array $linhasDoLote, bool $primeiroLote) use ($rel, $th): string {
        $tb = '';
        foreach ($linhasDoLote as $registro) {
            $tb .= '<tr>';
            foreach ($registro as $v) $tb .= '<td>' . e((string)$v) . '</td>';
            $tb .= '</tr>';
        }
        $tabela = "<table class='dados'><thead><tr>{$th}</tr></thead><tbody>{$tb}</tbody></table>";
        return $primeiroLote
            ? layoutPdf($rel['titulo'], $rel['subtitulo'], $rel['rodape'], $tabela)
            : layoutPdfContinuacao($rel['rodape'], $tabela);
    };

    $pdf = renderizarPdfEmLotes($rel['linhas'], $montarHtml, $orientacao);
    baixar($rel['arquivo'] . '.pdf', 'application/pdf', function () use ($pdf) { echo $pdf; });
}

/** PDF do Relatório de Tropa — boletim oficial preto-e-branco, formato paisagem. */
function enviarPdfTropa(array $rel): void {
    if (count($rel['linhas']) > MAX_LINHAS_PDF) {
        avisoUseExcel(count($rel['linhas']));
        return;
    }
    $th = '';
    foreach ($rel['colunas'] as $c) $th .= '<th>' . e($c) . '</th>';

    $estilo = <<<CSS
  * { font-family: "DejaVu Sans", sans-serif; color: #000; }
  body { margin: 0; font-size: 8.5px; }
  .cab { text-align: center; padding: 10px 0 6px; }
  .cab .empresa { font-size: 14px; font-weight: bold; text-decoration: underline; }
  .cab .linha { font-size: 11px; font-weight: bold; margin-top: 2px; }
  .conteudo { padding: 0 14px; }
  table { width: 100%; border-collapse: collapse; }
  th { background: #d9d9d9; border: 1px solid #000; padding: 3px 4px; font-size: 8px; text-align: left; }
  td { border: 1px solid #000; padding: 3px 4px; font-size: 8px; }
  .rodape { position: fixed; bottom: 8px; left: 14px; right: 14px;
       font-size: 7.5px; color: #555; text-align: right; }
CSS;

    $montarHtml = function (array $linhasDoLote, bool $primeiroLote) use ($rel, $th, $estilo): string {
        $tb = '';
        foreach ($linhasDoLote as $registro) {
            $tb .= '<tr>';
            foreach ($registro as $v) $tb .= '<td>' . e((string)$v) . '</td>';
            $tb .= '</tr>';
        }
        $cabecalho = $primeiroLote ? <<<HTML
  <div class="cab">
    <div class="empresa">{$rel['empresa']}</div>
    <div class="linha">SETOR {$rel['setor']}</div>
    <div class="linha">TROPA {$rel['tropa']}</div>
  </div>
HTML : '';
        return <<<HTML
<!DOCTYPE html><html><head><meta charset="utf-8"><style>{$estilo}</style></head><body>
{$cabecalho}
  <div class="conteudo">
    <table><thead><tr>{$th}</tr></thead><tbody>{$tb}</tbody></table>
  </div>
  <div class="rodape">{$rel['rodape']}</div>
</body></html>
HTML;
    };

    $pdf = renderizarPdfEmLotes($rel['linhas'], $montarHtml, 'landscape');
    baixar($rel['arquivo'] . '.pdf', 'application/pdf', function () use ($pdf) { echo $pdf; });
}

/** PDF do boletim de Estação de Monta — cabeçalho, caixa de reprodutores, tabela e notas. */
function enviarPdfEstacao(array $rel): void {
    if (count($rel['linhas']) > MAX_LINHAS_PDF) {
        avisoUseExcel(count($rel['linhas']));
        return;
    }
    $th = '';
    foreach ($rel['colunas'] as $c) $th .= '<th>' . e($c) . '</th>';

    $boxLinhas = '';
    foreach ($rel['reprodutores'] as $rp) {
        $boxLinhas .= '<tr><td>' . e($rp[0]) . '</td><td>' . e((string)$rp[1]) . '</td><td>' . e((string)$rp[2]) . '</td><td>' . e((string)$rp[3]) . '</td></tr>';
    }
    [$totC, $totP, $taxaGeral] = $rel['totaisRepro'];
    $boxLinhas .= '<tr class="tot"><td>TOTAL</td><td>' . $totC . '</td><td>' . $totP . '</td><td>' . $taxaGeral . '</td></tr>';

    // Notas de ocorrência: linhas extras da MESMA tabela, para herdar as larguras de coluna
    // e alinhar exatamente com o início da coluna "Cob. (última)". Só entram no ÚLTIMO lote.
    $nCols = count($rel['colunas']);
    $colIni = $rel['colCobIdx'] ?? 0;
    $colspanRestante = max(1, $nCols - $colIni);
    $tdVazias = str_repeat('<td class="notas-vazia"></td>', $colIni);

    $estilo = <<<CSS
  * { font-family: "DejaVu Sans", sans-serif; color: #000; }
  body { margin: 0; font-size: 8px; }
  table.cabtable { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
  table.cabtable > tbody > tr > td { vertical-align: top; padding: 10px 0 6px; }
  .titulos { text-align: center; }
  .titulos .empresa { font-size: 13px; font-weight: bold; text-decoration: underline; }
  .titulos .linha { font-size: 10px; font-weight: bold; margin-top: 2px; }
  .box-repro { width: 270px; padding-right: 14px !important; }
  .box-repro table { width: 100%; border-collapse: collapse; }
  .box-repro th { background: #d9d9d9; border: 1px solid #000; padding: 2px 4px; font-size: 7px; }
  .box-repro td { border: 1px solid #000; padding: 2px 4px; font-size: 7px; }
  .box-repro tr.tot td { font-weight: bold; }
  .conteudo { padding: 0 14px; }
  table.dados { width: 100%; border-collapse: collapse; }
  table.dados th { background: #d9d9d9; border: 1px solid #000; padding: 3px 3px; font-size: 7px; text-align: left; }
  table.dados td { border: 1px solid #000; padding: 3px 3px; font-size: 7px; }
  table.dados td.notas-vazia { border: none; }
  table.dados td.notas-cel { border: none; text-align: left; font-size: 8px; font-weight: bold; padding: 3px 3px; }
  table.dados tr.notas-linha:first-child td { padding-top: 8px; }
  .rodape { position: fixed; bottom: 8px; left: 14px; right: 14px;
       font-size: 7.5px; color: #555; text-align: right; }
CSS;

    $montarHtml = function (array $linhasDoLote, bool $primeiroLote, bool $ultimoLote) use (
        $rel, $th, $boxLinhas, $estilo, $colspanRestante, $tdVazias
    ): string {
        $tb = '';
        foreach ($linhasDoLote as $registro) {
            $tb .= '<tr>';
            foreach ($registro as $v) $tb .= '<td>' . e((string)$v) . '</td>';
            $tb .= '</tr>';
        }

        $notasTr = '';
        if ($ultimoLote && $rel['notas']) {
            foreach ($rel['notas'] as $nota) {
                $notasTr .= '<tr class="notas-linha">' . $tdVazias
                    . '<td class="notas-cel" colspan="' . $colspanRestante . '">' . e($nota) . '</td></tr>';
            }
        }

        $cabecalho = $primeiroLote ? <<<HTML
  <table class="cabtable"><tr>
    <td class="titulos">
      <div class="empresa">{$rel['empresa']}</div>
      <div class="linha">SETOR {$rel['setor']}</div>
      <div class="linha">{$rel['tituloTropa']}</div>
    </td>
    <td class="box-repro">
      <table>
        <thead><tr><th>Reprodutores</th><th>Qtde</th><th>Qtde</th><th>%</th></tr></thead>
        <tbody>{$boxLinhas}</tbody>
      </table>
    </td>
  </tr></table>
HTML : '';

        return <<<HTML
<!DOCTYPE html><html><head><meta charset="utf-8"><style>{$estilo}</style></head><body>
{$cabecalho}
  <div class="conteudo">
    <table class="dados"><thead><tr>{$th}</tr></thead><tbody>{$tb}{$notasTr}</tbody></table>
  </div>
  <div class="rodape">{$rel['rodape']}</div>
</body></html>
HTML;
    };

    $pdf = renderizarPdfEmLotes($rel['linhas'], $montarHtml, 'landscape');
    baixar($rel['arquivo'] . '.pdf', 'application/pdf', function () use ($pdf) { echo $pdf; });
}

// ────────────────────────────────────────────────────────────
// FICHA INDIVIDUAL — PDF (HTML rico)
// ────────────────────────────────────────────────────────────
function enviarFichaPdf(string $id): bool {
    $a = animal($id);
    if (!$a) return false;

    $linha = fn($rotulo, $valor) =>
        '<tr><td class="rot">' . e($rotulo) . '</td><td>' . e($valor ?: '—') . '</td></tr>';

    // Dados gerais
    $geral = '<table class="ficha">'
        . $linha('Nome',        maiusc($a['Nome']))
        . $linha('Espécie',     $a['Especie'])
        . $linha('Sexo',        $a['Sexo'])
        . $linha('Nascimento',  dataBR($a['Nascimento']))
        . $linha('Idade',       ($a['IdadeAnos'] !== null && $a['IdadeAnos'] !== '') ? number_format((float)$a['IdadeAnos'],1,',','') . ' anos' : '—')
        . $linha('Registro',    $a['Registro'])
        . $linha('Número',      $a['Numero'])
        . $linha('Situação',    $a['Situacao'])
        . $linha('Local atual', $a['LocalAtual'])
        . $linha('Pelagem',     $a['Pelagem'])
        . $linha('Procedência', $a['Procedencia'] ?? '')
        . '</table>';

    // Genealogia
    $geneal = '<table class="ficha">'
        . $linha('Pai',          maiusc($a['Pai'] ?? ''))
        . $linha('Avô paterno',  maiusc($a['AvoPaterno'] ?? ''))
        . $linha('Mãe',          maiusc($a['Mae'] ?? ''))
        . $linha('Avô materno',  maiusc($a['AvoMaterno'] ?? ''))
        . '</table>';

    // Histórico reprodutivo (como matriz)
    $reps = reproducaoAnimal($id);
    $repHtml = '';
    if ($reps) {
        $repHtml = '<table class="dados"><thead><tr>'
            . '<th>Temporada</th><th>Reprodutor</th><th>Cobertura</th><th>DG</th>'
            . '<th>Data Parto</th><th>Sexo Cria</th><th>Gest.</th></tr></thead><tbody>';
        foreach ($reps as $r) {
            $repHtml .= '<tr>'
                . '<td>' . e($r['Temporada']) . '</td>'
                . '<td>' . e(maiusc($r['Reprodutor'] ?? '')) . '</td>'
                . '<td>' . e(dataBR($r['DataCobertura'])) . '</td>'
                . '<td>' . e(dgTexto($r['DiagnosticoGestacao'])) . '</td>'
                . '<td>' . e(dataBR($r['DataParto'])) . '</td>'
                . '<td>' . e($r['SexoCria'] ?: '—') . '</td>'
                . '<td>' . e($r['GestacaoDias'] ?: '—') . '</td></tr>';
        }
        $repHtml .= '</tbody></table>';
    }

    // Ocorrências
    $ocs = ocorrenciasAnimal($id);
    $ocHtml = '';
    if ($ocs) {
        $ocHtml = '<table class="dados"><thead><tr>'
            . '<th>Tipo</th><th>Data</th><th>Temporada</th><th>Descrição</th></tr></thead><tbody>';
        foreach ($ocs as $o) {
            $ocHtml .= '<tr>'
                . '<td>' . e($o['TipoOcorrencia']) . '</td>'
                . '<td>' . e(dataBR($o['DataOcorrencia'])) . '</td>'
                . '<td>' . e($o['Temporada'] ?: '—') . '</td>'
                . '<td>' . e($o['Descricao'] ?: '—') . '</td></tr>';
        }
        $ocHtml .= '</tbody></table>';
    }

    $corpo = '<div class="grid2">'
        . '<div><h2>Dados gerais</h2>' . $geral . '</div>'
        . '<div><h2>Genealogia</h2>' . $geneal . '</div></div>'
        . ($repHtml ? '<h2>Histórico reprodutivo</h2>' . $repHtml : '')
        . ($ocHtml ? '<h2>Ocorrências</h2>' . $ocHtml : '');

    $html = layoutPdf(
        'Ficha — ' . maiusc($a['Nome']),
        trim(($a['Especie'] ?? '') . '  ·  ' . ($a['Sexo'] ?? '') . '  ·  Reg. ' . ($a['Registro'] ?: '—')),
        'Maragogipe · gerado em ' . date('d/m/Y H:i'),
        $corpo
    );
    enviarPdfHtml($html, 'ficha_' . preg_replace('/[^A-Za-z0-9]+/', '_', $a['Nome']) . '.pdf', 'portrait');
    return true;
}

// ────────────────────────────────────────────────────────────
// INFRA — layout HTML, dompdf, download streaming
// ────────────────────────────────────────────────────────────
function estiloBasePdf(): string {
    $cab = '#' . COR_MARINHO;
    $lim = '#' . COR_LIMA;
    return <<<CSS
  * { font-family: "DejaVu Sans", sans-serif; }
  body { margin: 0; color: #222; font-size: 10px; }
  .cab { background: {$cab}; color: #fff; padding: 14px 18px; border-bottom: 4px solid {$lim}; }
  .cab h1 { margin: 0; font-size: 17px; }
  .cab .sub { margin-top: 3px; font-size: 10px; color: #cdd6e6; }
  .conteudo { padding: 14px 18px; }
  h2 { color: {$cab}; font-size: 12px; border-bottom: 1px solid {$lim};
       padding-bottom: 3px; margin: 14px 0 6px; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
  table.dados th { background: #30456E; color: #fff; text-align: left;
       padding: 5px 6px; font-size: 9px; }
  table.dados td { padding: 4px 6px; border: 1px solid #ddd; font-size: 9px; }
  table.dados tbody tr:nth-child(even) { background: #f5f7fb; }
  table.ficha td { padding: 4px 6px; border-bottom: 1px solid #eee; }
  table.ficha td.rot { color: #666; width: 38%; font-weight: bold; }
  .grid2 { width: 100%; }
  .grid2 > div { display: inline-block; width: 48%; vertical-align: top; }
  .rodape { position: fixed; bottom: 8px; left: 18px; right: 18px;
       font-size: 8px; color: #999; border-top: 1px solid #eee; padding-top: 4px; }
CSS;
}

function layoutPdf(string $titulo, string $subtitulo, string $rodape, string $corpo): string {
    $estilo = estiloBasePdf();
    return <<<HTML
<!DOCTYPE html><html><head><meta charset="utf-8"><style>{$estilo}</style></head><body>
  <div class="cab"><h1>{$titulo}</h1><div class="sub">{$subtitulo}</div></div>
  <div class="conteudo">{$corpo}</div>
  <div class="rodape">{$rodape}</div>
</body></html>
HTML;
}

/** Igual a layoutPdf(), mas sem o cabeçalho colorido — usada nos lotes de
 *  continuação de um relatório dividido em partes (ver renderizarPdfEmLotes()),
 *  pra não repetir o título/banner a cada lote. */
function layoutPdfContinuacao(string $rodape, string $corpo): string {
    $estilo = estiloBasePdf();
    return <<<HTML
<!DOCTYPE html><html><head><meta charset="utf-8"><style>{$estilo}</style></head><body>
  <div class="conteudo" style="padding-top:14px">{$corpo}</div>
  <div class="rodape">{$rodape}</div>
</body></html>
HTML;
}

/**
 * Renderiza $linhas em lotes de LOTE_LINHAS_PDF, cada um convertido em PDF
 * pelo dompdf e imediatamente costurado (via FPDI) num único documento final.
 * O dompdf de cada lote é descartado antes do próximo começar, então o pico
 * de memória fica limitado ao tamanho de um lote — não ao relatório inteiro.
 *
 * $montarHtml(array $linhasDoLote, bool $primeiroLote, bool $ultimoLote): string
 * monta o HTML completo daquele lote (documento standalone); deve omitir o
 * cabeçalho/título quando $primeiroLote for falso.
 *
 * Retorna o PDF final como string, pronto para stream.
 */
function renderizarPdfEmLotes(array $linhas, callable $montarHtml, string $orientacao): string {
    @ini_set('memory_limit', '256M');
    set_time_limit(180);

    $lotes = $linhas ? array_chunk($linhas, LOTE_LINHAS_PDF) : [[]];
    $totalLotes = count($lotes);

    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');

    $pdf = new Fpdi();
    // FPDI só lê o conteúdo de cada PDF de origem (inclusive a fonte DejaVu Sans
    // embutida) no momento do Output() final, não no importPage()/useTemplate() —
    // por isso os streams de todos os lotes precisam ficar abertos até lá.
    $streamsAbertos = [];

    foreach ($lotes as $i => $linhasDoLote) {
        $html = $montarHtml($linhasDoLote, $i === 0, $i === $totalLotes - 1);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientacao);
        $dompdf->render();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $dompdf->output());
        rewind($stream);
        unset($dompdf);
        gc_collect_cycles();
        $streamsAbertos[] = $stream;

        $paginas = $pdf->setSourceFile($stream);
        for ($p = 1; $p <= $paginas; $p++) {
            $tpl = $pdf->importPage($p);
            $tamanho = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($tamanho['orientation'], [$tamanho['width'], $tamanho['height']]);
            $pdf->useTemplate($tpl);
        }
    }

    $saida = $pdf->Output('S');
    foreach ($streamsAbertos as $stream) fclose($stream);
    return $saida;
}

/** Mensagem amigável quando o relatório é grande demais para PDF. */
function avisoUseExcel(int $linhas): void {
    if (ob_get_level()) ob_end_clean();
    http_response_code(413);
    header('Content-Type: text/html; charset=utf-8');
    $cor = '#' . COR_MARINHO;
    echo "<!DOCTYPE html><html lang='pt-BR'><head><meta charset='utf-8'>
      <meta name='viewport' content='width=device-width, initial-scale=1'>
      <title>Relatório grande demais para PDF</title>
      <style>body{font-family:'Segoe UI',Arial,sans-serif;background:#060f24;color:#f4f6fb;
        display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}
        .cx{max-width:460px;background:#0f1f42;border:1px solid #1d3057;border-radius:14px;
        padding:32px;text-align:center}h1{color:#8fd400;font-size:18px;margin:0 0 12px}
        p{line-height:1.6;color:#b8c4e0}b{color:#fff}
        a{display:inline-block;margin-top:18px;color:{$cor};background:#8fd400;
        padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:700}</style></head>
      <body><div class='cx'><h1>Relatório muito grande para PDF</h1>
      <p>Este relatório tem <b>" . number_format($linhas, 0, ',', '.') . " linhas</b>.
      O PDF não comporta listas tão longas sem travar.<br><br>
      Use a exportação em <b>Excel</b> — ela não tem essa limitação — ou
      <b>filtre</b> a lista (por espécie/situação) antes de gerar o PDF.</p>
      <a href='javascript:history.back()'>&larr; Voltar</a></div></body></html>";
    exit;
}

function enviarPdfHtml(string $html, string $arquivo, string $orientacao = 'portrait'): void {
    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', $orientacao);
    $dompdf->render();
    baixar($arquivo, 'application/pdf',
        function () use ($dompdf) { echo $dompdf->output(); });
}

/** Envia os headers de download e executa o gerador que escreve no output. */
function baixar(string $arquivo, string $mime, callable $gerador): void {
    if (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $arquivo . '"');
    header('Cache-Control: max-age=0, no-store');
    $gerador();
    exit;
}
