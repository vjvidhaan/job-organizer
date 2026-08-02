# Changelog

All notable changes to Job Organizer are recorded here.

## [1.1.0]

Merged the strongest ideas from the team's two Option C prototypes (this PHP web
app and the Python/Streamlit sibling) and improved accuracy honesty.

### Added
- **Date-grounding guardrail** (`Compliance::groundDate`, mirrored in the JS demo
  engine): an extracted date is dropped unless it is actually written in the
  item's own text, and the item is flagged `date_unverified`. Ports the flagship
  fix from the sibling project's `src/dates.py` — it stops the model inheriting a
  date from the line above or inventing a year for a bare `7/27`.
- `date_unverified` review flag, surfaced in the UI and counted toward "need review".
- Tests for date-grounding in `tests/pipeline_test.php`.
- **`scripts/score.php`** — a command-line accuracy scorer (mirrors the sibling
  project's `src/score.py`) so the number can be re-run after any change.
- Expanded the accuracy answer key with tougher cases (permit, unusual materials,
  a deliberately vague update).
- **`docs/DECISIONS.md`** (design decisions) and **`docs/PRESENTATION.md`**
  (Demo Day script).

### Changed
- README reworked to combine the product/architecture write-up with the sibling
  project's honest-measurement narrative (accuracy denominator caveat, the image
  answer key, and the date experiment).
- Documented that the default model provider is **Anthropic Claude**, so no `.env`
  change is needed when deploying/updating.

## [1.0.0]

- Initial Job Organizer: PHP + MySQL/SQLite backend, orange-themed SPA, Claude
  (text + vision) extraction with a rule-based local fallback, photo upload,
  job timeline, next-actions checklist, dashboard metrics, a field-by-field
  accuracy page (text + image answer keys), guardrails, and one-folder Hostinger
  deployment.
