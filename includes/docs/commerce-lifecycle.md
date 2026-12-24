# Commerce lifecycle and plugin architecture

## Package identity and startup

The checkout directory is `bookstore`; the registered package name is
`bitcommerce`. `includes/bit_setup_inc.php` registers the package and Commerce
Liberty service. Runtime domain initialization is concentrated in
`includes/bitcommerce_start_inc.php`; controllers that need Commerce objects
load it after Kernel setup.

Do not derive package constants from the directory name. Use
`BITCOMMERCE_PKG_*`.

## Domain layers

| Layer | Primary classes |
|---|---|
| Catalogue | `CommerceProduct`, `CommerceCategory`, `CommerceProductManager` |
| Customer | `CommerceCustomer` |
| Cart | `CommerceShoppingCart`, `CommerceTemporaryCart` |
| Order | `CommerceOrderBase`, `CommerceOrder`, `CommerceOrderManager` |
| Payment | `CommercePaymentManager`, payment plugins |
| Shipping | `CommerceShipping`, shipping plugins |
| Totals | order-total plugins |
| Fulfilment | `CommercePluginFulfillmentBase` implementations |
| Reviews/vouchers | `CommerceReview`, `CommerceVoucher` |
| System/config | `CommerceSystem`, `CommerceBase` |

`CommerceProduct` extends `LibertyMime`: generic product content, ownership,
attachments, parsing, and access remain Liberty concerns.

## Cart-to-order flow

The established checkout pipeline spans page controllers and shared includes:

1. Load/synchronize the customer and shopping cart.
2. Validate product availability, quantities, options, and prices.
3. Resolve billing and shipping addresses.
4. Obtain eligible shipping methods/quotes. Session `shipping` is a
   quote hash (`id`, `title`, `cost`, optional dates), never a bare
   string. `free_free` / `freeshipper_free` is not a shipping module —
   `CommerceOrder::loadFromCart()` must not re-quote it. Confirmation
   templates must test `is_array($smarty.session.shipping)` before
   reading `delivery_date` / `ship_date` (PHP 8 TypeError on `''['key']`).
   When `quoteToSession()` fails, the shipping page must not read
   `$quote[0]['methods'][0]['title']` unless that path exists.
5. Run order-total modules in configured order.
6. Select and validate payment.
7. Persist the order, products, totals, and status history transactionally.
8. Execute payment/notification handoffs.
9. Empty or convert temporary cart state only after durable success.

Never trust client totals, currency conversion, tax, shipping, or product
options. Recompute them from authoritative catalogue/configuration state.

**Required option choice.** `com_products_options.products_options_required`
(admin option form, "Choice Required") makes `CommerceProduct::getOptionHtmlAttributes()`
add `required data-option-required="1"` to that option's radio or select
inputs. `templates/product_options_required_js_inc.tpl` must be included
after any add-to-cart form that renders options: on submit-button click it
sets `required` only on inputs whose parent is visible, so an option the page
hides does not block the browser's validation. Enforcement is client-side
only; `add_product` does not reject a missing choice. This is separate from
`com_products_attributes.attributes_required`, which is per value and only
checked for text attributes.

**Order deadline required by a product.** `CommerceProduct::isDeadlineRequired( $pCartItemHash )`
returns FALSE; a derived product class returns TRUE when that cart item
needs the date the customer wants the order by. The cart item hash carries
`attributes` keyed `options_id=values_id`. `CommerceShoppingCart::verifyDeadline( $_SESSION )`
runs on checkout confirmation and checkout process right after
`page_checkout_parameters_inc.php` has copied a posted `deadline_date` into
the session. It is not part of `verifyCheckout()`, which runs before that
copy and sends a failure back to the cart page, which has no deadline field.
A missing or unparseable date adds one `checkout_payment` message per item
(`mErrors['deadline']`) and redirects to the payment page, which renders
`page_checkout_deadline_inc.tpl`. The stored value is `com_orders.deadline_date`.

**Christmas Mode.** `CommerceShoppingCart::isChristmasMode()` is TRUE from
`CHRISTMAS_MODE_START` to `CHRISTMAS_MODE_END` (MM-DD, group 7; either empty
is off). In the window `page_checkout_deadline_inc.tpl` shows a required
three-way choice (`christmas_delivery`) in place of the Order Deadline box;
admin pages do not include the parameters file, so they keep the box.
`page_checkout_parameters_inc.php` stores it: `before` (By Christmas) sets
`deadline_date` to `getChristmasDeliverBy()` (`CHRISTMAS_MODE_DELIVER_BY`,
default 12-24), no fee; `rush` takes `christmas_rush_date`, kept only when
it is today or later and before `getChristmasRushBefore()`
(`CHRISTMAS_MODE_RUSH_BEFORE`, default 12-20; the card is hidden from that
date on); `after` clears the deadline. `isChristmasRushOffered()` decides
whether the Rush card is shown at all: before the cutoff, and with
`CHRISTMAS_MODE_FEE` = `expedite` only when `MODULE_ORDER_TOTAL_EXPEDITE_STATUS`
is on and `isExpeditable()` holds for the whole cart (every item needs a
fulfiller part with `has_expedite` = `y`; one calendar blocks Rush for the
cart). Otherwise the box says Rush is not available for some items, the
shipping quotes drop their Rush date, and `getChristmasError()` refuses a
`rush` choice (one kept from before the cart changed, or posted by hand).
Without this rule a non-expeditable cart got Rush with no fee.

**After the last order day.** `getChristmasPhase()` is `off` outside the
window, `closed` after `CHRISTMAS_MODE_LAST_ORDER` (MM-DD) through
`CHRISTMAS_MODE_END`, else `open`; an empty Last Order Day means no closed
phase. A day before `CHRISTMAS_MODE_START` counts as after (the January side
of a window that wraps the new year, e.g. END `01-02`); the Rush test also
requires `open`, because `getChristmasRushBefore()` is in the current year.
In the closed phase checkout shows a notice ("Christmas delivery deadlines
have passed…") with the estimated arrival of the chosen method, no choice and
no deadline box; `page_checkout_parameters_inc.php` sets the session choice to
`after` and clears `deadline_date` (no `AFTER CHRISTMAS OK` line: the
customer did not choose it, and their own comment stays first);
`getChristmasError()` returns nothing and `verifyDeadline()` skips the
`isDeadlineRequired()` check. A posted `deadline_date` is ignored throughout
Christmas Mode; only the admin order page sets one. `isChristmasExpediteOff()`
is TRUE from `CHRISTMAS_MODE_EXPEDITE_OFF` (MM-DD, same wrap rule) through END:
`ot_expedite` then shows no line and charges nothing, and Rush is not offered.
In the closed phase before that date the normal expedite button stays, titled
"arrives after Christmas". Checkout assigns `$christmasPhase`, so a theme's
checkout banner can follow the same dates.

With `CHRISTMAS_MODE_FEE` =
`expedite`, `ot_expedite` follows the choice (rush = fee, titled "Rush
Delivery by <date>") and drops its add / remove button; with `none` it
keeps its normal button. `getChristmasError()` is the one completeness test:
the shipping page stays put on it, and `verifyDeadline()` adds it as
`mErrors['deadline']['christmas']` on confirmation and process. At
`checkout_process` a `before` or `rush` comment starts with 🎄 (alone when
the customer wrote nothing), `after` starts `AFTER CHRISTMAS OK` (open phase only), and the
session choice is cleared.

The choice is also checked against the shipping method. Fulfillers report
`expedite_days` (module `_EXPEDITE_TIME`) in the origin hash;
`CommerceShipping::quote()` adds `rush_delivery_date` to each method from
`getChristmasRushArrival()`: expedite business days from today (one more
after `CHRISTMAS_MODE_RUSH_CUTOFF`, HHMM, default 1200, or on a weekend or
`BitDate::getHolidays()` day) plus the method's transit, business days from
the quote's `ship_date` to its `delivery_date`. `quoteToHash()` keeps it in
`$_SESSION['shipping']`. `getChristmasError()` rejects a Rush date before
it, Rush when it is on or after the rush cutoff, and By Christmas when the
method's `delivery_date` is after the deliver-by date. The shipping step
re-checks after storing the chosen quote. In the template the quote radios
carry `data-arrival` / `data-rush-arrival`; the date picker's first day and
the row notes follow the selected method (later steps use the session
shipping). A method without a delivery estimate is not limited.

The Rush date box takes what a customer types, not only `Y-m-d`:
`parseRush()` in the template reads `12/18`, `12/18/2026`, `Dec 18`,
`18 Dec` and the like (no year means this Christmas) and is also the date
picker's `format.toValue`, so the calendar follows the typing. The picker
runs with `forceParse` off because its own parser reads `12/18/2026` under
`yyyy-mm-dd` as a year-12 date and then blanks the box on blur. `checkRush()`
rewrites a readable date as `Y-m-d`, never erases one, and puts the reason
(unreadable, before the earliest arrival, on or after the rush cutoff) in
`.xmas-rush-error` and in the input's custom validity, which the shipping
form and the confirmation `reportValidity()` both honour. While the method
cannot arrive before the rush cutoff the date input is disabled and hidden
(`.xmas-rush-off`) and the reason sits on the Rush radio; custom validity on
a radio blocks the form even when another radio is chosen, so `checkRush()`
clears both on every run. On the shipping step with no method chosen,
choosing Rush shows "Choose a Shipping Method first." in place of the date
box (`.xmas-rush-off`, input disabled); choosing a method then shows the box
and opens the calendar when no date is in it yet. The required shipping
radios are what hold the form there. The calendar is optional: without the picker
script the box still works typed, and the server reads the post with
`strtotime()`.

**Config rows written by SQL are not seen at once.** `CommerceSystem` is a
`BitSingleton` kept in APCu (up to an hour) with `mConfig` and the constants
it defines. An `INSERT` / `UPDATE` on `com_configuration` outside
`storeConfig()` stays invisible to the web server until that entry expires
or something calls `clearFromCache()`: saving any value at
`admin/configuration.php` does. A browser hard reload (`Cache-Control:
no-cache`) bypasses the cache for that one request only.

**Session address ids are not always address ids.** `$_SESSION['sendto']`
can be the string `custom` (the cart shipping estimator's country / postcode
quote) or any posted `address_id`. `CommerceShoppingCart::getDelivery()`
falls back to the default address when that lookup fails;
`getBilling()` does not, and the payment page copies `sendto` into `billto`.
`checkout_payment.php` therefore drops a `billto` the customer does not own
and copies `sendto` only when `isAddressOwner()` passes. After
`storeAddress()` the new id is `address_book_id` on the request hash
(shipping already uses that key for `sendto`); payment must not read
`address`, which is only the choose-from-list radio. The payment
template shows the billing address form whenever `mCart->billing` is empty,
not only on `change_address`, so the controller assigns `addresses` in both
cases.

## Plugin base classes

All module families derive from `CommercePluginBase` through a specialized base:

- `CommercePluginPaymentBase`
- `CommercePluginPaymentCardBase`
- `CommercePluginShippingBase`
- `CommercePluginShippingRateTableBase`
- `CommercePluginOrderTotalBase`
- `CommercePluginFulfillmentBase`

Modules are discovered/configured by type and sort order. A plugin must expose
the established identifier/configuration surface and be safe when disabled.

### Payment

Payment adapters must distinguish authorization, capture, settlement, void,
refund, and local order state. Remote timeout is not proof of failure; use
provider idempotency/reconciliation where supported. Never store sensitive card
data outside the adapter/provider contract. Braintree `Transaction::sale`
sends `orderId` as `{database}-{orders_id}` so intentional multi-order
charges (drop ship) are not gateway-rejected as duplicates; checkout retries
reuse session `orders_id` and stay inside that duplicate window.

Failed attempts (including checkout tries that never create an order) are
inserted into `com_orders_payments` with `is_success='n'` by
`CommercePaymentManager::recordFailedPayment()` after any plugin
`RollbackTrans()`. CVV is never stored; PAN is privatized.

Failures are classified by the payment plugin (`classifyPaymentFailure()`):

| Class | `payment_status` | Email |
|---|---|---|
| Customer (issuer decline, CVV/AVS, bad card data, Payflow 7/12/23/24/114, Braintree 2xxx, Braintree card / billing validation 817xx / 818xx, Braintree `Gateway Rejected: duplicate`) | `declined` or `invalid` | None, unless the same `customers_id` (else `user_id`, else IP) reaches `PAYMENT_FAIL_ALERT_THRESHOLD` (default 5) unsuccessful rows in `PAYMENT_FAIL_ALERT_WINDOW_MINUTES` (default 15). That sends one `PAYMENT FAILURES` email. Config keys live in Customer Details (`configuration_group_id` 5). |
| Infra (CURL, merchant auth, malformed response, Payflow unknown RESULT, Braintree 3xxx/exception) | `infra` | Immediate `PAYMENT INFRA` to `ERROR_EMAIL`. Unknown gateway codes stay infra. |

Staff inspect the log at `admin/payment_failures.php`. Do not call
`bit_error_email('PAYMENT ERROR…')` from a payment plugin for ordinary
declines. Both alert emails are repeated through `bit_error_log()` with the
same sanitized payment row, because an email never reaches the Sentry /
GlitchTip reporter. A Braintree validation failure has no transaction; its
first `errors->deepAll()` code is the `payment_result` (81707 is the CVV
length rule).

Card-base `verifyPayment()` rejects a typed CVV that is not 4 digits for
American Express or 3 for any other card (`mErrors['cvv']`, shown on the card
number row), so it never reaches the gateway. An empty CVV is left to the
gateway rule. Braintree's `javascript_validation()` applies the same rule
before submit, and the CVV input carries `inputmode="numeric"
pattern="[0-9]{3,4}"`.

**Apple Pay, Google Pay, PayPal and Venmo** are tenders of `braintree_api`,
not modules: `payment_method` stays `braintree_api`, so refunds, voids and
re-charges use the ordinary paths. `MODULE_PAYMENT_BRAINTREE_API_APPLE_PAY`
/ `_GOOGLE_PAY` / `_PAYPAL` / `_VENMO` (`true` / `false`) turn them on;
`_GOOGLE_MERCHANT_ID` is needed in production only, `_WALLET_DISPLAY_NAME`
defaults to the store name. `_WALLET_PERMISSION`, when set, offers the
tenders only to users holding that permission (staff testing on a live
store); empty offers them to everyone. The module revision in the admin title is the
class constant `braintree_api::VERSION`, not a stored setting; a new config
key reaches an installed module through **Fix** on the admin modules page.

- A page opts in through `selection()` options; without them the module
  renders the card form only (drop ship, the API). The card fieldset then
  starts with a `payment_wallet` choice: empty for a typed card,
  `applepay`, `googlepay`, `paypal`, `venmo`. `js/braintree_wallet.js`
  reveals a device wallet only when the device has it (PayPal and Venmo
  always) and disables the card inputs while one is chosen.
  The script lives in `js/` because `includes/` is denied to HTTP.
  The choice is drawn as tiles (`getWalletTenderOption()`): a radio button
  under each provider's own artwork from `images/payment/`. Those files are
  unmodified copies of what the provider publishes (Apple's mark from its
  Apple Pay marketing download; the Google Pay, PayPal and Venmo logos as
  their owners serve them for web buttons); `card.svg` is drawn for this
  package. Replace one with the provider's current file; never redraw it.
  The pay step itself uses each provider's own button (Apple's
  `apple-pay-button`, Google's `createButton()`, PayPal's `Buttons()`);
  Venmo publishes no button script, so its button is Venmo blue with the
  same logo file.
  - `'payment_wallets' => TRUE` (`checkout_payment`): the pay button comes on
    the next page, through `getSubmitHtml()`.
  - `'payment_wallets' => 'inline'` (`invoices`): the pay button is part of
    the field and replaces the page's submit while a wallet is chosen.
    `payment_wallet_amount_field` names the form field the sheet amount is
    read from, `payment_wallet_submit` is a CSS selector for the submit to
    hide. Inline pages charge in the store currency, and the page costs one
    client-token request to the gateway per render while a wallet is on.
- `payment_wallet` is a session var, cleared by a successful wallet charge;
  `payment_nonce` never is one. The nonce is posted with the request that
  charges.
- `getSubmitHtml( $pOrder, $pPaymentParams )` is an optional payment plugin
  hook (base returns `''`). Non-empty output replaces the confirmation
  page's submit button. `braintree_api` returns the wallet button there,
  with a client token for the merchant account of the charge currency. Call
  it after `otProcess()`: the amount comes from the same `verifyPayment()`
  the charge runs, and order-total fees have to be in.
- At the charge, `payment_wallet_amount` (the total the sheet showed) must
  equal `payment_amount`, else nothing is charged and the customer pays
  again. A missing, used or expired nonce (Braintree 91564 / 91565 / 91566)
  is a customer failure with status `invalid`, not an infra alert.
- Charge parameters are the request merged with the session. A typed card
  arriving without a nonce, or a `payment_ref_id`, is never a wallet
  payment, whatever an earlier checkout left in the session
  (`getChargeWallet()`); drop ship, the API and the invoices page rely on it.
- The payment row stores `payment_type` `Apple Pay (Visa)`, the masked last
  four, and the vault token in `payment_auth_code` when the gateway returns
  one.
  `getWalletPaymentType()` keeps `payment_type` within 20 characters, the
  size the column has on installed databases (the schema file says more):
  `MasterCard` becomes `MC`, `American Express` `Amex`, and a card name that
  still does not fit is left off (`Google Pay`). Do not lengthen the label
  without widening the column on every install.
- `CommercePaymentManager::fitPaymentColumns()` cuts any text longer than
  its real column (sizes read from the table) before a payment row is
  written, and logs the cut. The row is written after the gateway has
  answered, so a length error there would leave a charge with no record.
- PayPal uses Braintree's `paypal-checkout` component in the one-time
  `checkout` flow, with intent `capture` or `authorize` following
  `_SETTLEMENT`. The sale is sent with `storeInVaultOnSuccess` off, so a
  PayPal order has no `payment_auth_code` and cannot take an additional
  charge; refunds work. The row has `payment_type` `PayPal`, no number, and
  the payer's name and PayPal email in `payment_owner`. A Braintree sandbox
  whose client token reports `paypal.environment` `offline` has no linked
  PayPal sandbox account, and the button reports PayPal as unavailable.
- Venmo pays in US dollars only: `getOfferedTenders( $pCurrency )` leaves
  it out of the choice for any other charge currency, and the charge
  refuses it. It uses Braintree's `venmo` component with
  `paymentMethodUsage` `single_use`, `allowDesktop` (a code to scan on a
  computer) and `requireManualReturn`: the customer approves in the Venmo
  app and comes back to the page, which waits for the result, because the
  confirmation page is the result of a form post and cannot be reopened by
  a return link. `_VENMO_PROFILE_ID` selects the business profile. Like
  PayPal it is not vaulted; the row has `payment_type` `Venmo` and the
  Venmo username in `payment_owner`.

`CommercePaymentManager::payInvoice()` (the invoices page) writes payment
rows and reduces `amount_due`. For a user without `p_bitcommerce_admin` it
returns an error before any row is written unless the posted
`payment_method` is an active module whose `collectsPayment()` is TRUE.
`manual`, an empty or unknown method, and a deferring module
(`purchase_order` returns FALSE) are administrator-only there. A new module
that records a promise to pay must override `collectsPayment()`.

### Shipping

Shipping adapters receive an order-derived shipment description. Eligibility,
origin/destination, cutoff, handling, weight, dimensions, currency, and tax can
affect quotes. Keep quoting free of durable shipment side effects;
`createShipment()` is a separate operation.

`CommerceShipping::quote()` splits a shipment into `shipping_num_boxes` when
cart weight exceeds `SHIPPING_MAX_WEIGHT`, then sets `shipping_weight_box` to
the per-box weight. Plugins that rate a single package (USPS REST domestic and
international) must quote that box weight. `usps::quote()` then multiplies the
returned rate by `shipping_num_boxes`. Do not `eb()` / `emergency_break()` on
multi-box international quotes — that aborts checkout instead of returning
rates.

USPS REST international `productName` values include Machinable, Nonstandard,
or Large Envelope. Admin `_TYPES` strings often omit those tokens (for example
`Priority Mail International ISC Single-piece`). `usps::quote()` matches them
after normalizing those tokens and prefers the package rate over Large Envelope.

A USPS rate is usable only when it has a positive `totalBasePrice` (or
`price`) and a `productName` / `description`. Incomplete API rows must not
enter the lookup or the checkout method list — they produce
`United States Postal Service ()` at cost 0. Extra-service hashes must not
create a lookup key that has no rate.

`CommerceShipping::quoteToHash()` and `CommerceOrder::process()` reject a
paid carrier quote whose cost is 0. `storepickup` / `freeshipper` / `free`
and session `free_free` remain the only $0 methods. Checkout process
redirects to shipping when the re-quote fails or has no charge.

### Order totals

`CommerceOrderBase::otProcess()` coordinates configured total modules.
Ordering is semantic: subtotal, discount/credit, shipping, tax, fees, and final
total can affect one another. Changes require a mixed-cart regression matrix.

### Fulfilment

Fulfilment adapters choose delivery capability, priority, completion behavior,
origin, and estimated ship date. Generic Commerce models the contract; concrete
production systems belong outside this upstream package.

## Order state

Order status history is business/audit state. The write API is
`CommerceOrder::updateStatus()` — see [orders.md](orders.md). Status changes
should:

- Validate the transition and actor.
- Persist history with the order update (`updateStatus()`, not ad-hoc INSERTs).
- Avoid duplicate notifications/remote side effects. Customer email is sent
  only when `notify` is `'on'`; staff comments pass `notify => FALSE`.
- Preserve terminal and financial state.
- Remain recoverable after partial provider failure.

## Order service hooks

Other packages extend checkout and order status without commerce naming
them, by registering Liberty service keys. With no package registered, each
hook is a no-op and the page is unchanged.

| Service key | Where | Called as |
|---|---|---|
| `commerce_checkout_confirmation_tpl` | `page_checkout_confirmation.tpl`, after Order Comments | template include; fields post with the order form |
| `commerce_checkout_process_function` | `checkout_process` after `process()` succeeds (order id set) | `func( $order, &$hash )`, `$hash['request']` = posted fields |
| `commerce_order_status_form_tpl` | admin `admin_order_status_history_inc.tpl`, after Notify Customer | template include; fields post to `updateStatus()` |
| `commerce_account_tpl` | `page_account.tpl`, in the account button row | template include |
| `commerce_order_status_function` | end of `CommerceOrder::updateStatus()`, every caller | `func( $order, &$hash )`: `params`, `status`, `status_changed`, `order_updated`, `handled` |

Function hooks go through `CommerceOrder::invokeOrderServices()`; templates
through `order_services_inc.tpl`. A status service that acted with nothing
else changed sets `$hash['handled'] = TRUE`, so the form does not report
"Nothing to change". Problems go in `$order->mErrors`. A status service that
adds a history line calls `updateStatus( array( 'comments' => ..., 'notify'
=> FALSE ) )`, which re-enters the hook with `status_changed` FALSE; guard on
your own form field. The admin order form always calls `updateStatus()`
through `adjustOrder()`, even with no comment or status change, so a
service's own checkbox works alone; `admin/orders.php` shows each non-status
`mErrors` entry as a warning after a successful update. A payment module with its own `form_action_url` posts
off-site, so confirmation-page fields do not reach `checkout_process`.
The older `commerce_pre_purchase_function`, `commerce_post_purchase_function`
and `commerce_expunge_order_function` are called through
`$gBitProduct->invokeServices()` as `func( $product, $order )`.

## Liberty and Users services

Commerce service callbacks prevent unsafe product/user expunge and synchronize
customer behavior at registration/deletion. Completed orders can make customer
expunge invalid. These callbacks run from other package lifecycles; do not
assume a storefront controller context.

## Data-model cautions

`admin/schema_inc.php` is large and authoritative for fresh installs. Major
families include catalogue/category descriptions, customers/addresses, carts,
orders/order products/status history, currencies, tax, shipping/payment/module
configuration, vouchers/coupons, reviews, commissions, and operational logs.

Many tables use legacy naming and denormalized snapshots intentionally. Order
rows must preserve purchase-time address, price, tax, and product descriptions
even when catalogue/customer records later change.

`CommerceOrder::load()` loads all `TABLE_ORDERS_PRODUCTS_ATTRIBUTES` rows for
the order in one query and groups them in PHP. Do not restore a per-line-item
attributes SELECT inside that load loop.

## Testing matrix

- Anonymous and registered carts.
- Multiple quantities/options and unavailable products.
- Taxable/non-taxable and domestic/international destinations.
- Zero-total, credit, and paid orders.
- Payment timeout/retry/callback duplication.
- Shipping quote versus shipment creation.
- Currency rounding.
- Order status transition and notification idempotency.
