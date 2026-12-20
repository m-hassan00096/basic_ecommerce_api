# Products and variants

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Category API](CATEGORIES.md#product-integration-contract) · [Standards](../../STANDARDS.md)

**Discussion · 20 December 2026**

Branch `0004-feature/products-and-variants` starts from `development` at `9e4b204`. This draft records requirements and decisions still to make. No product API or migration has shipped.

## Confirmed requirements

- A product has a name, a slug, an active flag, a selling price and an optional cost.
- If a cost is supplied, selling price must be strictly greater than cost. A missing cost is distinct from zero. Validate the final values after an edit to either field.
- Support multiple product photos with exactly one primary image. Allow an optional product video. Set limits on file types and size for both.
- Classification is optional. The product can be unclassified, assigned directly to one root, or assigned to a child of one root. A root can be selected even when it has children.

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

The following defaults are recommendations for the first release. They have not been approved.

| Topic | Proposed starting point | Decision needed |
| --- | --- | --- |
| Product types | Offer a simple product and a product with options. A simple product has one internal sellable variant. | Are custom options such as material needed as well as color and size? |
| Combinations | Generate suggested combinations and let staff keep only those sold. | Should staff also be able to create combinations manually? |
| SKU and barcode | One unique SKU per sellable variant, generated when omitted. An optional barcode must be unique when supplied. | Do staff already use their own SKU or barcode system? |
| Price and cost | Default to product price and optional cost. Allow each variant to override them. Use exact monetary values and validate the effective pair, including when a default changes. Never expose costs on the storefront. | Do prices and costs vary by variant? What currency is used? |
| Discounts | Start with a regular price. If a sale price is offered, apply the same cost floor to it. | Are timed promotions needed now? How should later coupons interact with the cost rule? |
| Stock | Keep quantities per sellable variant. Show unavailable options as sold out and prevent checkout above available stock. | Is stock tracked for every item? Are backorders needed? |
| Content and discovery | Optional description, stable Arabic-compatible slug, unique URL even for repeated names. | Are brand, weight or shipping dimensions needed at launch? Should unclassified active products appear in search? |
| Photos | One to eight photos, each up to 5 MiB, PNG, JPG, JPEG or WebP. Select the first as primary by default. Let staff change it. Promote another on deletion and protect the last required image. | Is an image required on an inactive draft? Can a color or variant reference its own gallery image? |
| Video | One optional uploaded MP4 up to 50 MiB. | Is upload enough, or should an external video link also be accepted? |
| Management | List primary image, name, classification, price or price range, stock and status. Search by name, SKU or barcode. Filter by category, subcategory, activity and availability. | Which columns and filters belong in the first dashboard? |
| Lifecycle | Keep purchased products and variants for historical orders. Allow deactivation. Consider deletion only for unused items. | Should unpurchased products be removed permanently or archived? |

### Example to settle variant behavior

A shirt comes in black and white, in M and L. Only black M, black L and white M are sold. The parent price is 300 and cost is 200. Black L sells for 320 with a cost of 230. Staff should be able to leave white L out. A buyer should see which combinations can be purchased and the exact price for each. Decide whether a variant with zero stock stays visible. If the default cost changes to 300, reject the change while any inheriting variant sells for 300.

## Checks for the implementation phase

- [ ] Verify the strict price rule on create, edit and inherited values. Check missing and zero cost separately.
- [ ] Test all category states, clearing an existing selection, direct-root counts, moves and conflicts between assignment and deactivation.
- [ ] Test one primary image, replacement, upload limits, invalid content and cleanup after a failed write.
- [ ] Verify unique combinations, stock rules and safe concurrent purchases after variant requirements are approved.
- [ ] Protect supplier costs from public responses and preserve the purchased variant, price and quantity on future order lines.
