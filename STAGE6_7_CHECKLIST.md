# Stages 6 and 7: requirement check

"Built" means the code is written and syntax checked. Nothing here has been run inside Laravel yet.

| Requirement | State | File |
| --- | --- | --- |
| Sales agent: answers, search, compare, alternatives, upsell | Built | app/Services/Ai/SalesAgent.php |
| Orders, payment links, order status, human hand-over | Built | app/Services/Ai/SalesAgent.php |
| Voice notes, languages, photo search, preferences, sentiment | Built | app/Services/Ai/SalesAgent.php, AiRouter.php |
| Never invent prices | Built | SalesAgent::amountsAreKnown, tests/smoke/ai_smoke.php (passed) |
| Permissions and approval queue | Built | Permissions.php, AssistantController.php |
| Setup by chat: business details, policies, personality, products | Built | SetupChatController.php |
| Setup by chat: logo, product images, payments, shipping, channels | **Not built in chat** (set by hand on the existing screens) | - |
| Models per task, backups, temperature, tokens, timeout, encrypted keys | Built | Admin/AiController.php, Models.php |
| Test connection | **Chat models only** | AiRouter::testModel |
| Separate models for translation, sentiment, recommendations | **Not built**: done by the sales conversation model | - |
| Business reports task | **Not built** (later stage) | - |
| Usage, cost, errors, speed, instruction version | Built | CallLog.php, admin/ai/usage.blade.php |
| Global and provider switches, emergency stop | Built | Admin/AiController.php |
| Spending caps (platform, account, plan), 80% email | Built | Spend.php, AiCapMail.php |
| Images and product descriptions | Built | StudioController.php |
| Video: storyboard, scenes, redo, voice, captions, joining | Built | Videos.php, VideoController.php |
| Video plan limits, reserve, settle, refund | Built | Videos.php, Spend.php, PlanLimits.php |
| Worst-case cost on the plan form | Built | Admin/PlanController.php |
| AI files copied to R2 by queued jobs | Built | Media/MediaPipeline.php, RunAiMedia.php |

## Test results
- PHP syntax check of changed and new files: passed.
- tests/smoke/ai_smoke.php: 9 of 9 passed.
- tests/Feature/AiLimitsTest.php: written, not run.
- Not tested: migrations, the SQL file on MySQL, screens, real AI providers, R2, Brevo email.
