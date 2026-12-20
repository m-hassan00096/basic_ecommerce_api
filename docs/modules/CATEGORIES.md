# Categories and subcategories

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Backend standards](../../STANDARDS.md)

**Discussion draft · 20 December 2026**

Branch `0003-feature/categories` starts at the merge of [client PR #3](https://github.com/m-hassan00096/basic_ecommerce_api/pull/3) into `development`. This document records scope and open questions. It introduces no migrations, application code or permission grants.

## Confirmed requirements

- The dashboard manages root categories and subcategories. Each has a name, description, parent reference, image and active flag.
- The directory shows expandable root rows with their subcategories underneath. A search matches names at both levels. A matching child appears under its own parent even when the parent name does not match.
- Creating a root can include an array of subcategories. Updating a root edits its fields only.
- Subcategories have their own list, detail, create, update and delete operations.

## Proposed API and data model

Use one `categories` table with an ID and timestamps. A root has a null `parent_id`. A subcategory references an existing root. Enforce two levels, prevent self-references and use a restrictive foreign key. The following defaults are open for review.

| Database | API | Proposed rule |
| --- | --- | --- |
| `name` | `name` | Required. Trim whitespace. Root names must be unique among roots. Child names must be unique within the same parent. |
| `description` | `description` | Optional text |
| `parent_id` | `parentId` | Derive the parent from the route or the root created in the same request. |
| `image` | `image` | Optional file for either level. Store a path and return a public URL as `imageUrl`. |
| `is_active` | `isActive` | Boolean, default true. Retain each child's setting when the parent changes. |

### Dashboard operations

Prefix the candidate routes below with `/api/admin`. Keep the usual staff authentication and per-operation Spatie permission checks. Role grants remain deferred.

| Resource | Collection | Item | Methods |
| --- | --- | --- | --- |
| Root | `/categories` | `/categories/{category}` | GET index, POST store, GET show, PUT update, DELETE destroy |
| Child | `/categories/{category}/subcategories` | `/categories/{category}/subcategories/{subcategory}` | GET index, POST store, GET show, PUT update, DELETE destroy |

Resolve a nested ID through the selected parent. Return 404 for a child under another parent. Keep the resource controllers tiny. Use Form Requests for validation, Actions for writes and Resources for responses.

### Create and edit

An example of a root creation request without images follows.

```json
{
  "name": "ملابس",
  "isActive": true,
  "subcategories": [
    { "name": "قمصان", "isActive": true },
    { "name": "بناطيل", "isActive": false }
  ]
}
```

- Allow a root with no children. Validate every nested entry and write the whole request in one transaction. On failure, remove any newly uploaded files. Use multipart fields such as `subcategories[0][image]` for uploads.
- Reject `subcategories` on a root PUT with a field error. No update should replace or delete children implicitly.
- Use the child routes for subsequent changes. A move between parents needs an explicit decision and must preserve product links.

### Directory and search

Use Spatie Query Builder with `filter[search]`. Group the root-name and matching-child conditions together. Paginate roots in SQL before loading children, eager-load the children and keep a stable order. The total counts distinct roots. Reuse the directory default of 20 roots per page and maximum of 100.

| Search in the example above | Proposed result in the dashboard |
| --- | --- |
| Empty | One expandable row for ملابس with both children |
| ملابس | The matching root with both children |
| قمصان | Expand ملابس with قمصان only |
| No matching name | Empty result and total 0 |

When both levels match, show the root once with all its children. The dashboard can show inactive entries. For the storefront, a child is visible only when both flags are true. Disabling the parent hides the branch without changing saved child flags or product availability.

## Proposed deletion rules

**Default recommendation** — Allow deletion only after all direct product assignments and all child categories have been removed or moved. Never cascade deletion to products, orders or children.

| Current state | Recommended action | What staff can do |
| --- | --- | --- |
| No children and no assigned products | Allow deletion and return 204 | Use deactivation instead for a temporary change. |
| Assigned products without orders | Block deletion | Move the products first, or remove this assignment if another valid assignment remains. |
| Assigned products with orders | Apply the same rule | Reassign the products. Their historical orders stay intact. |
| Parent with children, including inactive children | Block deletion even if there are no direct products | Move the children or explicitly delete eligible children first. |
| Products and children together | Report both blockers together | Resolve both, then retry. |
| All assignments removed but older orders exist | Allow deletion if the branch is empty | Preserve the original order lines. |

A historical purchase should never prevent future catalog reorganization. When implementing orders, persist the purchased item name, variant, quantity and price at checkout. If sales reports need the original category, capture the category attribution at purchase as well. Avoid deriving historical reports solely from the current catalog.

For a blocked operation, propose `409 Conflict` with a localized reason and both direct counts (`productsCount` and `subcategoriesCount`). Recheck under a transaction before deletion. Product attachment and child creation should coordinate with the same parent lock and database constraints. Validate product and order integration once those modules exist.

## Platform references

Reviewed on 20 December 2026. These examples inform the discussion. Our business rules remain open.

- Shopify separates its [standard product taxonomy](https://help.shopify.com/en/manual/products/details/product-category) from merchant-defined collections. [Deleting a collection](https://shopify.dev/docs/api/admin-graphql/latest/mutations/collectionDelete) retains its products. Shopify removes the [collection links](https://help.shopify.com/en/manual/products/collections/create-collection) from menus. Its [nested navigation](https://help.shopify.com/en/manual/online-store/menus-and-links/drop-down-menus) describes menu entries. It does not establish a parent-category cascade rule. The [order line item](https://shopify.dev/docs/api/admin-graphql/latest/objects/LineItem) records the product and variant titles at purchase.
- Salla documents [two category levels, multiple assignments and visibility controls](https://help.salla.sa/article/إدارة-تصنيفات-المنتجات/ghxuwuy7ivin8wyath9w22ch). A product may belong to up to 15 categories. The help page and [delete endpoint](https://docs.salla.dev/categories/delete) do not specify how a parent deletion affects children, products or past orders. No cascade or restriction can be inferred from those pages.

## Decisions to confirm

1. **Deletion** — Approve the empty-only rule above? Should an eligible deletion be permanent or recoverable? The simpler option is permanent removal of empty records and deactivation for temporary hiding.
2. **Product assignment** — One classification per product or several? For a simple launch, start with one direct assignment to a root or a child. Include child products when browsing the parent. If several assignments are needed, use a unique product/category pair and deduplicate parent results.
3. **Visibility** — Should disabling a root hide the entire branch while preserving child settings? Should products still be available through other paths such as search?
4. **Search** — On a child-only match, show only matching children or all siblings? The example above shows only matches.
5. **Moves and names** — Can staff move a child to another root? Should a repeated child name be allowed under different parents? Proposed defaults are yes to both, with collision checks at the destination.
6. **Content** — Is a single name and description sufficient? Are description and image optional at both levels? Suggested image limits match avatars at 5 MiB for PNG, JPEG, JPG and WebP. Confirm whether manual display order is needed.

## Acceptance scenarios for implementation

- [ ] Creating one root with multiple children is atomic. Invalid entries, duplicate siblings and file failures leave no partial branch or abandoned uploads.
- [ ] Root updates leave children intact. Cross-parent reads and writes fail. Self-parenting and grandchildren are rejected.
- [ ] Root and child name matches return distinct paginated roots with the approved child subset. Query counts stay bounded.
- [ ] A deactivation and reactivation round trip respects the agreed visibility rule.
- [ ] Deletion respects both dependency counts, including inactive children. New concurrent assignments cannot create orphans.
- [ ] In the product and order phases, verify that reclassification preserves historical order details and totals.
