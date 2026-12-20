# Categories and subcategories

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Backend standards](../../STANDARDS.md)

**20 December 2026 · Category API merged in [PR #4](https://github.com/m-hassan00096/basic_ecommerce_api/pull/4)**

The category API manages a two-level catalog. The [product discussion](PRODUCTS.md) allows an unclassified product, a direct root assignment, or a root with its own child. These product rules replace the original mandatory pair. PR #4 used a child-only test fixture. Support for all three states belongs to the product implementation.

## Business rules

| Operation | Rule |
| --- | --- |
| Create a root | Accept a root by itself or with an array of children. One failed entry rolls back the entire request and removes newly uploaded images. |
| Edit a root | Change only root fields. Reject a submitted child array, including an empty one. |
| Edit a subcategory | Use its own endpoint. A move to a different root preserves its ID, slug and product links. Check the destination for name conflicts. |
| Disable a subcategory | Reject the operation if it has even one active product. Inactive products permit deactivation. |
| Disable a root | Check products assigned directly to the root and across **all** its children. One active product blocks deactivation. If allowed, hide the branch and retain each child’s original flag. |
| Reactivate a root | Only previously active children become visible again. |
| Move a subcategory to an inactive root | Reject the move if the subcategory has active products. Moving to an active root is allowed if the name is available. |
| Delete a subcategory | Hard-delete only when no product is assigned, even an inactive product or a product without orders. |
| Delete a root | Hard-delete only when it has no children, including inactive children, and no products. Never cascade to children, products or orders. |

A product’s order history does not change the deletion rule. Move or unassign all products first. After reassignment, an empty classification may be removed. When orders are implemented, persist the purchased item name, variant, quantity and price at checkout. If reporting needs the original category, save that attribution at purchase as well.

## Data and field mapping

One `categories` table stores roots and children. Each record has a primary key and timestamps. A nullable self-reference links a child to a root. No third level, translation table, manual sorting field or product/category pivot is included.

| Database | API | Rules |
| --- | --- | --- |
| `name` | `name` | Required for POST and PUT. Up to 150 characters, trimmed. Root names must be unique among roots. The same child name can appear under different parents. |
| `description` | `description` | Optional single-language text, up to 10,000 characters. Send null to clear. |
| `parent_id` | `parentId` | Null on roots. Derived from the route or nested creation. Only a child PUT may specify a new root ID. |
| `image` | `image` on input and `imageUrl` on output | Optional PNG, JPG, JPEG or WebP up to 5 MiB per file. The public URL is null if no image exists. |
| `is_active` | `isActive` | Boolean, defaults to true. The storefront requires both ancestor and child to be active. |
| `slug` | `slug` | Generated from the name, globally unique, Arabic letters preserved. Collisions use numeric suffixes. Renaming or moving does not break a URL. |

The generated `sibling_group` groups all roots together and each set of children by parent. Its unique index with `name_key` enforces sibling uniqueness under concurrent writes. These fields stay internal. The self-reference prevents orphaned rows. Root-only resolution, scoped child lookups and write-time validation enforce the two levels.

## Dashboard API

Use a first-party active staff session and the appropriate Spatie permission. The same permission covers the operation on either level. The role seeder does not grant new permissions automatically.

| Method | Root path under `/api/admin` | Child path under `/api/admin` | Permission |
| --- | --- | --- | --- |
| GET | `/categories` | `/categories/{category}/subcategories` | `view_categories` |
| GET | `/categories/{category}` | `/categories/{category}/subcategories/{subcategory}` | `view_categories` |
| POST | `/categories` | `/categories/{category}/subcategories` | `create_categories` |
| PUT | `/categories/{category}` | `/categories/{category}/subcategories/{subcategory}` | `update_categories` |
| DELETE | `/categories/{category}` | `/categories/{category}/subcategories/{subcategory}` | `delete_categories` |

Use integer IDs for dashboard routes. A child used as a root, a third level or a child accessed through a different parent returns 404. A write with malformed input or duplicate names returns 422. Creation returns 201, reads and edits return 200, and successful deletion returns 204.

### Create a branch

`POST /api/admin/categories`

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

For uploads, use multipart fields such as `image`, `subcategories[0][name]` and `subcategories[0][image]`. On edits with files, send multipart POST with `_method=PUT`. Omitted optional fields retain their stored values. Send `image: null` in JSON to remove an image. Replacement and deletion clean up old files after commit.

### Move a subcategory

To move child 8 from root 2 to root 5, submit `PUT /api/admin/categories/2/subcategories/8`.

```json
{
  "name": "قمصان",
  "parentId": 5
}
```

After success, access the same ID under `/api/admin/categories/5/subcategories/8`. Omit `parentId` for edits that stay within the current parent.

### Directory and search

Use `GET /api/admin/categories?filter[search]=قمصان&page=1&perPage=20`. Spatie Query Builder searches names on both levels. Pagination counts roots in SQL with a default of 20 and maximum of 100. The dashboard can render one accordion per root using `data[].subcategories`. It can automatically expand matching rows while searching. The dashboard includes inactive entries.

| Search | Dashboard result using the creation example |
| --- | --- |
| Empty | One expandable row for ملابس with both children |
| ملابس | The matching root with all its children |
| قمصان | The root ملابس with only قمصان |
| No matching name | Empty list and total 0 |

If both levels match, the root appears once with all its children. The child index searches only the selected parent’s children. Sorting is deterministic. No manual position input is accepted.

### Conflicts

Blocked changes return HTTP 409. Here is an example of a rejected deactivation.

```json
{
  "success": false,
  "message": "Move or deactivate the active products before hiding this category or moving it to an inactive parent.",
  "errors": { "activeProductsCount": 1 }
}
```

For deletion, `errors.productsCount` includes active and inactive products in the selected branch. Phase 4 must count direct root assignments too. `errors.subcategoriesCount` includes inactive children. Show both counts so staff know what must be moved.

## Storefront API

- `GET /api/storefront/categories` returns active roots with active children. Search uses the same matching rules, excluding hidden entries from both matching and display.
- `GET /api/storefront/categories/{slug}` resolves an active root or child. A child under an inactive root returns 404 even if the child’s own flag is true. URL-encode Arabic slugs in HTTP requests.

## Product integration contract

The owner revised category assignment after PR #4. The [product classification table](PRODUCTS.md#category-selection) defines valid input. Product code must extend the existing service before accepting direct root assignments.

1. Allow both IDs to be absent, a root only, or a valid root and child. Reset the child selection when the root changes. Validate the pair on the server.
2. Adapt `CategoryUsage::lockForProduct` to resolve an optional selection. An active product requires all selected levels to be active. An unclassified product has no category dependency.
3. Adapt `CategoryUsage::products` to count a root’s direct products and those under its children. Child checks use only that child's assignments. Never count an unassigned product. A single active assignment blocks deactivation. Any assignment blocks deletion.
4. Preserve parent-first locking for assignment, activation, moves and deletion. Lock affected roots in ID order for a move. A product assigned to a child follows that child when it moves. Direct assignments to the old root stay there.
5. Replace the temporary `products.subcategory_id` fixture in `CategoryProductsTest` when the actual product migration lands. Extend tests to cover all three accepted states, invalid pairs and concurrent activation and deactivation.

## Verification

- [x] Role restrictions, scoped CRUD, atomic nested creation, image validation and cleanup.
- [x] Root, child and mixed matches, bounded query counts, storefront visibility, Arabic slugs and stable URLs after moves.
- [x] Empty-only deletion and active-product guards at both levels, verified using a disposable products table.
- [x] Independent MySQL sessions raced active product assignment against category deactivation, attachment against deletion and identical child names under different parents.
- [ ] Add direct-root and unclassified product support to the guard, counts and tests.
- [ ] Integrate product forms and writes, verify real order history and exercise the React accordion and Next.js pages.

## Platform references

Reviewed on 20 December 2026. These examples informed the discussion. The rules above define this store’s behavior.

- Shopify separates its [standard product taxonomy](https://help.shopify.com/en/manual/products/details/product-category) from merchant-defined collections. [Deleting a collection](https://shopify.dev/docs/api/admin-graphql/latest/mutations/collectionDelete) retains its products. Shopify removes the [collection links](https://help.shopify.com/en/manual/products/collections/create-collection) from menus. Its [nested navigation](https://help.shopify.com/en/manual/online-store/menus-and-links/drop-down-menus) describes menu entries. It does not establish a parent-category cascade rule. The [order line item](https://shopify.dev/docs/api/admin-graphql/latest/objects/LineItem) records the product and variant titles at purchase.
- Salla documents [two category levels, multiple assignments and visibility controls](https://help.salla.sa/article/إدارة-تصنيفات-المنتجات/ghxuwuy7ivin8wyath9w22ch). A product may belong to up to 15 categories. The help page and [delete endpoint](https://docs.salla.dev/categories/delete) do not specify how a parent deletion affects children, products or past orders. No cascade or restriction can be inferred from those pages.
