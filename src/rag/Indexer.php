<?php
/**
 * Indexer — builds the category exemplar index used for retrieval.
 *
 * We seed the vector store with short, labeled example snippets for each
 * category. At classification time the Retriever finds the closest exemplars
 * and passes them to the LLM as few-shot hints (or, in local mode, votes on
 * the category directly). Run via scripts/build_embeddings.php.
 */
class Indexer
{
    /** Curated exemplars: realistic one-liners a contractor might jot down. */
    public static function exemplars(): array
    {
        return [
            ['progress_update',   'Finished hanging drywall in the master bedroom, taping tomorrow.'],
            ['progress_update',   'Poured the garage slab this morning, curing now.'],
            ['progress_update',   'Framing on the second floor is about 80% done.'],
            ['material_purchase',  'Home Depot receipt $842.19 for 40 sheets of 5/8 drywall and screws.'],
            ['material_purchase',  'Bought 12 gallons of exterior paint from Sherwin Williams, $476.'],
            ['material_purchase',  'Receipt from Ferguson: PVC fittings and 2 shutoff valves, $63.40.'],
            ['delivery',           'Lumber delivery arrived from ABC Supply, 60 studs and 15 sheets plywood.'],
            ['delivery',           'Dumpster dropped off in the driveway this afternoon.'],
            ['labor_log',          'Crew of 3 on site 7am-3:30pm, total 24 labor hours framing.'],
            ['labor_log',          'Mike and Tony worked 6 hours each on the deck today.'],
            ['schedule_change',    'Pushing the inspection to Thursday because concrete needs more cure time.'],
            ['schedule_change',    'Rain tomorrow, moving roofing to Monday.'],
            ['inspection',         'Rough electrical inspection passed, inspector signed the card.'],
            ['inspection',         'Failed plumbing inspection — need to re-strap the drain lines.'],
            ['issue_or_delay',     'Found rot in the subfloor near the bathroom, will slow us down.'],
            ['issue_or_delay',     'Wrong color cabinets showed up, reordering, 2 week delay.'],
            ['safety_incident',    'Tony cut his hand on the table saw, took him to urgent care.'],
            ['safety_incident',    'Near miss — scaffold plank slipped, nobody hurt, secured it.'],
            ['change_order',       'Client wants to add a second vanity in the main bath, extra cost.'],
            ['change_order',       'Owner approved upgrading to quartz countertops instead of laminate.'],
            ['client_communication','Texted the homeowner photos of the tile options, waiting to hear back.'],
            ['client_communication','Call with client: they are happy with progress, want weekly updates.'],
            ['permit_or_compliance','Building permit #2024-1187 posted on site, approved for the addition.'],
            ['permit_or_compliance','Need to file for an electrical permit before we can start rough-in.'],
            ['photo_documentation','Photo of the finished framing before drywall goes up.'],
            ['photo_documentation','Before pictures of the kitchen prior to demo.'],
        ];
    }

    public static function build(VectorStore $store): int
    {
        $store->clear();
        $i = 0;
        foreach (self::exemplars() as [$cat, $text]) {
            $store->add('ex_' . (++$i), $text, $cat);
        }
        $store->save();
        return $i;
    }
}
