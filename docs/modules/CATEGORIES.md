# Categories and subcategories

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Backend standards](../../STANDARDS.md)

**20 December 2026 · API review on `0003-feature/categories`**

The category API manages a two-level catalog. A product must have exactly one root category and one subcategory under it. Staff select the root first, then a child from that root. The product and order modules are future work. The API already checks category dependencies against the agreed product schema when that table is present.

## Business rules

| Operation | Rule |
| --- | --- |
| Create a root | Accept a root by itself or with an array of children. One failed entry rolls back the entire request and removes newly uploaded images. |
| Edit a root | Change only root fields. Reject a submitted child array, including an empty one. |
| Edit a subcategory | Use its own endpoint. A move to a different root preserves its ID, slug and product links. Check the destination for name conflicts. |
| Disable a subcategory | Reject the operation if it has even one active product. Inactive products permit deactivation. |
| Disable a root | Check active products across **all** its children. One active product blocks deactivation. If allowed, hide the branch and retain each child’s original flag. |
| Reactivate a root | Only previously active children become visible again. |
| Move a subcategory to an inactive root | Reject the move if the subcategory has active products. Moving to an active root is allowed if the name is available. |
| Delete a subcategory | Hard-delete only when no product is assigned, even an inactive product or a product without orders. |
| Delete a root | Hard-delete only when it has no children, including inactive children, and no products. Never cascade to children, products or orders. |

A product’s order history does not change the deletion rule. Move all products first. After reassignment, an empty classification may be removed. When orders are implemented, persist the purchased item name, variant, quantity and price at checkout. If reporting needs the original category, save that attribution at purchase as well.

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

For deletion, `errors.productsCount` includes active and inactive products in the selected branch. `errors.subcategoriesCount` includes inactive children. Show both counts so staff know what must be moved.

## Storefront API

- `GET /api/storefront/categories` returns active roots with active children. Search uses the same matching rules, excluding hidden entries from both matching and display.
- `GET /api/storefront/categories/{slug}` resolves an active root or child. A child under an inactive root returns 404 even if the child’s own flag is true. URL-encode Arabic slugs in HTTP requests.

## Product integration contract

1. Require `categoryId` and `subcategoryId` in the future product form. Reset the child selection when the root changes. A root-only selection is invalid.
2. Within the product write transaction call `CategoryUsage::lockForProduct($categoryId, $subcategoryId, $active)` before assignment, reassignment or activation. A missing or mismatched pair raises 422. An active product under either inactive level raises 409.
3. Store the returned child ID once in a required `products.subcategory_id` foreign key to `categories.id`. Derive the root through `parent_id`. This keeps product links correct when a branch moves. Use `products.is_active` for availability and index both fields together. Restrict deletion of referenced rows.
4. Lock the root first, then the child. A move locks both roots in ID order before the child. This coordinates product writes with deactivation, moves and deletion. Replace the temporary test schema with product factories when the products migration lands.

## Verification

- [x] Role restrictions, scoped CRUD, atomic nested creation, image validation and cleanup.
- [x] Root, child and mixed matches, bounded query counts, storefront visibility, Arabic slugs and stable URLs after moves.
- [x] Empty-only deletion and active-product guards at both levels, verified using a disposable products table.
- [x] Independent MySQL sessions raced active product assignment against category deactivation, attachment against deletion and identical child names under different parents.
- [ ] Integrate product forms and writes, verify real order history and exercise the React accordion and Next.js pages.

## Platform references

Reviewed on 20 December 2026. These examples informed the discussion. The rules above define this store’s behavior.

- Shopify separates its [standard product taxonomy](https://help.shopify.com/en/manual/products/details/product-category) from merchant-defined collections. [Deleting a collection](https://shopify.dev/docs/api/admin-graphql/latest/mutations/collectionDelete) retains its products. Shopify removes the [collection links](https://help.shopify.com/en/manual/products/collections/create-collection) from menus. Its [nested navigation](https://help.shopify.com/en/manual/online-store/menus-and-links/drop-down-menus) describes menu entries. It does not establish a parent-category cascade rule. The [order line item](https://shopify.dev/docs/api/admin-graphql/latest/objects/LineItem) records the product and variant titles at purchase.
- Salla documents [two category levels, multiple assignments and visibility controls](https://help.salla.sa/article/إدارة-تصنيفات-المنتجات/ghxuwuy7ivin8wyath9w22ch). A product may belong to up to 15 categories. The help page and [delete endpoint](https://docs.salla.dev/categories/delete) do not specify how a parent deletion affects children, products or past orders. No cascade or restriction can be inferred from those pages.
