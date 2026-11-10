# Kapehan POS Inventory Operations

This guide covers the inventory workflows currently available in Kapehan POS. Admin pages are under **Admin → Inventory**, **Waste & Spoilage**, and **Stock Report**.

## Database setup

The inventory upgrades use additive migrations. From the project folder, apply pending migrations with:

```powershell
php database/migrate.php apply
```

The batch migration preserves every existing on-hand balance as a `LEGACY-<item id>` batch without an assumed expiration date. Existing order, recipe, and movement history remains in place. A migration status check is available with `php database/migrate.php status`.

## Item units and conversions

Each inventory item has a **stock unit**, which is the unit used for its stored balance, recipe deductions, and inventory movements. When adding an item, enter how many **purchase units** you have in each starting batch and how many stock units are in one purchase unit. The system converts each row, groups rows with the same expiration date, and creates a separate opening batch per date. For example, a stock unit of `g`, purchase unit of `bag`, factor of `1,000`, and two rows of one bag each create `1,000 g` per expiration date. Add an expiration date for each positive row when tracking expiration.

Product recipes and add-on recipes can use compatible units. The system converts between grams and kilograms, milliliters and liters, and compatible piece labels. It uses the item’s configured purchase conversion for custom package units. It rejects incompatible units. Stock units are locked once stock, recipes, add-ons, batches, or movement history exist; this prevents changing the meaning of historical quantities.

## Recipes and add-ons

In **Product Recipes**, select the product and size, enter ingredient amounts, and select the unit for each recipe quantity. For size overrides, a blank amount inherits the default recipe; a value of zero excludes that ingredient for that size.

Add-ons remain configured per product. An add-on recipe quantity also has a unit. The customer’s selected add-on quantity is multiplied by the configured recipe usage and converted into each stock item’s unit. Existing order add-on snapshots preserve the units and quantities used for an order.

## Batch tracking and FEFO

Enable **Track batch expiration** on an item when stock of that item needs expiration dates. A tracked item’s opening stock needs an expiration date when the starting quantity is above zero. Later stock-ins also require an expiration date for tracked items. Items such as paper or cleaning supplies can remain untracked and use batches without expiration dates.

Adding an item can create multiple opening batches. Rows with the same expiration date are grouped and their quantities combined; rows with different dates stay in separate batches. Each later stock-in also creates a separate batch. Order acceptance consumes batches using **First Expired, First Out (FEFO)**: the nearest unexpired date is consumed first. Expired batches are unavailable to new reservations and orders. A batch with no expiration date is eligible after dated, unexpired batches. Inventory item on-hand quantity remains the physical total, while available stock excludes expired quantities and active pre-order reservations. Item details show remaining quantity grouped by expiration date.

The Inventory page shows a count for batches expiring within 7 days and an alert list for batches expiring in that period or already expired. An alert remains while the batch has stock, including after its expiration date, until the remaining quantity reaches zero.

## Order stock lifecycle

- Adding an item to a cart does not change stock.
- Submitting a student or faculty pre-order reserves the required stock but does not deduct it from on-hand quantities.
- The cashier uses **Accept & Deduct Stock** after payment is verified. This deducts the recipe and selected add-ons once and records the batch allocation.
- The cashier then starts preparation. Repeating acceptance does not deduct the same order twice.
- A pending order cancelled before acceptance releases its reservation.
- An accepted order cancelled before preparation can receive a separate stock reversal.
- Cancellation after preparation begins does not automatically return ingredients.
- Recording a refund never changes inventory.
- A paid walk-in order deducts its recipe stock in the same order/payment transaction because it enters preparation immediately.

Use the Inventory page’s stock adjustment form for opening stock and manual stock-ins. Stock-in creates a batch; enter an expiration date when batch tracking is enabled for the item.

## Waste and spoilage

Use **Waste & Spoilage** to record expired, damaged, spilled, preparation-error, spoiled, quality-issue, or other losses. Enter a quantity in the inventory item’s stock unit. You can select a particular batch or let the system use FEFO allocation. For an expired loss, the system can allocate from an expired batch. It will not take quantities reserved for active orders.

Saving a waste record deducts inventory, records the batch allocation, and writes a movement log in one transaction. Waste records are not deletable from the admin page. The estimated loss uses the recorded cost per stock unit; actual disposal or recovery value may differ.

## Stock report

Use **Stock Report** from the Inventory page for the current stock snapshot. It supports printing and export. The report shows on-hand and available quantities, reorder levels, and estimated stock value; cost values depend on the item costs entered by an administrator.

## Suggested validation workflow

1. Create an inventory item with stock unit `L`, purchase unit `L`, and enable batch tracking.
2. Add a product recipe using `150 ml` of that item. Confirm the recipe editor accepts the unit and the stock estimate reflects `0.150 L` per serving.
3. Record stock-in for `10 L` with an expiration date; confirm on-hand stock and the batch quantity increase by `10 L`.
4. Record a product order and accept it. Confirm the nearest-expiring eligible batch decreases by `0.150 L`, on-hand stock decreases once, and the movement shows before/after balance and order reference.
5. Record waste against a batch. Confirm the waste record, batch allocation, item balance, and movement all show the same quantity.
6. Open the Stock Report and confirm its quantities and estimated value match the inventory page.

Use a test database or roll back test transactions for operational validation. Do not create fake stock transactions in the café’s live inventory merely to test the screens.
