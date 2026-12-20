# Products and variants

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Category API](CATEGORIES.md#product-integration-contract) · [Standards](../../STANDARDS.md)

**Discussion · 20 December 2026**

Branch `0004-feature/products-and-variants` starts from `development` at `9e4b204`. This branch records decisions for products, variants and a small brands module. No product or brand code, migration or permission grants have been added.

## Confirmed requirements

- Every product has a unique name across the catalog, a slug, an active flag, a selling price and an optional cost. Include `description` and `short_description`. Duplicate product names are forbidden even across brands or categories.
- Add a Brands module with `name` and `is_active`. A product can have one brand or no brand. Use nullable `brand_id` in storage and `brandId` on the API.
- A simple product has one internal default variant. Dynamic products support configurable option names and values, such as color, size or material. Cart items, stock and order lines identify the sellable variant by `variant_id`.
- If a cost is supplied, selling price must be strictly greater than cost. A missing cost is distinct from zero. Validate the final values after an edit to either field.
- Support multiple product photos with exactly one primary image, plus an optional video. Allow a variant to have its own image. Selecting the variant changes the displayed image. File types and size limits still need confirmation.
- Allow staff to create a product without tracking inventory. For tracked stock, block purchases beyond availability, keep sold-out items visible as **Out of stock** and support `low_stock_threshold`.
- Allow deletion of products with no order history. Warn before deleting stocked items. A product or variant referenced by an order can be disabled and must remain available for order history. An order link takes precedence over a stock warning.
- Defer discounts, sale-price fields and promotional scheduling.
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

## Decisions to discuss

The following are recommendations for review. The confirmed requirements above take precedence.

### Inventory and availability

Use a product-level `trackInventory` switch for the first release. Keep quantity and the low-stock threshold per variant. Treat activation, tracking and availability as separate states. An inactive item cannot be bought, even when tracking is off.

| Active variant | Proposed behavior |
| --- | --- |
| Tracking off | Keep quantity and threshold null. Do not check, reserve or decrement units. Suppress low-stock alerts. |
| Tracking on, available quantity above threshold | Allow a purchase up to the available quantity. |
| Tracking on, available quantity from 1 through the threshold | Keep selling the available units and flag low stock for staff. |
| Tracking on, zero available | Show Out of stock and block purchase. |
| One sold-out variant and another available | Disable only the sold-out selection. The product remains purchasable. |

- **Switching modes** — Should staff be able to change tracking after creation? Require opening counts for each sellable variant when enabling. Block disabling while stock or reservations remain, with an explicit reconciliation step. Retain historical movements.
- **Checkout timing** — During the orders phase, reserve tracked units when creating a pending order. A cart alone should not hold stock. Commit a reservation once on successful payment and release it once on cancellation or expiry. Test the last unit with two buyers. Decide hold duration and cash-on-delivery timing in that phase.

### Variant identity and pricing

A shirt has colors Black and White, and sizes M and L. Staff offer Black M, Black L and White M. White L was never offered. A temporarily sold-out Black M still exists and must keep its identity.

| Choice | Quantity | Price | Cost | Example outcome |
| --- | --- | --- | --- | --- |
| Black M | 0 | 300 | 200 | Show as sold out |
| Black L | 4 | 320 | 230 | Allow up to four units |
| White M | 2 | 300 | 200 | Allow up to two units |
| White L | — | — | — | Omit this combination |

1. **Option changes** — Generate possible combinations and let staff exclude some. Match unchanged combinations by stable option-value IDs. Preserve each variant ID, SKU, quantity, image and price when options are edited. Adding XL must not recreate M or L. An ordered variant that is removed from sale must retain its identity.
2. **Defaults and overrides** — Should each variant inherit product price and cost independently, with optional overrides? Validate the effective values on every change, including changes to inherited defaults. For example, if Black L has an override price of 320 and inherits cost, a new default cost of 320 is invalid for that variant. Reject the whole edit and identify affected combinations. Use exact monetary amounts, agree the store currency and keep cost out of storefront responses.
3. **Identifiers** — Propose a unique SKU per variant, generated when omitted. Allow an optional unique barcode stored as text to preserve leading zeros.
4. **Images** — Allow several variants to reference the same product gallery photo, for example Black M and Black L. Fall back to the primary image if a variant has no photo. Decide whether deleting a referenced photo requires replacement or resets references to the primary image.

### Brands and other defaults

| Topic | Recommendation for review |
| --- | --- |
| Brand lifecycle | Require unique brand names. Block disabling a brand with any active products. Block deletion while any product still references it. Allow staff to clear optional brand links first. |
| Name and URL | Trim names, compare without case differences and reject duplicates. Generate a unique Arabic-compatible slug on creation and keep it stable on rename. |
| Photos | One to eight PNG, JPG, JPEG or WebP images, up to 5 MiB each. Let staff choose the primary image. Promote another when the primary is removed. Protect the last required image. |
| Video | One optional uploaded MP4 up to 50 MiB. |
| Directory | Show primary image, name, brand, classification, price or range, stock state and status. Search by name, SKU or barcode. Filter by category, subcategory, brand, activity and availability. |
| Stock warning | Require explicit confirmation before deleting a product that has stock and no orders. Decide how staff account for the remaining quantity. |

## Checks for the implementation phase

- [ ] Verify unique product names, optional brand links, valid category paths and direct-root dependency counts.
- [ ] Create a simple product with exactly one internal variant. Verify unique dynamic combinations and stable IDs when options change.
- [ ] Reject equality and below-cost prices. Exercise omitted cost, zero cost and updates to inherited values if inheritance is accepted.
- [ ] Check primary-image replacement, variant selection, shared photos, upload limits, invalid content and failed-write cleanup.
- [ ] Distinguish untracked stock from zero. Verify low-stock boundaries, mixed availability, full sellout, restocking and concurrent last-unit purchases.
- [ ] Preserve purchased products and variants. Test the stock warning separately from the order-history block.
- [ ] Keep cost out of public resources. Snapshot the purchased variant, price and quantity when orders are implemented.
