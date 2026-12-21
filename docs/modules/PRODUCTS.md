# Products and variants

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Category API](CATEGORIES.md#product-integration-contract) · [Standards](../../STANDARDS.md)

**Discussion · 21 December 2026**

Branch `0004-feature/products-and-variants` starts from `development` at `9e4b204`. This branch records decisions for products, variants and a small brands module. Finish the outstanding decisions, review a dashboard UI concept, then plan implementation. No product or brand code, migrations or permission grants have been added.

## Confirmed requirements

- Every product has a unique name across the catalog, a slug, an active flag, a selling price and an optional cost. Include `description` and `short_description`. Duplicate product names are forbidden even across brands or categories.
- Add a Brands module with `name` and `is_active`. A product can have one brand or no brand. Use nullable `brand_id` in storage and `brandId` on the API.
- A simple product has one internal default variant. Dynamic products support configurable option names and values, such as color, size or material. Cart items, stock and order lines identify the sellable variant by `variant_id`.
- If a cost is supplied, selling price must be strictly greater than cost. A missing cost is distinct from zero. Validate the final values after an edit to either field.
- Support multiple product photos with exactly one primary image, plus an optional video. Variants may share photos from the product gallery. Selecting a variant displays its assigned photo, with the primary as the fallback. File types and size limits still need confirmation.
- Allow staff to create a product without tracking inventory. For tracked stock, block purchases beyond availability, keep sold-out items visible as **Out of stock** and support `low_stock_threshold`.
- Allow deletion of products with no order history. Warn before deleting stocked items. A product or variant referenced by an order can be disabled and must remain available for order history. An order link takes precedence over a stock warning.
- Defer discounts, sale-price fields, promotional scheduling and switching a tracked product to untracked.
- Classification is optional. The product can be unclassified, assigned directly to one root, or assigned to a child of one root. A root can be selected even when it has children.

### Price examples

| Cost | Selling price | Result under the cost rule |
| --- | --- | --- |
| Omitted | 100 | Valid |
| 80 | 100 | Valid |
| 100 | 100 | Reject equality |
| 110 | 100 | Reject a price below cost |

## Category selection

The product form selects a root first when a classification is wanted. Clear the child when the selected root changes. The field names below are proposed for the API.

| `categoryId` | `subcategoryId` | Expected result |
| --- | --- | --- |
| null | null | Unclassified product |
| 2 | null | Directly under root 2 |
| 2 | 8 | Accept if 8 is a child of 2 |
| null | 8 | Reject missing root |
| 2 | 9 | Reject if 9 belongs to another root |

**Storage proposal** — Use one nullable `products.assigned_category_id` referencing `categories.id`. Store null, the selected root ID, or the selected child ID. Derive the two response fields from the referenced row and its parent. This prevents inconsistent pairs when moving a child. The model remains open for review.

Preserve the active-product protection approved for categories. If a shirt belongs directly to Clothing and a second shirt belongs to Clothing → Shirts, both count toward Clothing. Only the second counts toward Shirts. A third unclassified shirt blocks neither. Any assigned product blocks hard deletion. Only active products block deactivation.

**Integration work** — The merged [category guard](../../app/Services/Categories/CategoryUsage.php) currently requires a pair and reads `products.subcategory_id`. Update both the locking and counting logic, the [temporary test fixture](../../tests/Feature/CategoryProductsTest.php) and the product migration together. Preserve the lock order and recheck activation on assignment, reclassification and reactivation. Require active categories only for selected paths on active products.

## Confirmed operating rules

### Inventory and availability

Choose `trackInventory` for the product at creation. Keep quantity and the low-stock threshold per variant. Both the product and the selected variant must be active for a purchase.

| Situation | Behavior |
| --- | --- |
| Tracking off | Quantity and threshold are null. Skip reservations, decrements and low-stock alerts. |
| Available quantity above threshold | Allow purchases up to the available quantity. |
| Available quantity from 1 through the threshold | Allow purchases up to the available quantity and flag low stock for staff. |
| Zero available | Keep the variant visible as **Out of stock** and block purchase. |
| Some active variants sold out | Keep the product available as long as another active variant is available. |

- When enabling tracking, collect opening counts for each sellable variant. Switching from tracked to untracked is deferred.
- Record opening balances, receipts, sales, returns, damage and adjustments per variant. Save the signed change, previous and resulting quantities, actor, timestamp, reason and relevant source reference. Commit the movement and balance change together.
- For the orders phase, a cart alone holds no stock. Reserve tracked units when creating a pending order. Consume a reservation once on successful payment and release it once on cancellation or expiry. Set the hold duration and cash-on-delivery timing during that phase.

### Variant identity and pricing

Use separate APIs to manage variants. Match unchanged combinations by stable option-value IDs. Adding XL preserves existing M and L IDs, SKUs, stock, images and pricing. Keep purchased variants available for order history when they leave the assortment.

A shirt comes in Black and White, in M and L. The store offers only three combinations.

| Choice | Quantity | Price | Cost | Outcome |
| --- | --- | --- | --- | --- |
| Black M | 0 | 300 | 200 | Show as sold out |
| Black L | 4 | 320 | 230 | Allow up to four units |
| White M | 2 | 300 | 200 | Allow up to two units |
| White L | — | — | — | Omit this combination |

Product price and optional cost supply independent defaults. A variant may override either one. Staff can select which variants inherit a new product price. A price selection leaves cost settings unchanged. Validate all resulting effective prices against their costs before saving any changes. Report every invalid combination and reject the entire edit. For example, a default cost of 320 would invalidate Black L if it inherited that cost at its current price of 320. Keep cost out of storefront responses.

### Brands and shared photos

- Plan the Brands module before product implementation. Require a unique brand name. Block deactivation while active products reference it and block deletion while any products reference it. Staff may clear optional links first.
- Each product owns one gallery with exactly one primary photo. Give a variant at most one optional photo reference from that gallery. Multiple variants can reference the same photo. An upload from a variant joins that product's gallery once. Videos stay at product level.
- A variant with no explicit image follows the current primary by default. Changing the primary preserves explicit photo assignments. Changing the assignment of one variant must leave the shared file intact for others.

## Decisions to discuss

These proposals need review before the UI concept. The confirmed operating rules above remain in effect.

### Reusable options

[Salla's product options guide](https://help.salla.sa/article/إدارة-خيارات-المنتج/fz6e4g9ohl7rnv4g561vexl6) describes options created on a product, predefined options and templates. Text, color and image displays are available. [Shopify's variant guide](https://help.shopify.com/en/manual/products/variants/add-variants) covers custom options and shared entries through category metafields. [Shopify's image guide](https://help.shopify.com/en/manual/products/product-media/add-images-variants) shows how to assign one image to several variants.

**Proposal** — Maintain a reusable directory of options and values. Allow staff to add entries from the product form. Let each product select a subset, preview combinations and exclude unsupported ones. Adding a value to the directory creates no variants automatically. Show the impact of renaming a shared value and prevent deletion while in use. A color swatch may be shared. Each product owns its actual photographs.

### Photo selection and deletion

**Proposal** — Let each product nominate one visual option, typically Color, and link a gallery photo to each of its values for that product only. This lets the shopper select a color before a size. Keep the full gallery visible and change only the featured preview.

| Shopper selection | Preview |
| --- | --- |
| No color or size selected | Current product primary |
| Black selected, size pending | This product's Black photo, otherwise the primary |
| Black M with its own override | Black M's assigned photo |
| Black L without an override | This product's Black photo, otherwise the primary |
| Change to another color | Recalculate from the current selection and clear any stale preview |

If approved, the option photo becomes an intermediate fallback between a variant override and the primary. A new Black XL follows the Black photo automatically. Deleting a variant leaves its gallery files intact. When deleting a photo, show every affected option value and variant. Require explicit reassignment or confirmation to clear those links and use the fallback. Require a replacement primary in the same operation and protect the last photo.

### Applying a new price

**Proposal** — Show the effect before saving. Preselect current inheritors. Keep manual prices unless staff explicitly restore inheritance. Excluding a current inheritor freezes its previous effective price as an override until inheritance is restored.

| Variant | Before changing 500 to 550 | Staff choice | Result | If the default later becomes 580 |
| --- | --- | --- | --- | --- |
| M | Inherits 500 | Keep inheritance | 550 | 580 |
| L | Inherits 500 | Exclude | Fixed at 500 | 500 |
| XL | Fixed at 600 | Leave unchanged | Fixed at 600 | 600 |

A fixed price remains fixed even when it happens to equal the default. Validate frozen prices against any simultaneous cost change.

### Brands and other defaults

The brand rules are confirmed above. The following defaults are proposals.

| Topic | Recommendation for review |
| --- | --- |
| Identifiers | Require a unique SKU per variant, generated when omitted. Allow an optional unique barcode stored as text to preserve leading zeros. |
| Currency and stock | Start with EGP, exact decimal amounts and one stock location. |
| Name and URL | Trim names, compare without case differences and reject duplicates. Generate a unique Arabic-compatible slug on creation and keep it stable on rename. |
| Photos | PNG, JPG, JPEG or WebP up to 5 MiB each. The original limit of eight photos would exclude a product with ten distinct color photos. Consider up to 20 distinct photos per product, counting a shared photo once. |
| Video | One optional uploaded MP4 up to 50 MiB. |
| Directory | Show primary image, name, brand, classification, price or range, stock state and status. Search by name, SKU or barcode. Filter by category, subcategory, brand, activity and availability. |
| Stock warning | For an item with no orders, show the stock warning and require a recorded adjustment to clear remaining stock before removal. Resolve outstanding reservations first. Retain movement history through archival when movements exist. Reserve permanent deletion for items with no history. |

## Checks for the implementation phase

- [ ] Verify unique product and brand names, brand lifecycle, optional brand links, valid category paths and direct-root dependency counts.
- [ ] Create a simple product with exactly one internal variant. Verify unique dynamic combinations, omitted choices and stable IDs when options change.
- [ ] Reject equality and below-cost prices. Test omitted cost, zero cost, independent overrides, selective price changes, restored inheritance and atomic rejection.
- [ ] Test shared photo references, cross-product rejection, partial selections, primary replacement, reassignment, last-photo protection, upload limits, invalid content and failed-write cleanup.
- [ ] Distinguish untracked stock from zero. Verify opening counts, low-stock boundaries, mixed availability, full sellout, restocking and concurrent last-unit purchases.
- [ ] Preserve purchased products and variants. Verify the balance and movement log stay consistent after failures and removal attempts.
- [ ] Keep cost out of public resources. Snapshot the purchased variant, price and quantity when orders are implemented.
