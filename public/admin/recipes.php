<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';
requireRole(ROLE_ADMIN);
$db = Database::getInstance();
$sizeLabels = inventorySizeLabels($db);
$sweetnessDefinitions = inventorySweetnessDefinitions();

function recipeQuantityDisplay(float|int|string $value): string
{
  $quantity = round((float) $value, 3);
  if ($quantity == 0.0) $quantity = 0.0;
  return rtrim(rtrim(number_format($quantity, 3, '.', ','), '0'), '.');
}

function recipeQuantityInput(float|int|string $value): string
{
  $quantity = round((float) $value, 3);
  if ($quantity == 0.0) $quantity = 0.0;
  return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.');
}

$products = $db->query(
  'SELECT p.id, p.name, p.has_sizes, p.has_sugar, c.name AS category_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
    WHERE p.archived_at IS NULL AND c.archived_at IS NULL
    ORDER BY c.sort_order, c.name, p.name'
)->fetchAll(PDO::FETCH_ASSOC);
$inventoryItems = $db->query('SELECT id, name, unit, purchase_unit, purchase_to_stock_factor, quantity_on_hand FROM inventory_items WHERE archived_at IS NULL ORDER BY name')
  ->fetchAll(PDO::FETCH_ASSOC);
$hasExplicitProductSelection = isset($_POST['product_id']) || isset($_GET['product_id']);
$selectedProductId = (int) ($_POST['product_id'] ?? $_GET['product_id'] ?? ($products[0]['id'] ?? 0));
$selectedProduct = null;
foreach ($products as $product) {
  if ((int) $product['id'] === $selectedProductId) {
    $selectedProduct = $product;
    break;
  }
}
if (!$selectedProduct && $products) {
  $selectedProduct = $products[0];
  $selectedProductId = (int) $selectedProduct['id'];
}

$requestedSize = trim((string) ($_POST['size_label'] ?? $_GET['size_label'] ?? ''));
$validSizes = !empty($selectedProduct['has_sizes']) ? $sizeLabels : [];
$invalidRequestedSize = $requestedSize !== '' && !in_array($requestedSize, $validSizes, true);
$selectedSize = in_array($requestedSize, $validSizes, true) ? $requestedSize : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_recipe'])) {
  verifyCsrf();
  if ($invalidRequestedSize) {
    flash('global', 'That size is not available for this product.', 'error');
    redirect(APP_URL . '/admin/recipes.php?' . http_build_query(['product_id' => $selectedProductId]));
  }
  if (!$selectedProduct || !$inventoryItems) {
    flash('global', 'Add a product and at least one inventory item before creating a recipe.', 'error');
    redirect(APP_URL . '/admin/recipes.php');
  }

  $quantities = $_POST['quantities'] ?? [];
  if (!is_array($quantities)) $quantities = [];
  $validItemIds = array_fill_keys(array_map(fn($item) => (int) $item['id'], $inventoryItems), true);
  $recipeRows = [];
  $invalidQuantity = false;
  foreach ($quantities as $rawItemId => $rawAmount) {
    $itemId = (int) $rawItemId;
    if (!isset($validItemIds[$itemId]) || !is_scalar($rawAmount)) continue;
    $rawAmount = trim((string) $rawAmount);
    if ($rawAmount === '') continue;
    if (!is_numeric($rawAmount) || (float) $rawAmount < 0 || (float) $rawAmount > 999999999) {
      $invalidQuantity = true;
      break;
    }
    $amount = round((float) $rawAmount, 3);
    if ($selectedSize === '' && $amount <= 0) continue;
    $rawRecipeUnit = $_POST['recipe_units'][$itemId] ?? '';
    $recipeUnit = is_scalar($rawRecipeUnit) ? sanitizeString((string) $rawRecipeUnit, 20) : '';
    $itemConfig = null;
    foreach ($inventoryItems as $candidate) if ((int) $candidate['id'] === $itemId) {
      $itemConfig = $candidate;
      break;
    }
    if (!$itemConfig || !in_array($recipeUnit, inventoryCompatibleRecipeUnits($itemConfig), true)) {
      $invalidQuantity = true;
      break;
    }
    try {
      inventoryQuantityInStockUnit($db, $itemId, $amount, $recipeUnit);
    } catch (RuntimeException $e) {
      $invalidQuantity = true;
      break;
    }
    $recipeRows[] = [$itemId, $amount, $recipeUnit];
  }

  if ($invalidQuantity) {
    flash('global', 'Recipe quantities must be zero or a positive amount with up to three decimal places.', 'error');
    redirect(APP_URL . '/admin/recipes.php?' . http_build_query(['product_id' => $selectedProductId, 'size_label' => $selectedSize]));
  }

  $sweetnessError = false;
  $enabledSweetness = $_POST['sweetness_enabled'] ?? [];
  if (!is_array($enabledSweetness)) $enabledSweetness = [];
  $enabledPercents = [];
  foreach ($enabledSweetness as $rawPercent) {
    if (is_scalar($rawPercent) && preg_match('/^(0|25|50|75|100|120)$/', (string) $rawPercent)) $enabledPercents[] = (int) $rawPercent;
  }
  $enabledPercents = array_values(array_unique($enabledPercents));
  $submittedSweeteners = $_POST['sweetener_rows'] ?? [];
  if (!is_array($submittedSweeteners)) $submittedSweeteners = [];
  $sweetenerRows = [];
  $seenSweetenerIds = [];
  $hasSweetnessInput = (bool) $enabledPercents;
  foreach ($submittedSweeteners as $submittedSweetener) {
    if (is_array($submittedSweetener) && (int) ($submittedSweetener['item_id'] ?? 0) > 0) $hasSweetnessInput = true;
  }
  if (!empty($selectedProduct['has_sugar'])) {
    if ($hasSweetnessInput && !$enabledPercents) $sweetnessError = true;
    foreach ($hasSweetnessInput ? $submittedSweeteners : [] as $row) {
      if (!is_array($row)) {
        $sweetnessError = true;
        break;
      }
      $itemId = (int) ($row['item_id'] ?? 0);
      if ($itemId < 1) continue; // blank UI row
      $item = null;
      foreach ($inventoryItems as $candidate) if ((int) $candidate['id'] === $itemId) {
        $item = $candidate;
        break;
      }
      $unit = isset($row['unit']) && is_scalar($row['unit']) ? sanitizeString((string) $row['unit'], 20) : '';
      if (!$item || isset($seenSweetenerIds[$itemId]) || !in_array($unit, inventoryCompatibleRecipeUnits($item), true)) {
        $sweetnessError = true;
        break;
      }
      $seenSweetenerIds[$itemId] = true;
      $dispenseLabel = isset($row['dispense_label']) && is_scalar($row['dispense_label']) ? trim(sanitizeString((string) $row['dispense_label'], 30)) : '';
      $rawDispenseQuantity = isset($row['quantity_per_dispense']) && is_scalar($row['quantity_per_dispense']) ? trim((string) $row['quantity_per_dispense']) : '';
      $dispenseQuantity = null;
      if ($dispenseLabel !== '' || $rawDispenseQuantity !== '') {
        if (
          $dispenseLabel === '' || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} _-]{0,29}$/u', $dispenseLabel)
          || !preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', $rawDispenseQuantity)
          || (float) $rawDispenseQuantity <= 0 || (float) $rawDispenseQuantity > 999999999
        ) {
          $sweetnessError = true;
          break;
        }
        $dispenseQuantity = round((float) $rawDispenseQuantity, 3);
      }
      $amounts = $row['amounts'] ?? [];
      if (!is_array($amounts)) {
        $sweetnessError = true;
        break;
      }
      $cleanAmounts = [];
      foreach ($sweetnessDefinitions as $percent => $_definition) {
        $raw = $amounts[(string) $percent] ?? '';
        $raw = is_scalar($raw) ? trim((string) $raw) : '';
        // Disabled levels may be left blank; persist them as zero so an
        // admin only has to enter quantities for levels customers can select.
        if ($raw === '' && !in_array($percent, $enabledPercents, true)) $raw = '0';
        if ($raw === '' || !preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', $raw) || (float) $raw < 0 || (float) $raw > 999999999) {
          $sweetnessError = true;
          break 2;
        }
        $cleanAmounts[$percent] = round((float) $raw, 3);
        try {
          inventoryQuantityInStockUnit($db, $itemId, $cleanAmounts[$percent], $unit);
        } catch (RuntimeException $e) {
          $sweetnessError = true;
          break 2;
        }
      }
      $sweetenerRows[] = ['item_id' => $itemId, 'unit' => $unit, 'dispense_label' => $dispenseLabel ?: null, 'quantity_per_dispense' => $dispenseQuantity, 'amounts' => $cleanAmounts];
    }
    if ($hasSweetnessInput && !$sweetenerRows) $sweetnessError = true;
  }
  if ($sweetnessError) {
    flash('global', 'Check the sweetness quantities and measure settings. A serving measure needs a name and a positive amount in the selected recipe unit.', 'error');
    redirect(APP_URL . '/admin/recipes.php?' . http_build_query(['product_id' => $selectedProductId, 'size_label' => $selectedSize]));
  }

  try {
    $db->beginTransaction();
    $db->prepare('DELETE FROM product_ingredients WHERE product_id = ? AND size_label = ?')
      ->execute([$selectedProductId, $selectedSize]);
    $insertRecipe = $db->prepare(
      'INSERT INTO product_ingredients (product_id, inventory_item_id, size_label, recipe_unit, qty_per_unit)
       VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($recipeRows as [$itemId, $amount, $recipeUnit]) {
      $insertRecipe->execute([$selectedProductId, $itemId, $selectedSize, $recipeUnit, $amount]);
    }
    if (!empty($selectedProduct['has_sugar']) && $hasSweetnessInput) {
      $db->prepare('DELETE FROM product_sweetness_levels WHERE product_id = ? AND size_label = ?')->execute([$selectedProductId, $selectedSize]);
      $insertLevel = $db->prepare('INSERT INTO product_sweetness_levels (product_id,size_label,sweetness_percent,label,is_enabled,sort_order) VALUES (?,?,?,?,?,?)');
      $insertSweetener = $db->prepare('INSERT INTO product_sweetness_recipes (sweetness_level_id,inventory_item_id,recipe_unit,dispense_label,quantity_per_dispense,quantity_per_drink) VALUES (?,?,?,?,?,?)');
      $levelIds = [];
      foreach ($sweetnessDefinitions as $percent => $definition) {
        $insertLevel->execute([$selectedProductId, $selectedSize, $percent, $definition['label'], in_array($percent, $enabledPercents, true) ? 1 : 0, $definition['sort_order']]);
        $levelIds[$percent] = (int) $db->lastInsertId();
      }
      foreach ($sweetenerRows as $sweetener) {
        foreach ($sweetnessDefinitions as $percent => $_definition) {
          $insertSweetener->execute([$levelIds[$percent], $sweetener['item_id'], $sweetener['unit'], $sweetener['dispense_label'], $sweetener['quantity_per_dispense'], $sweetener['amounts'][$percent]]);
        }
      }
    }
    auditLog(ROLE_ADMIN, currentUserId(), 'update_product_recipe', 'products', $selectedProductId);
    $db->commit();
    flash('global', 'Product recipe saved.', 'success');
  } catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('Save product recipe failed: ' . $e->getMessage());
    flash('global', 'Could not save this recipe. Please try again.', 'error');
  }
  redirect(APP_URL . '/admin/recipes.php?' . http_build_query(['product_id' => $selectedProductId, 'size_label' => $selectedSize]));
}

$defaultRecipe = [];
$selectedRecipe = [];
if ($selectedProduct) {
  $stmt = $db->prepare('SELECT inventory_item_id, qty_per_unit, recipe_unit FROM product_ingredients WHERE product_id = ? AND size_label = ?');
  $stmt->execute([$selectedProductId, '']);
  foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $defaultRecipe[(int) $row['inventory_item_id']] = ['quantity' => (float) $row['qty_per_unit'], 'unit' => (string) ($row['recipe_unit'] ?? '')];

  if ($selectedSize !== '') {
    $stmt->execute([$selectedProductId, $selectedSize]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $selectedRecipe[(int) $row['inventory_item_id']] = ['quantity' => (float) $row['qty_per_unit'], 'unit' => (string) ($row['recipe_unit'] ?? '')];
  } else {
    $selectedRecipe = $defaultRecipe;
  }
}
$effectiveRecipe = $defaultRecipe;
if ($selectedSize !== '') {
  foreach ($selectedRecipe as $itemId => $amount) {
    if ((float) $amount['quantity'] <= 0) unset($effectiveRecipe[$itemId]);
    else $effectiveRecipe[$itemId] = $amount;
  }
}
$configuredIngredientCount = count($effectiveRecipe);
$sweetnessLevelState = [];
foreach ($sweetnessDefinitions as $percent => $definition) $sweetnessLevelState[$percent] = ['label' => $definition['label'], 'enabled' => false];
$sweetenerState = [];
$sweetnessDataSize = '';
if ($selectedProduct && !empty($selectedProduct['has_sugar'])) {
  $sweetnessConfig = inventorySweetnessConfig($db, $selectedProductId, $selectedSize);
  $sweetnessDataSize = (string) $sweetnessConfig['size_label'];
  $configRows = $db->prepare(
    'SELECT l.sweetness_percent,l.is_enabled,r.inventory_item_id,r.recipe_unit,r.quantity_per_drink,r.dispense_label,r.quantity_per_dispense
       FROM product_sweetness_levels l
       LEFT JOIN product_sweetness_recipes r ON r.sweetness_level_id=l.id
      WHERE l.product_id=? AND l.size_label=? ORDER BY l.sort_order,l.sweetness_percent'
  );
  $configRows->execute([$selectedProductId, $sweetnessDataSize]);
  foreach ($configRows->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $percent = (int) $row['sweetness_percent'];
    if (!array_key_exists($percent, $sweetnessDefinitions)) continue;
    $sweetnessLevelState[$percent]['enabled'] = (bool) $row['is_enabled'];
    $itemId = (int) ($row['inventory_item_id'] ?? 0);
    if ($itemId < 1) continue;
    if (!isset($sweetenerState[$itemId])) $sweetenerState[$itemId] = ['item_id' => $itemId, 'unit' => (string) $row['recipe_unit'], 'dispense_label' => (string) ($row['dispense_label'] ?? ''), 'quantity_per_dispense' => $row['quantity_per_dispense'] === null ? '' : (float) $row['quantity_per_dispense'], 'amounts' => []];
    $sweetenerState[$itemId]['amounts'][$percent] = (float) $row['quantity_per_drink'];
  }
}
if (!$sweetenerState) $sweetenerState[0] = ['item_id' => 0, 'unit' => '', 'amounts' => []];

layoutHeader('Recipes');
?>
<style>
  .recipe-help {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    margin-bottom: 16px;
    padding: 13px 16px;
    border: 1px solid var(--border-color);
    border-left: 3px solid var(--primary-color);
    border-radius: var(--radius-md);
    background: var(--surface-raised);
    color: var(--text-secondary);
    font-size: .8rem;
    line-height: 1.55;
  }

  .recipe-help>i {
    flex: 0 0 auto;
    margin-top: 2px;
    color: var(--primary-color);
  }

  .recipe-hero {
    position: relative;
    z-index: 2;
    margin-bottom: 18px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    overflow: visible;
    background: var(--surface-color);
    box-shadow: var(--shadow-xs);
  }

  .recipe-hero-top {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 20px 13px;
  }

  .recipe-hero-icon {
    display: grid;
    place-items: center;
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: var(--primary-subtle);
    color: var(--primary-color);
    font-size: 15px;
  }

  .recipe-hero h2 {
    margin: 0;
    font-size: 1rem;
  }

  .recipe-hero p {
    margin: 4px 0 0;
    color: var(--text-muted);
    font-size: .78rem;
  }

  .recipe-selectors {
    display: grid;
    grid-template-columns: minmax(280px, 1.2fr) minmax(200px, .8fr);
    gap: 16px;
    align-items: start;
    padding: 0 20px 18px;
  }

  .recipe-selectors:not(.has-size-selector) {
    grid-template-columns: minmax(280px, .7fr);
  }

  .recipe-product-search {
    min-width: 0;
    position: relative;
  }

  .recipe-product-search:focus-within {
    z-index: 25;
  }

  .recipe-product-search .form-hint {
    display: block;
    margin-top: 6px;
  }

  .recipe-product-search .form-control:focus {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-color) 14%, transparent);
  }

  .recipe-product-results {
    position: absolute;
    z-index: 20;
    top: calc(100% - 18px);
    left: 0;
    right: 0;
    max-height: 300px;
    overflow-y: auto;
    padding: 5px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    background: var(--surface-color);
    box-shadow: var(--shadow-md);
  }

  .recipe-product-results[hidden] {
    display: none;
  }

  .recipe-product-result {
    display: flex;
    align-items: flex-start;
    flex-direction: column;
    width: 100%;
    gap: 2px;
    padding: 9px 10px;
    border: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    color: var(--text-primary);
    text-align: left;
    cursor: pointer;
  }

  .recipe-product-result:hover,
  .recipe-product-result:focus-visible,
  .recipe-product-result[aria-selected="true"] {
    outline: none;
    background: var(--surface-raised);
  }

  .recipe-product-result strong {
    font-size: .82rem;
    font-weight: 600;
  }

  .recipe-product-result small {
    color: var(--text-muted);
    font-size: .72rem;
  }

  .recipe-product-no-results {
    padding: 10px;
    color: var(--text-muted);
    font-size: .78rem;
  }

  .recipe-editor-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    width: 100%;
  }

  .recipe-editor-name {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 0;
  }

  .recipe-editor-name i {
    color: var(--primary-color);
  }

  .recipe-count {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex: 0 0 auto;
    padding: 6px 10px;
    border-radius: 999px;
    background: var(--primary-subtle);
    color: var(--primary-color);
    font-size: 11px;
    font-weight: 700;
  }

  .recipe-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 12px;
  }

  .recipe-search {
    max-width: 300px;
    position: relative;
    flex: 1;
  }

  .recipe-search i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-muted);
    pointer-events: none;
  }

  .recipe-search input {
    padding-left: 35px;
  }

  .recipe-table-wrap {
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
  }

  .recipe-table-wrap .data-table {
    margin: 0;
  }

  .recipe-table-wrap .data-table th {
    white-space: nowrap;
  }

  .recipe-table-wrap .data-table tr[hidden] {
    display: none !important;
  }

  .recipe-stock-value {
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
  }

  .recipe-unit {
    color: var(--text-muted);
    font-size: 11px;
  }

  .recipe-qty {
    font-variant-numeric: tabular-nums;
  }

  .recipe-quantity-input-wrap {
    position: relative;
    min-width: 120px;
  }

  .recipe-quantity-input-wrap .recipe-qty {
    width: 100%;
  }

  .recipe-inherited-amount {
    position: absolute;
    left: 12px;
    right: 28px;
    top: 50%;
    overflow: hidden;
    color: var(--text-secondary);
    font-size: .76rem;
    line-height: 1.2;
    text-overflow: ellipsis;
    white-space: nowrap;
    transform: translateY(-50%);
    pointer-events: none;
  }

  .recipe-inherited-amount[hidden] {
    display: none;
  }

  .recipe-row-count {
    color: var(--text-muted);
    font-size: .76rem;
    white-space: nowrap;
  }

  .recipe-empty-filter {
    display: none;
    padding: 20px;
    text-align: center;
    color: var(--text-muted);
  }

  .recipe-editor-note {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    margin-bottom: 16px;
    padding: 11px 13px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: var(--surface-raised);
    color: var(--text-secondary);
    font-size: .78rem;
    line-height: 1.5;
  }

  .recipe-editor-note i {
    margin-top: 2px;
    color: var(--primary-color);
  }

  .recipe-save-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px solid var(--border-color);
  }

  .recipe-amount-controls {
    display: grid;
    grid-template-columns: minmax(120px, 1fr) minmax(82px, .65fr);
    gap: 8px;
    max-width: 340px;
  }

  .recipe-amount-controls>.form-control {
    min-width: 0;
  }

  .sweetness-editor {
    display: block;
    margin: 0 0 18px;
    padding: 16px;
  }

  .sweetness-editor-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
  }

  .sweetness-editor-heading strong {
    color: var(--text-primary);
    font-size: .92rem;
  }

  .sweetness-editor-help {
    margin-top: 5px;
    color: var(--text-secondary);
  }

  .sweetness-inherit-note {
    margin-top: 12px;
    padding: 9px 11px;
    border-radius: var(--radius-sm);
    background: var(--primary-subtle);
    color: var(--primary-color);
    font-size: .76rem;
  }

  .sweetness-default-items {
    display: block;
    margin-top: 5px;
  }

  .sweetness-default-items strong {
    color: inherit;
    font-size: inherit;
  }

  .sweetness-level-options {
    display: grid;
    grid-template-columns: repeat(6, minmax(105px, 1fr));
    gap: 8px;
    margin: 14px 0;
  }

  .sweetness-level-choice {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 10px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: var(--surface-color);
    cursor: pointer;
  }

  .sweetness-level-choice input {
    margin-top: 3px;
    accent-color: var(--primary-color);
  }

  .sweetness-level-choice span {
    display: grid;
    gap: 2px;
  }

  .sweetness-level-choice strong {
    font-size: .74rem;
    white-space: nowrap;
  }

  .sweetness-level-choice small {
    color: var(--text-muted);
    font-size: .68rem;
  }

  .sweetener-table-wrap {
    overflow-x: auto;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: var(--surface-color);
  }

  .sweetener-table {
    width: 100%;
    min-width: 1500px;
    border-collapse: collapse;
  }

  .sweetener-table th,
  .sweetener-table td {
    padding: 7px;
    border-bottom: 1px solid var(--border-color);
    text-align: left;
  }

  .sweetener-table th {
    color: var(--text-muted);
    background: var(--surface-raised);
    font-size: .68rem;
    white-space: nowrap;
  }

  .sweetener-table td:first-child {
    min-width: 220px;
  }

  .sweetener-table td:nth-child(2) {
    min-width: 105px;
  }

  .sweetener-table td:not(:first-child):not(:nth-child(2)):not(:last-child) {
    min-width: 100px;
  }

  .sweetener-table .form-control {
    min-width: 88px;
    padding: 8px;
    font-size: .78rem;
  }

  .sweetener-table .sweetener-dispense-label {
    min-width: 130px;
  }

  .sweetener-measure-input {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 130px;
  }

  .sweetener-measure-input .form-control {
    min-width: 84px;
  }

  .sweetener-measure-unit {
    flex: 0 0 auto;
    color: var(--text-muted);
    font-size: .72rem;
    font-weight: 700;
  }

  .sweetness-editor>small {
    display: block;
    margin-top: 9px;
    color: var(--text-muted);
  }

  .recipe-table-wrap {
    overflow-x: auto;
  }

  .recipe-qty {
    width: 100%;
    min-width: 120px;
  }

  .recipe-size-hint {
    color: var(--text-muted);
    font-size: .78rem;
    white-space: nowrap;
  }

  .recipe-empty {
    text-align: center;
    padding: 28px 16px;
    color: var(--text-muted);
  }

  @media (max-width: 900px) {
    .recipe-selectors {
      grid-template-columns: minmax(0, 1.2fr) minmax(190px, .8fr);
    }
  }

  @media (max-width: 640px) {
    .recipe-selectors {
      grid-template-columns: 1fr;
    }

    .recipe-selectors:not(.has-size-selector) {
      grid-template-columns: 1fr;
    }

    .recipe-product-search {
      grid-column: auto;
    }

    .recipe-qty {
      min-width: 110px;
    }

    .recipe-amount-controls {
      grid-template-columns: minmax(110px, 1fr) minmax(76px, .65fr);
    }

    .recipe-hero-top {
      padding: 16px;
    }

    .recipe-selectors {
      padding: 0 16px 16px;
    }

    .recipe-toolbar,
    .recipe-save-row {
      align-items: stretch;
      flex-direction: column;
    }

    .recipe-search {
      max-width: none;
    }

    .recipe-save-row .btn {
      width: 100%;
    }

    .recipe-editor-head {
      flex-direction: column;
    }

    .sweetness-editor-heading {
      flex-direction: column;
    }

    .sweetness-level-options {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
</style>

<div class="page-header">
  <div>
    <div class="page-header-title">Product Recipes</div>
    <div class="page-header-sub">Link each menu item to the stock it consumes.</div>
  </div>
</div>
<?php showFlash('global'); ?>

<div class="alert alert-info recipe-help">
  <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
  <div><strong>Amounts are per serving</strong> and use the selected stock unit. For a size recipe, the amount shown in the field is what that size consumes; a blank override inherits the default, while <strong>0</strong> means the ingredient is not used.</div>
</div>

<section class="recipe-hero" aria-labelledby="recipe-setup-heading">
  <div class="recipe-hero-top">
    <span class="recipe-hero-icon"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
    <div>
      <h2 id="recipe-setup-heading"><?= !empty($selectedProduct['has_sizes']) ? 'Select a product and size' : 'Select a product' ?></h2>
      <p>Then review or edit the stock used for one serving.</p>
    </div>
  </div>
  <form method="GET" class="recipe-selectors <?= !empty($selectedProduct['has_sizes']) ? 'has-size-selector' : '' ?>">
    <div class="form-group recipe-product-search" style="margin:0">
      <label class="form-label" for="recipe-product-search">Product</label>
      <input class="form-control" type="search" id="recipe-product-search" role="combobox" aria-autocomplete="list" aria-controls="recipe-product-search-results" aria-expanded="false" aria-label="Choose or search products" placeholder="Click to browse or type to search" autocomplete="off" value="<?= $hasExplicitProductSelection && $selectedProduct ? e($selectedProduct['name'] . ' · ' . $selectedProduct['category_name']) : '' ?>" data-selected-display="<?= $hasExplicitProductSelection && $selectedProduct ? e($selectedProduct['name'] . ' · ' . $selectedProduct['category_name']) : '' ?>" <?= !$products ? 'disabled' : '' ?>>
      <input type="hidden" name="product_id" id="recipe-product" value="<?= (int) $selectedProductId ?>">
      <select id="recipe-product-options" hidden aria-hidden="true" tabindex="-1">
        <?php foreach ($products as $product): ?>
          <option value="<?= (int) $product['id'] ?>" data-search="<?= e(mb_strtolower($product['name'] . ' ' . $product['category_name'])) ?>" data-name="<?= e($product['name']) ?>" data-category="<?= e($product['category_name']) ?>" <?= (int) $product['id'] === $selectedProductId ? 'selected' : '' ?>><?= e($product['name']) ?> · <?= e($product['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="form-hint" id="recipe-product-match-count" aria-live="polite">Click to browse <?= count($products) ?> available product<?= count($products) === 1 ? '' : 's' ?>, or type to filter.</small>
      <div class="recipe-product-results" id="recipe-product-search-results" role="listbox" aria-label="Products" hidden>
      </div>
    </div>
    <?php if (!empty($selectedProduct['has_sizes'])): ?>
      <div class="form-group" style="margin:0">
        <label class="form-label" for="recipe-size">Recipe version</label>
        <select class="form-control" name="size_label" id="recipe-size" onchange="this.form.submit()">
          <option value="" <?= $selectedSize === '' ? 'selected' : '' ?>>Default · used unless overridden</option>
          <?php foreach ($sizeLabels as $label): ?>
            <option value="<?= e($label) ?>" <?= $selectedSize === $label ? 'selected' : '' ?>><?= e($label) ?> size override</option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
  </form>
</section>

<?php if (!$products): ?>
  <div class="card recipe-empty">Add a product in Menu before defining its recipe.</div>
<?php elseif (!$inventoryItems): ?>
  <div class="card recipe-empty">
    <p>Add inventory items before defining a recipe.</p>
  </div>
<?php else: ?>
  <div class="card">
    <div class="card-header">
      <div class="recipe-editor-head">
        <div>
          <div class="card-title recipe-editor-name"><i class="fa-solid fa-flask"></i> <?= e($selectedProduct['name']) ?> <span aria-hidden="true">·</span> <?= $selectedSize !== '' ? e($selectedSize) . ' recipe' : 'Default recipe' ?></div>
          <div class="text-muted" style="font-size:12px;margin-top:5px"><?= e($selectedProduct['category_name']) ?><?= !empty($selectedProduct['has_sizes']) ? ' · size-aware product' : ' · one recipe for all servings' ?></div>
        </div>
        <span class="recipe-count"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i> <?= $configuredIngredientCount ?> ingredient<?= $configuredIngredientCount === 1 ? '' : 's' ?> used</span>
      </div>
    </div>
    <div class="card-body">
      <?php if ($selectedSize !== ''): ?>
        <div class="recipe-editor-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>The table starts with ingredients this size actually uses. A blank size amount inherits the default; enter a quantity to override it, or <strong>0</strong> to exclude that ingredient from this size.</span></div>
      <?php else: ?>
        <div class="recipe-editor-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>This is the base recipe. For size-aware products, size overrides can replace individual ingredient quantities.</span></div>
      <?php endif; ?>

      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="save_recipe" value="1">
        <input type="hidden" name="product_id" value="<?= $selectedProductId ?>">
        <input type="hidden" name="size_label" value="<?= e($selectedSize) ?>">
        <?php if (!empty($selectedProduct['has_sugar'])): ?>
          <?php if ($selectedSize === ''): ?>
            <section class="recipe-editor-note sweetness-editor" aria-labelledby="sweetness-recipe-title">
              <div class="sweetness-editor-heading">
                <div>
                  <strong id="sweetness-recipe-title"><i class="fa-solid fa-cubes-stacked" aria-hidden="true"></i> Sweetness options</strong>
                  <div class="sweetness-editor-help">Default sweetness levels and sweetener quantities are configured with this product, keeping the default recipe in one place.</div>
                </div>
                <a class="btn btn-sm btn-outline" href="<?= e(APP_URL . '/admin/product-setup.php?id=' . $selectedProductId) ?>"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Edit product setup</a>
              </div>
              <div class="sweetness-inherit-note">
                <strong>Enabled levels:</strong>
                <?php $enabledSweetnessLabels = [];
                foreach ($sweetnessDefinitions as $percent => $definition) if (!empty($sweetnessLevelState[$percent]['enabled'])) $enabledSweetnessLabels[] = $definition['label'];
                echo $enabledSweetnessLabels ? e(implode(', ', $enabledSweetnessLabels)) : 'No levels configured yet'; ?>
                <?php $defaultSweetenerNames = [];
                foreach ($sweetenerState as $sweetener) foreach ($inventoryItems as $item) if ((int) $item['id'] === (int) $sweetener['item_id']) {
                  $defaultSweetenerNames[] = $item['name'];
                  break;
                } ?>
                <span class="sweetness-default-items"><strong>Ingredients:</strong> <?= $defaultSweetenerNames ? e(implode(', ', array_unique($defaultSweetenerNames))) : 'None configured' ?></span>
              </div>
              <small>Inventory deducts the configured recipe-unit quantity. To change sweetness for only one drink size, select that size above and edit its override here.</small>
            </section>
          <?php else: ?>
            <section class="recipe-editor-note sweetness-editor" aria-labelledby="sweetness-recipe-title">
              <div class="sweetness-editor-heading">
                <div><strong id="sweetness-recipe-title"><i class="fa-solid fa-cubes-stacked" aria-hidden="true"></i> Sweetness options</strong>
                  <div class="sweetness-editor-help">Choose the levels customers can select and the sweetener amount used per drink. Optionally define a serving measure such as a pump or scoop. Example: if one pump is 5 ml, enter <strong>pump</strong> and <strong>5</strong>; customers will see the equivalent pump count. Inventory still deducts the exact recipe-unit amount.</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline" id="add-sweetener-row"><i class="fa-solid fa-plus"></i> Add sweetener</button>
              </div>
              <?php if ($selectedSize !== '' && $sweetnessDataSize === ''): ?><div class="sweetness-inherit-note">No size-specific sweetness recipe exists yet; these values start from the default recipe. Saving creates a size-specific copy.</div><?php endif; ?>
              <div class="sweetness-level-options">
                <?php foreach ($sweetnessDefinitions as $percent => $definition): ?>
                  <label class="sweetness-level-choice"><input type="checkbox" name="sweetness_enabled[]" value="<?= (int) $percent ?>" <?= !empty($sweetnessLevelState[$percent]['enabled']) ? 'checked' : '' ?>><span><strong><?= e($definition['label']) ?></strong><small><?= (int) $percent ?>%</small></span></label>
                <?php endforeach; ?>
              </div>
              <div class="sweetener-table-wrap">
                <table class="sweetener-table">
                  <thead>
                    <tr>
                      <th>Inventory sweetener</th>
                      <th>Recipe unit</th>
                      <th>Serving measure</th>
                      <th>Amount in one measure</th><?php foreach ($sweetnessDefinitions as $percent => $definition): ?><th><?= e($definition['label']) ?> · per drink (recipe unit)</th><?php endforeach; ?><th></th>
                    </tr>
                  </thead>
                  <tbody id="sweetener-rows">
                    <?php foreach ($sweetenerState as $rowIndex => $sweetener):
                      $selectedItem = null;
                      foreach ($inventoryItems as $candidate) if ((int) $candidate['id'] === (int) $sweetener['item_id']) {
                        $selectedItem = $candidate;
                        break;
                      }
                      $units = $selectedItem ? inventoryCompatibleRecipeUnits($selectedItem) : [];
                      $selectedUnit = (string) ($sweetener['unit'] ?: ($selectedItem['unit'] ?? ''));
                    ?>
                      <tr class="sweetener-row">
                        <td><select class="form-control sweetener-item" name="sweetener_rows[<?= e((string) $rowIndex) ?>][item_id]">
                            <option value="">Choose inventory item</option><?php foreach ($inventoryItems as $item): ?><option value="<?= (int) $item['id'] ?>" data-units="<?= e(json_encode(inventoryCompatibleRecipeUnits($item))) ?>" <?= (int) $item['id'] === (int) $sweetener['item_id'] ? 'selected' : '' ?>><?= e($item['name']) ?> (<?= e($item['unit']) ?>)</option><?php endforeach; ?>
                          </select></td>
                        <td><select class="form-control sweetener-unit" name="sweetener_rows[<?= e((string) $rowIndex) ?>][unit]"><?php foreach ($units as $unit): ?><option value="<?= e($unit) ?>" <?= strcasecmp($unit, $selectedUnit) === 0 ? 'selected' : '' ?>><?= e($unit) ?></option><?php endforeach; ?><?php if (!$units): ?><option value="">Choose item first</option><?php endif; ?></select></td>
                        <td><input class="form-control sweetener-dispense-label" type="text" maxlength="30" name="sweetener_rows[<?= e((string) $rowIndex) ?>][dispense_label]" value="<?= e($sweetener['dispense_label'] ?? '') ?>" placeholder="e.g. pump, scoop"></td>
                        <td>
                          <div class="sweetener-measure-input"><input class="form-control sweetener-dispense-quantity" type="number" min="0.001" max="999999999" step="0.001" name="sweetener_rows[<?= e((string) $rowIndex) ?>][quantity_per_dispense]" value="<?= ($sweetener['quantity_per_dispense'] ?? '') === '' ? '' : e(recipeQuantityInput($sweetener['quantity_per_dispense'])) ?>" placeholder="e.g. 5"><span class="sweetener-measure-unit"><?= e($selectedUnit) ?></span></div>
                        </td>
                        <?php foreach ($sweetnessDefinitions as $percent => $definition): $amount = $sweetener['amounts'][$percent] ?? null; ?>
                          <td><input class="form-control sweetness-quantity" type="number" min="0" max="999999999" step="0.001" name="sweetener_rows[<?= e((string) $rowIndex) ?>][amounts][<?= (int) $percent ?>]" value="<?= $amount === null ? '' : e(recipeQuantityInput($amount)) ?>" placeholder="0" aria-label="<?= e($definition['label']) ?> quantity"></td>
                        <?php endforeach; ?>
                        <td><button type="button" class="btn btn-ghost btn-sm remove-sweetener" aria-label="Remove sweetener"><i class="fa-solid fa-trash"></i></button></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <small>Sweetness columns always store the actual recipe-unit quantity used by inventory. A serving measure is an optional display conversion for customers and baristas. Leave it blank to show the amount in the recipe unit. Multiple sweetener ingredients are supported.</small>
              <template id="sweetener-row-template">
                <tr class="sweetener-row">
                  <td><select class="form-control sweetener-item" data-name="item_id">
                      <option value="">Choose inventory item</option><?php foreach ($inventoryItems as $item): ?><option value="<?= (int) $item['id'] ?>" data-units="<?= e(json_encode(inventoryCompatibleRecipeUnits($item))) ?>"><?= e($item['name']) ?> (<?= e($item['unit']) ?>)</option><?php endforeach; ?>
                    </select></td>
                  <td><select class="form-control sweetener-unit" data-name="unit">
                      <option value="">Choose item first</option>
                    </select></td>
                  <td><input class="form-control sweetener-dispense-label" type="text" maxlength="30" data-name="dispense_label" placeholder="e.g. pump, scoop"></td>
                  <td>
                    <div class="sweetener-measure-input"><input class="form-control sweetener-dispense-quantity" type="number" min="0.001" max="999999999" step="0.001" data-name="quantity_per_dispense" placeholder="e.g. 5"><span class="sweetener-measure-unit"></span></div>
                  </td>
                  <?php foreach ($sweetnessDefinitions as $percent => $definition): ?><td><input class="form-control sweetness-quantity" type="number" min="0" max="999999999" step="0.001" data-name="amounts[<?= (int) $percent ?>]" placeholder="0" aria-label="<?= e($definition['label']) ?> quantity"></td><?php endforeach; ?>
                  <td><button type="button" class="btn btn-ghost btn-sm remove-sweetener" aria-label="Remove sweetener"><i class="fa-solid fa-trash"></i></button></td>
                </tr>
              </template>
            </section>
          <?php endif; ?>
        <?php endif; ?>
        <div class="recipe-toolbar">
          <label class="recipe-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input id="recipe-item-search" type="search" class="form-control" placeholder="Find an ingredient" autocomplete="off"></label>
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap"><span class="recipe-row-count" id="recipe-row-count" aria-live="polite"><?= $configuredIngredientCount ?> used</span><button type="button" class="btn btn-sm btn-outline" id="toggle-unused-recipes" aria-pressed="false">Show all stock items</button></div>
        </div>
        <div class="recipe-table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Inventory item</th>
                <th>On hand</th>
                <th>Used per serving (<?= $selectedSize !== '' ? e($selectedSize) : 'default' ?>)</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($inventoryItems as $item):
                $itemId = (int) $item['id'];
                $isUsedInSelectedRecipe = array_key_exists($itemId, $effectiveRecipe);
                $hasVariantAmount = array_key_exists($itemId, $selectedRecipe) && $selectedSize !== '';
                $inputValue = $selectedSize === ''
                  ? ($selectedRecipe[$itemId]['quantity'] ?? '')
                  : ($hasVariantAmount ? $selectedRecipe[$itemId]['quantity'] : '');
                $recipeUnitValue = $selectedSize === ''
                  ? (($selectedRecipe[$itemId]['unit'] ?? '') ?: $item['unit'])
                  : (($selectedRecipe[$itemId]['unit'] ?? '') ?: ($defaultRecipe[$itemId]['unit'] ?? $item['unit']));
              ?>
                <tr data-recipe-item="<?= e(mb_strtolower($item['name'])) ?>" data-recipe-used="<?= $isUsedInSelectedRecipe ? '1' : '0' ?>" <?= $isUsedInSelectedRecipe ? '' : 'hidden' ?>>
                  <td><strong><?= e($item['name']) ?></strong>
                    <div class="recipe-unit">Stock unit: <?= e($item['unit']) ?></div>
                  </td>
                  <td class="recipe-stock-value"><?= e(recipeQuantityDisplay($item['quantity_on_hand'])) ?> <span class="recipe-unit"><?= e($item['unit']) ?></span></td>
                  <td>
                    <div class="recipe-amount-controls">
                      <div class="recipe-quantity-input-wrap">
                        <input class="form-control recipe-qty" type="number" min="<?= $selectedSize !== '' ? '0' : '0.001' ?>" step="0.001"
                          name="quantities[<?= $itemId ?>]" value="<?= $inputValue === '' ? '' : e(recipeQuantityInput($inputValue)) ?>"
                          placeholder="<?= $selectedSize !== '' && !$hasVariantAmount && array_key_exists($itemId, $defaultRecipe) ? '' : 'Enter amount' ?>"
                          aria-label="<?= e($item['name']) ?> amount per serving">
                        <?php if ($selectedSize !== '' && !$hasVariantAmount && array_key_exists($itemId, $defaultRecipe)): ?><span class="recipe-inherited-amount" aria-hidden="true"><?= e(recipeQuantityDisplay($defaultRecipe[$itemId]['quantity'])) ?> <?= e(($defaultRecipe[$itemId]['unit'] ?: $item['unit'])) ?> · default</span><?php endif; ?>
                      </div>
                      <select class="form-control" name="recipe_units[<?= $itemId ?>]" aria-label="Recipe unit for <?= e($item['name']) ?>">
                        <?php foreach (inventoryCompatibleRecipeUnits($item) as $recipeUnitOption): ?><option value="<?= e($recipeUnitOption) ?>" <?= strcasecmp($recipeUnitValue, $recipeUnitOption) === 0 ? 'selected' : '' ?>><?= e($recipeUnitOption) ?></option><?php endforeach; ?>
                      </select>
                    </div>
                    <?php if ($selectedSize !== '' && $hasVariantAmount && (float)$selectedRecipe[$itemId]['quantity'] === 0.0): ?><small class="recipe-size-hint">Not used in this size</small><?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="recipe-empty-filter" id="recipe-no-match">No ingredients are configured for this recipe yet. Show all stock items to add ingredients.</div>
        <div class="recipe-save-row"><span class="text-muted" style="font-size:11px">Changes apply to future stock deductions.</span>
          <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save Recipe</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<script>
  (() => {
    const productSearch = document.getElementById('recipe-product-search');
    const productSelect = document.getElementById('recipe-product');
    const productOptionsSelect = document.getElementById('recipe-product-options');
    const productCount = document.getElementById('recipe-product-match-count');
    const productResults = document.getElementById('recipe-product-search-results');
    if (productSearch && productSelect && productOptionsSelect && productCount && productResults) {
      const productOptions = Array.from(productOptionsSelect.options);

      function closeProductMatches() {
        productResults.hidden = true;
        productSearch.setAttribute('aria-expanded', 'false');
        productSearch.value = productSearch.dataset.selectedDisplay || '';
        productCount.textContent = `Click to browse ${productOptions.length} available product${productOptions.length === 1 ? '' : 's'}, or type to filter.`;
      }

      function showProductMatches() {
        const rawQuery = productSearch.value.trim();
        const query = rawQuery.toLocaleLowerCase();
        const matches = [];
        productResults.replaceChildren();
        productOptions.forEach(option => {
          const name = (option.dataset.name || '').toLocaleLowerCase();
          const category = (option.dataset.category || '').toLocaleLowerCase();
          const searchable = option.dataset.search || option.textContent.toLocaleLowerCase();
          if (!query || searchable.includes(query)) {
            const rank = !query ? 0 : name === query ? 0 : name.startsWith(query) ? 1 : name.includes(query) ? 2 : category.startsWith(query) ? 3 : 4;
            matches.push({
              option,
              rank
            });
          }
        });
        matches.sort((a, b) => a.rank - b.rank || (a.option.dataset.name || '').localeCompare(b.option.dataset.name || ''));
        productCount.textContent = rawQuery ?
          `${matches.length} match${matches.length === 1 ? '' : 'es'} for “${rawQuery}”` :
          `Showing all ${productOptions.length} available product${productOptions.length === 1 ? '' : 's'}`;
        productResults.hidden = false;
        productSearch.setAttribute('aria-expanded', 'true');
        if (!matches.length) {
          const empty = document.createElement('div');
          empty.className = 'recipe-product-no-results';
          empty.textContent = `No products found for “${rawQuery}”.`;
          productResults.append(empty);
          return;
        }
        matches.forEach(({
          option
        }) => {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'recipe-product-result';
          button.setAttribute('role', 'option');
          button.setAttribute('aria-selected', option.selected ? 'true' : 'false');
          const name = document.createElement('strong');
          name.textContent = option.dataset.name || option.textContent.trim();
          const category = document.createElement('small');
          category.textContent = option.dataset.category || '';
          button.append(name, category);
          button.addEventListener('click', () => {
            const changedProduct = productSelect.value !== option.value;
            productSelect.value = option.value;
            productSearch.dataset.selectedDisplay = `${option.dataset.name} · ${option.dataset.category}`;
            productSearch.value = productSearch.dataset.selectedDisplay;
            productResults.hidden = true;
            productSearch.setAttribute('aria-expanded', 'false');
            const sizeSelect = document.getElementById('recipe-size');
            if (changedProduct && sizeSelect) sizeSelect.value = '';
            productSelect.form.requestSubmit();
          });
          productResults.append(button);
        });
      }
      productSearch.addEventListener('input', showProductMatches);
      productSearch.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeProductMatches();
      });
      productSearch.addEventListener('focus', () => {
        productSearch.value = '';
        showProductMatches();
      });
      document.addEventListener('click', event => {
        if (!productResults.contains(event.target) && event.target !== productSearch) closeProductMatches();
      });
    }

    const sweetenerRows = document.getElementById('sweetener-rows');
    const sweetenerTemplate = document.getElementById('sweetener-row-template');
    const addSweetenerButton = document.getElementById('add-sweetener-row');
    if (sweetenerRows && sweetenerTemplate && addSweetenerButton) {
      let nextSweetenerIndex = sweetenerRows.querySelectorAll('.sweetener-row').length;

      function setSweetenerUnits(row) {
        const itemSelect = row.querySelector('.sweetener-item');
        const unitSelect = row.querySelector('.sweetener-unit');
        if (!itemSelect || !unitSelect) return;
        const option = itemSelect.selectedOptions[0];
        let units = [];
        try {
          units = JSON.parse(option?.dataset.units || '[]');
        } catch (_) {}
        const selected = unitSelect.value;
        unitSelect.replaceChildren();
        units.forEach(unit => {
          const unitOption = document.createElement('option');
          unitOption.value = unit;
          unitOption.textContent = unit;
          if (unit.toLowerCase() === selected.toLowerCase()) unitOption.selected = true;
          unitSelect.append(unitOption);
        });
        if (!units.length) {
          const empty = document.createElement('option');
          empty.value = '';
          empty.textContent = 'Choose item first';
          unitSelect.append(empty);
        }
        updateMeasureUnit(row);
      }

      function updateMeasureUnit(row) {
        const unit = row.querySelector('.sweetener-unit')?.value || '';
        const target = row.querySelector('.sweetener-measure-unit');
        if (target) target.textContent = unit;
      }

      function addSweetenerRow() {
        const fragment = sweetenerTemplate.content.cloneNode(true);
        const row = fragment.querySelector('.sweetener-row');
        row.querySelectorAll('[data-name]').forEach(field => {
          field.name = `sweetener_rows[${nextSweetenerIndex}][${field.dataset.name}]`;
          field.removeAttribute('data-name');
        });
        nextSweetenerIndex++;
        sweetenerRows.append(fragment);
      }
      addSweetenerButton.addEventListener('click', addSweetenerRow);
      sweetenerRows.addEventListener('change', event => {
        if (event.target.matches('.sweetener-item')) setSweetenerUnits(event.target.closest('.sweetener-row'));
        else if (event.target.matches('.sweetener-unit')) updateMeasureUnit(event.target.closest('.sweetener-row'));
      });
      sweetenerRows.querySelectorAll('.sweetener-row').forEach(updateMeasureUnit);
      sweetenerRows.addEventListener('click', event => {
        const remove = event.target.closest('.remove-sweetener');
        if (!remove) return;
        const rows = sweetenerRows.querySelectorAll('.sweetener-row');
        if (rows.length > 1) remove.closest('.sweetener-row').remove();
        else {
          const row = rows[0];
          row.querySelector('.sweetener-item').value = '';
          row.querySelector('.sweetener-unit').replaceChildren(new Option('Choose item first', ''));
          row.querySelector('.sweetener-dispense-label').value = '';
          row.querySelector('.sweetener-dispense-quantity').value = '';
          updateMeasureUnit(row);
          row.querySelectorAll('.sweetness-quantity').forEach(input => input.value = '');
        }
      });
    }

    const input = document.getElementById('recipe-item-search');
    const rows = Array.from(document.querySelectorAll('[data-recipe-item]'));
    const empty = document.getElementById('recipe-no-match');
    const toggleUnused = document.getElementById('toggle-unused-recipes');
    const rowCount = document.getElementById('recipe-row-count');
    if (!input || !empty || !toggleUnused) return;
    let showAllItems = false;

    function filterRecipeRows() {
      const query = input.value.trim().toLocaleLowerCase();
      let visible = 0;
      rows.forEach(row => {
        const matchesQuery = row.dataset.recipeItem.includes(query);
        const isUsed = row.dataset.recipeUsed === '1';
        const show = matchesQuery && (showAllItems || isUsed);
        row.hidden = !show;
        if (show) visible++;
      });
      empty.textContent = query ?
        'No stock items match your search.' :
        (showAllItems ? 'No stock items are available.' : 'No ingredients are configured for this recipe yet. Show all stock items to add ingredients.');
      empty.style.display = visible ? 'none' : 'block';
      toggleUnused.textContent = showAllItems ? 'Show recipe ingredients only' : 'Show all stock items';
      toggleUnused.setAttribute('aria-pressed', showAllItems ? 'true' : 'false');
      const usedCount = rows.filter(row => row.dataset.recipeUsed === '1').length;
      rowCount.textContent = showAllItems ? `${visible} stock item${visible === 1 ? '' : 's'} shown · ${usedCount} used` : `${visible} ingredient${visible === 1 ? '' : 's'} used`;
    }
    input.addEventListener('input', filterRecipeRows);
    toggleUnused.addEventListener('click', () => {
      showAllItems = !showAllItems;
      filterRecipeRows();
    });
    rows.forEach(row => {
      const quantity = row.querySelector('.recipe-qty');
      const inheritedAmount = row.querySelector('.recipe-inherited-amount');
      if (quantity && inheritedAmount) quantity.addEventListener('input', () => {
        inheritedAmount.hidden = quantity.value.trim() !== '';
      });
    });
    filterRecipeRows();
  })();
</script>

<?php layoutFooter(); ?>