# API reference

All endpoints live under `/api/` and return JSON. Same-origin (the SPA calls them).
If `APP_ACCESS_CODE` is set in `.env`, send it as header `X-Access-Code`.

### `GET /api/status.php`
Health + configuration. Returns the active provider, whether AI is ready, the DB
driver, the category taxonomy, and the guardrails.

### `GET /api/jobs.php`
List all jobs with `item_count`, `review_count`, `total_spend`.

- List response also includes `action_stats: { done, total }` (the dashboard's
  "Completed next actions" metric).

### `GET /api/jobs.php?id={id}`
One job with its `items` (full structured objects), a computed `summary`
(timeline, spend-by-category, materials, narrative, next actions), and the
persisted `actions[]` checklist (`{ id, text, done, done_at }`).

### `DELETE /api/jobs.php?id={id}`
Delete a job and its items (and its actions).

### `POST /api/ingest.php`
Organize a stream and/or photos **and save** as a job.
```json
{ "stream": "6/10 demo day...\n\nHome Depot receipt $1,284.50...",
  "job_name": "Maple St", "client": "Sarah", "address": "482 Maple St",
  "job_id": 3, "save": true,
  "images": [ { "name": "receipt.jpg", "mime": "image/jpeg", "data": "<base64>", "caption": "optional note" } ] }
```
`stream` and `images` are both optional but at least one is required. Up to 8
images, ≤ ~6 MB each. With a vision model the photo is read; otherwise it becomes
a `photo_documentation` item (or is extracted from its caption) flagged for a human.
Returns `{ job_id, items[], summary, provider, demo_mode }`.

### `POST /api/organize.php`
Same pipeline, **stateless** (nothing saved). Body: `{ "stream": "...", "images": [...] }`.

### `GET /api/actions.php?job_id={id}`
A job's next-action checklist + completion ratio `{ actions[], done, total }`.

### `POST /api/actions.php`
Toggle one action's done state. Body: `{ "id": 12, "done": true }`.
Returns `{ ok, id, done, stats: { done, total } }`.

### `GET /api/evaluate.php`
Runs the answer-key accuracy test. Returns per-provider `{ accuracy, correct,
checked, rows[] }` — always the `local` baseline, plus the active cloud provider
if a key is configured. Also returns `image_key[]` (the photographed Maple Street
documents + expected answers) and, when a vision model is active, `image_results`
with the field-by-field image score.

### `GET /api/samples.php`
The built-in messy sample streams (used by the "load sample" buttons).

---

### Item object (structured output contract)
See `src/support/Schema.php`. Keys: `category, category_confidence, title, summary,
occurred_at, vendor, amount, currency, line_items[], materials[], labor_hours,
workers[], phase, location, people[], follow_up_actions[], tags[], flags[],
compliance_notes`.

`flags` ⊂ `{ safety_review, missing_amount, low_confidence, possible_pii, needs_human }`.
