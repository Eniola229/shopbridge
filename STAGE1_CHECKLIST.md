# Stage 1 checklist

"Written" means the code exists. It does **not** mean it has been run: Laravel was not available where this
was built. Tick the last column as you test.

| Requirement | State | Where to see it | Tested by you |
|---|---|---|---|
| Project setup, .env.example, PXXL notes | Written | README, .env.example | [ ] |
| Database with UUID keys and seeders | Written | database/ | [ ] |
| Register, log in, log out | Written | /register, /login | [ ] |
| Email verification, password reset | Written | /verify-email, /forgot-password | [ ] |
| Google sign-in, safe account linking | Written | /login | [ ] |
| Country captured on first sign-in | Written (needs Cloudflare header, or chosen in profile) | /app/profile | [ ] |
| Profile: name, email, password, avatar, time zone, currency, theme, marketing | Written | /app/profile | [ ] |
| Optional user two-factor | Written | /app/profile | [ ] |
| Rate limits on sign-in forms | Written | AppServiceProvider | [ ] |
| Multi-tenancy (scopes and policies) | Written | Models/Concerns, Policies | [ ] |
| Business team roles and invitations | Written | /app/team | [ ] |
| Admin login, own cookie, required 2FA, lock-out, IP list | Written | /admin/login | [ ] |
| Admin invite, resend, revoke, role, suspend, reactivate, sign out, reset 2FA, activity | Written | /admin/team | [ ] |
| Suspend users with a reason | Written | /admin/users | [ ] |
| Roles seeded and editable | Written (own tables, not spatie) | /admin/roles | [ ] |
| Audit log with search, filters, before/after | Written | /admin/audit-log | [ ] |
| Core settings | Written | /admin/settings | [ ] |
| Legal pages: full drafts, versioned, editable, accepted at sign-up | Written, needs legal review | /admin/legal | [ ] |
| Brevo API, queued, status, webhooks, suppression | Written, **no real send yet** | /admin/settings | [ ] |
| R2 uploads: presigned, multipart, type check, cleanup | Written, **not tried against R2** | profile, products | [ ] |
| Admin website media manager | **Not built** (proposed: Stage 2) | | |
| Editable email templates | **Not built** | | |
| README documentation | Done | README.md | |
| Migrations on empty database, all tests | **Not run** | `php artisan migrate`, `php artisan test` | [ ] |
| Click through every screen and role | **Not done** | | [ ] |
| Real Brevo email for each feature: verify, reset, welcome, email change, team invite, admin invite, admin reset, contact | **Not done** | | [ ] |
| Meta business verification applied for | **Yours to do** | developers.facebook.com | [ ] |
