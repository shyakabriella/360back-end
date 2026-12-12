# Module 19 integration dependencies

| Dependency | Evidence in this checkout | Payment integration status |
| --- | --- | --- |
| Module 05 settings | Hotel currency, timezone, method flags, split and partial payment flags, refund approval and verification settings exist | Available settings. Ledger integration and authoritative currency precision are pending |
| Module 09 sessions | `SessionFinancialVerifier` is required at completion and cancellation. Missing bindings fail closed | Awaiting an authoritative order and settlement adapter |
| Module 11 payment requests | `request_payment` exists. The lifecycle uses `ServiceRequestResolutionVerifier` for verified resolution | Runtime routes present. Payment resolution remains pending |
| Module 12 assignments | Staff assignments and scoped permissions exist | Payment-specific grants and assignment checks remain pending |
| Module 13 order obligations | Commit `518635e` contains `OrderObligations` and a session verifier delegating to settlement | Missing from active branch. No order import performed |
| Modules 14 and 15 | Preparation modules are present | Complete session clearance still needs authoritative order obligations |
| Module 16 notifications | Runtime notification routes and outbox command exist. Payment requests are recognized operational events | Confirmed settlement event integration is pending |
| Module 17 timing | Runtime timing routes and commands exist. Payment request to session close is measured separately | Payment confirmation source is missing |
| Module 18 Billing | No billing module, migrations, tests, payment contracts or completion report found in this checkout or visible history | Blocks payable lookup, financial locks, ledger integration and settlement |
| External providers | No approved adapter, credentials or provider sandbox evidence supplied | MTN MoMo, Airtel Money, card processor and bank integration disabled |
| Policy | Existing flags express broad settings | Cash disbursement evidence, verification and reversal approvals, complimentary authorization, cashier shifts and reconciliation procedures need approved workflows |

## Provider activation

Implement `PaymentProvider` only with approved provider documentation. Supply configuration for the adapter identity, merchant mapping, sandbox endpoint and a secure secret reference. Illustrative configuration keys are `provider`, `merchant_account` and `secret_reference`. No runtime config entries were added. Keep credentials server-side and avoid raw card data, PINs and OTPs.

Verify provider-specific raw-body signatures, timestamps and replay guarantees as documented. Limit callback sizes and rates, and use verified TLS. Persist safe callback identifiers and outcomes and deduplicate under a database constraint. Use stable initiation references and inquire following uncertain results before retrying. Resolve an expected tenant and attempt before comparing capture evidence. Handle late captures and allocate under the same bill lock used by billing mutations. Perform provider HTTP outside database transactions.

Exercise sandbox initiation, status inquiry, signed callbacks, rejection paths, duplicate delivery and timeout recovery with the approved merchant before enabling a method. Refunds require a separate approved execution and verification contract. Accounting consumers should use committed financial events once a ledger exists. Fiscal integration needs approved jurisdiction-specific specifications and remains outside the current implementation.
