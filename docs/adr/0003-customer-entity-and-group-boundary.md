# Customer entities remain separate from users and corporate groups

Date: 2026-12-20. Status: accepted for implementation. Owner: Codex.

## Decision

The de-linker commercial domain distinguishes a WordPress user, a customer entity and a corporate group.

A customer entity is the actual procurement or signing subject. It owns projects, inquiries, quotations and private documents. A corporate group is only a relationship between entities. Group membership does not merge ownership, billing, privacy or access control.

A user can be related to more than one customer entity. The system records the evidence and match state for every association. Strong evidence can confirm automatically. Conflicting or incomplete evidence remains `needs_review` for staff confirmation. An email address alone is never enough to transfer an inquiry or private document.

All intake channels write through one customer-domain association boundary. Authenticated account and exact verified identifiers can produce a confirmed association. New or ambiguous submissions create an inquiry association record and continue the core receipt path immediately. Any later enrichment or staff review runs independently.

## Consequences

WooCommerce users, orders and existing account privacy rules remain authoritative for authentication and immediate access. The customer-domain tables add a normalized commercial relationship layer without changing old order ownership in place.

Every channel can be reconciled to one entity without copying its own matching rules. Entity and group identifiers are opaque and stable. The matching evidence is retained for audit, while raw credentials and unnecessary personal data stay out of the relationship key.

Existing records are migrated lazily when they are read or touched. No historical inquiry is reassigned solely from an email heuristic. A staff confirmation is required whenever a candidate conflicts with an existing entity.

## Alternatives rejected

Using the WordPress user ID as the customer identity was rejected because one buyer can use multiple channels and one user can act for multiple procurement entities.

Merging subsidiaries into one group profile was rejected because it would break billing ownership, quotation privacy and customer-specific project histories.

Using email-domain or company-name matching as an automatic transfer rule was rejected because shared domains, changed names and unverified contact addresses create false ownership.
