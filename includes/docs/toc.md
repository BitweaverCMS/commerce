# Commerce documentation index

One line per document. Open a file only when the task is that concern.

- [orders.md](orders.md) — orders, status history, locked orders (no cancel or deadline change from a chosen status on), payment-adjustment currency, the product log, order-list search, filters, and sort, customer purchase options, the invoice payment panel, and admin order combine. Open for an order, the invoice, the order list, a customer purchase option, or combining orders.
- [dropship.md](dropship.md) — the drop ship page: typed / address book / file entry, the column mapping step, custom quantities per address, Finalize → confirmation page → Create Orders, batch quantity pricing, `active_cart`, and remaining gaps. Open for `/bookstore/dropship` or `/bookstore/dropship_confirmation`.
- [address-import.md](address-import.md) — `address_import_lib.php`: CSV / XLSX / vCard reading, header aliases and the mapping step, row validation, address-book storage, country and zone lists, and the address book page with its import. Open for `/bookstore/address_book` or an address file that will not parse.
- [product-search.md](product-search.md) — the title search page, its own permission, who finds what, and how the title and `products_name` stay the same. Open for product search or a wrong product title.
- [product-order.md](product-order.md) — user-scoped center list order and `products_sort_order`. Open when a profile product grid is in the wrong order.
- [revenue.md](revenue.md) — the revenue matrix for every interval: key layout, the `WW` week rule, YoY, the this-year and next-year forecast, and its request parameters. Open for `admin/revenue.php?display=matrix` or a revenue projection.
- [taxes.md](taxes.md) — sales-tax report, filing cycle, recorded tax payments, and the report page layout. Open for a tax report or a tax payment.
- [architecture.md](architecture.md) — initialization, components, and request flow. Open for how commerce starts.
- [source-reference.md](source-reference.md) — files, classes, controllers, schema, and templates. Open to find a source file.
- [development.md](development.md) — change rules, admin layout, form actions, and list flags. Open before editing commerce behavior.
- [security.md](security.md) — trust boundaries and direct-HTTP denial. Open for an access question.
- [commerce-lifecycle.md](commerce-lifecycle.md) — cart, checkout, required option choices, the product order-deadline hook, Christmas Mode, plugins, order service hooks for other packages, and shipping boxes. Open for checkout, a plugin, or a required option.
