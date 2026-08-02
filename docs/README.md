# Job Organizer — Overview & Usage

Option C (The Job Organizer) for the Foreman VTSP technical project. Turns a
messy contractor job stream into clean, structured JSON plus a timeline and
summary. Full overview is in the [root README](../README.md).

## Using the app

1. **Dashboard** — see all jobs, total items organized, recorded spend, and how many items need review.
2. **Organize** — paste a messy job stream (or load a sample), give it a name, and click **Organize & save**.
   - *Preview only* runs the pipeline without writing to the database.
3. **Job detail** — three tabs:
   - **Items** — each entry as a card with its category, confidence, extracted fields, tags and review flags.
   - **Timeline** — everything in date order.
   - **Raw JSON** — the exact structured output (also downloadable as JSON or CSV).
4. **Accuracy** — runs the answer-key test and shows a real field-by-field accuracy score (and the Claude-vs-baseline lift).
5. **How it works** — the pipeline, categories, and the guardrails.

## Demo mode vs live AI

- **No API key** → the app runs the **rule-based local engine** and shows a "Demo mode" banner. Everything works; extraction quality is lower.
- **Add `ANTHROPIC_API_KEY`** in `.env` → the banner turns green ("Live AI") and Claude does the extraction.

See [SETUP.md](SETUP.md) and [DEPLOY_HOSTINGER.md](DEPLOY_HOSTINGER.md).
