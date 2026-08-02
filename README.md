# 🗂️ Job Organizer — AI that tidies a contractor's messy job stream

**Foreman VTSP · Technical Project · Option C — The Job Organizer**

Contractors run their jobs on a messy pile of texts, photos, receipts and scribbled notes.
**Job Organizer** takes that raw stream and, using an LLM, automatically:

1. **Splits** it into individual items,
2. **Categorizes** each one (progress update, material purchase, delivery, inspection, safety incident, change order, …),
3. **Extracts the key details** into a fixed, predictable JSON shape (dates, vendors, amounts, materials, labor hours, people…),
4. **Builds a tidy timeline and job summary** — with hard numbers (spend, labor, phases, open issues), and
5. **Flags what a human must check** (safety, permits, missing money, possible PII, unverifiable dates) under explicit construction-industry guardrails.

> **Input:** free-form text / notes / photo captions / receipts / schedules / **photos**
> **Output:** clean, structured JSON + a timeline + a summary — the same shape every time.

Live demo: **https://vtsp.vidhaanjain.com/**

---

## 👀 The one sentence

> A contractor's job record arrives as scattered texts, receipts and photos.
> This turns that stream into a structured, reviewable timeline — and we can tell
> you, field by field, how often it gets each detail right.

The second half of that sentence is the point. Plenty of tools look good on one
input; the value is putting an honest number on it and being clear about what
still needs a human.

---

## ✨ Why it's built this way

| Requirement | Decision |
|---|---|
| Must deploy to **any** Hostinger plan with no build step | **PHP + MySQL** backend, plain **HTML/CSS/JS** frontend — zero dependencies |
| Must work **before** an API key is added | Rule-based **local** engine (demo mode) returns the *same* JSON contract as Claude |
| Must be **honest about accuracy** | Built-in field-by-field **accuracy test** vs a hand-written answer key (rule-based vs Claude, before/after) — on text **and photos** |
| Must **never invent facts** | Missing values return `null` + a flag; a date is dropped unless it's written in the item itself (`Compliance::groundDate`) |
| Must be **safe** for a regulated industry | Guardrails enforced in the **prompt _and_ in code** (`Compliance.php`) |
| Must match the **GenAI project structure** | `config/ · data/ · src/{core,prompts,rag,processing,inference} · docs/ · scripts/` — see [`docs/STRUCTURE.md`](docs/STRUCTURE.md) |

---

## 🚀 Quick start (local, 60 seconds)

```bash
cd job-organizer
cp .env.example .env          # then paste your ANTHROPIC_API_KEY (optional — demo mode works without it)
php -S localhost:8000         # PHP 8.0+ with pdo_sqlite + curl
# open http://localhost:8000
```

No PHP installed? Just open `index.html` directly — the frontend falls back to an
offline demo engine so you can click through the whole experience.

Docker instead:

```bash
docker compose up --build     # http://localhost:8080  (app + MySQL)
```

**Model:** the pipeline defaults to **Anthropic Claude** (`config/model_config.yaml → active_provider: claude`).
Set `ANTHROPIC_API_KEY` in `.env` and it runs on Claude with no other changes; leave it blank and it runs the rule-based engine.

---

## 🧠 How the pipeline works

```
raw stream / photos
   │  Chunking.php        split into individual items
   ▼
Preprocessor.php          clean text, normalize dates & amounts
   ▼
Retriever.php (RAG)       find nearest category exemplars  ── data/vectordb/categories.json
   ▼
Templates.php → ModelFactory → ClaudeClient (text + vision) | GptClient | LocalLLM
   ▼  (one JSON object per item)
ResponseParser.php        extract + repair + validate against Schema
   ▼
Compliance.php            enforce guardrails: safety / money / PII / date-grounding
   ▼
Db.php                    store  →  Aggregator.php + Chain.php  →  timeline + summary + next-actions
```

Switching the model is a **one-line** change in [`config/model_config.yaml`](config/model_config.yaml)
(`active_provider: claude | openai | local`). No API key? It automatically falls back to `local`.

Two design choices worth calling out:

- **Temperature 0.** The same input gives the same output twice, so the accuracy number is reproducible instead of drifting between runs.
- **Some rules are enforced in code, not just asked for in the prompt.** The clearest example is dates (below) — a rule the pipeline enforces beats a rule the model has to remember.

---

## 🗂️ What it captures (the structured output contract)

Every item becomes this exact shape (see [`src/support/Schema.php`](src/support/Schema.php)):

```json
{
  "category": "material_purchase",
  "category_confidence": 0.97,
  "title": "Drywall & screws from Home Depot",
  "summary": "Purchased 40 sheets of 5/8\" drywall and 5 boxes of screws for $842.19.",
  "occurred_at": "2024-06-14",
  "vendor": "Home Depot",
  "amount": 842.19, "currency": "USD",
  "line_items": [ { "description": "5/8\" drywall", "quantity": 40, "unit": "sheet", "unit_price": null, "total": null } ],
  "materials": ["5/8\" drywall", "drywall screws"],
  "labor_hours": null, "workers": [], "phase": "drywall",
  "location": null, "people": ["Mike"],
  "follow_up_actions": [], "tags": ["drywall","receipt"],
  "flags": [], "compliance_notes": null
}
```

**13 categories · trade-phase vocabulary · review flags:** `safety_review`, `missing_amount`, `low_confidence`, `possible_pii`, `needs_human`, `date_unverified`.

---

## 🛡️ Guardrails (construction industry)

**Can do:** read messy input and photos, categorize, extract, copy figures *exactly*, build the timeline, flag risks.
**Cannot do:** invent money/dates, give legal/engineering/code rulings, approve payments or sign anything,
diagnose OSHA violations authoritatively, or expose PII. When in doubt it returns `null` and **flags for a human**.

> This tool organizes information only. It is **not** legal, financial, or engineering advice.

---

## ✅ Accuracy — how we know it works

"Looks about right" is not a result. The **Accuracy** page (and `api/evaluate.php`) run a
hand-written **answer key** through the pipeline and score it **field by field**, reporting a
real percentage — plus a **before/after** lift when Claude is enabled vs the rule-based baseline.

- **Text answer key** — individual job items with the fields that matter (category, amount, vendor, date, safety flag).
- **Image answer key** — the *same* Maple Street job as **photographed documents** (a receipt, an inspection card, a delivery slip, an incident note). With a vision model these are read and scored just like text; in demo mode the photos and expected answers are shown with a note that image scoring needs a key.
- **The `source_excerpt` is checked against the input, not the answer key** — the wording is the model's choice, but a quote that isn't in the input is a fabrication.

Report the denominator every time you cite the number: a field-accuracy percentage on *N* samples
you wrote is not an industry benchmark, and per-document ("samples with zero errors") is a harder,
more honest cut of the same data.

### The date experiment (why some rules live in code)

Dates were the weakest field in the team's testing, failing two ways: an **invented year**
(`7/27` → `2026-07-27`) and an **inherited date** (an undated line taking the date of the line above).

| Attempt | Result on the Python sibling's 125-field key |
|---|---|
| Baseline | 112/125 (90%) |
| Rewrote the prompt rule | 115/125 (92%) |
| Checked the date against the item's *excerpt* | 112/125 (90%) — **made it worse** |
| Checked the date against the item's *source line* | **118/125 (94%)** |

The prompt stopped invented years but never moved inheritance — the model reads a dated line as a
heading for the block underneath. The fix that worked was **twenty lines of code**: drop any date
that isn't written in the item it belongs to. That rule now lives in this project too as
[`Compliance::groundDate`](src/support/Compliance.php) (and its JS mirror), so an inherited or
hallucinated date is nulled and flagged `date_unverified` rather than trusted.

**The lesson:** a rule the model has to remember is weaker than a rule the pipeline enforces.

---

## 🧪 Tests

```bash
php tests/pipeline_test.php     # offline; no API key needed
php scripts/score.php           # field-by-field accuracy from the CLI (add --claude to score Claude too)
```

Covers extraction, the guardrails (safety, never-invent-money, date-grounding), stream splitting +
aggregation, JSON repair, the image stub, and the accuracy harness.

---

## 🤝 About this submission

Our team built **two complementary prototypes** for Option C, and this repo is the deployable product half:

- **This repo — Job Organizer (PHP + MySQL web app).** A polished, hostable product: orange-themed UI, photo upload with vision extraction, a job timeline, a checkable next-actions list, a live accuracy page, and one-folder deployment to Hostinger.
- **The Python / Streamlit sibling prototype.** Follows the guideline's suggested toolkit and is where the **measurement methodology** was pushed hardest — a reusable scorer, a hand-written answer key, a Pydantic-validated schema, a `pytest` suite, and the date experiment above.

Both share the same design rules — missing-data returns `null`, temperature 0 for reproducibility,
and code-enforced date-grounding — so the strongest ideas from each side are reflected here.

---

## 📚 Docs

- [`docs/SETUP.md`](docs/SETUP.md) — local setup + configuration
- [`docs/DEPLOY_HOSTINGER.md`](docs/DEPLOY_HOSTINGER.md) — **step-by-step deploy to vtsp.vidhaanjain.com**
- [`docs/STRUCTURE.md`](docs/STRUCTURE.md) — file structure mapped to the GenAI reference image
- [`docs/API.md`](docs/API.md) — REST endpoint reference
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — design decisions + problem statement
- [`docs/PRESENTATION.md`](docs/PRESENTATION.md) — Demo Day script
- [`CHANGELOG.md`](CHANGELOG.md) — version history

---

*Built for the 2026 Venture & Tech Summer Program. Sample data is fictional — no real customer data is used.*
