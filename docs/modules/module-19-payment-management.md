# Module 19 Payment Management

This checkout contains exact payment amount primitives and a provider verification interface. Payment collection requires an authoritative Module 18 billing integration.

## Money and capture evidence

`PaymentAmount` converts a decimal string to integer minor units using explicit currency precision. It rejects negative inputs, excess fractional digits and integer overflow before conversion. Currency codes must use three uppercase letters. The caller must resolve the actual currency and precision from the payable obligation. Zero is representable for balances and change. Provider requests require a positive amount.

Cash change is tendered minus accepted. For 20,000 RWF tendered and 18,500 RWF accepted at precision zero, change is 1,500 RWF. The implementation tests this calculation. A future cash workflow must derive the accepted amount under a bill lock and retain cashier attestation before issuing a receipt.

`ProviderPayment` represents an observation from an adapter. Its capture matcher checks the expected provider, merchant, request reference, transaction reference, currency, precision and minor units. Pending, authorized, failed, cancelled and expired observations cannot pass this check. The enum models provider observations. Persisted transitions, callback replay protection and allocation remain integration work.

## Settlement requirements

Billing must expose issued payable bills, stable versions, authoritative totals and a coordinated lock for settlement and bill mutations. On a split, only eligible child obligations may receive allocations. Session clearance needs complete order and bill evidence. Module 09 retains session closure and table release.

Outstanding balance must derive from the authoritative bill amount and active confirmed allocations, adjusted once for confirmed refunds and reversals. Complimentary settlement requires a supported accounting classification and approval. A confirmed late capture must retain any amount that cannot be allocated. Pending payments and authorization holds must stay out of received money. Reporting must group money by currency and distinguish receipt, refund, reversal, complimentary settlement and unallocated amounts.

Receipts, refund execution, reversals, reconciliation, reporting and cashier session management remain unavailable. Bank or terminal verification, complimentary settlement, cashier shifts and discrepancy resolution require approved workflows and scoped authority.
