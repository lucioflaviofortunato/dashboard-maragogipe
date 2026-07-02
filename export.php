<?php
// ============================================================
// Endpoint de exportação de relatórios — Maragogipe
//   export.php?tipo=estacao&id=12&fmt=xlsx
//   export.php?tipo=inventario&esp=equino&sit=ativo&fmt=pdf
//   export.php?tipo=ficha&id=AN-XXXX&fmt=pdf
//   export.php?tipo=indicadores&est=2024/2025&esp=equino&fmt=xlsx
//   export.php?tipo=tropa&esp=equino&sit=ativo&local=Retiro+Lavoura&setor=MS&tropa=Quarto+de+Milha&fmt=pdf
// ============================================================

// Geração de PDF/Excel com muitas linhas consome bastante memória (dompdf
// monta toda a árvore de layout em RAM). Ampliamos os limites do processo.
ini_set('memory_limit', '512M');
set_time_limit(120);

require __DIR__ . '/relatorios.php';

$tipo = $_GET['tipo'] ?? '';
$fmt  = strtolower($_GET['fmt'] ?? 'pdf');
if (!in_array($fmt, ['xlsx', 'pdf'], true)) $fmt = 'pdf';

function enviar(array $rel, string $fmt, string $orientacaoPdf = 'landscape'): void {
    if ($fmt === 'xlsx') enviarXlsx($rel);
    else                 enviarPdfTabela($rel, $orientacaoPdf);
}

function erro(int $codigo, string $msg): void {
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    echo $msg;
    exit;
}

switch ($tipo) {
    case 'estacao':
        $id    = (int)($_GET['id'] ?? 0);
        $setor = $_GET['setor'] ?? 'MS';
        $rel   = relEstacao($id, $setor);
        if (!$rel) erro(404, 'Temporada não encontrada.');
        if ($fmt === 'xlsx') enviarXlsxEstacao($rel);
        else                 enviarPdfEstacao($rel);
        break;

    case 'inventario':
        $esp = $_GET['esp'] ?? 'todas';
        $sit = $_GET['sit'] ?? 'todos';
        enviar(relInventario($esp, $sit), $fmt, 'landscape');
        break;

    case 'indicadores':
        $est = $_GET['est'] ?? null;
        $esp = $_GET['esp'] ?? null;
        enviar(relIndicadores($est, $esp), $fmt, 'portrait');
        break;

    case 'tropa':
        $filtros = [
            'esp'   => $_GET['esp'] ?? 'todas',
            'sit'   => $_GET['sit'] ?? 'todos',
            'local' => $_GET['local'] ?? 'todos',
            'setor' => $_GET['setor'] ?? '',
            'tropa' => $_GET['tropa'] ?? '',
        ];
        $rel = relTropa($filtros);
        if ($fmt === 'xlsx') enviarXlsxTropa($rel);
        else                 enviarPdfTropa($rel);
        break;

    case 'ficha':
        $id = $_GET['id'] ?? '';
        if ($id === '') erro(400, 'ID do animal ausente.');
        if ($fmt === 'xlsx') {
            // Ficha é um documento — exporta sempre em PDF.
            header('Location: export.php?tipo=ficha&id=' . urlencode($id) . '&fmt=pdf');
            exit;
        }
        if (!enviarFichaPdf($id)) erro(404, 'Animal não encontrado.');
        break;

    default:
        erro(400, 'Tipo de relatório inválido. Use: estacao, inventario, indicadores, tropa ou ficha.');
}
