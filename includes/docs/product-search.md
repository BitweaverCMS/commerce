# Product title search

`index.php?main_page=search&find=words` (`pages/search/`) lists products by
`liberty_content.title`. The box is `modules/mod_search.tpl`: the page
includes it, `default_index.tpl` includes it, and a site whose commerce
front page has its own center layout adds it there as a center module.

## Permission

`p_bitcommerce_product_search` is separate from `p_bitcommerce_product_view`,
which guests usually hold. Granting it to Anonymous lets crawlers find
products the site does not list. Without it the box is not rendered and the
page is refused before any query.

| User with the permission | Finds |
|---|---|
| also has `p_bitcommerce_admin` | every product, any status, protected ones included |
| anyone else | public products (`products_status` 1, content status above 0, no access control) and their own |

## `CommerceProduct::getList()` keys

- `find`: every word must be in the title, in any order, any case. `%` and
  `_` are literal. The older `search` key (name, description, model) is
  separate and unchanged.
- `type_id_list`: array of `products_type` ids to limit the list to.
- `include_own`: public products plus the current user's own.
- `skip_thumb_refresh`: show the thumbnail that exists. Without it a list
  builds missing thumbnails while it loads, up to a second per row.

With `find`, the search permission replaces the Liberty rule that limits a
user without `p_liberty_list_content` to their own content.

## Title and `products_name`

`liberty_content.title` is the title. `products_name` is a legacy copy of it,
both 160 wide. `CommerceProduct::verify()` writes both from `title`; a save
with no title, or a blank name, keeps the stored one. `products_name` has
HTML tags stripped, so it differs from a title that holds `<`.

After changing a column type on `com_products_description`, run `ANALYZE`:
the change drops the statistics and product lists become many times slower.
