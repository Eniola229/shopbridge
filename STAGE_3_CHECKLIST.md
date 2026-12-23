# Stage 3 checklist (not complete yet)

| Requirement | State | Where |
|---|---|---|
| Stock tracking, low-stock alerts | Done, tested | Inventory |
| Variations on orders | Done, tested | New order |
| Create, view, update, cancel orders; status history | Done, tested | Orders |
| Search, filters, export | Done, tested | Orders, Customers, Inventory |
| Internal notes, status emails | Done, tested with fake mail | Order page |
| Refunds | Status and stock only; money comes in Stage 4 | Order page |
| Customer profiles, tags, history | Done | Customers |
| Discount codes (percent, fixed), tax per country | Done, tested | Discounts, Business |
| Digital delivery, limits, expiry | Done; upload to R2 not tested | Product > Files |
| Product bundles and related products | NOT DONE | |
| Customer download history screen for the shop | NOT DONE (counts are stored) | |
| Hosted checkout and payment links | NOT DONE, needs payment providers | Stage 4 |
| Free-shipping codes | NOT DONE, needs shipping | Stage 4 |
| More stores per user according to plan | NOT DONE, needs plans | Stage 4 |
| Real Brevo send for each new email | NOT DONE, needs your key | |
| Click through in a real browser | NOT DONE | |

Test results: 12 tests, 90 assertions, all passing on SQLite and MariaDB 10. SQL file matches the migration.
