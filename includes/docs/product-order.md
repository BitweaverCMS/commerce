# User catalog order

`templates/center_list_products.php` lists one user's products when `gQueryUser` is set. If the layout does not pass `sort_mode`, the order is `products_sort_order` ascending, then product name, then `products_id`. `getList()` applies a limit and that limited query does not keep `ORDER BY`, so `CommerceProduct::sortUserCatalog()` sorts the rows after the query. The product class validates all three fields against its sortable columns before formatting the compound order.

`products_sort_order` is the integer column on `com_products`. The admin product form already edits it. Equal values stay in name order, so a zero-padded volume title stays numerical.

An explicit `sort_mode` on the layout module or its params still wins. A list that is not scoped to one user requests `random`, which falls back to `last_modified_desc` in the product query.

`CommerceProduct::getList()` itself still defaults an empty `sort_mode` to newest-first. This order applies only to the user-scoped center list.
