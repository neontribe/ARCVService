# Voucher codes: typed padding and central code handling

December 2026. Nine local commits on top of `118ae5fd`, `8e7b62da` to `1731a0c6`. Nothing has been pushed.

## Why

The client wants voucher codes such as `RAD0000001`: a letter prefix and a number zero-padded to 7 digits.
Before this work, the "Add a batch of voucher codes" page padded every number to 5 digits, so that code could not be created.

Rather than change 5 to 7, the system now stamps the digits exactly as the admin types them.
It checks that the start and end are padded consistently, and that the range does not already exist.

The rules for what a voucher code is were also spread over about nine files.
They now live in two small classes.

## What was done

### 1. Two value classes in `app/Support`

Both are pure string logic with no database or framework dependency. Their tests extend PHPUnit's plain `TestCase`.

**`VoucherCode`** is one code, split into `shortcode` (`RAD`) and `digits` (`0000001`, as stamped).

| Member | Purpose |
|---|---|
| `CODE_PATTERN` | `/^[A-Z]{2,5}[0-9]{1,8}$/`, strict, for validating form input |
| `DIGITS_PATTERN` | `/^[0-9]{1,8}$/`, strict, for the creation form's start and end |
| `stripSpaces($raw)` | removes spaces, keeps case |
| `clean($raw)` | removes spaces and upper-cases |
| `tryParse($raw)` | loose parse: any non-digit prefix followed by digits; `null` otherwise |
| `regexRule()` | `'regex:' . CODE_PATTERN`, for Laravel rules |
| `number()`, `width()` | the integer value and the digit count |

**`VoucherCodeRange`** is a run of codes under one shortcode.

| Member | Purpose |
|---|---|
| `shortcode`, `start`, `end`, `sponsor_id` | the same property names as the old `rangeDef` object |
| `width` | the start code's digit width |
| `fromCodes($start, $end, $sponsorId)` | from two parsed codes; shortcode and width come from the start |
| `fromTypedDigits($shortcode, $start, $end, $sponsorId)` | from what an admin typed on the creation form |
| `isConsistentlyPadded($startDigits, $endDigits)` | the padding rule, below |
| `codes()` | generator of every code, padded to `width`; larger numbers grow past it |
| `count()`, `label()` | number of members; `"RAD0000001 - RAD0000500"` |

Two design points:

- **Parsing is loose, validation is strict.** `tryParse` accepts whatever the old `Voucher::splitShortcodeNumeric` accepted, so existing codes with unusual prefixes still parse. The strict patterns are used only on form input.
- **`VoucherCodeRange` stands in for the old `stdClass` rangeDef.** `Voucher::scopeInDefinedRange`, `rangeIsDeliverable` and the controllers read the same four properties, so they needed no edits.

### 2. `Voucher` helpers delegate to the new classes

In `app/Voucher.php`, these keep their signatures and return shapes but no longer hold the logic:

- `cleanCodes` calls `VoucherCode::stripSpaces`.
- `splitShortcodeNumeric` calls `VoucherCode::tryParse`.
- `generateCodeRange` builds a `VoucherCodeRange` and returns its codes. A missing end, or an end before the start, still returns just the start code.
- `createRangeDefFromVoucherCodes` returns a `VoucherCodeRange` instead of a `stdClass`.

Also in this commit:

- The SQL fragment `cast(replace(code, '<shortcode>', '') as signed)` was repeated three times. It is now one private helper, `Voucher::codeNumberSql`. The SQL itself is unchanged.
- The `code` entry in `Voucher::$rules` was deleted. Its regex had no delimiters and nothing read it.

This commit has no test edits. The existing model, bundle and delivery tests pass unchanged.

### 3. Creation form validation (`AdminNewVoucherRequest`)

- `start` and `end` must match `VoucherCode::DIGITS_PATTERN` (1 to 8 digits).
- `end` has a closure rule that calls `VoucherCodeRange::isConsistentlyPadded`.
- `end-serial` keeps `ge_field:start`, so a one-voucher batch is still allowed.
- The `between:0,99999999` rules were removed; the digit pattern now bounds the length.

The padding rule is one line: the end, written at the start's width, must be exactly what was typed.

```php
str_pad((string)(int)$endDigits, strlen($startDigits), '0', STR_PAD_LEFT) === $endDigits
```

| Typed start - end | Result |
|---|---|
| `0000001` - `0000500` | accepted |
| `00001` - `10000` | accepted |
| `1` - `500` | accepted (unpadded) |
| `99990` - `100010` | accepted (rolls over past the width) |
| `00001` - `100000` | accepted (agreed with the client, see Known limits) |
| `12` - `12` | accepted, one voucher |
| `00001` - `0000500` | rejected |
| `0001` - `500` | rejected |
| `01` - `5` | rejected |

### 4. `VouchersController::storeBatch`

- Builds the range with `VoucherCodeRange::fromTypedDigits`, replacing the hard-coded `str_pad(..., 5, ...)`.
- Runs inside `DB::transaction`.
- Returns to the form with `error_message` and the old input if `Voucher::inDefinedRange($range)->exists()`.
- Otherwise inserts from `$range->codes()` in chunks of 1000, as before.
- On any `Throwable` it logs and redirects with a database error message, the same pattern as `retireBatch`.

The overlap check matches on sponsor plus the code's integer, not the code string.
An existing `RVNT00012` therefore blocks a new batch `12` - `20`. Another sponsor's vouchers do not block anything.

Two messages were added to `resources/lang/en/service.php`: `vouchers_create.overlap` and `vouchers_create.failure`.

### 5. Creation page (`resources/views/service/vouchers/create.blade.php`)

- Shows the `error_message` flash; previously the page had no place to display one.
- The help text describes the new rule, with examples.

### 6. Search and delivery label

- `VoucherSearchRequest` uses `VoucherCode::regexRule()`. The old pattern was `/[A-Z]{2,5}[0-9]{4,8}/` with no anchors.
- `DeliveriesController::store` builds the delivery's `range` from the submitted `voucher-start` and `voucher-end`. It used to be built from the integers, which dropped the zeros.

The label deliberately does not use `VoucherCodeRange::label()`. That method re-derives the end code from the start's width, which would be wrong if one sponsor had two padded widths.

### 7. Shared parsing in validators and range requests

- `codeGreaterThan`, `codeGreaterOrEqual` and `sameSponsor` in `CustomValidationProvider` each repeated the same parse block. They now share one private helper built on `VoucherCode::tryParse`. Rule names, parameters and results are unchanged.
- `AdminNewDeliveryRequest`, `AdminUpdateVoucherRequest` and `StoreAppendBundleRequest` call `VoucherCode::clean` instead of their own space-stripping and upper-casing.

## Commits

| Commit | Message | Behaviour change |
|---|---|---|
| `8e7b62da` | Add VoucherCode and VoucherCodeRange value classes with unit tests | none |
| `cf29e7d8` | Delegate Voucher code helpers to VoucherCode and VoucherCodeRange | none |
| `58f48a07` | Validate typed voucher padding on batch creation | yes |
| `2ccc9c4f` | Stamp voucher codes as typed and reject overlapping batches | yes |
| `202730ae` | Update voucher creation help text and show overlap error | yes |
| `6ec63183` | Allow admin voucher search for 1-8 digit codes | yes |
| `0e4276a4` | Build delivery range label from submitted voucher codes | yes |
| `f7a9e1c9` | Share voucher code parsing across range validators | none |
| `1731a0c6` | Use VoucherCode::clean in range form requests | none |

`58f48a07`, `2ccc9c4f` and `202730ae` must ship together.
After the first alone, the form accepts typed padding while `storeBatch` still pads to 5.

## Tests

- **New, no database:** `tests/Unit/Support/VoucherCodeTest.php` and `VoucherCodeRangeTest.php` cover parsing, both patterns, the padding table and code generation.
- **sqlite:** `VoucherControllerTest` now holds only the validation failures for `storeBatch`. Four rejection cases were added.
- **MySQL:** the `storeBatch` success and overlap tests moved to `VoucherControllerMysqlTest`, because `scopeInDefinedRange` uses MySQL `REGEXP` and fails on sqlite. They are skipped where the `testing-mysql` connection is unavailable.
- **Also touched:** `AdminVoucherSearchRequestTest` (short code, anchoring) and `DeliveryControllerMysqlTest` (label).

The full suite passed in the `arcvservice-app-1` container with MySQL: 1288 tests, 2 skipped.

On the host (sqlite, PHP 8.6) the full suite had 2 errors and 33 skipped.
One error is `TradersPageTest::testTradersCsvExportContainsTraderData`, caused by a PHP 8.6 deprecation in `vendor/league/csv`.
The second was not identified. Neither appears in the container run.

## Known limits

- **A sponsor can still be given two padded widths.** `00001` - `00500` followed by `0000501` - `0001000` passes every check. Deliveries and void/expire still work, but a bundle range spanning the join reports missing codes. A "one padded width per sponsor" check was recommended and not confirmed.
- **`00001` - `100000` is accepted.** It creates a 5-wide scheme that rolls over. An admin who meant 6-wide and mis-typed the start gets the same result.
- **Two admins submitting overlapping batches at the same moment could both succeed.** `vouchers.code` has no unique index and the transaction does not lock the range. The exposure is the same as before.
- **Existing delivery labels are not backfilled.** Old rows keep labels such as `RVNT1 - RVNT500`.
- **Sorting by code string is unchanged.** `BundleController::create` and `Delivery::scopeOrderByRange` mis-order across a width change, as they did before.
- **The `Voucher` static helpers remain as wrappers.** `DeliverySeeder`, controllers and tests still call them.

## Before deploying

Run this once against production. The overlap check only stops new clashes; it does not find a sponsor that already has two codes with the same number.

```sql
SELECT sponsor_id, CAST(REGEXP_REPLACE(code, '^[A-Z]+', '') AS UNSIGNED) n, COUNT(*)
FROM vouchers GROUP BY sponsor_id, n HAVING COUNT(*) > 1;
```

## Changes in behaviour for end users

All of these affect admin users of the service dashboard.
Nothing changes for children's centre users or traders, and existing vouchers are not altered.

### Adding a batch of voucher codes

1. **No zeros are added for you.** The numbers are stamped exactly as typed.
   - Typing `12` used to create `RVNT00012`. It now creates `RVNT12`.
   - Typing `00012` creates `RVNT00012`, as before.
   - Typing `0000001` creates `RAD0000001`. This was not possible before.
2. **Start and end must be 1 to 8 digits.** Anything longer, or containing other characters, is rejected.
3. **Start and end must be padded the same way.** Otherwise the form shows "The end must be zero-padded the same way as the start."
   - `0000001` to `0000500` is accepted.
   - `99990` to `100010` is accepted, because the end has simply outgrown the width.
   - `00001` to `0000500` and `0001` to `500` are rejected.
4. **A batch that overlaps existing vouchers is refused.** If any number in the range already exists for that area, whatever its padding, nothing is created. The form returns with what was typed and the message "Some vouchers in that range already exist; no vouchers were created." Previously the duplicates were created without warning.
5. **A batch is created completely or not at all.** If the database fails part-way, no vouchers from that batch are kept, and the form shows "Database error, unable to create vouchers."
6. **The help text on the page has changed** to explain the above, with examples.

### Searching for a voucher

7. **Short codes can be found.** Search accepts 2 to 5 capital letters followed by 1 to 8 digits. It used to need at least 4 digits, so a code like `RAD7` could not be searched for.
8. **The whole entry must be a code.** Text that merely contains a code-like sequence is now rejected as badly formatted. Before, it passed the format check and was rejected only if no voucher had exactly that code. A stored code outside the format (a prefix over 5 letters, more than 8 digits, or trailing characters) can no longer be searched for.

### Deliveries

9. **New deliveries show full codes in their range.** A delivery reads `RAD0000001 - RAD0000500` rather than `RAD1 - RAD500`. Deliveries recorded before this change keep their old labels.

### Not changed

- Creating deliveries, voiding or expiring a range, and adding a range of vouchers to a bundle accept the same input and give the same results as before.
- Codes typed in lower case or with spaces are still tidied up on those forms.
