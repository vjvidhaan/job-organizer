<?php
/**
 * SampleData — realistic, MADE-UP construction data (no real customers).
 *
 *  - rawStreams():  messy multi-entry job streams for the "organize live" demo.
 *  - seedJobs():    curated, fully-organized jobs+items to populate the DB so the
 *                   UI has polished data the moment it loads.
 *  - answerKey():   10 individual raw items + the correct extraction, used by
 *                   the Week-4 accuracy test (scripts/evaluate.php).
 *
 * All names, addresses, numbers and vendors here are fictional.
 */
class SampleData
{
    /** Messy, realistic pasted streams (what a contractor actually sends). */
    public static function rawStreams(): array
    {
        return [
            'Maple Street Kitchen Remodel' => <<<TXT
6/10 - Demo day. Ripped out the old cabinets and countertops. Hauled everything to the dumpster. Crew of 3, on site 7:30am to 4pm.

Home Depot 6/11 receipt \$1,284.50 - 18 base cabinets boxes, 6 uppers, and mounting hardware. Mike picked it up.

6/12 electrical rough-in started. Ran new 20amp circuit for the island. Waiting on inspection before we close up walls.

Texted Sarah (homeowner) photos of the tile samples this morning, she likes the white subway. Waiting to confirm before we order.

6/14 - Rough electrical inspection PASSED. Inspector signed the card, good to close walls.

Found some water damage behind the sink wall when we opened it up. Subfloor is soft. This is going to add time and cost.

6/16 delivery from ABC Supply - quartz countertop slabs arrived, 2 pieces. Left in the garage.

Tony cut his hand pretty bad on the tile saw around noon on 6/17. Took him to urgent care, he got stitches. He's okay.

Client wants to add under-cabinet LED lighting now. Extra work, need to price it.
TXT,

            'Cedar Ave Roof Replacement' => <<<TXT
Started tear-off on the north slope 3/4. Two crews. Old shingles were in bad shape.

84 Lumber delivery - 40 bundles architectural shingles, underlayment, and 5 boxes of coil nails. \$3,410.

Rain moved in 3/6, had to tarp everything and stop. Pushing completion to next week.

3/9 - dried out, back at it. Got the north and east slopes done.

Homeowner called asking about the ridge vent upgrade. Told them I'd send a price.

Passed final roof inspection 3/12. All good. Cleaned up the site and hauled the debris.
TXT,
        ];
    }

    /**
     * Curated seed jobs — hand-authored, fully-shaped items so the demo DB looks
     * great immediately. Mirrors what a high-quality AI run would produce.
     */
    public static function seedJobs(): array
    {
        return [
            [
                'name'    => 'Maple Street Kitchen Remodel',
                'client'  => 'Sarah Whitman',
                'address' => '482 Maple Street, Springfield',
                'status'  => 'in_progress',
                'items'   => [
                    self::item('progress_update', 0.96, 'Kitchen demo complete', 'Removed old cabinets and countertops and hauled debris to the dumpster.', '2024-06-10', null, null, null, 3*8.5, 'demolition', 'kitchen', ['Mike','Tony'], ['Mike','Tony'], [], ['demo','cleanup'], []),
                    self::item('material_purchase', 0.98, 'Cabinets & hardware from Home Depot', 'Purchased 18 base cabinet boxes, 6 uppers and mounting hardware from Home Depot for $1,284.50.', '2024-06-11', 'Home Depot', 1284.50, null, null, 'cabinetry', null, [], ['Mike'], ['cabinets'], ['cabinets','receipt','home depot'], []),
                    self::item('progress_update', 0.9, 'Electrical rough-in started', 'Began electrical rough-in and ran a new 20-amp circuit for the island; waiting on inspection before closing walls.', '2024-06-12', null, null, null, null, 'electrical', 'island', [], [], ['wire'], ['electrical','rough-in'], [], ['Close up the island walls now that the rough-in passed inspection']),
                    self::item('client_communication', 0.93, 'Sent tile samples to homeowner', 'Texted the homeowner photos of tile samples; she prefers white subway tile, awaiting confirmation to order.', '2024-06-12', null, null, null, null, 'general', null, ['Sarah'], [], [], ['tile','client'], [], ['Confirm the white subway tile choice with Sarah, then place the order']),
                    self::item('inspection', 0.97, 'Rough electrical inspection passed', 'Rough electrical inspection passed and the inspector signed the card; cleared to close walls.', '2024-06-14', null, null, null, null, 'inspection', null, [], [], [], ['inspection','electrical'], []),
                    self::item('issue_or_delay', 0.88, 'Water damage behind sink wall', 'Discovered water-damaged, soft subfloor behind the sink wall; expected to add time and cost.', null, null, null, null, null, 'general', 'sink wall', [], [], [], ['water damage','subfloor'], ['missing_amount']),
                    self::item('delivery', 0.95, 'Quartz slabs delivered', 'ABC Supply delivered two quartz countertop slabs, left in the garage.', '2024-06-16', 'ABC Supply', null, null, null, 'general', 'garage', [], [], [], ['quartz','delivery'], []),
                    self::item('safety_incident', 0.99, 'Hand injury on tile saw', 'A crew member cut his hand on the tile saw and was taken to urgent care for stitches; he is okay.', '2024-06-17', null, null, null, null, 'general', null, ['Tony'], [], [], ['injury','safety'], ['safety_review']),
                    self::item('change_order', 0.9, 'Add under-cabinet LED lighting', 'Client requested adding under-cabinet LED lighting; needs to be priced as extra work.', null, null, null, null, null, 'electrical', null, [], [], [], ['change order','lighting'], ['missing_amount'], ['Send Sarah a price for the under-cabinet LED lighting change order']),
                ],
            ],
            [
                'name'    => 'Cedar Ave Roof Replacement',
                'client'  => 'David Ortega',
                'address' => '19 Cedar Avenue, Riverton',
                'status'  => 'completed',
                'items'   => [
                    self::item('progress_update', 0.94, 'Tear-off started on north slope', 'Began shingle tear-off on the north slope with two crews; old shingles were badly worn.', '2024-03-04', null, null, null, null, 'roofing', 'north slope', [], [], ['shingles'], ['tear-off','roofing'], []),
                    self::item('material_purchase', 0.97, 'Shingles & nails from 84 Lumber', 'Delivery of 40 bundles of architectural shingles, underlayment and 5 boxes of coil nails from 84 Lumber for $3,410.', null, '84 Lumber', 3410.00, null, null, 'roofing', null, [], [], ['shingles','nails'], ['shingles','receipt'], []),
                    self::item('schedule_change', 0.92, 'Rain delay, tarped roof', 'Rain forced a stop; tarped everything and pushed completion to the following week.', '2024-03-06', null, null, null, null, 'roofing', null, [], [], [], ['weather','delay'], [], ['Confirm the new completion date with the homeowner']),
                    self::item('progress_update', 0.9, 'North and east slopes done', 'Weather cleared and work resumed; completed the north and east slopes.', '2024-03-09', null, null, null, null, 'roofing', null, [], [], [], ['roofing'], []),
                    self::item('client_communication', 0.85, 'Homeowner asked about ridge vent', 'Homeowner called about a ridge-vent upgrade; a price will be sent.', null, null, null, null, null, 'general', null, ['David'], [], [], ['client','upsell'], [], ['Send David a price for the ridge-vent upgrade']),
                    self::item('inspection', 0.98, 'Passed final roof inspection', 'Passed the final roof inspection, cleaned up the site and hauled away debris.', '2024-03-12', null, null, null, null, 'inspection', null, [], [], [], ['inspection','cleanup'], []),
                ],
            ],
        ];
    }

    /** Shorthand builder for a fully-shaped seed item. */
    private static function item($cat, $conf, $title, $summary, $date, $vendor, $amount, $currency, $labor, $phase, $loc, $people, $workers, $materials, $tags, $flags, $follow = []): array
    {
        return [
            'category' => $cat, 'category_confidence' => $conf,
            'title' => $title, 'summary' => $summary,
            'occurred_at' => $date, 'vendor' => $vendor,
            'amount' => $amount, 'currency' => $currency ?: 'USD',
            'line_items' => [], 'materials' => $materials,
            'labor_hours' => $labor, 'workers' => $workers,
            'phase' => $phase, 'location' => $loc, 'people' => $people,
            'follow_up_actions' => $follow, 'tags' => $tags, 'flags' => $flags,
            'compliance_notes' => in_array('safety_review', $flags, true)
                ? 'Safety-related — route to a human for OSHA/insurance review.' : null,
        ];
    }

    /**
     * Accuracy answer key: 10 individual raw items with the fields that matter
     * most (category + amount + date + a safety flag where relevant). Used to
     * compute a real, field-by-field accuracy percentage.
     */
    public static function answerKey(): array
    {
        return [
            ['raw' => 'Home Depot 6/11 receipt $1,284.50 - 18 base cabinets and hardware.',
             'expect' => ['category' => 'material_purchase', 'amount' => 1284.50, 'vendor' => 'Home Depot']],
            ['raw' => 'Rough electrical inspection PASSED 6/14, inspector signed the card.',
             'expect' => ['category' => 'inspection', 'occurred_at' => '2024-06-14']],
            ['raw' => 'Tony cut his hand on the tile saw, took him to urgent care for stitches.',
             'expect' => ['category' => 'safety_incident', 'flag' => 'safety_review']],
            ['raw' => 'Client wants to add under-cabinet LED lighting, need to price it.',
             'expect' => ['category' => 'change_order', 'flag' => 'missing_amount']],
            ['raw' => '84 Lumber delivery - 40 bundles shingles and 5 boxes nails, $3,410.',
             'expect' => ['category' => 'material_purchase', 'amount' => 3410.00, 'vendor' => '84 Lumber']],
            ['raw' => 'Rain moved in, tarped the roof and pushed completion to next week.',
             'expect' => ['category' => 'schedule_change']],
            ['raw' => 'Crew of 3 on site 7:30am to 4pm doing demo, hauled to dumpster.',
             'expect' => ['category' => 'labor_log']],
            ['raw' => 'Texted Sarah photos of the tile samples, waiting to hear back.',
             'expect' => ['category' => 'client_communication']],
            ['raw' => 'Quartz countertop slabs arrived from ABC Supply, 2 pieces, left in garage.',
             'expect' => ['category' => 'delivery', 'vendor' => 'ABC Supply']],
            ['raw' => 'Found soft, water-damaged subfloor behind the sink wall, will add time.',
             'expect' => ['category' => 'issue_or_delay']],
            // tougher cases — expand the key toward the 8-10+ the guideline asks for
            ['raw' => 'Pulled the electrical permit #E-2024-1188 at city hall this morning.',
             'expect' => ['category' => 'permit_or_compliance']],
            ['raw' => 'Picked up 12 sheets of Hardie board and a roll of ice-and-water shield, no receipt yet.',
             'expect' => ['category' => 'material_purchase', 'flag' => 'missing_amount']],
            ['raw' => 'Swung by the site, moved some stuff around, nothing major to report.',
             'expect' => ['category' => 'other', 'flag' => 'low_confidence']],
        ];
    }

    /**
     * Image answer key — the SAME Maple Street job, but the inputs are photos a
     * contractor actually snaps on site (a receipt, an inspection card, a
     * delivery slip, an incident note). Scored only when a vision-capable model
     * (Claude) is configured; in demo mode the UI shows the photos + expected
     * answers with a note that image scoring needs an API key.
     * Files live in assets/samples/ and ship with the app.
     */
    public static function imageAnswerKey(): array
    {
        return [
            ['file' => 'assets/samples/maple_receipt.png', 'mime' => 'image/png',
             'label' => 'Photographed Home Depot receipt',
             'expect' => ['category' => 'material_purchase', 'amount' => 1284.50, 'vendor' => 'Home Depot']],
            ['file' => 'assets/samples/maple_inspection_card.png', 'mime' => 'image/png',
             'label' => 'Photographed electrical inspection card',
             'expect' => ['category' => 'inspection', 'occurred_at' => '2024-06-14']],
            ['file' => 'assets/samples/maple_delivery_slip.png', 'mime' => 'image/png',
             'label' => 'Photographed ABC Supply delivery slip',
             'expect' => ['category' => 'delivery', 'vendor' => 'ABC Supply']],
            ['file' => 'assets/samples/maple_incident_note.png', 'mime' => 'image/png',
             'label' => 'Photographed site incident note',
             'expect' => ['category' => 'safety_incident', 'flag' => 'safety_review']],
        ];
    }
}
