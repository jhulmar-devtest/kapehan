<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';
requireRole(ROLE_ADMIN);

$db = Database::getInstance();
$productId = (int) ($_GET['id'] ?? 0);
$defaultCategoryId = (int) ($_GET['category_id'] ?? 0);
$product = null;
if ($productId > 0) {
  $stmt = $db->prepare('SELECT * FROM products WHERE id = ? AND archived_at IS NULL');
  $stmt->execute([$productId]);
  $product = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
  if (!$product) {
    flash('global', 'That product could not be found.', 'error');
    redirect(APP_URL . '/admin/ordering.php');
  }
}

$old = getOldInput();
$old = is_array($old) ? $old : [];
$editing = $product !== null;
$field = static fn(string $key, $fallback = '') => array_key_exists($key, $old) ? $old[$key] : $fallback;
$categoryRows = $db->query('SELECT id, name, parent_id FROM categories WHERE archived_at IS NULL ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
$categoryChildren = [];
$categoryNames = [];
foreach ($categoryRows as $categoryRow) {
  $categoryNames[(int) $categoryRow['id']] = $categoryRow['name'];
  if ($categoryRow['parent_id'] !== null) $categoryChildren[(int) $categoryRow['parent_id']][] = $categoryRow;
}
$assignableCategories = array_values(array_filter($categoryRows, static fn($category) => empty($categoryChildren[(int) $category['id']])));
$categoryLabels = [];
foreach ($assignableCategories as $category) {
  $categoryLabels[(int) $category['id']] = $category['parent_id'] === null
    ? $category['name']
    : ($categoryNames[(int) $category['parent_id']] ?? '') . ' / ' . $category['name'];
}

$sizeOptions = $db->query('SELECT id, label FROM size_options WHERE is_active = 1 AND archived_at IS NULL ORDER BY sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
$inventoryItems = $db->query('SELECT id, name, unit, purchase_unit, purchase_to_stock_factor FROM inventory_items WHERE archived_at IS NULL ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
foreach ($inventoryItems as &$inventoryItem) $inventoryItem['recipe_units'] = inventoryCompatibleRecipeUnits($inventoryItem);
unset($inventoryItem);
$inventoryCategories = inventoryCategories($db);
$addonOptions = $db->query(
  "SELECT a.id, a.name, a.description, a.price, a.measurement_unit, a.default_quantity,
          GROUP_CONCAT(CONCAT(i.name, ' · ', FORMAT(ai.qty_per_unit, 3), ' ', i.unit, ' per customer unit') ORDER BY i.name SEPARATOR ', ') AS stock_summary
     FROM addons a
     JOIN addon_ingredients ai ON ai.addon_id = a.id
     JOIN inventory_items i ON i.id = ai.inventory_item_id
    WHERE a.status = 'active' AND a.archived_at IS NULL AND i.archived_at IS NULL
    GROUP BY a.id, a.name, a.description, a.price, a.measurement_unit, a.default_quantity
    ORDER BY a.name"
)->fetchAll(PDO::FETCH_ASSOC);

$recipeState = [];
if (!empty($old['recipe_submitted'])) {
  $oldItemIds = is_array($old['recipe_item_ids'] ?? null) ? $old['recipe_item_ids'] : [];
  $oldQuantities = is_array($old['recipe_quantities'] ?? null) ? $old['recipe_quantities'] : [];
  $oldRecipeUnits = is_array($old['recipe_units'] ?? null) ? $old['recipe_units'] : [];
  foreach (array_values($oldItemIds) as $index => $itemId) {
    $quantities = [];
    foreach ($oldQuantities as $sizeKey => $values) {
      if (is_array($values) && isset($values[$index]) && $values[$index] !== '') $quantities[$sizeKey] = $values[$index];
    }
    $recipeUnits = [];
    foreach ($oldRecipeUnits as $sizeKey => $values) {
      if (is_array($values) && isset($values[$index]) && is_scalar($values[$index])) $recipeUnits[$sizeKey] = (string) $values[$index];
    }
    $recipeState[] = ['itemId' => (string) $itemId, 'quantities' => $quantities, 'recipeUnits' => $recipeUnits];
  }
} elseif ($productId > 0) {
  $stmt = $db->prepare('SELECT pi.inventory_item_id, pi.size_label, pi.qty_per_unit, pi.recipe_unit, i.unit AS stock_unit FROM product_ingredients pi JOIN inventory_items i ON i.id = pi.inventory_item_id WHERE pi.product_id = ? ORDER BY pi.inventory_item_id, pi.size_label');
  $stmt->execute([$productId]);
  $byItem = [];
  foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $recipe) {
    $itemId = (string) $recipe['inventory_item_id'];
    $byItem[$itemId] ??= ['itemId' => $itemId, 'quantities' => [], 'recipeUnits' => []];
    if ($recipe['size_label'] === '') $key = 'default';
    else {
      $size = array_values(array_filter($sizeOptions, static fn($option) => $option['label'] === $recipe['size_label']));
      if (!$size) continue;
      $key = 'size_' . (int) $size[0]['id'];
    }
    $byItem[$itemId]['quantities'][$key] = (float) $recipe['qty_per_unit'];
    $byItem[$itemId]['recipeUnits'][$key] = (string) ($recipe['recipe_unit'] ?: $recipe['stock_unit']);
  }
  $recipeState = array_values($byItem);
}

$selectedAddonIds = [];
if (array_key_exists('setup_addons_submitted', $old)) {
  $selectedAddonIds = is_array($old['setup_addon_ids'] ?? null) ? array_map('intval', $old['setup_addon_ids']) : [];
} elseif ($productId > 0) {
  $stmt = $db->prepare('SELECT addon_id FROM product_addons WHERE product_id = ? AND is_recommended = 1');
  $stmt->execute([$productId]);
  $selectedAddonIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

$hasSizes = (bool) $field('has_sizes', $product['has_sizes'] ?? 0);
$hasSugar = (bool) $field('has_sugar', $product['has_sugar'] ?? 0);
$sweetnessDefinitions = inventorySweetnessDefinitions();
$sweetnessEnabled = [];
$sweetenerState = [];
if (array_key_exists('sweetness_setup_submitted', $old)) {
  $rawEnabled = is_array($old['setup_sweetness_enabled'] ?? null) ? $old['setup_sweetness_enabled'] : [];
  foreach ($rawEnabled as $percent) if (is_scalar($percent) && isset($sweetnessDefinitions[(int) $percent])) $sweetnessEnabled[] = (int) $percent;
  $rawRows = is_array($old['setup_sweetener_rows'] ?? null) ? $old['setup_sweetener_rows'] : [];
  foreach ($rawRows as $row) {
    if (!is_array($row)) continue;
    $amounts = is_array($row['amounts'] ?? null) ? $row['amounts'] : [];
    $cleanAmounts = [];
    foreach ($sweetnessDefinitions as $percent => $_definition) $cleanAmounts[(string) $percent] = is_scalar($amounts[(string) $percent] ?? null) ? (string) $amounts[(string) $percent] : '';
    $sweetenerState[] = [
      'item_id' => (int) ($row['item_id'] ?? 0),
      'unit' => is_scalar($row['unit'] ?? null) ? (string) $row['unit'] : '',
      'dispense_label' => is_scalar($row['dispense_label'] ?? null) ? (string) $row['dispense_label'] : '',
      'quantity_per_dispense' => is_scalar($row['quantity_per_dispense'] ?? null) ? (string) $row['quantity_per_dispense'] : '',
      'amounts' => $cleanAmounts,
    ];
  }
} elseif ($productId > 0) {
  $sweetnessStmt = $db->prepare(
    'SELECT l.sweetness_percent,l.is_enabled,r.inventory_item_id,r.recipe_unit,r.dispense_label,r.quantity_per_dispense,r.quantity_per_drink
       FROM product_sweetness_levels l
       LEFT JOIN product_sweetness_recipes r ON r.sweetness_level_id=l.id
      WHERE l.product_id=? AND l.size_label=\'\'
      ORDER BY l.sort_order,l.sweetness_percent'
  );
  $sweetnessStmt->execute([$productId]);
  $sweetenerByItem = [];
  foreach ($sweetnessStmt->fetchAll(PDO::FETCH_ASSOC) as $sweetnessRow) {
    $percent = (int) $sweetnessRow['sweetness_percent'];
    if (!empty($sweetnessRow['is_enabled'])) $sweetnessEnabled[] = $percent;
    $itemId = (int) ($sweetnessRow['inventory_item_id'] ?? 0);
    if ($itemId < 1) continue;
    $sweetenerByItem[$itemId] ??= [
      'item_id' => $itemId,
      'unit' => (string) ($sweetnessRow['recipe_unit'] ?? ''),
      'dispense_label' => (string) ($sweetnessRow['dispense_label'] ?? ''),
      'quantity_per_dispense' => $sweetnessRow['quantity_per_dispense'] === null ? '' : (string) $sweetnessRow['quantity_per_dispense'],
      'amounts' => [],
    ];
    $sweetenerByItem[$itemId]['amounts'][(string) $percent] = (string) $sweetnessRow['quantity_per_drink'];
  }
  foreach ($sweetenerByItem as &$sweetener) {
    foreach ($sweetnessDefinitions as $percent => $_definition) $sweetener['amounts'][(string) $percent] ??= '';
  }
  unset($sweetener);
  $sweetenerState = array_values($sweetenerByItem);
}
if (!$sweetenerState) $sweetenerState[] = ['item_id' => 0, 'unit' => '', 'dispense_label' => '', 'quantity_per_dispense' => '', 'amounts' => []];
$sweetnessEnabled = array_values(array_unique($sweetnessEnabled));
$hasAvailabilityPost = array_key_exists('integrated_setup', $old);
$isAvailable = $hasAvailabilityPost ? !empty($old['is_available']) : (bool) ($product['is_available'] ?? 1);
$isSignature = (bool) $field('is_signature', $product['is_signature'] ?? 0);
$isNewArrival = (bool) $field('is_new_arrival', $product['is_new_arrival'] ?? 0);
$imageBase = APP_URL . '/../uploads/products/';
$postTarget = APP_URL . '/admin/ordering.php';
layoutHeader('Menu');
?>
<style>
  .setup-page {
    max-width: 1120px;
    margin: 0 auto;
    padding-bottom: 100px;
  }

  .setup-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 20px;
  }

  .setup-heading h1 {
    margin: 0 0 5px;
    font-size: 1.55rem;
  }

  .setup-heading p {
    max-width: 680px;
    margin: 0;
    color: var(--text-muted);
    line-height: 1.5;
  }

  .setup-steps {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 18px 0 22px;
  }

  .setup-steps a {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 13px;
    border: 1px solid var(--border-color);
    border-radius: 999px;
    color: var(--text-color);
    text-decoration: none;
    background: var(--surface-color);
    font-size: .82rem;
    font-weight: 650;
  }

  .setup-steps a:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
  }

  .setup-steps span {
    display: grid;
    place-items: center;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: var(--primary-subtle);
    color: var(--primary-color);
    font-size: .72rem;
  }

  .setup-card {
    margin-bottom: 16px;
    scroll-margin-top: 24px;
  }

  .setup-card .card-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
  }

  .setup-card .card-title {
    display: flex;
    align-items: center;
    gap: 10px;
  }

  .setup-card .card-title i {
    color: var(--primary-color);
  }

  .optional-tag {
    padding: 3px 8px;
    border-radius: 999px;
    background: var(--surface-raised);
    color: var(--text-muted);
    font-size: .68rem;
    font-weight: 650;
  }

  .setup-card-intro {
    margin: 5px 0 0;
    color: var(--text-muted);
    font-size: .82rem;
    line-height: 1.5;
  }

  .setup-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 18px;
  }

  .setup-grid .span-two {
    grid-column: 1/-1;
  }

  .setup-choice {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin: 8px 0 14px;
    cursor: pointer;
  }

  .setup-choice input {
    margin-top: 3px;
    accent-color: var(--primary-color);
  }

  .setup-choice span {
    display: grid;
    gap: 3px;
  }

  .setup-choice small,
  .setup-help {
    color: var(--text-muted);
    font-size: .8rem;
    line-height: 1.5;
  }


  .setup-help {
    margin: 0 0 14px;
  }

  .setup-inline-link {
    color: var(--primary-color);
    font-size: .82rem;
    font-weight: 650;
  }

  .setup-recipe-table-wrap {
    overflow-x: auto;
    margin: 0 -4px 12px;
  }

  .setup-recipe-table {
    width: 100%;
    min-width: 620px;
    border-collapse: collapse;
    font-size: .82rem;
  }

  .setup-recipe-table th,
  .setup-recipe-table td {
    padding: 8px 6px;
    border-bottom: 1px solid var(--border-color);
    text-align: left;
  }

  .setup-recipe-table th {
    color: var(--text-muted);
    font-weight: 650;
    white-space: nowrap;
  }

  .setup-recipe-table .form-control {
    min-width: 86px;
  }

  .setup-recipe-table .recipe-item-select {
    min-width: 190px;
  }

  .setup-recipe-amount {
    display: grid;
    grid-template-columns: minmax(86px, 1fr) minmax(70px, .78fr);
    gap: 5px;
    min-width: 165px;
  }

  .setup-recipe-amount .form-control {
    min-width: 0;
  }

  .setup-recipe-table .recipe-unit-select {
    font-size: .78rem;
  }

  .recipe-empty {
    padding: 18px;
    border: 1px dashed var(--border-color);
    border-radius: 12px;
    color: var(--text-muted);
    text-align: center;
  }

  .sweetness-inline-setup {
    margin-top: 16px;
    padding: 18px;
    border: 1px solid var(--border-color);
    border-radius: 14px;
    background: var(--surface-raised);
  }

  .sweetness-inline-setup[hidden] {
    display: none;
  }

  .sweetness-inline-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    margin-bottom: 14px;
  }

  .sweetness-inline-heading h3 {
    margin: 0;
    font-size: .98rem;
  }

  .sweetness-inline-heading p {
    max-width: 720px;
    margin: 5px 0 0;
    color: var(--text-muted);
    font-size: .78rem;
    line-height: 1.5;
  }

  .sweetness-inline-note {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    margin-bottom: 14px;
    padding: 10px 12px;
    border-radius: 10px;
    background: var(--primary-subtle);
    color: var(--primary-color);
    font-size: .76rem;
    line-height: 1.45;
  }

  .sweetness-inline-note i {
    margin-top: 2px;
    flex: 0 0 auto;
  }

  .sweetness-level-options {
    display: grid;
    grid-template-columns: repeat(6, minmax(100px, 1fr));
    gap: 8px;
    margin: 12px 0 16px;
  }

  .sweetness-level-choice {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    min-width: 0;
    padding: 10px;
    border: 1px solid var(--border-color);
    border-radius: 10px;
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
    font-size: .73rem;
  }

  .sweetness-level-choice small {
    color: var(--text-muted);
    font-size: .68rem;
  }

  .sweetener-setup-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 9px;
  }

  .sweetener-setup-toolbar strong {
    font-size: .82rem;
  }

  .setup-sweetener-table-wrap {
    overflow: auto;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    background: var(--surface-color);
  }

  .setup-sweetener-table {
    width: 100%;
    min-width: 1420px;
    border-collapse: collapse;
    font-size: .76rem;
  }

  .setup-sweetener-table th,
  .setup-sweetener-table td {
    padding: 8px;
    border-bottom: 1px solid var(--border-color);
    text-align: left;
    vertical-align: middle;
  }

  .setup-sweetener-table th {
    color: var(--text-muted);
    background: var(--surface-raised);
    font-size: .68rem;
    white-space: nowrap;
  }

  .setup-sweetener-table .form-control {
    min-width: 84px;
    padding: 8px;
    font-size: .76rem;
  }

  .setup-sweetener-table .sweetener-stock-select {
    min-width: 200px;
  }

  .setup-sweetener-table .sweetener-unit-select {
    min-width: 82px;
  }

  .sweetener-measure-control {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 130px;
  }

  .sweetener-measure-control span {
    color: var(--text-muted);
    font-size: .7rem;
    font-weight: 700;
    white-space: nowrap;
  }

  .sweetness-setup-footer {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-top: 10px;
    color: var(--text-muted);
    font-size: .72rem;
    line-height: 1.45;
  }

  .sweetness-setup-footer span {
    max-width: 760px;
  }

  @media(max-width:900px) {
    .sweetness-level-options {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }

  @media(max-width:640px) {
    .sweetness-inline-setup {
      padding: 13px;
    }

    .sweetness-inline-heading {
      display: block;
    }

    .sweetness-inline-heading .btn {
      margin-top: 12px;
    }

    .sweetness-level-options {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .sweetener-setup-toolbar,
    .sweetness-setup-footer {
      align-items: stretch;
      flex-direction: column;
    }
  }

  .quick-stock-create {
    margin-top: 14px;
    border: 1px dashed var(--border-color);
    border-radius: 12px;
  }

  .quick-stock-create summary {
    padding: 12px 14px;
    color: var(--primary-color);
    font-weight: 700;
    cursor: pointer;
  }

  .quick-stock-body {
    padding: 14px;
    border-top: 1px solid var(--border-color);
  }

  .quick-stock-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 14px;
  }

  .quick-stock-grid .form-group {
    margin-bottom: 12px;
  }

  .quick-stock-section-title {
    grid-column: 1/-1;
    display: flex;
    align-items: center;
    gap: 9px;
    margin: 8px 0 4px;
    padding-top: 12px;
    border-top: 1px solid var(--border-color);
    color: var(--text-color);
    font-size: .86rem;
    font-weight: 750;
  }

  .quick-stock-section-title:first-child {
    margin-top: 0;
    padding-top: 0;
    border-top: 0;
  }

  .quick-stock-section-title>span {
    display: grid;
    place-items: center;
    width: 25px;
    height: 25px;
    border-radius: 50%;
    background: var(--surface-raised);
    color: var(--primary-color);
    font-size: .75rem;
  }

  .quick-stock-section-title small {
    color: var(--text-muted);
    font-size: .74rem;
    font-weight: 500;
  }

  .quick-stock-factor-input {
    display: flex;
    align-items: stretch;
  }

  .quick-stock-factor-input input {
    min-width: 0;
    border-radius: var(--radius-md, 8px) 0 0 var(--radius-md, 8px);
  }

  .quick-stock-factor-input span {
    display: grid;
    place-items: center;
    min-width: 58px;
    padding: 0 10px;
    border: 1px solid var(--border-color);
    border-left: 0;
    border-radius: 0 var(--radius-md, 8px) var(--radius-md, 8px) 0;
    background: var(--surface-raised);
    color: var(--text-secondary);
    font-size: .82rem;
    font-weight: 650;
  }

  .quick-batch-hint {
    display: block;
    margin-top: 6px;
    line-height: 1.45;
  }

  .quick-addon-fields {
    display: none;
    grid-column: 1/-1;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 14px;
  }

  .quick-stock-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-top: 4px;
  }

  .quick-opening-batches {
    display: grid;
    gap: 8px;
    grid-column: 1/-1;
  }

  .quick-opening-batch {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
    gap: 8px;
    align-items: end;
    padding: 10px;
    border: 1px solid var(--border-color);
    border-radius: 9px;
    background: var(--surface-color);
  }

  .quick-opening-batch .form-group {
    margin: 0;
  }

  .quick-stock-preview {
    padding: 9px 11px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: var(--surface-raised);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
  }

  .quick-batch-toggle {
    grid-column: 1/-1;
  }

  .addon-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr));
    gap: 12px;
  }

  .addon-choice {
    display: block;
    min-width: 0;
    padding: 0;
    border: 1px solid var(--border-color);
    border-radius: 14px;
    background: var(--surface-color);
    transition: border-color var(--transition-fast), box-shadow var(--transition-fast), background var(--transition-fast);
  }

  .addon-choice[hidden] {
    display: none;
  }

  .addon-choice:hover {
    border-color: color-mix(in srgb, var(--primary-color) 45%, var(--border-color));
    box-shadow: var(--shadow-xs);
  }

  .addon-choice:has(input:checked) {
    border-color: var(--primary-color);
    background: var(--primary-subtle);
    box-shadow: 0 0 0 1px color-mix(in srgb, var(--primary-color) 18%, transparent);
  }

  .addon-choice-label {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    min-height: 100%;
    padding: 15px;
    cursor: pointer;
  }

  .addon-choice input {
    flex: 0 0 auto;
    width: 17px;
    height: 17px;
    margin: 2px 0 0;
    accent-color: var(--primary-color);
  }

  .addon-choice-content {
    display: grid;
    gap: 6px;
    min-width: 0;
    flex: 1;
  }

  .addon-choice-heading {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 6px 12px;
  }

  .addon-choice-name {
    min-width: 0;
    color: var(--text-color);
    font-size: .92rem;
    font-weight: 750;
    overflow-wrap: anywhere;
  }

  .addon-choice-price {
    flex: 0 0 auto;
    color: var(--primary-color);
    font-size: .88rem;
    font-weight: 750;
    font-variant-numeric: tabular-nums;
  }

  .addon-choice-description,
  .addon-choice-stock {
    color: var(--text-muted);
    font-size: .75rem;
    line-height: 1.45;
  }

  .addon-choice-stock {
    display: flex;
    align-items: flex-start;
    gap: 6px;
    padding-top: 7px;
    border-top: 1px solid color-mix(in srgb, var(--border-color) 70%, transparent);
  }

  .addon-choice-stock i {
    margin-top: 2px;
    color: var(--primary-color);
  }

  .addon-recommendation-count {
    margin: 0 0 12px;
    color: var(--text-muted);
    font-size: .8rem;
  }

  .addon-search-empty {
    padding: 18px;
    border: 1px dashed var(--border-color);
    border-radius: 12px;
    color: var(--text-muted);
    text-align: center;
  }

  .addon-search-empty[hidden] {
    display: none;
  }

  @media (max-width: 600px) {
    .addon-choice-label {
      padding: 13px;
    }

    .addon-choice-heading {
      align-items: flex-start;
    }
  }

  .image-preview {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-top: 10px;
    color: var(--text-muted);
    font-size: .8rem;
  }

  .image-preview img {
    width: 72px;
    height: 72px;
    border-radius: 12px;
    object-fit: cover;
    border: 1px solid var(--border-color);
  }

  .setup-savebar {
    position: sticky;
    bottom: 0;
    z-index: 10;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin: 18px -12px 0;
    padding: 14px 18px;
    border: 1px solid var(--border-color);
    border-radius: 14px 14px 0 0;
    background: color-mix(in srgb, var(--surface-color) 94%, transparent);
    box-shadow: 0 -8px 22px rgba(30, 20, 12, .08);
    backdrop-filter: blur(10px);
  }

  .setup-savebar-note {
    color: var(--text-muted);
    font-size: .8rem;
  }

  .setup-savebar-actions {
    display: flex;
    gap: 9px;
  }

  @media(max-width:700px) {

    .setup-grid,
    .addon-grid {
      grid-template-columns: 1fr;
    }

    .quick-stock-grid,
    .quick-addon-fields {
      grid-template-columns: 1fr;
    }

    .setup-heading {
      display: block;
    }

    .setup-heading .btn {
      margin-top: 14px;
    }
  }

  @media(max-width:520px) {
    .setup-steps {
      display: grid;
      grid-template-columns: 1fr;
    }

    .setup-savebar {
      margin: 14px -8px 0;
      padding: 12px;
      align-items: stretch;
      flex-direction: column;
    }

    .setup-savebar-actions {
      display: grid;
      grid-template-columns: 1fr 1fr;
    }

    .setup-savebar-actions .btn {
      justify-content: center;
    }

    .quick-stock-actions {
      align-items: stretch;
      flex-direction: column;
    }
  }
</style>

<div class="setup-page">
  <div class="setup-heading">
    <div>
      <a href="<?= e(APP_URL) ?>/admin/ordering.php" class="text-muted" style="display:inline-block;margin-bottom:10px;text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back to products</a>
      <h1><?= $editing ? 'Edit product' : 'Add a product' ?></h1>
      <p>Set the product details, connect the stock it uses, and choose which add-ons customers can request.</p>
    </div>
    <?php if ($editing): ?>
      <form method="POST" action="<?= e(APP_URL) ?>/admin/ordering.php" data-confirm-message="Archive this product? It will be hidden from active pages and can be restored later." data-confirm-title="Archive product?" data-confirm-button="Archive product" data-confirm-icon="fa-box-archive" data-confirm-icon-color="warning" data-confirm-danger="true">
        <?= csrfField() ?><input type="hidden" name="_method" value="ARCHIVE"><input type="hidden" name="product_id" value="<?= $productId ?>">
        <button type="submit" class="btn btn-danger"><i class="fa-solid fa-box-archive"></i> Archive product</button>
      </form>
    <?php endif; ?>
  </div>
  <?php showFlash('global'); ?>

  <nav class="setup-steps" aria-label="Product setup sections">
    <a href="#product-details"><span>1</span> Product details</a>
    <a href="#product-recipe"><span>2</span> Stock recipe</a>
    <a href="#product-addons"><span>3</span> Add-ons</a>
  </nav>

  <form method="POST" action="<?= e($postTarget) ?>" id="product-setup-form" enctype="multipart/form-data">
    <?= csrfField() ?>
    <input type="hidden" name="save_product" value="1">
    <input type="hidden" name="integrated_setup" value="1">
    <input type="hidden" name="return_to_setup_page" value="1">
    <input type="hidden" name="recipe_submitted" value="1">
    <input type="hidden" name="setup_addons_submitted" value="1">
    <input type="hidden" name="product_id" value="<?= $productId ?>">

    <section class="card setup-card" id="product-details">
      <div class="card-header">
        <div>
          <div class="card-title"><i class="fa-solid fa-mug-hot"></i> Product details</div>
          <p class="setup-card-intro">Start with the name, menu category, price, and customer choices.</p>
        </div>
      </div>
      <div class="card-body">
        <?php if (!$assignableCategories): ?>
          <div class="alert alert-warning"><i class="fa-solid fa-circle-info"></i>
            <div>Create a menu category before adding products. <a class="setup-inline-link" href="<?= e(APP_URL) ?>/admin/ordering.php">Go to Menu to add a category</a>.</div>
          </div>
        <?php endif; ?>
        <div class="setup-grid">
          <div class="form-group"><label class="form-label" for="f-name">Product name <span class="required">*</span></label><input class="form-control" id="f-name" name="name" required maxlength="120" value="<?= e((string) $field('name', $product['name'] ?? '')) ?>" placeholder="e.g. Café Latte"></div>
          <div class="form-group"><label class="form-label" for="f-category">Menu category <span class="required">*</span></label><select class="form-control" id="f-category" name="category_id" required <?= !$assignableCategories ? 'disabled' : '' ?>>
              <option value="">Choose a category</option><?php foreach ($assignableCategories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= (string) $field('category_id', $product['category_id'] ?? $defaultCategoryId) === (string) $category['id'] ? 'selected' : '' ?>><?= e($categoryLabels[(int) $category['id']]) ?></option><?php endforeach; ?>
            </select></div>
          <div class="form-group"><label class="form-label" for="f-price">Base price (₱) <span class="required">*</span></label><input class="form-control" id="f-price" name="price" type="number" min="0.5" step="0.50" required value="<?= e((string) $field('price', $product['price'] ?? '')) ?>" placeholder="0.00"><small class="text-muted">Drink size price adjustments are managed separately under Drink Sizes.</small></div>
          <div class="form-group"><label class="form-label" for="f-image">Product photo (optional)</label><input class="form-control" id="f-image" name="product_image" type="file" accept="image/jpeg,image/png,image/webp"><small class="text-muted">JPG, PNG, or WEBP up to 2 MB. Leave blank to keep the current photo.</small>
            <?php if (!empty($product['image_path'])): ?><div class="image-preview"><img id="current-image" src="<?= e($imageBase . $product['image_path']) ?>" alt="Current product photo"><span>Current photo</span></div><?php endif; ?><div class="image-preview" id="new-image-wrap" hidden><img id="new-image-preview" alt="New photo preview"><span>New photo preview</span></div>
          </div>
          <div class="form-group span-two"><label class="form-label" for="f-description">Description (optional)</label><textarea class="form-control" id="f-description" name="description" rows="3" maxlength="500" placeholder="A short description for the menu"><?= e((string) $field('description', $product['description'] ?? '')) ?></textarea></div>
        </div>
        <div class="setup-grid">
          <div>
            <label class="setup-choice"><input type="checkbox" name="is_available" value="1" <?= $isAvailable ? 'checked' : '' ?>><span><strong>Available for ordering</strong><small>Turn this off to pause the product in customer and cashier ordering screens. The product and its recipe remain saved.</small></span></label>
            <label class="setup-choice"><input type="checkbox" name="has_sizes" id="f-has-sizes" value="1" <?= $hasSizes ? 'checked' : '' ?>><span><strong>Offer drink sizes</strong><small>Customers can choose among your active drink sizes. Stock units such as ml, g, or pcs are configured in the recipe.</small></span></label>
            <label class="setup-choice"><input type="checkbox" name="has_sugar" id="f-has-sugar" value="1" aria-controls="sweetness-setup-panel" <?= $hasSugar ? 'checked' : '' ?>><span><strong>Allow sweetness options</strong><small>When selected, configure the sweetener ingredients and quantities for this product below.</small></span></label>
          </div>
          <div class="setup-size-note"><strong>Active drink sizes:</strong> <?= $sizeOptions ? e(implode(', ', array_column($sizeOptions, 'label'))) : 'none configured' ?><br><a class="setup-inline-link" href="<?= e(APP_URL) ?>/admin/ordering.php?tab=sizes">Manage drink sizes and price adjustments</a></div>
        </div>
        <section class="sweetness-inline-setup" id="sweetness-setup-panel" aria-labelledby="sweetness-setup-heading" <?= $hasSugar ? '' : 'hidden' ?>>
          <div class="sweetness-inline-heading">
            <div>
              <h3 id="sweetness-setup-heading"><i class="fa-solid fa-cubes-stacked" aria-hidden="true"></i> Configure sweetness for this product</h3>
              <p>Choose customer options and enter the sweetener amount for one drink. You can add more than one inventory sweetener.</p>
            </div>
            <button type="button" class="btn btn-outline btn-sm" id="setup-add-sweetener"><i class="fa-solid fa-plus"></i> Add sweetener</button>
          </div>
          <div class="sweetness-inline-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Set the default recipe here. For drinks with different sweetness quantities by size, save the product first, then add size-specific overrides in <strong>Product Recipes</strong>. Inventory deductions continue using the exact recipe unit.</span></div>
          <?php if (!$inventoryItems): ?><div class="alert alert-warning"><i class="fa-solid fa-circle-exclamation"></i>
              <div>Add a sweetener as an inventory item before enabling sweetness options. <a class="setup-inline-link" href="<?= e(APP_URL) ?>/admin/inventory.php">Open Inventory</a>.</div>
            </div><?php endif; ?>
          <input type="hidden" name="sweetness_setup_submitted" value="1">
          <div class="sweetness-level-options">
            <?php foreach ($sweetnessDefinitions as $percent => $definition): ?>
              <label class="sweetness-level-choice"><input type="checkbox" name="setup_sweetness_enabled[]" value="<?= (int) $percent ?>" <?= in_array((int) $percent, $sweetnessEnabled, true) ? 'checked' : '' ?>><span><strong><?= e($definition['label']) ?></strong><small><?= (int) $percent ?>%</small></span></label>
            <?php endforeach; ?>
          </div>
          <div class="sweetener-setup-toolbar"><strong>Sweetener ingredients</strong><span class="text-muted" style="font-size:.72rem">Recipe quantities are per drink</span></div>
          <div class="setup-sweetener-table-wrap">
            <table class="setup-sweetener-table">
              <thead>
                <tr>
                  <th>Inventory sweetener</th>
                  <th>Recipe unit</th>
                  <th>Serving measure</th>
                  <th>Amount in one measure</th><?php foreach ($sweetnessDefinitions as $percent => $definition): ?><th><?= e($definition['label']) ?> · amount per drink</th><?php endforeach; ?><th></th>
                </tr>
              </thead>
              <tbody id="setup-sweetener-rows"></tbody>
            </table>
          </div>
          <div class="sweetness-setup-footer"><span>Example: if one pump is 5 ml, enter <strong>pump</strong> and <strong>5</strong>. If the regular recipe uses 10 ml, customers and staff see 2 pumps; inventory still deducts 10 ml.</span><span>Enter 0 for a level that uses none of that sweetener. Disabled levels can stay blank.</span></div>
          <template id="setup-sweetener-row-template">
            <tr>
              <td><select class="form-control sweetener-stock-select" data-field="item_id">
                  <option value="">Choose inventory sweetener</option>
                </select></td>
              <td><select class="form-control sweetener-unit-select" data-field="unit">
                  <option value="">Choose item first</option>
                </select></td>
              <td><input class="form-control" type="text" maxlength="30" placeholder="e.g. pump" data-field="dispense_label" aria-label="Serving measure name"></td>
              <td>
                <div class="sweetener-measure-control"><input class="form-control" type="number" min="0.001" max="999999999" step="0.001" placeholder="e.g. 5" data-field="quantity_per_dispense" aria-label="Amount in one serving measure"><span data-measure-unit></span></div>
              </td>
              <?php foreach ($sweetnessDefinitions as $percent => $definition): ?><td><input class="form-control" type="number" min="0" max="999999999" step="0.001" placeholder="0" data-amount="<?= (int) $percent ?>" aria-label="<?= e($definition['label']) ?> amount per drink"></td><?php endforeach; ?>
              <td><button type="button" class="btn btn-ghost btn-sm remove-setup-sweetener" aria-label="Remove sweetener"><i class="fa-solid fa-trash"></i></button></td>
            </tr>
          </template>
        </section>
      </div>
    </section>

    <section class="card setup-card" id="product-recipe">
      <div class="card-header">
        <div>
          <div class="card-title"><i class="fa-solid fa-boxes-stacked"></i> Stock recipe <span class="optional-tag">Optional</span></div>
          <p class="setup-card-intro">Link ingredients to deduct stock when this product is sold. Leave this section empty if stock is not tracked yet.</p>
        </div>
      </div>
      <div class="card-body">
        <p class="setup-help">Enter the amount used for one serving and choose the measurement the barista uses. The system converts it to the inventory stock unit for deduction. For size-aware drinks, a blank override inherits both the default amount and unit; enter 0 if that size does not use the ingredient.</p>
        <div id="recipe-grid"></div>
        <button type="button" class="btn btn-outline btn-sm" onclick="addRecipeRow()"><i class="fa-solid fa-plus"></i> Add ingredient</button>
        <details class="quick-stock-create">
          <summary><i class="fa-solid fa-circle-plus"></i> Need a new stock item? Add it here</summary>
          <div class="quick-stock-body">
            <div class="quick-stock-grid">
              <div class="quick-stock-section-title"><span>1</span>Item details</div>
              <div class="form-group"><label class="form-label" for="quick-stock-name">Stock item name <span class="required">*</span></label><input class="form-control" id="quick-stock-name" maxlength="120" placeholder="e.g. Fresh milk"></div>
              <div class="form-group"><label class="form-label" for="quick-stock-category">Inventory category <span class="required">*</span></label><select class="form-control" id="quick-stock-category" <?= !$inventoryCategories ? 'disabled' : '' ?>>
                  <option value="">Choose a category</option><?php foreach ($inventoryCategories as $category): ?><option value="<?= e($category['name']) ?>"><?= e($category['name']) ?></option><?php endforeach; ?>
                </select><?php if (!$inventoryCategories): ?><small class="text-muted">Create an inventory category first in <a class="setup-inline-link" href="<?= e(APP_URL) ?>/admin/inventory-categories.php">Manage Categories</a>.</small><?php endif; ?></div>
              <div class="form-group"><label class="form-label" for="quick-stock-unit">Stock unit *</label><input class="form-control" id="quick-stock-unit" maxlength="20" placeholder="g, kg, ml, L, pcs"><small class="text-muted">How you count stock and recipe use.</small></div>
              <div class="form-group"><label class="form-label" for="quick-stock-purchase-unit">Buying unit (optional)</label><input class="form-control" id="quick-stock-purchase-unit" maxlength="20" placeholder="bottle, carton, bag, piece"><small class="text-muted">For example, bottle or carton. Leave blank if you buy it by the stock unit.</small></div>
              <div class="form-group"><label class="form-label" for="quick-stock-factor">Amount in one <span id="quick-stock-package-label">package</span></label>
                <div class="quick-stock-factor-input"><input class="form-control" id="quick-stock-factor" type="number" min="0.001" step="0.001" value="1"><span id="quick-stock-factor-unit" aria-hidden="true">unit</span></div><small class="text-muted">Example: 1 bottle contains 1 L, so enter 1. Up to 3 decimal places.</small>
              </div>
              <div class="quick-stock-section-title"><span>2</span>Starting stock</div><label class="setup-choice quick-batch-toggle"><input id="quick-stock-track-batches" type="checkbox"><span><strong>Track expiration by batch</strong><small>When enabled, enter an expiration date for every opening batch with stock.</small></span></label>
              <div class="form-group" style="grid-column:1/-1"><label class="form-label">Starting stock batches</label>
                <div class="quick-opening-batches" id="quick-opening-batches">
                  <div class="quick-opening-batch">
                    <div class="form-group"><label class="form-label">Quantity (<span class="quick-stock-purchase-plural">packages</span>)</label><input class="form-control quick-batch-quantity" type="number" min="0" step="0.001" value="0"></div>
                    <div class="form-group"><label class="form-label">Expiration date</label><input class="form-control quick-batch-expiry" type="date"></div><button type="button" class="btn btn-ghost quick-batch-remove" aria-label="Remove batch" disabled onclick="removeQuickOpeningBatch(this)"><i class="fa-solid fa-xmark"></i></button>
                  </div>
                </div><button type="button" class="btn btn-ghost btn-sm" style="margin-top:8px" onclick="addQuickOpeningBatch()"><i class="fa-solid fa-plus"></i> Add another expiration date</button><small class="text-muted quick-batch-hint">Add a row for each expiration date. Rows with the same date are combined. Enter a date for each positive quantity when expiration tracking is enabled.</small>
              </div>
              <div class="form-group"><label class="form-label">Total starting stock</label>
                <div id="quick-stock-preview" class="quick-stock-preview" aria-live="polite">0 stock units</div><small class="text-muted">Calculated after package conversion.</small>
              </div>
              <div class="form-group"><label class="form-label" for="quick-stock-reorder">Reorder level</label><input class="form-control" id="quick-stock-reorder" type="number" min="0" step="0.001" value="0"></div>
              <div class="form-group"><label class="form-label" for="quick-stock-cost">Cost per stock unit (₱)</label><input class="form-control" id="quick-stock-cost" type="number" min="0" step="0.01" value="0"></div>
              <div class="quick-stock-section-title"><span>3</span>Customer add-on <small>(optional)</small></div><label class="setup-choice"><input id="quick-stock-is-addon" type="checkbox" onchange="toggleQuickAddonFields()"><span><strong>Also offer as a customer add-on</strong><small>The add-on will use the same inventory stock.</small></span></label>
              <div class="quick-addon-fields" id="quick-addon-fields">
                <div class="form-group"><label class="form-label" for="quick-addon-name">Add-on name</label><input class="form-control" id="quick-addon-name" maxlength="120" placeholder="e.g. Extra nata"></div>
                <div class="form-group"><label class="form-label" for="quick-addon-price">Customer price (₱)</label><input class="form-control" id="quick-addon-price" type="number" min="0" step="0.50" value="0"></div>
                <div class="form-group"><label class="form-label" for="quick-addon-measure">Customer unit</label><input class="form-control" id="quick-addon-measure" maxlength="40" placeholder="pump, shot, scoop"></div>
                <div class="form-group"><label class="form-label" for="quick-addon-default-qty">Default amount</label><input class="form-control" id="quick-addon-default-qty" type="number" min="0.001" step="0.001" value="1"></div>
                <div class="form-group"><label class="form-label" for="quick-addon-description">Description</label><input class="form-control" id="quick-addon-description" maxlength="500"></div>
                <div class="form-group"><label class="form-label" for="quick-addon-quantity">Stock per customer unit (<span id="quick-addon-unit">unit</span>)</label><input class="form-control" id="quick-addon-quantity" type="number" min="0.001" step="0.001" value="0.010"></div>
              </div>
            </div>
            <div class="quick-stock-actions"><small class="text-muted">A new stock item is saved immediately so it can be shared by other products. You can set its recipe amount after saving.</small><button type="button" class="btn btn-primary btn-sm" id="quick-stock-save" onclick="saveQuickStockItem()">Save stock item</button></div>
          </div>
        </details>
      </div>
    </section>

    <section class="card setup-card" id="product-addons">
      <div class="card-header">
        <div>
          <div class="card-title"><i class="fa-solid fa-wand-magic-sparkles"></i> Customer add-ons <span class="optional-tag">Optional</span></div>
          <p class="setup-card-intro">Select add-ons to recommend for this product. Customers can still explore every active add-on, including ones you do not recommend. Prices and stock use are managed in Inventory.</p>
        </div><a class="setup-inline-link" href="<?= e(APP_URL) ?>/admin/inventory.php">Manage inventory</a>
      </div>
      <div class="card-body">
        <input type="search" class="form-control" id="addon-search" placeholder="Search add-ons" autocomplete="off" aria-label="Search add-ons" style="margin-bottom:12px">
        <div id="addon-choices"></div>
      </div>
    </section>

    <section class="card setup-card" id="product-display">
      <div class="card-header">
        <div>
          <div class="card-title"><i class="fa-solid fa-wand-magic-sparkles"></i> Customer menu highlights <span class="optional-tag">Optional</span></div>
          <p class="setup-card-intro">Choose the sections where this product should appear. Best Sellers are calculated automatically from paid, claimed orders.</p>
        </div>
      </div>
      <div class="card-body">
        <label class="setup-choice"><input type="checkbox" name="is_signature" value="1" <?= $isSignature ? 'checked' : '' ?>><span><strong>Feature as a Signature Drink</strong><small>Manually highlight this product as one of Kapehan’s specialties.</small></span></label>
        <label class="setup-choice"><input type="checkbox" name="is_new_arrival" value="1" <?= $isNewArrival ? 'checked' : '' ?>><span><strong>Mark as a New Arrival</strong><small>Show it in New Arrivals until you remove this setting.</small></span></label>
      </div>
    </section>

    <div class="setup-savebar"><span class="setup-savebar-note">Your product, recipe, and add-on choices save together.</span>
      <div class="setup-savebar-actions"><a class="btn btn-ghost" href="<?= e(APP_URL) ?>/admin/ordering.php">Cancel</a><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?= $editing ? 'Save product' : 'Create product' ?></button></div>
    </div>
  </form>
</div>

<script>
  const INVENTORY = <?= json_encode($inventoryItems, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const ADDONS = <?= json_encode($addonOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const SIZES = <?= json_encode($sizeOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const RECIPE_START = <?= json_encode($recipeState, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const ADDON_START = <?= json_encode(array_values($selectedAddonIds), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const SWEETNESS_START = <?= json_encode(array_values($sweetenerState), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const SWEETNESS_ENABLED_START = <?= json_encode(array_values($sweetnessEnabled), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const HAS_SIZES = <?= $hasSizes ? 'true' : 'false' ?>;
  let recipeRows = RECIPE_START;
  let addonSelection = ADDON_START;
  let sweetnessRows = SWEETNESS_START;

  function htmlEscape(value) {
    const node = document.createElement('span');
    node.textContent = value ?? '';
    return node.innerHTML;
  }

  function compatibleRecipeUnitsForItem(item) {
    const stock = String(item.unit || '').trim();
    const purchase = String(item.purchase_unit || '').trim();
    let units = [stock];
    const normalized = stock.toLowerCase();
    if (['g', 'gram', 'grams', 'kg', 'kilogram', 'kilograms'].includes(normalized)) units.push('g', 'kg');
    if (['ml', 'milliliter', 'milliliters', 'l', 'liter', 'liters', 'litre', 'litres'].includes(normalized)) units.push('ml', 'L');
    if (['pc', 'pcs', 'piece', 'pieces'].includes(normalized)) units.push('pcs');
    if (purchase) units.push(purchase);
    return [...new Set(units)];
  }

  function collectRecipeRows() {
    return [...document.querySelectorAll('#recipe-grid tbody tr')].map(row => {
      const quantities = {};
      const recipeUnits = {};
      row.querySelectorAll('[data-size-key]').forEach(input => {
        if (input.value !== '') quantities[input.dataset.sizeKey] = input.value;
      });
      row.querySelectorAll('[data-unit-key]').forEach(select => {
        if (select.value !== '') recipeUnits[select.dataset.unitKey] = select.value;
      });
      return {
        itemId: row.querySelector('.recipe-item').value,
        quantities,
        recipeUnits
      };
    });
  }

  function recipeUnitSelectHtml(row, sizeKey) {
    const item = INVENTORY.find(candidate => String(candidate.id) === String(row.itemId));
    const options = item?.recipe_units || [];
    const inheritedUnit = row.recipeUnits?.default || item?.unit || '';
    const selectedUnit = row.recipeUnits?.[sizeKey] || inheritedUnit;
    let html = `<select class="form-control recipe-unit-select" name="recipe_units[${sizeKey}][]" data-unit-key="${sizeKey}" aria-label="Recipe measurement"${options.length ? '' : ' disabled'}>`;
    if (!options.length) return html + '<option value="">Choose item first</option></select>';
    options.forEach(unit => {
      html += `<option value="${htmlEscape(unit)}" ${String(unit).toLowerCase()===String(selectedUnit).toLowerCase()?'selected':''}>${htmlEscape(unit)}</option>`;
    });
    return html + '</select>';
  }

  function refreshRecipeRowUnits(row) {
    const itemId = row.querySelector('.recipe-item')?.value;
    const item = INVENTORY.find(candidate => String(candidate.id) === String(itemId));
    const options = item?.recipe_units || [];
    row.querySelectorAll('.recipe-unit-select').forEach(select => {
      const key = select.dataset.unitKey;
      const preferred = key === 'default' ? item?.unit : (row.querySelector('[data-unit-key="default"]')?.value || item?.unit);
      select.replaceChildren(...options.map(unit => {
        const option = document.createElement('option');
        option.value = unit;
        option.textContent = unit;
        option.selected = String(unit).toLowerCase() === String(preferred || '').toLowerCase();
        return option;
      }));
      select.disabled = options.length === 0;
      if (!options.length) {
        const option = document.createElement('option');
        option.value = '';
        option.textContent = 'Choose item first';
        select.append(option);
      }
    });
  }

  function recipeRowHtml(row) {
    let html = '<tr><td><select class="form-control recipe-item" name="recipe_item_ids[]" required><option value="">Choose stock item</option>';
    INVENTORY.forEach(item => {
      html += `<option value="${Number(item.id)}" ${String(row.itemId)===String(item.id)?'selected':''}>${htmlEscape(item.name)} (${htmlEscape(item.unit)})</option>`;
    });
    html += '</select></td>';
    html += `<td><div class="setup-recipe-amount"><input class="form-control" type="number" min="0.001" step="0.001" name="recipe_quantities[default][]" data-size-key="default" value="${htmlEscape(row.quantities?.default??'')}" placeholder="Amount">${recipeUnitSelectHtml(row,'default')}</div></td>`;
    if (document.getElementById('f-has-sizes').checked) SIZES.forEach(size => {
      const key = `size_${Number(size.id)}`;
      html += `<td><div class="setup-recipe-amount"><input class="form-control" type="number" min="0" step="0.001" name="recipe_quantities[${key}][]" data-size-key="${key}" value="${htmlEscape(row.quantities?.[key]??'')}" placeholder="Use default">${recipeUnitSelectHtml(row,key)}</div></td>`;
    });
    return html + `<td><button type="button" class="btn btn-ghost btn-sm" aria-label="Remove ingredient" onclick="removeRecipeRow(this)"><i class="fa-solid fa-trash"></i></button></td></tr>`;
  }

  function renderRecipeRows() {
    const target = document.getElementById('recipe-grid');
    if (!INVENTORY.length) {
      target.innerHTML = '<div class="recipe-empty">No stock items yet. Add one below or create it from Inventory, then add its amount per serving here.</div>';
      return;
    }
    if (!recipeRows.length) {
      target.innerHTML = '<div class="recipe-empty">No recipe is set up yet. Add the ingredients and amounts used for one serving below. You can leave this empty if you are not tracking stock for this product.</div>';
      return;
    }
    const hasSizes = document.getElementById('f-has-sizes').checked;
    let html = '<div class="setup-recipe-table-wrap"><table class="setup-recipe-table"><thead><tr><th>Stock item</th><th>' + (hasSizes ? 'Default amount / unit' : 'Amount per serving / unit') + '</th>';
    if (hasSizes) SIZES.forEach(size => {
      html += `<th>${htmlEscape(size.label)} amount / unit</th>`;
    });
    html += '<th></th></tr></thead><tbody>' + recipeRows.map(recipeRowHtml).join('') + '</tbody></table></div>';
    target.innerHTML = html;
  }

  function addRecipeRow() {
    recipeRows = collectRecipeRows();
    recipeRows.push({
      itemId: '',
      quantities: {}
    });
    renderRecipeRows();
  }

  function removeRecipeRow(button) {
    button.closest('tr').remove();
    recipeRows = collectRecipeRows();
  }

  document.getElementById('recipe-grid').addEventListener('change', event => {
    if (event.target.matches('.recipe-item')) refreshRecipeRowUnits(event.target.closest('tr'));
  });

  function renderAddons() {
    const target = document.getElementById('addon-choices');
    if (!ADDONS.length) {
      target.innerHTML = '<div class="recipe-empty">No stocked add-ons are available yet. Create one from Inventory or in the stock recipe section above.</div>';
      return;
    }
    const selected = new Set(addonSelection.map(Number));
    target.innerHTML = '<p class="addon-recommendation-count" id="addon-recommendation-count" aria-live="polite"></p><div class="addon-grid">' + ADDONS.map(addon => {
      const id = Number(addon.id),
        checked = selected.has(id);
      const search = htmlEscape(`${addon.name} ${addon.stock_summary || ''}`.toLocaleLowerCase());
      return `<div class="addon-choice" data-addon-choice data-addon-search="${search}"><label class="addon-choice-label"><input type="checkbox" name="setup_addon_ids[]" value="${id}" ${checked?'checked':''} onchange="updateAddonRecommendationCount()"><span class="addon-choice-content"><span class="addon-choice-heading"><strong class="addon-choice-name">${htmlEscape(addon.name)}</strong><span class="addon-choice-price">₱${Number(addon.price).toFixed(2)}</span></span>${addon.description?`<span class="addon-choice-description">${htmlEscape(addon.description)}</span>`:''}<span class="addon-choice-stock"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i><span>Inventory use: ${htmlEscape(addon.stock_summary||'configured in Inventory')}</span></span></span></label></div>`;
    }).join('') + '</div><div class="addon-search-empty" id="addon-search-empty" hidden>No add-ons match your search.</div>';
    updateAddonRecommendationCount();
    filterAddonChoices();
  }

  function updateAddonRecommendationCount() {
    const count = document.querySelectorAll('#addon-choices input[name="setup_addon_ids[]"]:checked').length;
    const label = document.getElementById('addon-recommendation-count');
    if (label) label.textContent = `${count} add-on${count === 1 ? '' : 's'} recommended for this product. Unchecked add-ons remain available under Explore More.`;
  }

  function filterAddonChoices() {
    const query = document.getElementById('addon-search').value.trim().toLocaleLowerCase();
    let visible = 0;
    document.querySelectorAll('[data-addon-choice]').forEach(row => {
      row.hidden = !row.dataset.addonSearch.includes(query);
      if (!row.hidden) visible++;
    });
    const empty = document.getElementById('addon-search-empty');
    if (empty) empty.hidden = visible > 0;
  }
  document.getElementById('addon-search').addEventListener('input', filterAddonChoices);
  document.getElementById('f-has-sizes').addEventListener('change', () => {
    recipeRows = collectRecipeRows();
    renderRecipeRows();
  });

  const sweetnessToggle = document.getElementById('f-has-sugar');
  const sweetnessPanel = document.getElementById('sweetness-setup-panel');
  const sweetnessTbody = document.getElementById('setup-sweetener-rows');
  const sweetnessTemplate = document.getElementById('setup-sweetener-row-template');

  function renderSweetnessRows() {
    if (!sweetnessTbody || !sweetnessTemplate) return;
    sweetnessTbody.replaceChildren();
    sweetnessRows.forEach((state, rowIndex) => {
      const row = sweetnessTemplate.content.firstElementChild.cloneNode(true);
      const itemSelect = row.querySelector('[data-field="item_id"]');
      const unitSelect = row.querySelector('[data-field="unit"]');
      const itemId = String(state.item_id || '');
      itemSelect.name = `setup_sweetener_rows[${rowIndex}][item_id]`;
      const itemOptions = [new Option('Choose inventory sweetener', '')];
      INVENTORY.forEach(item => {
        const option = new Option(`${item.name} (${item.unit})`, String(item.id));
        option.dataset.units = JSON.stringify(item.recipe_units || []);
        itemOptions.push(option);
      });
      itemSelect.replaceChildren(...itemOptions);
      itemSelect.value = itemId;
      unitSelect.name = `setup_sweetener_rows[${rowIndex}][unit]`;
      const selectedOption = itemSelect.selectedOptions[0];
      let units = [];
      try {
        units = JSON.parse(selectedOption?.dataset.units || '[]');
      } catch (_) {}
      unitSelect.replaceChildren();
      if (!units.length) unitSelect.append(new Option('Choose item first', ''));
      else {
        const wantedUnit = String(state.unit || '');
        units.forEach(unit => unitSelect.append(new Option(unit, unit, false, unit.toLowerCase() === wantedUnit.toLowerCase())));
        if (!units.some(unit => unit.toLowerCase() === wantedUnit.toLowerCase())) unitSelect.value = units[0];
      }
      row.querySelector('[data-field="dispense_label"]').name = `setup_sweetener_rows[${rowIndex}][dispense_label]`;
      row.querySelector('[data-field="dispense_label"]').value = state.dispense_label || '';
      row.querySelector('[data-field="quantity_per_dispense"]').name = `setup_sweetener_rows[${rowIndex}][quantity_per_dispense]`;
      row.querySelector('[data-field="quantity_per_dispense"]').value = state.quantity_per_dispense ?? '';
      row.querySelectorAll('[data-amount]').forEach(input => {
        const percent = input.dataset.amount;
        input.name = `setup_sweetener_rows[${rowIndex}][amounts][${percent}]`;
        input.value = state.amounts?.[percent] ?? '';
      });
      row.querySelector('[data-measure-unit]').textContent = unitSelect.value || '';
      sweetnessTbody.append(row);
    });
  }

  function collectSweetnessRows() {
    if (!sweetnessTbody) return [];
    return [...sweetnessTbody.querySelectorAll('tr')].map(row => {
      const amounts = {};
      row.querySelectorAll('[data-amount]').forEach(input => {
        amounts[input.dataset.amount] = input.value;
      });
      return {
        item_id: Number(row.querySelector('[data-field="item_id"]').value || 0),
        unit: row.querySelector('[data-field="unit"]').value,
        dispense_label: row.querySelector('[data-field="dispense_label"]').value,
        quantity_per_dispense: row.querySelector('[data-field="quantity_per_dispense"]').value,
        amounts,
      };
    });
  }

  function refreshSweetenerInventoryChoices() {
    sweetnessTbody?.querySelectorAll('[data-field="item_id"]').forEach(select => {
      const selected = select.value;
      const options = [new Option('Choose inventory sweetener', '')];
      INVENTORY.forEach(item => {
        const option = new Option(`${item.name} (${item.unit})`, String(item.id));
        option.dataset.units = JSON.stringify(item.recipe_units || []);
        options.push(option);
      });
      select.replaceChildren(...options);
      select.value = selected;
    });
  }

  function addSetupSweetenerRow() {
    sweetnessRows = collectSweetnessRows();
    sweetnessRows = [...sweetnessRows, {
      item_id: 0,
      unit: '',
      dispense_label: '',
      quantity_per_dispense: '',
      amounts: {}
    }];
    renderSweetnessRows();
  }
  document.getElementById('setup-add-sweetener')?.addEventListener('click', addSetupSweetenerRow);
  sweetnessTbody?.addEventListener('change', event => {
    const row = event.target.closest('tr');
    if (!row) return;
    if (event.target.matches('[data-field="item_id"]')) {
      const selected = event.target.selectedOptions[0];
      let units = [];
      try {
        units = JSON.parse(selected?.dataset.units || '[]');
      } catch (_) {}
      const unitSelect = row.querySelector('[data-field="unit"]');
      unitSelect.replaceChildren(...(units.length ? units.map(unit => new Option(unit, unit)) : [new Option('Choose item first', '')]));
      row.querySelector('[data-measure-unit]').textContent = unitSelect.value || '';
    } else if (event.target.matches('[data-field="unit"]')) {
      row.querySelector('[data-measure-unit]').textContent = event.target.value;
    }
  });
  sweetnessTbody?.addEventListener('click', event => {
    const removeButton = event.target.closest('.remove-setup-sweetener');
    if (!removeButton) return;
    const index = [...sweetnessTbody.children].indexOf(removeButton.closest('tr'));
    sweetnessRows = collectSweetnessRows();
    sweetnessRows.splice(index, 1);
    renderSweetnessRows();
  });
  sweetnessToggle?.addEventListener('change', () => {
    sweetnessPanel.hidden = !sweetnessToggle.checked;
    if (sweetnessToggle.checked && !sweetnessRows.length) addSetupSweetenerRow();
  });
  renderSweetnessRows();

  function toggleQuickAddonFields() {
    document.getElementById('quick-addon-fields').style.display = document.getElementById('quick-stock-is-addon').checked ? 'grid' : 'none';
  }

  function quickStockNumber(value) {
    const number = Math.round((Number(value) || 0) * 1000) / 1000;
    return Number.isFinite(number) ? number : 0;
  }

  function quickStockQuantityText(value) {
    return quickStockNumber(value).toLocaleString(undefined, {
      maximumFractionDigits: 3
    });
  }

  function updateQuickStockLabels() {
    const unit = document.getElementById('quick-stock-unit').value.trim() || 'unit';
    const purchase = document.getElementById('quick-stock-purchase-unit').value.trim() || 'package';
    const plural = /(?:ch|sh|s|x|z)$/i.test(purchase) ? `${purchase}es` : `${purchase}s`;
    document.getElementById('quick-addon-unit').textContent = unit;
    document.getElementById('quick-stock-factor-unit').textContent = unit;
    document.getElementById('quick-stock-package-label').textContent = purchase;
    document.querySelectorAll('.quick-stock-purchase-plural').forEach(label => label.textContent = plural);
    updateQuickStockPreview();
  }

  function limitQuickDecimalInput(input) {
    const value = input.value;
    if (/[eE]/.test(value)) {
      const numericValue = Number(value);
      if (Number.isFinite(numericValue)) input.value = String(Math.round(numericValue * 1000) / 1000);
      return;
    }
    const decimalIndex = value.indexOf('.');
    if (decimalIndex < 0) return;
    const whole = value.slice(0, decimalIndex) || '0';
    const fraction = value.slice(decimalIndex + 1).replace(/\D/g, '');
    if (fraction.length > 3) input.value = `${whole}.${fraction.slice(0, 3)}`;
  }

  function normalizeQuickDecimalInput(input) {
    const value = Number(input.value);
    if (input.value !== '' && Number.isFinite(value)) input.value = String(Math.round(value * 1000) / 1000);
  }

  function updateQuickStockPreview() {
    const factor = quickStockNumber(document.getElementById('quick-stock-factor').value);
    const batches = [...document.querySelectorAll('#quick-opening-batches .quick-opening-batch')];
    const total = batches.reduce((sum, row) => sum + quickStockNumber(row.querySelector('.quick-batch-quantity').value) * factor, 0);
    const unit = document.getElementById('quick-stock-unit').value.trim() || 'stock units';
    document.getElementById('quick-stock-preview').textContent = `${quickStockQuantityText(total)} ${unit}`;
  }

  function updateQuickBatchButtons() {
    const rows = [...document.querySelectorAll('#quick-opening-batches .quick-opening-batch')];
    rows.forEach(row => row.querySelector('.quick-batch-remove').disabled = rows.length === 1);
  }

  function addQuickOpeningBatch() {
    const row = document.querySelector('#quick-opening-batches .quick-opening-batch').cloneNode(true);
    row.querySelector('.quick-batch-quantity').value = '0';
    row.querySelector('.quick-batch-expiry').value = '';
    row.querySelector('.quick-batch-remove').disabled = false;
    document.getElementById('quick-opening-batches').append(row);
    updateQuickBatchButtons();
    updateQuickStockPreview();
  }

  function removeQuickOpeningBatch(button) {
    if (document.querySelectorAll('#quick-opening-batches .quick-opening-batch').length > 1) button.closest('.quick-opening-batch').remove();
    updateQuickBatchButtons();
    updateQuickStockPreview();
  }

  function collectQuickOpeningBatches() {
    return [...document.querySelectorAll('#quick-opening-batches .quick-opening-batch')].map(row => ({
      purchase_quantity: quickStockNumber(row.querySelector('.quick-batch-quantity').value),
      expires_at: row.querySelector('.quick-batch-expiry').value
    }));
  }
  ['quick-stock-unit', 'quick-stock-purchase-unit', 'quick-stock-factor'].forEach(id => document.getElementById(id).addEventListener('input', updateQuickStockLabels));
  document.getElementById('quick-opening-batches').addEventListener('input', updateQuickStockPreview);
  document.getElementById('quick-opening-batches').addEventListener('change', updateQuickStockPreview);
  document.getElementById('quick-opening-batches').addEventListener('input', event => {
    if (event.target.matches('.quick-batch-quantity')) limitQuickDecimalInput(event.target);
    updateQuickStockPreview();
  });
  document.getElementById('quick-opening-batches').addEventListener('blur', event => {
    if (event.target.matches('.quick-batch-quantity')) normalizeQuickDecimalInput(event.target);
  }, true);
  ['quick-stock-factor', 'quick-stock-reorder', 'quick-addon-default-qty', 'quick-addon-quantity'].forEach(id => {
    const input = document.getElementById(id);
    input.addEventListener('input', () => limitQuickDecimalInput(input));
    input.addEventListener('blur', () => normalizeQuickDecimalInput(input));
  });

  function saveQuickStockItem() {
    const name = document.getElementById('quick-stock-name').value.trim(),
      unit = document.getElementById('quick-stock-unit').value.trim(),
      category = document.getElementById('quick-stock-category').value,
      purchaseUnit = document.getElementById('quick-stock-purchase-unit').value.trim() || unit,
      purchaseFactor = quickStockNumber(document.getElementById('quick-stock-factor').value),
      openingBatches = collectQuickOpeningBatches(),
      trackBatches = document.getElementById('quick-stock-track-batches').checked;
    const isAddon = document.getElementById('quick-stock-is-addon').checked,
      addonName = document.getElementById('quick-addon-name').value.trim();
    if (!name || !unit || !category) {
      showToast('Enter a stock item name, category, and stock unit.', 'warning');
      return;
    }
    if (!Number.isFinite(purchaseFactor) || purchaseFactor <= 0) {
      showToast('Enter a positive stock-unit conversion.', 'warning');
      return;
    }
    if (trackBatches && openingBatches.some(batch => batch.purchase_quantity > 0 && !batch.expires_at)) {
      showToast('Enter an expiration date for every starting batch with stock.', 'warning');
      return;
    }
    if (INVENTORY.some(item => item.name.trim().toLowerCase() === name.toLowerCase() && item.unit.trim().toLowerCase() === unit.toLowerCase())) {
      showToast('That stock item already exists. Select it in the recipe and restock it from Inventory.', 'warning');
      return;
    }
    if (isAddon && (!addonName || !document.getElementById('quick-addon-measure').value.trim() || Number(document.getElementById('quick-addon-default-qty').value) <= 0 || Number(document.getElementById('quick-addon-quantity').value) <= 0)) {
      showToast('Enter the add-on name, customer unit, default amount, and stock portion.', 'warning');
      return;
    }
    const button = document.getElementById('quick-stock-save');
    button.disabled = true;
    button.textContent = 'Saving…';
    const data = new FormData();
    data.append('name', name);
    data.append('category', category);
    data.append('unit', unit);
    data.append('purchase_unit', purchaseUnit);
    data.append('purchase_to_stock_factor', String(purchaseFactor));
    data.append('batch_tracking_enabled', trackBatches ? '1' : '0');
    data.append('opening_batches', JSON.stringify(openingBatches));
    data.append('reorder_level', document.getElementById('quick-stock-reorder').value || '0');
    data.append('cost_per_unit', document.getElementById('quick-stock-cost').value || '0');
    data.append('is_addon', isAddon ? '1' : '0');
    data.append('addon_name', addonName);
    data.append('addon_price', document.getElementById('quick-addon-price').value || '0');
    data.append('addon_quantity_per_unit', document.getElementById('quick-addon-quantity').value || '0');
    data.append('addon_measurement_unit', document.getElementById('quick-addon-measure').value.trim() || 'serving');
    data.append('addon_default_quantity', document.getElementById('quick-addon-default-qty').value || '1');
    data.append('addon_description', document.getElementById('quick-addon-description').value.trim());
    data.append('csrf_token', '<?= csrfToken() ?>');
    fetch('<?= e(APP_URL) ?>/api/save_inventory_item.php', {
      method: 'POST',
      body: data
    }).then(response => response.json()).then(result => {
      if (!result.success) throw new Error(result.error || 'Could not save the stock item.');
      INVENTORY.push({
        id: Number(result.item.id),
        name: result.item.name,
        unit: result.item.unit,
        category: result.item.category,
        purchase_unit: purchaseUnit,
        purchase_to_stock_factor: purchaseFactor,
        recipe_units: compatibleRecipeUnitsForItem({
          unit: result.item.unit,
          purchase_unit: purchaseUnit
        })
      });
      INVENTORY.sort((a, b) => a.name.localeCompare(b.name));
      refreshSweetenerInventoryChoices();
      recipeRows = collectRecipeRows();
      recipeRows.push({
        itemId: String(result.item.id),
        quantities: {}
      });
      renderRecipeRows();
      if (result.addon) {
        ADDONS.push(result.addon);
        ADDONS.sort((a, b) => a.name.localeCompare(b.name));
        addonSelection = [...document.querySelectorAll('#addon-choices input:checked')].map(input => Number(input.value));
        addonSelection.push(Number(result.addon.id));
        renderAddons();
      }
      ['quick-stock-name', 'quick-stock-unit', 'quick-stock-purchase-unit'].forEach(id => document.getElementById(id).value = '');
      document.getElementById('quick-stock-factor').value = '1';
      document.getElementById('quick-stock-track-batches').checked = false;
      const firstQuickBatch = document.querySelector('#quick-opening-batches .quick-opening-batch');
      firstQuickBatch.querySelector('.quick-batch-quantity').value = '0';
      firstQuickBatch.querySelector('.quick-batch-expiry').value = '';
      document.querySelectorAll('#quick-opening-batches .quick-opening-batch:not(:first-child)').forEach(row => row.remove());
      updateQuickBatchButtons();
      ['quick-stock-reorder', 'quick-stock-cost', 'quick-addon-price'].forEach(id => document.getElementById(id).value = '0');
      document.getElementById('quick-stock-is-addon').checked = false;
      document.getElementById('quick-addon-name').value = '';
      document.getElementById('quick-addon-measure').value = '';
      document.getElementById('quick-addon-default-qty').value = '1';
      document.getElementById('quick-addon-description').value = '';
      document.getElementById('quick-addon-quantity').value = '0.010';
      updateQuickStockLabels();
      toggleQuickAddonFields();
      showToast(`${name} added. Enter its amount per serving in the recipe.`, 'success');
    }).catch(error => showToast(error.message || 'Could not save the stock item.', 'error')).finally(() => {
      button.disabled = false;
      button.textContent = 'Save stock item';
    });
  }
  document.getElementById('f-image').addEventListener('change', function() {
    const file = this.files?.[0],
      wrap = document.getElementById('new-image-wrap');
    if (!file) {
      wrap.hidden = true;
      return;
    }
    document.getElementById('new-image-preview').src = URL.createObjectURL(file);
    wrap.hidden = false;
  });
  renderRecipeRows();
  updateQuickBatchButtons();
  updateQuickStockLabels();
  renderAddons();
</script>
<?php layoutFooter(); ?>