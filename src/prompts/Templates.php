<?php
/**
 * Templates — reusable prompt templates.
 *
 * The single most important trick from the Claude prompt-engineering guide:
 * tell the model EXACTLY what shape you want and show an example. Every prompt
 * here (a) states the task, (b) injects the schema, (c) states the guardrails,
 * (d) shows a worked example, and (e) demands JSON-only output.
 */
class Templates
{
    /** System prompt shared by all extraction calls. */
    public static function systemPrompt(): string
    {
        $g = Schema::guardrails();
        $can    = "- " . implode("\n- ", $g['can_do']);
        $cannot = "- " . implode("\n- ", $g['cannot_do']);

        return <<<SYS
You are the Job Organizer, an assistant for construction contractors. You read
one messy job-site item (a note, a photo caption, a receipt, a schedule change,
a text update) and return a single clean JSON object describing it.

WHAT YOU CAN DO:
{$can}

WHAT YOU MUST NOT DO:
{$cannot}

Return ONLY a valid JSON object. No markdown, no code fences, no commentary.
SYS;
    }

    /** The per-item extraction prompt. */
    public static function extractionPrompt(string $item, array $exemplars = [], ?string $meta = null): string
    {
        $cats = implode(', ', Schema::categoryKeys());
        $phases = implode(', ', Schema::phases());
        $schemaLines = '';
        foreach (Schema::itemFields() as $field => $desc) {
            $schemaLines .= "  \"{$field}\": {$desc}\n";
        }

        $hints = '';
        if ($exemplars) {
            $hints = "\nSimilar labeled examples (use as hints, not rules):\n";
            foreach ($exemplars as $e) {
                $hints .= "  - [{$e['category']}] \"{$e['text']}\"\n";
            }
        }

        $metaBlock = $meta ? "\nContext about this item: {$meta}\n" : '';

        $example = self::workedExample();

        return <<<PROMPT
Categorize and extract structured data from ONE job item.

Allowed categories: {$cats}
Allowed phases: {$phases}

Output JSON schema (all keys required; use null / [] when unknown):
{
{$schemaLines}}

Rules:
- Copy amounts, dates, quantities and names EXACTLY as written. Never invent them.
- If money is implied but no number is given, set amount=null and add "missing_amount" to flags.
- occurred_at must be YYYY-MM-DD or null. Convert relative dates only if an anchor date is given; otherwise null.
- If category_confidence < 0.45, add "low_confidence" to flags.
- For any injury/unsafe condition: category="safety_incident" and flags include "safety_review".
- For phone numbers, card numbers, SSNs: do not repeat them in summary; add "possible_pii".
{$hints}{$metaBlock}
{$example}

Now do the same for this item. Return ONLY the JSON object:
ITEM:
\"\"\"
{$item}
\"\"\"
PROMPT;
    }

    /** The per-image extraction prompt (used with a multimodal model). */
    public static function imageExtractionPrompt(?string $caption = null, ?string $meta = null): string
    {
        $cats = implode(', ', Schema::categoryKeys());
        $phases = implode(', ', Schema::phases());
        $schemaLines = '';
        foreach (Schema::itemFields() as $field => $desc) {
            $schemaLines .= "  \"{$field}\": {$desc}\n";
        }
        $captionBlock = ($caption && trim($caption) !== '')
            ? "\nThe contractor's note attached to this photo: \"" . trim($caption) . "\"\n"
            : "\nThere is no caption; rely only on what is visible in the image.\n";
        $metaBlock = $meta ? "Job context: {$meta}\n" : '';

        return <<<PROMPT
You are looking at ONE photo from a construction job site. It may be a
photographed receipt, an inspection card, a delivery/packing slip, a permit, a
whiteboard incident note, or a picture of the work itself.

Read everything legible in the image and categorize it, then extract the same
structured fields you would for a text item.

Allowed categories: {$cats}
Allowed phases: {$phases}

Output JSON schema (all keys required; use null / [] when unknown):
{
{$schemaLines}}

Rules:
- Transcribe amounts, dates, vendors and quantities EXACTLY as printed. Never invent them.
- If the photo is a receipt/slip, category is usually material_purchase or delivery; capture vendor + amount.
- If it is an inspection or permit document, category is inspection or permit_or_compliance.
- If it describes an injury or unsafe condition, category="safety_incident" and add "safety_review" to flags.
- If the image is only a picture of work (no document), category="photo_documentation".
- Put anything a human should double-check into follow_up_actions.
- occurred_at must be YYYY-MM-DD or null.
{$captionBlock}{$metaBlock}
Return ONLY the JSON object, no markdown or commentary.
PROMPT;
    }

    /** One high-quality worked example to anchor the format. */
    private static function workedExample(): string
    {
        $in = "Home Depot 6/14 - picked up 40 sheets 5/8\" drywall and 5 boxes screws, total $842.19. Mike grabbed it on the way in.";
        $out = json_encode([
            'category' => 'material_purchase',
            'category_confidence' => 0.97,
            'title' => 'Drywall & screws from Home Depot',
            'summary' => 'Purchased 40 sheets of 5/8" drywall and 5 boxes of screws from Home Depot for $842.19.',
            'occurred_at' => null,
            'vendor' => 'Home Depot',
            'amount' => 842.19,
            'currency' => 'USD',
            'line_items' => [
                ['description' => '5/8" drywall sheets', 'quantity' => 40, 'unit' => 'sheet', 'unit_price' => null, 'total' => null],
                ['description' => 'screws', 'quantity' => 5, 'unit' => 'box', 'unit_price' => null, 'total' => null],
            ],
            'materials' => ['5/8" drywall', 'drywall screws'],
            'labor_hours' => null,
            'workers' => ['Mike'],
            'phase' => 'drywall',
            'location' => null,
            'people' => ['Mike'],
            'follow_up_actions' => [],
            'tags' => ['drywall', 'home depot', 'receipt'],
            'flags' => [],
            'compliance_notes' => null,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return "EXAMPLE\nITEM:\n\"\"\"\n{$in}\n\"\"\"\nJSON:\n{$out}";
    }

    /** Prompt for the job-level narrative summary over already-structured items. */
    public static function summaryPrompt(array $structuredItems, array $jobMeta): string
    {
        $slim = array_map(function ($it) {
            return [
                'category' => $it['category'] ?? 'other',
                'title'    => $it['title'] ?? '',
                'date'     => $it['occurred_at'] ?? null,
                'amount'   => $it['amount'] ?? null,
                'phase'    => $it['phase'] ?? null,
                'flags'    => $it['flags'] ?? [],
            ];
        }, $structuredItems);

        $job = json_encode($jobMeta, JSON_UNESCAPED_SLASHES);
        $items = json_encode($slim, JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
You are summarizing a construction job for the contractor. Below is the job
metadata and a list of already-categorized items.

JOB: {$job}
ITEMS: {$items}

Write a JSON object ONLY, with these keys:
{
  "narrative": "3-5 sentence plain-language recap of the job so far",
  "highlights": ["short bullet strings of the most important facts"],
  "open_issues": ["unresolved problems / things needing attention"],
  "next_actions": ["concrete next steps implied by the items"]
}
Do not invent totals or dates. Base everything strictly on the items given.
Return ONLY the JSON object.
PROMPT;
    }
}
