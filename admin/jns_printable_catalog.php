<?php
/**
 * zenX Printable Catalog builder (Tools menu).
 * Replaces Printable Price List: category/brand selection, pictures,
 * prices, model, stock, print CSS view + PDF download, chunked output.
 */
require 'includes/application_top.php';
require_once __DIR__ . '/includes/classes/JnsPrintableCatalog.php';

function jns_cat_e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$p = JnsPrintableCatalog::params($_GET);
$action = (string)($_GET['action'] ?? '');
$total = JnsPrintableCatalog::count($p);
$chunks = max(1, (int)ceil($total / $p['chunk_size']));
$p['chunk'] = min($p['chunk'], $chunks);
$title = JnsPrintableCatalog::title($p);
$rangeStart = $total === 0 ? 0 : (($p['chunk'] - 1) * $p['chunk_size']) + 1;
$rangeEnd = min($total, $p['chunk'] * $p['chunk_size']);
$baseParams = array_merge(
    ['cmd' => FILENAME_JNS_PRINTABLE_CATALOG],
    JnsPrintableCatalog::queryParams($p)
);
$chunkLabel = sprintf(JNS_CATALOG_CHUNK, $p['chunk'], $chunks, $rangeStart, $rangeEnd);
$storeName = defined('STORE_NAME') ? STORE_NAME : 'Your Store';
$generated = sprintf(JNS_CATALOG_GENERATED, date('Y-m-d H:i'));

if ($action === 'print' || $action === 'pdf') {
    $products = JnsPrintableCatalog::products($p);

    if ($action === 'pdf') {
        // FPDF ships with some Zen Cart admin installs, not all. Without it,
        // say so and point at the print view instead of fataling.
        if (!class_exists('FPDF', false)) {
            $fpdf = (defined('DIR_WS_CLASSES') ? DIR_WS_CLASSES : '') . 'fpdf/fpdf.php';
            if ($fpdf !== '' && is_file($fpdf)) require_once $fpdf;
        }
        if (!class_exists('FPDF', false)) {
            header('Content-Type: text/plain; charset=utf-8');
            echo 'PDF download needs the FPDF library (admin/includes/classes/fpdf/fpdf.php), '
                . 'which this store does not have. Use the Print view instead and print to PDF from your browser.';
            exit;
        }

        $pdfText = static function (string $text): string {
            $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            return $converted === false ? preg_replace('/[^\x20-\x7E]/', '', $text) : $converted;
        };
        $thumb = static function (array $product): string {
            $path = JnsPrintableCatalog::imagePath($product);
            if ($path === '' || !function_exists('imagecreatefromstring')) {
                return '';
            }
            $data = @file_get_contents($path);
            $src = $data === false ? false : @imagecreatefromstring($data);
            if ($src === false) {
                return '';
            }
            $w = imagesx($src);
            $h = imagesy($src);
            $scale = min(1, 320 / max($w, $h));
            $nw = max(1, (int)round($w * $scale));
            $nh = max(1, (int)round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $tmp = tempnam(sys_get_temp_dir(), 'jns-cat-');
            $ok = $tmp !== false && imagejpeg($dst, $tmp, 72);
            imagedestroy($src);
            imagedestroy($dst);
            return $ok ? $tmp : '';
        };

        $pdf = new class extends FPDF {
            public string $headerTitle = '';
            public string $headerSub = '';

            public function Header(): void
            {
                $this->SetFont('helvetica', 'B', 14);
                $this->Cell(0, 7, $this->headerTitle, 0, 1, 'L');
                $this->SetFont('helvetica', '', 9);
                $this->SetTextColor(90, 90, 90);
                $this->Cell(0, 5, $this->headerSub, 0, 1, 'L');
                $this->SetTextColor(0, 0, 0);
                $this->Ln(2);
            }

            public function Footer(): void
            {
                $this->SetY(-12);
                $this->SetFont('helvetica', '', 8);
                $this->SetTextColor(90, 90, 90);
                $this->Cell(0, 5, 'Page ' . $this->PageNo() . ' / {nb}', 0, 0, 'C');
            }
        };
        $pdf->headerTitle = $pdfText($storeName . ' — ' . $title);
        $pdf->headerSub = $pdfText($chunkLabel . ' · ' . $generated);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 14);
        $pdf->AliasNbPages();
        $pdf->AddPage();

        if (!$products) {
            $pdf->SetFont('helvetica', '', 11);
            $pdf->Cell(0, 8, $pdfText(JNS_CATALOG_NO_PRODUCTS), 0, 1);
        } elseif ($p['layout'] === 'grid') {
            $cols = 3;
            $cardW = 60;
            $cardH = 64;
            $x0 = 12;
            $y = $pdf->GetY();
            foreach ($products as $i => $product) {
                $col = $i % $cols;
                if ($col === 0 && $i > 0) {
                    $y += $cardH;
                    if ($y + $cardH > 283) {
                        $pdf->AddPage();
                        $y = $pdf->GetY();
                    }
                }
                $x = $x0 + ($col * ($cardW + 3));
                $pdf->Rect($x, $y, $cardW, $cardH - 2);
                $textY = $y + 2;
                if ($p['show_pictures']) {
                    $tmp = $thumb($product);
                    if ($tmp !== '') {
                        $pdf->Image($tmp, $x + 8, $y + 2, 44, 30, 'JPG');
                        @unlink($tmp);
                    } else {
                        $pdf->SetXY($x + 2, $y + 12);
                        $pdf->SetFont('helvetica', 'I', 8);
                        $pdf->SetTextColor(120, 120, 120);
                        $pdf->Cell($cardW - 4, 5, $pdfText(JNS_CATALOG_PICTURE_SOON), 0, 0, 'C');
                        $pdf->SetTextColor(0, 0, 0);
                    }
                    $textY = $y + 34;
                }
                $pdf->SetXY($x + 2, $textY);
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->MultiCell($cardW - 4, 3.6, $pdfText((string)$product['products_name']), 0, 'L');
                $lines = [];
                if ($p['show_model'] && (string)$product['products_model'] !== '') {
                    $lines[] = sprintf(JNS_CATALOG_MODEL_LABEL, (string)$product['products_model']);
                }
                if (!empty($product['manufacturers_name'])) {
                    $lines[] = (string)$product['manufacturers_name'];
                }
                if ($p['show_prices']) {
                    [$price, $was] = JnsPrintableCatalog::priceLabels($product);
                    $lines[] = $price . ($was ? ' (' . $was . ')' : '');
                }
                if ($p['show_stock']) {
                    $lines[] = sprintf(JNS_CATALOG_STOCK, (int)$product['products_quantity']);
                }
                $pdf->SetX($x + 2);
                $pdf->SetFont('helvetica', '', 8);
                $pdf->MultiCell($cardW - 4, 3.6, $pdfText(implode("\n", $lines)), 0, 'L');
            }
        } else {
            foreach ($products as $product) {
                if ($pdf->GetY() + 34 > 283) {
                    $pdf->AddPage();
                }
                $y = $pdf->GetY();
                $textX = 12;
                if ($p['show_pictures']) {
                    $tmp = $thumb($product);
                    if ($tmp !== '') {
                        $pdf->Image($tmp, 12, $y, 30, 30, 'JPG');
                        @unlink($tmp);
                    } else {
                        $pdf->Rect(12, $y, 30, 30);
                        $pdf->SetXY(12, $y + 12);
                        $pdf->SetFont('helvetica', 'I', 7);
                        $pdf->SetTextColor(120, 120, 120);
                        $pdf->Cell(30, 4, $pdfText(JNS_CATALOG_PICTURE_SOON), 0, 0, 'C');
                        $pdf->SetTextColor(0, 0, 0);
                    }
                    $textX = 46;
                }
                $pdf->SetXY($textX, $y);
                $pdf->SetFont('helvetica', 'B', 10);
                $pdf->MultiCell(150, 4.5, $pdfText((string)$product['products_name']), 0, 'L');
                $lines = [];
                if ($p['show_model'] && (string)$product['products_model'] !== '') {
                    $lines[] = sprintf(JNS_CATALOG_MODEL_LABEL, (string)$product['products_model']);
                }
                if (!empty($product['manufacturers_name'])) {
                    $lines[] = (string)$product['manufacturers_name'];
                }
                if ($p['show_prices']) {
                    [$price, $was] = JnsPrintableCatalog::priceLabels($product);
                    $lines[] = $price . ($was ? ' (' . $was . ')' : '');
                }
                if ($p['show_stock']) {
                    $lines[] = sprintf(JNS_CATALOG_STOCK, (int)$product['products_quantity']);
                }
                $pdf->SetX($textX);
                $pdf->SetFont('helvetica', '', 9);
                $pdf->MultiCell(150, 4.2, $pdfText(implode(' · ', $lines)), 0, 'L');
                $pdf->SetY(max($pdf->GetY(), $y + 32));
                $pdf->Line(12, $pdf->GetY(), 198, $pdf->GetY());
                $pdf->Ln(2);
            }
        }

        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
        $filename = 'jns-catalog-' . ($slug !== '' ? $slug . '-' : '')
            . 'chunk-' . $p['chunk'] . '-of-' . $chunks . '.pdf';
        $pdf->Output('D', $filename);
        exit;
    }

    // ---- Print view (standalone, print CSS) ----
    $backUrl = 'index.php?' . http_build_query($baseParams);
    $pdfUrl = 'index.php?' . http_build_query(array_merge($baseParams, [
        'action' => 'pdf', 'chunk' => $p['chunk'],
    ]));
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= jns_cat_e($storeName . ' — ' . $title) ?></title>
<style>
  body{font-family:Arial,Helvetica,sans-serif;color:#111;margin:24px}
  .toolbar{background:#f4f4f4;border:1px solid #ccc;padding:10px 14px;margin-bottom:18px}
  .toolbar a,.toolbar button{margin-right:12px;font-size:14px}
  h1{font-size:22px;margin:0 0 4px}
  .sub{color:#555;font-size:13px;margin-bottom:18px}
  .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
  .card{border:1px solid #bbb;padding:10px;break-inside:avoid;page-break-inside:avoid}
  .card img{width:100%;height:150px;object-fit:contain;display:block}
  .soon{height:150px;display:flex;align-items:center;justify-content:center;color:#888;font-style:italic;background:#fafafa}
  .name{font-weight:bold;font-size:14px;margin:8px 0 4px}
  .meta{font-size:13px;color:#333;line-height:1.45}
  .price{font-size:16px;font-weight:bold}
  .was{color:#777;text-decoration:line-through;font-size:13px}
  table{width:100%;border-collapse:collapse}
  th,td{border-bottom:1px solid #ccc;padding:8px;text-align:left;vertical-align:top;font-size:13px}
  td img{width:90px;height:70px;object-fit:contain}
  .soon-cell{width:90px;height:70px;color:#888;font-style:italic;text-align:center}
  @page{margin:14mm}
  @media print{
    body{margin:0}
    .toolbar{display:none}
    .card{border-color:#999}
    thead{display:table-header-group}
    tr{break-inside:avoid;page-break-inside:avoid}
  }
</style>
</head>
<body>
<div class="toolbar">
  <button onclick="window.print()">Print this chunk</button>
  <a href="<?= jns_cat_e($pdfUrl) ?>">Download PDF</a>
  <a href="<?= jns_cat_e($backUrl) ?>">Back to catalog builder</a>
  <?php if ($p['chunk'] > 1) { ?>
    <a href="<?= jns_cat_e('index.php?' . http_build_query(array_merge($baseParams, ['action' => 'print', 'chunk' => $p['chunk'] - 1]))) ?>">Previous chunk</a>
  <?php } ?>
  <?php if ($p['chunk'] < $chunks) { ?>
    <a href="<?= jns_cat_e('index.php?' . http_build_query(array_merge($baseParams, ['action' => 'print', 'chunk' => $p['chunk'] + 1]))) ?>">Next chunk</a>
  <?php } ?>
</div>
<h1><?= jns_cat_e($storeName) ?> — <?= jns_cat_e($title) ?></h1>
<div class="sub"><?= jns_cat_e($chunkLabel) ?> · <?= jns_cat_e($generated) ?></div>
<?php if (!$products) { ?>
  <p><?= jns_cat_e(JNS_CATALOG_NO_PRODUCTS) ?></p>
<?php } elseif ($p['layout'] === 'grid') { ?>
  <div class="grid">
  <?php foreach ($products as $product) {
      [$price, $was] = JnsPrintableCatalog::priceLabels($product);
      $img = $p['show_pictures'] ? JnsPrintableCatalog::imageUrl($product) : '';
      ?>
    <div class="card">
      <?php if ($p['show_pictures']) { ?>
        <?php if ($img !== '') { ?><img src="<?= jns_cat_e($img) ?>" alt=""><?php } else { ?><div class="soon"><?= jns_cat_e(JNS_CATALOG_PICTURE_SOON) ?></div><?php } ?>
      <?php } ?>
      <div class="name"><?= jns_cat_e($product['products_name']) ?></div>
      <div class="meta">
        <?php if ($p['show_model'] && (string)$product['products_model'] !== '') { ?><?= jns_cat_e(sprintf(JNS_CATALOG_MODEL_LABEL, $product['products_model'])) ?><br><?php } ?>
        <?php if (!empty($product['manufacturers_name'])) { ?><?= jns_cat_e($product['manufacturers_name']) ?><br><?php } ?>
        <?php if ($p['show_prices']) { ?><span class="price"><?= jns_cat_e($price) ?></span><?php if ($was) { ?> <span class="was"><?= jns_cat_e($was) ?></span><?php } ?><br><?php } ?>
        <?php if ($p['show_stock']) { ?><?= jns_cat_e(sprintf(JNS_CATALOG_STOCK, (int)$product['products_quantity'])) ?><?php } ?>
      </div>
    </div>
  <?php } ?>
  </div>
<?php } else { ?>
  <table>
    <thead><tr>
      <?php if ($p['show_pictures']) { ?><th>Picture</th><?php } ?>
      <th>Product</th>
      <?php if ($p['show_model']) { ?><th>Model</th><?php } ?>
      <th>Brand</th>
      <?php if ($p['show_prices']) { ?><th>Price</th><?php } ?>
      <?php if ($p['show_stock']) { ?><th>Stock</th><?php } ?>
    </tr></thead>
    <tbody>
    <?php foreach ($products as $product) {
        [$price, $was] = JnsPrintableCatalog::priceLabels($product);
        $img = $p['show_pictures'] ? JnsPrintableCatalog::imageUrl($product) : '';
        ?>
      <tr>
        <?php if ($p['show_pictures']) { ?><td><?php if ($img !== '') { ?><img src="<?= jns_cat_e($img) ?>" alt=""><?php } else { ?><div class="soon-cell"><?= jns_cat_e(JNS_CATALOG_PICTURE_SOON) ?></div><?php } ?></td><?php } ?>
        <td><strong><?= jns_cat_e($product['products_name']) ?></strong></td>
        <?php if ($p['show_model']) { ?><td><?= jns_cat_e($product['products_model']) ?></td><?php } ?>
        <td><?= jns_cat_e($product['manufacturers_name'] ?? '') ?></td>
        <?php if ($p['show_prices']) { ?><td><span class="price"><?= jns_cat_e($price) ?></span><?php if ($was) { ?><br><span class="was"><?= jns_cat_e($was) ?></span><?php } ?></td><?php } ?>
        <?php if ($p['show_stock']) { ?><td><?= (int)$product['products_quantity'] ?></td><?php } ?>
      </tr>
    <?php } ?>
    </tbody>
  </table>
<?php } ?>
</body>
</html>
    <?php
    exit;
}

// ---- Builder page ----
$categoryTree = zen_get_category_tree();
$brands = JnsPrintableCatalog::brands();
?>
<!doctype html>
<html <?= HTML_PARAMS ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid" id="pageWrapper">
  <h1><?= jns_cat_e(HEADING_TITLE) ?></h1>
  <p><?= jns_cat_e(JNS_CATALOG_INTRO) ?></p>

  <form method="get" action="index.php" class="jns-catalog-form">
    <input type="hidden" name="cmd" value="<?= jns_cat_e(FILENAME_JNS_PRINTABLE_CATALOG) ?>">
    <div class="row">
      <div class="col-md-6">
        <label for="jns-cid"><?= jns_cat_e(JNS_CATALOG_CATEGORY) ?></label>
        <select id="jns-cid" name="cid" class="form-control">
          <option value="0"><?= jns_cat_e(JNS_CATALOG_ALL_CATEGORIES) ?></option>
          <?php foreach ($categoryTree as $cat) { ?>
            <option value="<?= (int)$cat['id'] ?>"<?= (int)$cat['id'] === $p['cid'] ? ' selected' : '' ?>><?= jns_cat_e($cat['text']) ?></option>
          <?php } ?>
        </select>
        <label class="checkbox-inline">
          <input type="hidden" name="subcats" value="0">
          <input type="checkbox" name="subcats" value="1"<?= $p['subcats'] ? ' checked' : '' ?>>
          <?= jns_cat_e(JNS_CATALOG_INCLUDE_SUBCATS) ?>
        </label>
      </div>
      <div class="col-md-6">
        <label for="jns-mid"><?= jns_cat_e(JNS_CATALOG_BRAND) ?></label>
        <select id="jns-mid" name="mid" class="form-control">
          <option value="0"><?= jns_cat_e(JNS_CATALOG_ALL_BRANDS) ?></option>
          <?php foreach ($brands as $brand) { ?>
            <option value="<?= (int)$brand['manufacturers_id'] ?>"<?= (int)$brand['manufacturers_id'] === $p['mid'] ? ' selected' : '' ?>><?= jns_cat_e($brand['manufacturers_name'] . ' (' . (int)$brand['active_count'] . ')') ?></option>
          <?php } ?>
        </select>
      </div>
    </div>
    <div class="row">
      <div class="col-md-3">
        <label for="jns-search"><?= jns_cat_e(JNS_CATALOG_SEARCH) ?></label>
        <input id="jns-search" type="text" name="search" class="form-control" value="<?= jns_cat_e($p['search']) ?>">
      </div>
      <div class="col-md-3">
        <label for="jns-status"><?= jns_cat_e(JNS_CATALOG_STATUS) ?></label>
        <select id="jns-status" name="active_only" class="form-control">
          <option value="1"<?= $p['active_only'] ? ' selected' : '' ?>><?= jns_cat_e(JNS_CATALOG_ACTIVE_ONLY) ?></option>
          <option value="0"<?= !$p['active_only'] ? ' selected' : '' ?>><?= jns_cat_e(JNS_CATALOG_ALL_PRODUCTS) ?></option>
        </select>
      </div>
      <div class="col-md-3">
        <label for="jns-sort"><?= jns_cat_e(JNS_CATALOG_SORT) ?></label>
        <select id="jns-sort" name="sort" class="form-control">
          <?php foreach ([
              'name' => 'Name', 'model' => 'Model',
              'price_low' => 'Price (low to high)', 'price_high' => 'Price (high to low)',
              'stock_low' => 'Stock (low to high)', 'stock_high' => 'Stock (high to low)',
          ] as $value => $label) { ?>
            <option value="<?= jns_cat_e($value) ?>"<?= $p['sort'] === $value ? ' selected' : '' ?>><?= jns_cat_e($label) ?></option>
          <?php } ?>
        </select>
      </div>
      <div class="col-md-3">
        <label for="jns-layout"><?= jns_cat_e(JNS_CATALOG_LAYOUT) ?></label>
        <select id="jns-layout" name="layout" class="form-control">
          <option value="grid"<?= $p['layout'] === 'grid' ? ' selected' : '' ?>><?= jns_cat_e(JNS_CATALOG_LAYOUT_GRID) ?></option>
          <option value="list"<?= $p['layout'] === 'list' ? ' selected' : '' ?>><?= jns_cat_e(JNS_CATALOG_LAYOUT_LIST) ?></option>
        </select>
      </div>
    </div>
    <div class="row">
      <div class="col-md-3">
        <label for="jns-chunk-size"><?= jns_cat_e(JNS_CATALOG_CHUNK_SIZE) ?></label>
        <select id="jns-chunk-size" name="chunk_size" class="form-control">
          <?php foreach (JnsPrintableCatalog::CHUNK_SIZES as $size) { ?>
            <option value="<?= $size ?>"<?= $p['chunk_size'] === $size ? ' selected' : '' ?>><?= $size ?></option>
          <?php } ?>
        </select>
      </div>
      <div class="col-md-9">
        <label><?= jns_cat_e(JNS_CATALOG_SHOW) ?></label><br>
        <?php foreach ([
            'show_pictures' => JNS_CATALOG_SHOW_PICTURES,
            'show_prices' => JNS_CATALOG_SHOW_PRICES,
            'show_model' => JNS_CATALOG_SHOW_MODEL,
            'show_stock' => JNS_CATALOG_SHOW_STOCK,
        ] as $name => $label) { ?>
          <label class="checkbox-inline">
            <input type="hidden" name="<?= jns_cat_e($name) ?>" value="0">
            <input type="checkbox" name="<?= jns_cat_e($name) ?>" value="1"<?= $p[$name] ? ' checked' : '' ?>>
            <?= jns_cat_e($label) ?>
          </label>
        <?php } ?>
      </div>
    </div>
    <p><button type="submit" class="btn btn-primary"><?= jns_cat_e(JNS_CATALOG_PREVIEW) ?></button></p>
  </form>

  <div class="alert alert-info">
    <strong><?= jns_cat_e($title) ?></strong><br>
    <?= jns_cat_e(sprintf(JNS_CATALOG_MATCHING, number_format($total), number_format($chunks), $p['chunk_size'])) ?>
    <?php if ($chunks > 20) { ?><br><?= jns_cat_e(JNS_CATALOG_LARGE_NOTE) ?><?php } ?>
  </div>

  <?php if ($total > 0) { ?>
  <form method="get" action="index.php" class="jns-catalog-chunk-form">
    <?php foreach ($baseParams as $name => $value) { ?>
      <input type="hidden" name="<?= jns_cat_e($name) ?>" value="<?= jns_cat_e($value) ?>">
    <?php } ?>
    <label for="jns-chunk"><?= jns_cat_e($chunkLabel) ?></label>
    <input id="jns-chunk" type="number" name="chunk" min="1" max="<?= $chunks ?>"
           value="<?= $p['chunk'] ?>" class="form-control jns-chunk-input">
    <button type="submit" name="action" value="print" class="btn btn-success" formtarget="_blank"><?= jns_cat_e(JNS_CATALOG_PRINT) ?></button>
    <button type="submit" name="action" value="pdf" class="btn btn-default"><?= jns_cat_e(JNS_CATALOG_PDF) ?></button>
    <?php if ($p['chunk'] > 1) { ?>
      <a class="btn btn-link" href="<?= jns_cat_e('index.php?' . http_build_query(array_merge($baseParams, ['chunk' => $p['chunk'] - 1]))) ?>">Previous chunk</a>
    <?php } ?>
    <?php if ($p['chunk'] < $chunks) { ?>
      <a class="btn btn-link" href="<?= jns_cat_e('index.php?' . http_build_query(array_merge($baseParams, ['chunk' => $p['chunk'] + 1]))) ?>">Next chunk</a>
    <?php } ?>
  </form>
  <?php } else { ?>
    <p><?= jns_cat_e(JNS_CATALOG_NO_PRODUCTS) ?></p>
  <?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
