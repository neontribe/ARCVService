# Known Issues

Bugs that are known about but not yet fixed. Remove an entry when its fix is merged.

Status checked against the current branch. Removed: "Disabling a trader does not log out its users"
(`TradersController::update` now revokes each token in the `tokens` relation and its refresh tokens;
`AuthFlowTest::testDisablingTraderRevokesItsUsersTokens` covers it).

## Voucher history email: partly fixed, still fails or misleads in edge cases

**Where:** `app/Voucher.php` (`getMinMaxVoucherDates`), `app/Mail/VoucherHistoryEmail.php`,
`app/Http/Controllers/API/TraderController.php` (`emailVoucherHistory`).

**Affects:** `POST api/traders/{trader}/voucher-history-email`

### Status on the current branch

- **Fixed:** `getMinMaxVoucherDates()` returns `[null, null]` for an empty collection and skips
  vouchers with no `paymentPendedOn`. A request with no `submission_date` for a trader with no
  confirmed vouchers no longer returns a 500 from that helper.
- **Fixed:** both email templates (`voucher_history_email`, `voucher_history_email_textonly`) say
  "There are no voucher payment records" (with the requested date, if any) when the attached report
  is empty. Covered by `tests/Unit/Views/VoucherHistoryEmailTest.php`.
- **Fixed:** `VoucherHistoryEmail` now uses `$v->paymentPendedOn?->created_at?->format(...)`, so a
  confirmed voucher with no `payment_pending` state record is skipped instead of throwing.
- **Low priority:** the endpoint still sends an email with an empty attachment for an empty history.
  The market app hides the email buttons when there are no payment records, so a user has no
  legitimate way to reach this case from the UI; only a direct API call can. The 'no records' email
  template covers it. A 404 would be a silent failure in the app (see "Market app assessment" below).
- **Fixed:** the CSV (`TraderController::createVoucherListFile`) and the email now both filter by
  `paymentPendedOn->created_at`, the same date the CSV prints as `pended_on`. Previously the CSV
  filtered by `updated_at`. Covered by `testEmailVoucherHistoryCsvAndEmailAgreeOnDate`, which fails
  with the old filter.
- **Fixed:** regression tests in `tests/Unit/Controllers/Api/TraderControllerTest.php` cover the
  empty history (`testEmailVoucherHistoryEmptyHistory`), a voucher missing its `payment_pending`
  record (`testEmailVoucherHistoryVoucherMissingPaymentPendingState`) and
  `getMinMaxVoucherDates()` edge cases (`testGetMinMaxVoucherDatesEdgeCases`). The missing-state test
  has not been confirmed to fail without the `?->` fix.

### Reproduce (previously crashed; now skipped, covered by a regression test)

1. Create a trader with a confirmed voucher that has no `payment_pending` state record.
2. As an attached API user, `POST api/traders/{trader}/voucher-history-email` with a `submission_date`.
3. Before the fix the mail build threw on the null `paymentPendedOn`; it now skips that voucher.

### Market app assessment of a 404 for empty history

- Axios rejects a 404 and the error is logged to the browser console. The server's message is not
  shown to the user and no new feedback is displayed, so any previous message stays visible.
- The email handler in `src/pages/AccountPage.vue:256` passes no error callback, so
  `src/services/netMgr.js:77` falls back to its default logging handler. The generic "Something went
  wrong" message in the page's success callback does not handle a normal 404.
- If the page already has no payment records, it shows "You don't have any payment records yet" and
  hides the email buttons, so an empty full history is mostly unreachable from the UI. The case that
  can still occur is a dated request that matches no vouchers.
- Consequence: returning a 404 (or 422) is not a user-visible fix by itself. It needs a market app
  change (an error callback on the email request that shows `response.data.message`) and must ship
  together with it. Until then a 404 is a silent failure, which is worse than the current email that
  says there are no records.

### Suggested fix

- Decide the empty-history behaviour (see above); the current tests pin "send an email with the
  'no records' message", so update them if that changes.
- Confirmed by the market team: a 200 response with a non-empty `message` is shown on the account
  page as a success message (`AccountPage.vue:262`); a missing or empty `message` shows nothing.
  The success message must therefore never be empty.
- Recommended: leave the behaviour as it is (200, email sent, existing message). Optionally return a
  distinct 200 `message` for an empty report; it would display without a frontend change. Not
  required, because the UI cannot trigger the case.
- If a 404/422 is preferred, add the error callback in `AccountPage.vue` first or at the same time.

### Workaround in tests

`TraderControllerTest::setUp()` gives trader 1 confirmed vouchers. Tests that post to this route use
that trader. The empty-history and missing-state tests change the trader's vouchers or states
themselves.

## `api/login/refresh` returns a wrapped response, and 200 on failure

**Where:** `app/Http/Controllers/API/Auth/LoginController.php` (`refresh`).

**Affects:** `POST api/login/refresh` (route `api.login.refresh`), used by the market app to renew
its access token.

### Symptom

- A successful refresh returns the new tokens one level down, under `original`, instead of at the
  top level like `api/login` does:
  `{"headers":{},"original":{"access_token":...,"expires_in":...,"refresh_token":...},"exception":null}`.
- A failed refresh (unknown, missing, reused or revoked refresh token) returns `200 OK` with
  `{"headers":{}}`. The OAuth error and its 4xx status are lost, so a client can't tell the refresh
  failed except by the missing tokens.

### Cause

`LoginProxy::attemptRefresh()` already returns a response object (a `JsonResponse` on success, the
OAuth server's error response on failure). `refresh()` wraps it again:

```php
return response()->json($this->loginProxy->attemptRefresh());
```

so the response object itself is JSON-encoded, exposing its public properties. `login()` returns the
proxy's response directly and is not affected.

The controller is unchanged by the Laravel 13 upgrade; it was found while adding auth-flow tests and
was not re-run on the Laravel 12 baseline.

### Reproduce

1. `POST api/login` to get a `refresh_token`.
2. `POST api/login/refresh` with `refresh_token=<that token>`: the tokens are under `original`.
3. Repeat step 2 with the same token: `200` with `{"headers":{}}`.

### Suggested fix

- Return `$this->loginProxy->attemptRefresh()` directly, as `login()` does. Check with the market app
  team first: if the app reads `original.access_token`, it has to change at the same time.
- `tests/Feature/Api/AuthFlowTest.php` pins the current behaviour (`testRefreshIssuesNewWorkingTokens`,
  `assertRefreshRejected()`). Change them to expect top-level tokens and a 4xx on failure.
  
### Human analysis of frontend client

This would break the current frontend unless deployed together. In src/services/netMgr.js:383, it explicitly reads refreshData.data.original. With top-level tokens, it would treat a successful refresh as a failure and log the user out when their access token expires.
The new 4xx failure response also needs frontend handling: the existing timeout logout is triggered by the old empty 200 response, while the error callback only rejects. The shared interceptor could also attempt another refresh on certain 401 errors. The refresh request should be excluded from that retry logic and failures should trigger the intended logout.
There is an existing related issue: apiPost does not return its Axios promise, so the interceptor cannot properly wait for the refresh and propagate the retried request.

## The `refresh_token` cookie is never sent

**Where:** `app/Http/Controllers/API/Auth/LoginProxy.php` (`proxy`, `logout`), `app/Http/Kernel.php`
(`api` middleware group).

**Affects:** `POST api/login`, `POST api/login/refresh`, `POST api/logout`.

### Symptom

Responses from the login routes carry no `refresh_token` cookie, although `LoginProxy` queues an
HttpOnly one for 7 days, and logout queues one to forget it.

### Cause

`LoginProxy` uses `cookie->queue()`. Queued cookies are only attached by the
`AddQueuedCookiesToResponse` middleware, which is in the `web` group but not in the `api` group, so
the queued cookies are dropped. `attemptRefresh()` reads the refresh token from the request body, with
the cookie read commented out, so the market app already works without the cookie.

Found while adding auth-flow tests; not caused by the Laravel 13 upgrade.

### Reproduce

`POST api/login` with valid credentials and inspect the response headers: there is no `Set-Cookie`
for `refresh_token`.

### Suggested fix

- Decide whether the cookie is wanted. If not, remove the `cookie->queue()` calls from `LoginProxy`.
  If it is, add `AddQueuedCookiesToResponse` (and `EncryptCookies`) to the `api` group, and check the
  market app's CORS and credentials settings.
- `tests/Feature/Api/AuthFlowTest.php::testLoginDoesNotSendQueuedRefreshTokenCookie` pins the current
  behaviour.
  
### Human analysis of frontend client

Removing the unused cookie queueing should not affect this frontend: it stores tokens in local storage and sends the refresh token in the request body (src/services/netMgr.js:374–381).

Enabling the cookie should not require a frontend change if the body-based flow remains unchanged, but the cookie will not automatically become the app’s refresh mechanism. Cross-origin cookie use would require checking Axios credentials, backend CORS, and cookie attributes; the current Axios configuration does not set
withCredentials.

## Store dashboard does not display flashed error messages

**Where:** `resources/views/store/dashboard.blade.php`.

**Affects:** Store dashboard redirects that flash `error_message` or validation `$errors`, including
the batch-print empty-centre path and the "User has no Centre" path.

### Symptom

The redirect reaches the dashboard, but the user sees no explanation for why the action did not
continue. The view currently renders the navigation without displaying either the flashed
`error_message` or the validation error bag.

### Reproduce

Log in as a centre user whose centre has no active registrations and request
`store.registrations.print`, or use the existing "User has no Centre" path. The browser lands on the
dashboard without showing the corresponding message.

### Suggested fix

- Render the flashed message and validation errors on the Store dashboard.

