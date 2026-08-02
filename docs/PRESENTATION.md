# Demo Day script — Job Organizer (Option C)

For a **~10-minute talk + 5 minutes of questions**. Lead with the problem and a
live demo, then spend your best minutes on the accuracy measurement. If you only
get 5 minutes, cut sections 4 and 6 and run a single sample.

## The one sentence (first 15 seconds)

> A contractor's job record arrives as scattered texts, receipts and photos.
> This turns that stream into a structured, reviewable timeline — and I can tell
> you, field by field, how often it gets each detail right.

## Slide / beat plan

| # | Beat | Time | Purpose |
|---|---|---|---|
| 1 | Title + one sentence | 0:30 | Frame it |
| 2 | The problem | 1:00 | Why a contractor cares |
| 3 | **Live demo** | 3:30 | Show it works |
| 4 | How it works | 1:30 | Show you understand it |
| 5 | **How we measure it** | 2:00 | The differentiator |
| 6 | The date experiment | 1:00 | Proof of rigor |
| 7 | What's left | 0:30 | Honesty + next steps |

## 2. The problem (1:00)
Describe the real input: a 9pm client text, a receipt photo with no date, "lopez
said he might swing by thursday," a delivery with no firm date. The cost: none of
it is searchable, nothing is a record, and the details that matter for billing
and disputes live in someone's phone. **Land this line:** the hard part isn't
summarizing the text — it's knowing which details are actually in there and which
ones you'd be inventing.

## 3. Live demo (3:30) — run the real site
1. Open **https://vtsp.vidhaanjain.com/**. The dashboard shows real numbers:
   jobs, items organized, recorded spend, need-review, completed next-actions.
2. Open **Maple Street Kitchen Remodel**. Point at exactly three things:
   - **The timeline** — nine messy updates in order.
   - **The summary card** — spend by category, materials, phases, the safety banner.
   - **The Next actions tab** — check one off; the dashboard metric moves.
3. Go to **Organize** → paste the Cedar Ave sample (or a fresh one) → **Organize**.
   While it runs, say what it's doing: split, categorize, extract, quote the source.
4. **Do the honest bit:** show an item where a value came back `null` (a missing
   amount or an unverifiable date, flagged for review). Say: *it would have been
   easy to make it guess. Returning null and flagging it is the correct answer.*
5. **Show the photo path:** drop the Home Depot receipt image in Organize (or open
   the Accuracy page's image section). Say every extracted fact is traceable to
   the line — or the photo — it came from.

## 4. How it works (1:30) — one slide, no code
1. Split the stream into items.
2. Build the prompt: instructions, schema, a worked example, the missing-data rule.
3. Call the model — **Anthropic Claude, temperature 0** (same input, same output twice).
4. Slice the JSON out and validate it against the schema.
5. Enforce guardrails in code: safety, never-invent-money, PII, **date-grounding**.
6. Store it, then build the timeline, summary and next-actions.

## 5. How we measure it (2:00) — slow down here
"Looks about right" is not a result. We wrote an **answer key** by hand, then score
against it field by field — on the **Accuracy** page and from the CLI
(`php scripts/score.php`). Say the denominator every time you say the number: it's
*N* fields on samples we wrote, not an industry benchmark. Point out the tool scores
**photographed documents** too — the same job as receipts, inspection cards and notes.

## 6. The date experiment (1:00) — the proof of rigor
Dates were the weakest field: invented years and dates inherited from the line
above. Two prompt rewrites didn't fix inheritance. **Twenty lines of code did** —
we drop any date not written in the item itself (`Compliance::groundDate`). End on:
*a rule the model has to remember is weaker than a rule the pipeline enforces.*

## 7. What's left (0:30)
Be honest: category calls are the weakest field now, and some are genuinely
arguable. Bigger test set and a category tie-break rule are next.

## Questions to expect
- **"Did you use AI to build this?"** Yes — say so plainly. What makes it yours: you
  can explain any line in `Compliance.php`, the commit history and `docs/DECISIONS.md`
  record the decisions, and the date experiment kept a fix that first *lowered* the score.
- **"Is it production-ready?"** No — it's a measured prototype. Say that.
- **"Why Claude?"** Strong structured-JSON output and native vision for the photo path;
  the provider is one class (`ClaudeClient`) and swapping it is a config line.

## Pre-flight checklist
- [ ] `php tests/pipeline_test.php` → all pass
- [ ] `php scripts/score.php` prints a number
- [ ] The live site loads and organizes a sample end to end
- [ ] `.env` has a **working** `ANTHROPIC_API_KEY` (test a real run, not just that the file exists)
- [ ] A pre-generated result open in a tab as a backup — if the API times out, say you're falling back to it
- [ ] Never show real Foreman data; all samples are invented (say so if asked)
