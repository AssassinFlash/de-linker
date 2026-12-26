# Domain glossary

## User

A WordPress/WooCommerce login identity. A user can represent one or more purchasing entities over time. User authentication does not by itself prove which entity a new inquiry belongs to.

## Customer entity

The actual legal or purchasing/signing主体 used for a commercial relationship. Each entity has its own profile and can own projects, inquiries, quotations and documents. A user can be associated with more than one entity when evidence and staff confirmation support that relationship.

## Group

A voluntary relationship between customer entities that belong to the same corporate group. Group membership never merges legal ownership, billing, inquiry privacy or quotation access.

## Project

A planning workspace belonging to one customer entity. A project may have many revisions, calculations and inquiries.

## Inquiry

A commercial request received through a public form, configurator, Genie handoff, landing page or account flow. Every inquiry is attached to a customer entity when the evidence is sufficient. An uncertain association remains in human review.

## Evidence

The normalized facts supporting an inquiry-to-entity association, such as an authenticated user, verified VAT number, exact email identity, company name, country or a staff decision. Evidence is retained with the decision.

## Match state

The lifecycle of an association decision. `confirmed` means the system has sufficient evidence, `needs_review` means a staff member must decide, and `unmatched` means no existing entity was selected yet.
