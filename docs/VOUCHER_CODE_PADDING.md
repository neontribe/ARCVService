# Voucher codes: typed padding and central code handling

December 2026. Twelve implementation commits on top of `118ae5fd`, `8e7b62da` to `220ba6f3`. The report was first added in `9083da4a` and is updated in the final documentation commit. Nothing has been pushed.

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
- Before checking overlap, compares the start width with the sponsor's existing code widths.
- Otherwise inserts from `$range->codes()` in chunks of 1000, as before.
- On any `Throwable` it logs and redirects with a database error message, the same pattern as `retireBatch`.

The overlap check matches on sponsor plus the code's integer, not the code string.
An existing `RVNT00012` therefore blocks a new batch `12` - `20`. Another sponsor's vouchers do not block anything.

The `vouchers_create` messages in `resources/lang/en/service.php` cover overlap, database failure, and the three width conflicts.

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

### 8. Per-sponsor padded width

Each sponsor keeps one zero-padded digit width. The end needs no separate width check because the creation form already checks its padding against the start.

| New batch start | Sponsor's existing codes | Result |
|---|---|---|
| Zero-padded | Has one padded width `W` | Must be exactly `W` digits |
| Unpadded | Has one padded width `W` | Must be at least `W` digits, allowing natural rollover |
| Zero-padded | Has only unpadded codes | Must be no longer than the shortest existing code |
| Unpadded | Has only unpadded codes | Accepted at any width |
| Either | No vouchers yet | Accepted; the first batch sets the width |

`VoucherCodeRange::isPadded()` and `widthConflict()` hold the pure rule. A code is padded only if its digit part has more than one digit and starts with `0`; a lone `0` is unpadded. `Voucher::codeWidthsForSponsor()` performs one aggregate query for the sponsor's shortest, minimum padded and maximum padded digit widths, excluding soft-deleted vouchers and codes that do not start with the sponsor's shortcode.

`VouchersController::storeBatch` calls that query inside its transaction and checks the width before checking overlap. If both rules fail, the width message is shown. Batches that pass both checks are inserted as before. Sponsors that already have multiple padded widths are not repaired: padded batches and unpadded batches shorter than their widest legacy width are refused, while an unpadded batch at least as wide as the widest existing padding can be added.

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
| `56849ec0` | Add per-sponsor padded width rule to VoucherCodeRange | none |
| `fd3e4c15` | Add Voucher::codeWidthsForSponsor query | none |
| `220ba6f3` | Refuse voucher batches that change a sponsor's padded width | yes |

`58f48a07`, `2ccc9c4f` and `202730ae` must ship together.
After the first alone, the form accepts typed padding while `storeBatch` still pads to 5.

## Tests

- **New, no database:** `tests/Unit/Support/VoucherCodeTest.php` and `VoucherCodeRangeTest.php` cover parsing, both patterns, the padding table and code generation.
- **sqlite:** `VoucherControllerTest` now holds only the validation failures for `storeBatch`. Four rejection cases were added.
- **MySQL:** the `storeBatch` success and overlap tests moved to `VoucherControllerMysqlTest`, because `scopeInDefinedRange` uses MySQL `REGEXP` and fails on sqlite. They are skipped where the `testing-mysql` connection is unavailable.
- **Also touched:** `AdminVoucherSearchRequestTest` (short code, anchoring) and `DeliveryControllerMysqlTest` (label).
- **Width guard:** `VoucherCodeRangeTest` covers padding detection and the conflict table; `VoucherModelTest` covers the aggregate query; the two voucher controller suites cover width refusals, first-batch width, rollover, overlap ordering and all-or-nothing outcomes.

The full suite passed in the `arcvservice-app-1` container with MySQL before the per-sponsor width guard was added: 1288 tests, 2 skipped.

On the host (sqlite, PHP 8.6), the earlier full-suite run had 2 errors and 33 skipped.
One error is `TradersPageTest::testTradersCsvExportContainsTraderData`, caused by a PHP 8.6 deprecation in `vendor/league/csv`.
The second was not identified. Neither appears in the container run.

After the width guard, focused checks passed: `VoucherCodeRangeTest` (40 tests, 61 assertions), `VoucherControllerTest` (11 tests, 64 assertions), `VoucherControllerMysqlTest` (15 tests, 134 assertions) and `ServiceRoutesTest` (4 tests, 262 assertions). `VoucherModelTest` also passed on sqlite (22 tests, 59 assertions). The MySQL controller and route checks ran in `arcvservice-app-1` with PHP 8.3.37; the full suite has not been rerun after the width guard.

## Known limits

- **A mistyped first batch sets the sponsor's width.** There is no admin undo; correcting the initial batch requires a database correction.
- **Sponsors already holding multiple padded widths are not repaired.** The creation guard refuses padded batches and unpadded batches shorter than their widest padded width, but leaves existing vouchers unchanged.
- **Two admins creating the first batch for a new sponsor at the same time could set different widths.** The transaction does not lock the sponsor.
- **`00001` - `100000` remains accepted.** It creates a 5-wide scheme that rolls over. The width check rejects it for an existing sponsor when that 5-digit start conflicts with the sponsor's established width; a new sponsor still accepts it and it can set the wrong width.
- **Two admins submitting overlapping batches at the same moment could both succeed.** `vouchers.code` has no unique index and the transaction does not lock the range. The exposure is the same as before.
- **Existing delivery labels are not backfilled.** Old rows keep labels such as `RVNT1 - RVNT500`.
- **Sorting by code string is unchanged.** `BundleController::create` and `Delivery::scopeOrderByRange` can mis-order at natural rollovers and across legacy mixed-width joins.
- **The `Voucher` static helpers remain as wrappers.** `DeliverySeeder`, controllers and tests still call them.

## Before deploying

Run both checks once against production before deploying. The first finds existing duplicate voucher numbers; the second finds sponsors that already have more than one zero-padded width. Neither check repairs the data.

```sql
SELECT sponsor_id, CAST(REGEXP_REPLACE(code, '^[A-Z]+', '') AS UNSIGNED) n, COUNT(*)
FROM vouchers
WHERE deleted_at IS NULL
GROUP BY sponsor_id, n
HAVING COUNT(*) > 1;
```

This query lists sponsors whose active voucher data already contains multiple padded widths:

```sql
SELECT v.sponsor_id,
       COUNT(DISTINCT LENGTH(v.code) - LENGTH(s.shortcode)) AS padded_widths
FROM vouchers v
JOIN sponsors s ON s.id = v.sponsor_id
WHERE SUBSTR(v.code, 1, LENGTH(s.shortcode)) = s.shortcode
  AND SUBSTR(v.code, LENGTH(s.shortcode) + 1, 1) = '0'
  AND LENGTH(v.code) > LENGTH(s.shortcode) + 1
  AND v.deleted_at IS NULL
GROUP BY v.sponsor_id
HAVING padded_widths > 1;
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
6. **Each area keeps one padded width.** Its first batch sets the width. For example, an area using 5-digit padded codes accepts `00501` - `01000` and an unpadded rollover such as `100000` - `100500`, but not `0000501` - `0001000` or `12` - `20`. The form explains the rejection:
   - Existing padded width: the message says "This area's vouchers are zero-padded to :width digits; type the start and end the same way. No vouchers were created." (`:width` is replaced with the established width, such as `5`.)
   - Existing unpadded codes: the message says "This area's vouchers have no leading zeros and the shortest has :width digits; a zero-padded start cannot be longer than that. No vouchers were created." (`:width` is replaced with the shortest existing width, such as `3`.)
   - Existing mixed padded widths: "This area already has vouchers zero-padded to more than one width, so new zero-padded or shorter batches cannot be added. No vouchers were created."
   - If an area already has 5- and 7-digit padded codes, a new padded batch gets the mixed-width message; existing records are not changed.
7. **The help text on the page has changed** to explain the above, with examples.

### Searching for a voucher

8. **Short codes can be found.** Search accepts 2 to 5 capital letters followed by 1 to 8 digits. It used to need at least 4 digits, so a code like `RAD7` could not be searched for.
9. **The whole entry must be a code.** Text that merely contains a code-like sequence is now rejected as badly formatted. Before, it passed the format check and was rejected only if no voucher had exactly that code. A stored code outside the format (a prefix over 5 letters, more than 8 digits, or trailing characters) can no longer be searched for.

### Deliveries

10. **New deliveries show full codes in their range.** A delivery reads `RAD0000001 - RAD0000500` rather than `RAD1 - RAD500`. Deliveries recorded before this change keep their old labels.

### Not changed

- Creating deliveries, voiding or expiring a range, and adding a range of vouchers to a bundle accept the same input and give the same results as before, apart from the delivery range label.
- Codes typed in lower case or with spaces are still tidied up on those forms.
