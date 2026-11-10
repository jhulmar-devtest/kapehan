<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';
requireRole(ROLE_ADMIN);
$db = Database::getInstance();
$sizeLabels = inventorySizeLabels($db);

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
  'SELECT p.id, p.name, p.has_sizes, c.name AS category_name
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
    foreach ($inventoryItems as $candidate) if ((int) $candidate['id'] === $itemId) { $itemConfig = $candidate; break; }
    if (!$itemConfig || !in_array($recipeUnit, inventoryCompatibleRecipeUnits($itemConfig), true)) {
      $invalidQuantity = true;
      break;
    }
    try { inventoryQuantityInStockUnit($db, $itemId, $amount, $recipeUnit); }
    catch (RuntimeException $e) { $invalidQuantity = true; break; }
    $recipeRows[] = [$itemId, $amount, $recipeUnit];
  }

  if ($invalidQuantity) {
    flash('global', 'Recipe quantities must be zero or a positive amount with up to three decimal places.', 'error');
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

layoutHeader('Recipes');
?>
<style>
  .recipe-help { display:flex; align-items:flex-start; gap:11px; margin-bottom:16px; padding:13px 16px; border:1px solid var(--border-color); border-left:3px solid var(--primary-color); border-radius:var(--radius-md); background:var(--surface-raised); color:var(--text-secondary); font-size:.8rem; line-height:1.55; }
  .recipe-help > i { flex:0 0 auto; margin-top:2px; color:var(--primary-color); }
  .recipe-hero { position:relative; z-index:2; margin-bottom:18px; border:1px solid var(--border-color); border-radius:var(--radius-lg); overflow:visible; background:var(--surface-color); box-shadow:var(--shadow-xs); }
  .recipe-hero-top { display:flex; align-items:center; gap:12px; padding:16px 20px 13px; }
  .recipe-hero-icon { display:grid; place-items:center; flex:0 0 36px; width:36px; height:36px; border-radius:11px; background:var(--primary-subtle); color:var(--primary-color); font-size:15px; }
  .recipe-hero h2 { margin:0; font-size:1rem; }
  .recipe-hero p { margin:4px 0 0; color:var(--text-muted); font-size:.78rem; }

  .recipe-selectors {
    display: grid;
    grid-template-columns: minmax(280px,1.2fr) minmax(200px,.8fr);
    gap: 16px;
    align-items: start;
    padding: 0 20px 18px;
  }
  .recipe-selectors:not(.has-size-selector) { grid-template-columns:minmax(280px,.7fr); }
  .recipe-product-search { min-width:0; position:relative; }
  .recipe-product-search:focus-within { z-index:25; }
  .recipe-product-search .form-hint { display:block; margin-top:6px; }
  .recipe-product-search .form-control:focus { border-color:var(--primary-color); box-shadow:0 0 0 3px color-mix(in srgb,var(--primary-color) 14%,transparent); }
  .recipe-product-results { position:absolute; z-index:20; top:calc(100% - 18px); left:0; right:0; max-height:300px; overflow-y:auto; padding:5px; border:1px solid var(--border-color); border-radius:var(--radius-md); background:var(--surface-color); box-shadow:var(--shadow-md); }
  .recipe-product-results[hidden] { display:none; }
  .recipe-product-result { display:flex; align-items:flex-start; flex-direction:column; width:100%; gap:2px; padding:9px 10px; border:0; border-radius:var(--radius-sm); background:transparent; color:var(--text-primary); text-align:left; cursor:pointer; }
  .recipe-product-result:hover,.recipe-product-result:focus-visible,.recipe-product-result[aria-selected="true"] { outline:none; background:var(--surface-raised); }
  .recipe-product-result strong { font-size:.82rem; font-weight:600; }
  .recipe-product-result small { color:var(--text-muted); font-size:.72rem; }
  .recipe-product-no-results { padding:10px; color:var(--text-muted); font-size:.78rem; }

  .recipe-editor-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; width:100%; }
  .recipe-editor-name { display:flex; align-items:center; gap:9px; min-width:0; }
  .recipe-editor-name i { color:var(--primary-color); }
  .recipe-count { display:inline-flex; align-items:center; gap:6px; flex:0 0 auto; padding:6px 10px; border-radius:999px; background:var(--primary-subtle); color:var(--primary-color); font-size:11px; font-weight:700; }
  .recipe-toolbar { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
  .recipe-search { max-width:300px; position:relative; flex:1; }
  .recipe-search i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--text-muted); pointer-events:none; }
  .recipe-search input { padding-left:35px; }
  .recipe-table-wrap { border:1px solid var(--border-color); border-radius:var(--radius-md); }
  .recipe-table-wrap .data-table { margin:0; }
  .recipe-table-wrap .data-table th { white-space:nowrap; }
  .recipe-table-wrap .data-table tr[hidden] { display:none !important; }
  .recipe-stock-value { font-variant-numeric:tabular-nums; white-space:nowrap; }
  .recipe-unit { color:var(--text-muted); font-size:11px; }
  .recipe-qty { font-variant-numeric:tabular-nums; }
  .recipe-quantity-input-wrap { position:relative; min-width:120px; }
  .recipe-quantity-input-wrap .recipe-qty { width:100%; }
  .recipe-inherited-amount { position:absolute; left:12px; right:28px; top:50%; overflow:hidden; color:var(--text-secondary); font-size:.76rem; line-height:1.2; text-overflow:ellipsis; white-space:nowrap; transform:translateY(-50%); pointer-events:none; }
  .recipe-inherited-amount[hidden] { display:none; }
  .recipe-row-count { color:var(--text-muted); font-size:.76rem; white-space:nowrap; }
  .recipe-empty-filter { display:none; padding:20px; text-align:center; color:var(--text-muted); }
  .recipe-editor-note { display:flex; align-items:flex-start; gap:9px; margin-bottom:16px; padding:11px 13px; border:1px solid var(--border-color); border-radius:var(--radius-sm); background:var(--surface-raised); color:var(--text-secondary); font-size:.78rem; line-height:1.5; }
  .recipe-editor-note i { margin-top:2px; color:var(--primary-color); }
  .recipe-save-row { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:16px; padding-top:14px; border-top:1px solid var(--border-color); }
  .recipe-amount-controls { display:grid; grid-template-columns:minmax(120px,1fr) minmax(82px,.65fr); gap:8px; max-width:340px; }
  .recipe-amount-controls > .form-control { min-width:0; }

  .recipe-table-wrap {
    overflow-x: auto;
  }

  .recipe-qty { width:100%; min-width:120px; }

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
    .recipe-selectors { grid-template-columns:minmax(0,1.2fr) minmax(190px,.8fr); }
  }
  @media (max-width: 640px) {
    .recipe-selectors { grid-template-columns:1fr; }
    .recipe-selectors:not(.has-size-selector) { grid-template-columns:1fr; }
    .recipe-product-search { grid-column:auto; }
    .recipe-qty { min-width:110px; }
    .recipe-amount-controls { grid-template-columns:minmax(110px,1fr) minmax(76px,.65fr); }
    .recipe-hero-top { padding:16px; }
    .recipe-selectors { padding:0 16px 16px; }
    .recipe-toolbar,.recipe-save-row { align-items:stretch; flex-direction:column; }
    .recipe-search { max-width:none; }
    .recipe-save-row .btn { width:100%; }
    .recipe-editor-head { flex-direction:column; }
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
    <div><h2 id="recipe-setup-heading"><?= !empty($selectedProduct['has_sizes']) ? 'Select a product and size' : 'Select a product' ?></h2><p>Then review or edit the stock used for one serving.</p></div>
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
        <div><div class="card-title recipe-editor-name"><i class="fa-solid fa-flask"></i> <?= e($selectedProduct['name']) ?> <span aria-hidden="true">·</span> <?= $selectedSize !== '' ? e($selectedSize) . ' recipe' : 'Default recipe' ?></div><div class="text-muted" style="font-size:12px;margin-top:5px"><?= e($selectedProduct['category_name']) ?><?= !empty($selectedProduct['has_sizes']) ? ' · size-aware product' : ' · one recipe for all servings' ?></div></div>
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
            matches.push({ option, rank });
          }
        });
        matches.sort((a, b) => a.rank - b.rank || (a.option.dataset.name || '').localeCompare(b.option.dataset.name || ''));
        productCount.textContent = rawQuery
          ? `${matches.length} match${matches.length === 1 ? '' : 'es'} for “${rawQuery}”`
          : `Showing all ${productOptions.length} available product${productOptions.length === 1 ? '' : 's'}`;
        productResults.hidden = false;
        productSearch.setAttribute('aria-expanded', 'true');
        if (!matches.length) {
          const empty = document.createElement('div');
          empty.className = 'recipe-product-no-results';
          empty.textContent = `No products found for “${rawQuery}”.`;
          productResults.append(empty);
          return;
        }
        matches.forEach(({ option }) => {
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
      empty.textContent = query
        ? 'No stock items match your search.'
        : (showAllItems ? 'No stock items are available.' : 'No ingredients are configured for this recipe yet. Show all stock items to add ingredients.');
      empty.style.display = visible ? 'none' : 'block';
      toggleUnused.textContent = showAllItems ? 'Show recipe ingredients only' : 'Show all stock items';
      toggleUnused.setAttribute('aria-pressed', showAllItems ? 'true' : 'false');
      const usedCount = rows.filter(row => row.dataset.recipeUsed === '1').length;
      rowCount.textContent = showAllItems ? `${visible} stock item${visible === 1 ? '' : 's'} shown · ${usedCount} used` : `${visible} ingredient${visible === 1 ? '' : 's'} used`;
    }
    input.addEventListener('input', filterRecipeRows);
    toggleUnused.addEventListener('click', () => { showAllItems = !showAllItems; filterRecipeRows(); });
    rows.forEach(row => {
      const quantity = row.querySelector('.recipe-qty');
      const inheritedAmount = row.querySelector('.recipe-inherited-amount');
      if (quantity && inheritedAmount) quantity.addEventListener('input', () => { inheritedAmount.hidden = quantity.value.trim() !== ''; });
    });
    filterRecipeRows();
  })();
</script>

<?php layoutFooter(); ?>
