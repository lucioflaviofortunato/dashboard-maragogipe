<?php
require __DIR__ . '/db.php';

$id = trim($_GET['id'] ?? ($_POST['AnimalID'] ?? ''));
$a  = $id ? (row("SELECT * FROM Dim_Animal WHERE AnimalID=?", [$id]) ?: []) : [];
if (!$a) { header('Location: index.php'); exit; }

$msg = ''; $msgType = '';

/* URL de retorno (ex.: voltar para a carta de monta). Só aceita caminho local .php seguro. */
$ret = $_POST['ret'] ?? $_GET['ret'] ?? '';
if ($ret && !preg_match('#^[a-z_]+\.php(\?[\w=&/%.\-]*)?$#i', $ret)) $ret = '';
$voltarUrl = $ret ?: ('animal.php?id=' . urlencode($id));

/* deriva temporada do evento a partir da data (jul→jun) */
function tempVenda($d) {
    if (!$d || strlen($d) < 7) return '';
    $y = (int)substr($d,0,4); $mo = (int)substr($d,5,2);
    return $mo >= 7 ? $y.'/'.($y+1) : ($y-1).'/'.$y;
}

/* ── POST: salvar venda ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'save') {
    $nf      = trim($_POST['NotaFiscal']        ?? '');
    $data    = trim($_POST['DataVenda']         ?? '');
    $comp    = trim($_POST['Comprador']         ?? '');
    $doc     = trim($_POST['CompradorDoc']      ?? '');
    $end     = trim($_POST['CompradorEndereco'] ?? '');
    $cont    = trim($_POST['CompradorContato']  ?? '');
    $valor   = trim($_POST['Valor']             ?? '');
    $cond    = trim($_POST['CondicoesPagamento']?? '');
    $obs     = trim($_POST['Observacao']        ?? '');

    if (!$comp) { $msg = 'Informe o nome do comprador.'; $msgType = 'erro'; }
    else {
        /* arquivo NF (anexo) — mantém o anterior se nenhum novo for enviado */
        $arq = row("SELECT ArquivoNF FROM Fato_VendaDetalhe WHERE AnimalID=?", [$id])['ArquivoNF'] ?? '';
        if (!empty($_FILES['ArquivoNF']['name']) && $_FILES['ArquivoNF']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['ArquivoNF']['name'], PATHINFO_EXTENSION));
            $okExt = ['pdf','jpg','jpeg','png','webp'];
            if (!in_array($ext, $okExt)) {
                $msg = 'Formato de arquivo inválido. Use PDF, JPG, PNG ou WEBP.'; $msgType = 'erro';
            } elseif ($_FILES['ArquivoNF']['size'] > 15 * 1024 * 1024) {
                $msg = 'Arquivo muito grande (máx. 15 MB).'; $msgType = 'erro';
            } else {
                if (!is_dir(__DIR__ . '/uploads/nf')) @mkdir(__DIR__ . '/uploads/nf', 0775, true);
                $nome = 'NF_' . preg_replace('/[^A-Za-z0-9_-]/', '', $id) . '_' . date('YmdHis') . '.' . $ext;
                $dest = __DIR__ . '/uploads/nf/' . $nome;
                if (move_uploaded_file($_FILES['ArquivoNF']['tmp_name'], $dest)) {
                    $arq = 'uploads/nf/' . $nome;
                } else {
                    $msg = 'Falha ao salvar o anexo da NF.'; $msgType = 'erro';
                }
            }
        }

        if ($msgType !== 'erro') {
            /* converte data dd/mm/aaaa → aaaa-mm-dd se necessário */
            if ($data && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $data, $m)) $data = "$m[3]-$m[2]-$m[1]";

            /* 1) grava detalhe da venda (cadastro do comprador + NF + anexo) */
            db()->prepare("INSERT OR REPLACE INTO Fato_VendaDetalhe
                (AnimalID,AnimalNome,DataVenda,NotaFiscal,Comprador,CompradorDoc,CompradorEndereco,CompradorContato,Valor,CondicoesPagamento,Observacao,ArquivoNF,DataLancamento)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$id, $a['Nome'], $data ?: null, $nf, $comp, $doc, $end, $cont, $valor, $cond, $obs, $arq ?: null, date('Y-m-d H:i:s')]);

            /* 2) atualiza a situação do animal (faz bloquear nas cartas) e zera a localização (saiu do plantel) */
            $localVenda = $comp . ($end ? ' – ' . $end : '');
            db()->prepare("UPDATE Dim_Animal SET Situacao='Vendido', Vendido='Sim', DataVenda=?, LocalVenda=?, ValorVenda=?, LocalAtual='-' WHERE AnimalID=?")
                ->execute([$data ?: null, $localVenda, $valor, $id]);

            /* 3) registra/atualiza a ocorrência de Venda (linha do tempo) */
            $descOco = 'Vendido para ' . $comp . ($nf ? ' · NF ' . $nf : '') . ($valor ? ' · R$ ' . $valor : '');
            $temp = tempVenda($data);
            $existe = val("SELECT COUNT(*) FROM Fato_Ocorrencias WHERE AnimalID=? AND TipoOcorrencia='Venda'", [$id]);
            if ($existe) {
                db()->prepare("UPDATE Fato_Ocorrencias SET Temporada=?, DataOcorrencia=?, Descricao=?, Origem='Lançamento de Venda' WHERE AnimalID=? AND TipoOcorrencia='Venda'")
                    ->execute([$temp, $data ?: null, $descOco, $id]);
            } else {
                db()->prepare("INSERT INTO Fato_Ocorrencias (AnimalID,AnimalNome,Especie,Temporada,TipoOcorrencia,DataOcorrencia,Descricao,Origem) VALUES (?,?,?,?,'Venda',?,?,'Lançamento de Venda')")
                    ->execute([$id, $a['Nome'], $a['Especie'], $temp, $data ?: null, $descOco]);
            }

            header('Location: ' . $voltarUrl);
            exit;
        }
    }
}

/* dados existentes (edição de venda já lançada) */
$v = row("SELECT * FROM Fato_VendaDetalhe WHERE AnimalID=?", [$id]) ?: [];
/* fallback: aproveita o que já houver em Dim_Animal */
function vfld($v, $a, $vk, $ak = null) {
    $val = $v[$vk] ?? '';
    if ($val === '' && $ak) $val = $a[$ak] ?? '';
    return htmlspecialchars($val, ENT_QUOTES);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Lançar Venda — <?= e($a['Nome']) ?></title>
<link rel="stylesheet" href="style.css">
<style>
.venda-head { background:var(--navy-card);border:1px solid var(--line);border-radius:12px;padding:16px 20px;margin-bottom:18px;display:flex;align-items:center;gap:14px;flex-wrap:wrap; }
.venda-head .vn { font-size:1.1rem;font-weight:900;color:var(--white); }
.venda-head .vid { font-size:.78rem;color:var(--muted); }
.section-title { font-size:.72rem;text-transform:uppercase;letter-spacing:.1em;color:var(--amber);font-weight:800;margin:22px 0 12px; }
.vgrid { display:grid;grid-template-columns:repeat(2,1fr);gap:14px; }
.vg { display:flex;flex-direction:column;gap:5px; }
.vg.span2 { grid-column:1/-1; }
.vg label { font-size:.66rem;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);font-weight:700; }
.vg input,.vg textarea { background:var(--navy-deep);border:1px solid var(--line);border-radius:8px;color:var(--white);padding:10px 13px;font-size:.9rem;box-sizing:border-box;font-family:inherit;width:100%; }
.vg input:focus,.vg textarea:focus { border-color:var(--amber);outline:none; }
.vg textarea { resize:vertical;min-height:64px; }
.req { color:var(--red); }
.nf-atual { display:inline-flex;align-items:center;gap:7px;margin-top:8px;font-size:.8rem;color:#4fc3f7;text-decoration:none; }
.nf-atual:hover { text-decoration:underline; }
.file-hint { font-size:.7rem;color:var(--muted);margin-top:4px; }
.venda-actions { display:flex;gap:12px;margin-top:26px; }
.btn-venda-save { background:var(--lime);color:var(--navy-deep);border:none;border-radius:9px;padding:12px 28px;font-weight:800;font-size:.9rem;letter-spacing:.04em;text-transform:uppercase;cursor:pointer; }
.btn-venda-save:hover { background:var(--lime-bright); }
.btn-venda-cancel { background:none;border:1px solid var(--line);color:var(--muted);border-radius:9px;padding:12px 22px;font-size:.9rem;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center; }
.btn-venda-cancel:hover { border-color:var(--white);color:var(--white); }
.msg { padding:11px 16px;border-radius:8px;margin-bottom:16px;font-weight:600;font-size:.86rem; }
.msg.erro { background:rgba(232,90,90,.1);border:1px solid var(--red);color:var(--red); }
@media (max-width:680px){ .vgrid{grid-template-columns:1fr;} }
</style>
</head>
<body>

<header>
  <div class="monogram">M</div>
  <div class="wrap">
    <div class="brand">
      <img src="logo.png" alt="Agropecuária Maragogipe" class="brand-logo">
      <div style="margin-left:auto;"><div class="sub" style="text-align:right;">Lançamento de Venda</div></div>
    </div>
  </div>
</header>

<div class="wrap" style="padding-top:26px; padding-bottom:60px;">
  <a class="back" href="index.php">&#8962; Início</a>
  <a class="back" href="<?= e($voltarUrl) ?>">&larr; Voltar</a>

  <?php if ($msg): ?><div class="msg <?= $msgType ?>"><?= e($msg) ?></div><?php endif; ?>

  <div class="venda-head">
    <div>
      <div class="vn"><?= e($a['Nome']) ?></div>
      <div class="vid"><?= e($a['AnimalID']) ?> <?= $a['Registro']?'· Reg. '.e($a['Registro']):'' ?> <?= $a['Numero']?'· Nº '.e($a['Numero']):'' ?> · <?= e($a['Especie']) ?></div>
    </div>
    <?php if ($a['Situacao']==='Vendido' || ($a['Vendido']??'')==='Sim'): ?>
      <span style="margin-left:auto;font-size:.62rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;padding:4px 11px;border-radius:20px;background:rgba(79,195,247,.12);border:1px solid rgba(79,195,247,.35);color:#4fc3f7">Venda já lançada — editando</span>
    <?php endif; ?>
  </div>

  <form method="post" action="venda_form.php?id=<?= e($id) ?>" enctype="multipart/form-data">
    <input type="hidden" name="_action" value="save">
    <input type="hidden" name="AnimalID" value="<?= e($id) ?>">
    <input type="hidden" name="ret" value="<?= e($ret) ?>">

    <div class="section-title">Dados da Venda</div>
    <div class="vgrid">
      <div class="vg">
        <label>Data da Venda</label>
        <input type="date" name="DataVenda" value="<?= vfld($v,$a,'DataVenda','DataVenda') ?>">
      </div>
      <div class="vg">
        <label>Nota Fiscal (Nº)</label>
        <input type="text" name="NotaFiscal" value="<?= vfld($v,$a,'NotaFiscal') ?>" placeholder="Número da NF">
      </div>
      <div class="vg">
        <label>Valor (R$)</label>
        <input type="text" name="Valor" value="<?= vfld($v,$a,'Valor','ValorVenda') ?>" placeholder="Ex: 51.000,00">
      </div>
      <div class="vg">
        <label>Condições de Pagamento</label>
        <input type="text" name="CondicoesPagamento" value="<?= vfld($v,$a,'CondicoesPagamento') ?>" placeholder="À vista, parcelado, permuta...">
      </div>
    </div>

    <div class="section-title">Cadastro do Comprador</div>
    <div class="vgrid">
      <div class="vg span2">
        <label>Nome / Razão Social <span class="req">*</span></label>
        <input type="text" name="Comprador" value="<?= vfld($v,$a,'Comprador') ?>" required placeholder="Nome completo ou razão social">
      </div>
      <div class="vg">
        <label>CPF / CNPJ</label>
        <input type="text" name="CompradorDoc" value="<?= vfld($v,$a,'CompradorDoc') ?>" placeholder="Documento">
      </div>
      <div class="vg">
        <label>Contato (telefone / e-mail)</label>
        <input type="text" name="CompradorContato" value="<?= vfld($v,$a,'CompradorContato') ?>" placeholder="(00) 00000-0000">
      </div>
      <div class="vg span2">
        <label>Endereço</label>
        <input type="text" name="CompradorEndereco" value="<?= vfld($v,$a,'CompradorEndereco','LocalVenda') ?>" placeholder="Fazenda, cidade/UF">
      </div>
    </div>

    <div class="section-title">Nota Fiscal (Anexo) e Observações</div>
    <div class="vgrid">
      <div class="vg span2">
        <label>Anexar NF (PDF, JPG, PNG ou WEBP — máx. 15 MB)</label>
        <input type="file" name="ArquivoNF" accept=".pdf,.jpg,.jpeg,.png,.webp">
        <?php if (!empty($v['ArquivoNF'])): ?>
          <a class="nf-atual" href="<?= e($v['ArquivoNF']) ?>" target="_blank">&#128206; NF anexada atualmente — abrir</a>
          <div class="file-hint">Enviar um novo arquivo substitui o atual.</div>
        <?php endif; ?>
      </div>
      <div class="vg span2">
        <label>Observações</label>
        <textarea name="Observacao" placeholder="Informações adicionais sobre a venda..."><?= vfld($v,$a,'Observacao') ?></textarea>
      </div>
    </div>

    <div class="venda-actions">
      <button type="submit" class="btn-venda-save">&#10003; Salvar Venda</button>
      <a class="btn-venda-cancel" href="<?= e($voltarUrl) ?>">Cancelar</a>
    </div>
  </form>
</div>

<footer>Agropecuária Maragogipe &middot; <span class="g">1973</span> &middot; Itaquiraí / MS</footer>
</body>
</html>
