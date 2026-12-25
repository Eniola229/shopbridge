# Stage 3 checklist

| Requirement | Where | State |
|---|---|---|
| Bundles | app/bundles, OrderService | Done, automated test |
| Related products | app/related | Done, automated test |
| Download history, resend, reset | CustomerDownloadController | Done, automated test |
| Suspension and reactivation emails | AccountStatusMail | Coded, real send NOT tested |
| Trial and subscription-change emails | - | NOT done: no subscriptions until Stage 4 |
| Media filters and page slots | Admin > Website media | Done for existing pages; no Blog or Careers pages yet |
| Verification link, 24 hours, resend | QueuedVerifyEmail | Tests pass; real email click on local and PXXL NOT done |
| Orders error | - | NOT confirmed: could not reproduce your error |
| Bookings | app/bookings, app/bookable | Done; 8 parallel requests for 1 place gave 1 booking |
| Availability check | app/availability, Admin > AI | Coded and tested with a stand-in model; real model NOT tested |
| Browser click-through of new screens | - | NOT done: pages render in tests, scripts syntax-checked only |
| Real R2 upload | - | NOT tested |

Test results: 19 tests, 166 assertions, pass on SQLite and MariaDB 10.11. Migrations and seeders run on an empty database.
The supplied project had no tests folder, so earlier tests named in the README were not run.
