# Developing Commerce

## Start here

1. Read [architecture.md](architecture.md).
2. Locate the relevant controller, class, schema declaration, and template in
   [source-reference.md](source-reference.md).
3. Follow includes from the controller and inspect the parent classes it
   extends.
4. Confirm permissions and input validation before changing behavior.
5. Check upgrade scripts as well as the base schema for persistence changes.

## Change rules

- Preserve package boundaries described in [README.md](README.md).
- Load Bitweaver through Kernel setup; do not reproduce bootstrap logic.
- Use ADOdb and existing bind-variable patterns for database access.
- Use Liberty content APIs for content-bearing records.
- Use Users/Liberty permission APIs before reads that disclose protected data
  and before every mutation.
- Wrap user-visible strings with `tra()`.
- Keep business logic out of Smarty templates.
- Reuse registered package paths and URLs instead of hard-coded deployment
  paths.
- Treat request parameters as untrusted even when a controller is admin-only.
- `getShippingDestination()` returns an empty array when the delivery
  address has no `countries_iso_code_2`, so `CommerceShipping::quote()`
  does not call carriers. Country keys on origin/destination are read with
  `getParameter`.
- Admin fluid layout: `setRequestConfig('layout-body', '-fluid')` only. Do not
  assign `$gBitSystem->mConfig['layout-body']`. APCu can serialize `BitSystem`
  and poison later pages with `container-fluid`. Kernel
  [core-runtime.md](../../../kernel/includes/docs/core-runtime.md) owns the mechanism.
- Admin or checkout page-only Themes assets: `$pPersistent = FALSE` on load
  helpers so they are not stored in the APCu `BitThemes` baseline. A cache-miss
  store of those assets was observed leaking admin CSS onto public Search HTML.
- `CommerceProduct::getList()` accepts `skip_image_lookup`. When set, a row
  with an empty `products_image` does not call
  `type_class::getImageUrlFromHash()`. Display URL, URI, and price are still
  resolved. Callers that render `products_image_url` leave the flag unset.
- `{form}` (Themes `block.form.php`) HTML-escapes the `action` attribute.
  Do not put pre-escaped `&amp;` query parameters in that attribute (they
  become `&amp;amp;` and the param never reaches PHP). Prefer a hidden
  `action` field. Storefront: `page_product_info.tpl` add-to-cart. Admin:
  order combine/email.
- `BitBase::CompleteTrans()` / `StartTrans()` do not return the ADOdb result.
  When commit success matters, check `$this->mDb->CompleteTrans()`.
- Payment plugins must not `bit_error_email()` on ordinary declines. Log via
  `CommercePaymentManager::recordFailedPayment()` (after plugin rollback) and
  classify with `classifyPaymentFailure()`. See
  [commerce-lifecycle.md](commerce-lifecycle.md).
- Order combine: both orders need `COMBINE_ORDERS_STATUS_ID` (falls back to
  `DEFAULT_ORDERS_STATUS_ID`), matching delivery address, and dependents that
  FK to `orders_id` (downloads, POD transfer/reorder rows) must move to the
  destination before source `expunge()`. Prefill `combine_order_id` with the
  earliest same-address sibling (`orders_id` min). Leave it empty when the
  order on screen is that earliest order.
- Checkout confirmation: do not compile `if ($smarty.session.shipping.date)`
  unless `shipping` is an array. PHP 8 `empty($string['key'])` is false;
  a bare `if ($string['key'])` is a TypeError. `quoteToHash()` returning
  `array()` is truthy — use `empty( $quoteHash )`, never assign `''`.
- `{math}` `eval`s the equation. PHP 8 throws `DivisionByZeroError` on a
  zero denominator. Guard every `{math}` division with `{if $denom}`
  (revenue timeframe conversion rates, per-unit averages, option share).
- `zen_address_format()` takes the address array first. Callers that still
  pass osCommerce `(format_id, address, html, boln, eoln)` are shifted;
  a non-array first argument with no address array returns `''`.
- Advanced search converts `pfrom` / `pto` only when those request keys
  are present. A keyword search does not send them.
- `get_content_type()` matches `^GIFT` on `getField( 'products_model', '' )`.
  A null or empty model is not a gift voucher.
- Checkout shipping's failed-quote message uses `??` for
  `$quote[0]['methods'][0]['title']`. An empty quote list has no `[0]`.
- Shipping estimates accept positive quantities up to `MAX_CART_QUANTITY`. Resolve
  option selections against the product catalogue before pricing. Checkbox and
  text inputs use the nested value ID, and quantity-only requests have no options.
  Save a custom destination only after looking up a single country.
- Commerce startup loads currencies before constructing the customer. Restoring a
  basket can remove stale rows and immediately reprice the remaining products.
- The add-to-cart form resolves each option against the product’s loaded catalogue,
  including bindings supplied by print product subclasses. Text and file fields
  carry their content separately from the integer option value ID.

## Schema changes

Update both installation and upgrade paths. Define portable schema through the
installer abstraction unless the package explicitly supports only one database.
Document new tables, indexes, constraints, sequences, preferences, and cleanup
behavior.

## Testing checklist

- Exercise anonymous, authenticated, owner, editor, and administrator paths as
  applicable.
- Test missing, malformed, and unauthorized identifiers.
- Test create, load, update, list, and expunge behavior for affected objects.
- Verify templates with empty and large result sets.
- Confirm service callbacks remain safe when optional packages are absent.
- Run syntax checks and package-specific tests where present.
- Review logs without exposing credentials, tokens, or personal data.

## Documentation maintenance

Update these documents in the same package change when a public class,
controller, table, permission, service callback, configuration key, or external
integration changes. Generated-looking inventories must still be checked against
the actual source.
