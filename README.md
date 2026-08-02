# 🗂️ Job Organizer — AI that tidies a contractor's messy job stream

**Foreman VTSP · Technical Project · Option C — The Job Organizer**

Contractors run their jobs on a messy pile of texts, photos, receipts and scribbled notes.
**Job Organizer** takes that raw stream and, using an LLM, automatically:

1. **Splits** it into individual items,
2. **Categorizes** each one (progress update, material purchase, delivery, inspection, safety incident, change order, …),
3. **Extracts the key details** into a fixed, predictable JSON shape (dates, vendors, amounts, materials, labor hours, people…),
4. **Builds a tidy timeline and job summary** — with hard numbers (spend, labor, phases, open issues), and
5. **Flags what a human must check** (safety, permits, missing money, possible PII) under explicit construction-industry guardrails.

> **Input:** free-form text / notes / photo captions / receipts / schedules
> **Output:** clean, structured JSON + a timeline + a summary — the same shape every time.

Live demo target: **https://vtsp.vidhaanjain.com/**

---

## ✨ Why it's built this way

| Requirement | Decision |
|---|---|
| Must deploy to **any** Hostinger plan with no build step | **PHP + MySQL** backend, plain **HTML/CSS/JS** frontend — zero dependencies |
| Must work **before** an API key is added | Rule-based **local** engine (demo mode) returns the *same* JSON contract as Claude |
| Must be **honest about accuracy** | Built-in field-by-field **accuracy test** vs a hand-written answer key (rule-based vs Claude, before/after) |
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

---

## 🧠 How the pipeline works

```
raw stream
   │  Chunking.php        split into individual items
   ▼
Preprocessor.php          clean text, normalize dates & amounts
   ▼
Retriever.php (RAG)       find nearest category exemplars  ── data/vectordb/categories.json
   ▼
Templates.php → ModelFactory → ClaudeClient | GptClient | LocalLLM
   ▼  (one JSON object per item)
ResponseParser.php        extract + repair + validate against Schema
   ▼
Compliance.php            enforce guardrails (safety / money / PII)
   ▼
Db.php                    store  →  Aggregator.php + Chain.php  →  timeline + summary
```

Switching the model is a **one-line** change in [`config/model_config.yaml`](config/model_config.yaml)
(`active_provider: claude | openai | local`). No API key? It automatically falls back to `local`.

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

**13 categories · trade-phase vocabulary · review flags:** `safety_review`, `missing_amount`, `low_confidence`, `possible_pii`, `needs_human`.

---

## 🛡️ Guardrails (construction industry)

**Can do:** read messy input, categorize, extract, copy figures *exactly*, build the timeline, flag risks.
**Cannot do:** invent money/dates, give legal/engineering/code rulings, approve payments or sign anything,
diagnose OSHA violations authoritatively, or expose PII. When in doubt it returns `null` and **flags for a human**.

> This tool organizes information only. It is **not** legal, financial, or engineering advice.

---

## ✅ Accuracy testing

`api/evaluate.php` (and the **Accuracy** page) run a hand-written 10-item **answer key** through the
pipeline and score it **field by field**, reporting a real percentage — and a **before/after** lift
when you enable Claude vs the rule-based baseline. That's the honest number, not "looks about right."

---

## 📚 Docs

- [`docs/SETUP.md`](docs/SETUP.md) — local setup + configuration
- [`docs/DEPLOY_HOSTINGER.md`](docs/DEPLOY_HOSTINGER.md) — **step-by-step deploy to vtsp.vidhaanjain.com**
- [`docs/STRUCTURE.md`](docs/STRUCTURE.md) — file structure mapped to the GenAI reference image
- [`docs/API.md`](docs/API.md) — REST endpoint reference

---

*Built for the 2026 Venture & Tech Summer Program. Sample data is fictional — no real customer data is used.*
