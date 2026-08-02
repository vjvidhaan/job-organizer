<?php
/**
 * Schema — the single source of truth for the structured output contract.
 *
 * Option C (The Job Organizer) turns a messy job stream into clean, predictable
 * JSON. Every part of the pipeline (prompts, parser, validator, DB, UI) agrees
 * on the taxonomy and field list defined here.
 */
class Schema
{
    /**
     * The category taxonomy. Each item in a job stream is classified into
     * exactly one of these. Keys are stored in the DB; labels are shown in the UI.
     */
    public static function categories(): array
    {
        return [
            'progress_update'      => ['label' => 'Progress Update',      'icon' => '🏗️', 'color' => '#F97316'],
            'material_purchase'    => ['label' => 'Material Purchase',    'icon' => '🧾', 'color' => '#EA580C'],
            'delivery'             => ['label' => 'Delivery',             'icon' => '🚚', 'color' => '#D97706'],
            'labor_log'            => ['label' => 'Labor / Time Log',     'icon' => '⏱️', 'color' => '#CA8A04'],
            'schedule_change'      => ['label' => 'Schedule Change',      'icon' => '📅', 'color' => '#0EA5E9'],
            'inspection'           => ['label' => 'Inspection',          'icon' => '✅', 'color' => '#16A34A'],
            'issue_or_delay'       => ['label' => 'Issue / Delay',        'icon' => '⚠️', 'color' => '#DC2626'],
            'safety_incident'      => ['label' => 'Safety Incident',      'icon' => '🦺', 'color' => '#B91C1C'],
            'change_order'         => ['label' => 'Change Order',         'icon' => '📝', 'color' => '#7C3AED'],
            'client_communication' => ['label' => 'Client Communication', 'icon' => '💬', 'color' => '#2563EB'],
            'permit_or_compliance' => ['label' => 'Permit / Compliance',  'icon' => '📋', 'color' => '#0891B2'],
            'photo_documentation'  => ['label' => 'Photo Documentation',  'icon' => '📷', 'color' => '#9333EA'],
            'other'                => ['label' => 'Other',               'icon' => '📦', 'color' => '#64748B'],
        ];
    }

    public static function categoryKeys(): array
    {
        return array_keys(self::categories());
    }

    public static function label(string $key): string
    {
        return self::categories()[$key]['label'] ?? ucfirst(str_replace('_', ' ', $key));
    }

    /** Trade/phase vocabulary — helps normalize the "phase" field. */
    public static function phases(): array
    {
        return ['site_prep', 'demolition', 'foundation', 'framing', 'roofing', 'plumbing',
                'electrical', 'hvac', 'insulation', 'drywall', 'painting', 'flooring',
                'cabinetry', 'landscaping', 'inspection', 'cleanup', 'general'];
    }

    /**
     * The per-item extraction contract. This is the exact "shape" the AI must
     * return for every item. Documented here and echoed into the prompt.
     */
    public static function itemFields(): array
    {
        return [
            'category'             => 'enum — one of the category keys',
            'category_confidence'  => 'float 0..1 — how sure the model is',
            'title'                => 'string — short human label (max ~8 words)',
            'summary'              => 'string — one or two plain-language sentences',
            'occurred_at'          => 'string|null — ISO date YYYY-MM-DD if present, else null',
            'vendor'               => 'string|null — supplier/store/subcontractor name',
            'amount'               => 'number|null — total money amount, digits only',
            'currency'             => 'string — ISO code, default USD',
            'line_items'           => 'array — {description, quantity, unit, unit_price, total}',
            'materials'            => 'array of strings — materials mentioned',
            'labor_hours'          => 'number|null — hours worked if stated',
            'workers'              => 'array of strings — worker/crew names',
            'phase'                => 'enum|null — trade/phase from the phase vocabulary',
            'location'             => 'string|null — area/room/address detail',
            'people'               => 'array of strings — people mentioned (client, inspector...)',
            'follow_up_actions'    => 'array of strings — next steps implied by the item',
            'tags'                 => 'array of strings — short keywords',
            'flags'                => 'array — subset of: missing_amount, low_confidence, safety_review, needs_human, possible_pii, date_unverified',
            'compliance_notes'     => 'string|null — guardrail note if the item touches permits/safety/legal',
        ];
    }

    /** A blank, fully-shaped item — used to normalize partial AI output. */
    public static function blankItem(): array
    {
        return [
            'category'            => 'other',
            'category_confidence' => 0.0,
            'title'               => '',
            'summary'             => '',
            'occurred_at'         => null,
            'vendor'              => null,
            'amount'              => null,
            'currency'            => 'USD',
            'line_items'          => [],
            'materials'           => [],
            'labor_hours'         => null,
            'workers'             => [],
            'phase'               => null,
            'location'            => null,
            'people'              => [],
            'follow_up_actions'   => [],
            'tags'                => [],
            'flags'               => [],
            'compliance_notes'    => null,
        ];
    }

    /**
     * Construction-industry guardrails — the "can do / cannot do" boundary.
     * Injected into the system prompt AND enforced in code (Compliance.php).
     */
    public static function guardrails(): array
    {
        return [
            'can_do' => [
                'Read messy job notes, photo captions, receipts and schedules.',
                'Categorize each item and extract the fields listed in the schema.',
                'Copy amounts, dates, quantities and names exactly as written.',
                'Build a chronological timeline and a plain-language job summary.',
                'Flag items that need a human (safety, permits, money without a source).',
            ],
            'cannot_do' => [
                'Never invent, estimate, or "round" money, quantities or dates. If a value is not present, return null and add the "missing_amount" flag.',
                'Do not give legal, structural-engineering, or code-compliance rulings. Note the concern and flag "needs_human".',
                'Do not approve payments, sign documents, or authorize change orders — only organize them.',
                'Do not diagnose OSHA violations authoritatively; when an item describes an injury or unsafe condition, set category "safety_incident" and flag "safety_review".',
                'Do not expose personal data (phone, SSN, card numbers) in summaries; flag "possible_pii" instead.',
            ],
            'disclaimer' => 'This tool organizes information only. It is not legal, financial, or engineering advice. All extracted figures must be verified by a qualified human before use in bids, invoices, or filings.',
        ];
    }
}
