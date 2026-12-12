# Module 19 API availability

Module 19 currently exposes zero HTTP endpoints. The provider interface is internal PHP. There is no accepted HTTP request format or successful payment response. Frontends should keep collection, verification, receipt and refund actions unavailable against this checkout.

When the bill and payment stores are integrated, employee APIs must enforce tenant, outlet, active employment and granular permissions. Customer reads and payment initiation must enforce the payable bill's session and participant ownership. Initiation must take a stable idempotency key and identify the server-owned bill version. Provider callbacks must resolve a configured provider and merchant plus the original recorded attempt. Financial totals and capture status must come from trusted records. Use scoped public identifiers and bounded reads for payment history, receipts and reports.
