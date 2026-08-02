# Design decisions

Why the project is the way it is. Kept short on purpose — one place to point at
in review when someone asks "why did you do it this way?"

## Chosen build
Option C — The Job Organizer.

## Problem statement
Contractors receive job information as scattered messages, receipts, photo
captions, delivery notices and status updates. This tool turns that messy stream
into a structured timeline, highlights open actions, and keeps a supporting
excerpt for every fact so a human can review the result fast.

## Input
Free-form text (one or more job updates) and/or photos — receipts, inspection
cards, delivery slips, site pictures.

## Output fields
Per item: `category`, `date`, `people`, `location`, `amount`/`currency`, `title`,
`summary`, `follow_up_actions`, `phase`, `tags`, `confidence`, `flags`,
`compliance_notes`, `source excerpt`. Per job: timeline, spend-by-category,
materials tally, phases, next-actions checklist, narrative summary, warnings.

## Rules we committed to
- **Never invent facts.** A missing value is `null` plus a flag — never a guess.
- **Dates must be grounded.** A date is only trusted if it's written in the item
  itself; otherwise it's dropped and flagged `date_unverified` (`Compliance::groundDate`).
- **Temperature 0.** Reproducible output, so the accuracy number means something.
- **Guardrails in code, not just the prompt.** `Compliance.php` re-checks safety,
  money, PII and dates regardless of what the model returned.

## Key technical decision — dates
Dates were the weakest field: invented years (`7/27` → a full date) and inherited
dates (an undated line taking the date of the line above). Rewriting the prompt
rule stopped invented years but never moved inheritance — the model reads a dated
line as a heading for the block under it. Enforcing it in code fixed it. The wider
lesson, and the one worth saying out loud: **a rule the model has to remember is
weaker than a rule the pipeline enforces.** (Full write-up in the README.)

## Two-prototype approach
The team built two complementary prototypes for Option C: this deployable PHP/MySQL
web product, and a Python/Streamlit prototype focused on measurement (a reusable
scorer, a Pydantic schema, a `pytest` suite). They share the same rules above, and
the strongest ideas from each — the web product's UI/deployment/vision path and the
Python side's scoring discipline and date-grounding — are reflected here.

## How we judge correctness
An item is correct when its category, extracted facts, action flag and source
excerpt agree with the input without invented information. The answer key lives in
`data/samples/SampleData.php` and is scored field by field by the Accuracy page and
`scripts/score.php`. Arguable category calls are settled by changing the answer key,
not the code, so the intended reading is written down.

## Not in scope
Not production-ready, not legal/financial/engineering advice, and it never touches
real Foreman data — every sample is invented.
