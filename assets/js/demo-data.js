/* =====================================================================
   demo-data.js — bundled sample data + a client-side categorizer.

   Used ONLY when the PHP API is unreachable (e.g. opening index.html as a
   static file, or before the backend/DB is configured). When the API is
   live, app.js talks to /api/*.php instead and this is just a fallback.
   The JS categorizer mirrors src/core/LocalLLM.php so the demo behaves like
   the real "local" provider.
   ===================================================================== */

window.DEMO_CATEGORIES = {
  progress_update:      { label: "Progress Update",      icon: "🏗️", color: "#F97316" },
  material_purchase:    { label: "Material Purchase",    icon: "🧾", color: "#EA580C" },
  delivery:             { label: "Delivery",             icon: "🚚", color: "#D97706" },
  labor_log:            { label: "Labor / Time Log",     icon: "⏱️", color: "#CA8A04" },
  schedule_change:      { label: "Schedule Change",      icon: "📅", color: "#0EA5E9" },
  inspection:           { label: "Inspection",           icon: "✅", color: "#16A34A" },
  issue_or_delay:       { label: "Issue / Delay",        icon: "⚠️", color: "#DC2626" },
  safety_incident:      { label: "Safety Incident",      icon: "🦺", color: "#B91C1C" },
  change_order:         { label: "Change Order",         icon: "📝", color: "#7C3AED" },
  client_communication: { label: "Client Communication", icon: "💬", color: "#2563EB" },
  permit_or_compliance: { label: "Permit / Compliance",  icon: "📋", color: "#0891B2" },
  photo_documentation:  { label: "Photo Documentation",  icon: "📷", color: "#9333EA" },
  other:                { label: "Other",                icon: "📦", color: "#64748B" }
};

window.DEMO_GUARDRAILS = {
  can_do: [
    "Read messy job notes, photo captions, receipts and schedules.",
    "Categorize each item and extract structured fields.",
    "Copy amounts, dates, quantities and names exactly as written.",
    "Build a chronological timeline and a plain-language job summary.",
    "Flag items that need a human (safety, permits, money without a source)."
  ],
  cannot_do: [
    "Never invent, estimate, or round money, quantities or dates — return null and flag it.",
    "No legal, structural-engineering, or code-compliance rulings — flag for a human.",
    "Never approve payments, sign documents, or authorize change orders.",
    "Never diagnose OSHA violations authoritatively — flag safety items for review.",
    "Never expose personal data (phone, SSN, card numbers) in summaries."
  ],
  disclaimer: "This tool organizes information only. It is not legal, financial, or engineering advice. All extracted figures must be verified by a qualified human before use in bids, invoices, or filings."
};

window.DEMO_SAMPLES = [
  { name: "Maple Street Kitchen Remodel", stream:
`6/10 - Demo day. Ripped out the old cabinets and countertops. Hauled everything to the dumpster. Crew of 3, on site 7:30am to 4pm.

Home Depot 6/11 receipt $1,284.50 - 18 base cabinets boxes, 6 uppers, and mounting hardware. Mike picked it up.

6/12 electrical rough-in started. Ran new 20amp circuit for the island. Waiting on inspection before we close up walls.

Texted Sarah (homeowner) photos of the tile samples this morning, she likes the white subway. Waiting to confirm before we order.

6/14 - Rough electrical inspection PASSED. Inspector signed the card, good to close walls.

Found some water damage behind the sink wall when we opened it up. Subfloor is soft. This is going to add time and cost.

6/16 delivery from ABC Supply - quartz countertop slabs arrived, 2 pieces. Left in the garage.

Tony cut his hand pretty bad on the tile saw around noon on 6/17. Took him to urgent care, he got stitches. He's okay.

Client wants to add under-cabinet LED lighting now. Extra work, need to price it.` },
  { name: "Cedar Ave Roof Replacement", stream:
`Started tear-off on the north slope 3/4. Two crews. Old shingles were in bad shape.

84 Lumber delivery - 40 bundles architectural shingles, underlayment, and 5 boxes of coil nails. $3,410.

Rain moved in 3/6, had to tarp everything and stop. Pushing completion to next week.

3/9 - dried out, back at it. Got the north and east slopes done.

Homeowner called asking about the ridge vent upgrade. Told them I'd send a price.

Passed final roof inspection 3/12. All good. Cleaned up the site and hauled the debris.` }
];

/* ---- curated seed jobs (mirror data/samples/SampleData.php) ---- */
function _mk(cat, conf, title, summary, date, vendor, amount, labor, phase, loc, people, workers, materials, tags, flags, follow) {
  return {
    category: cat, category_confidence: conf, title, summary,
    occurred_at: date, vendor, amount, currency: "USD",
    line_items: [], materials, labor_hours: labor, workers,
    phase, location: loc, people, follow_up_actions: follow || [], tags, flags,
    compliance_notes: flags.includes("safety_review")
      ? "Safety-related — route to a human for OSHA/insurance review." : null
  };
}

window.DEMO_JOBS = [
  { id: 1, name: "Maple Street Kitchen Remodel", client: "Sarah Whitman",
    address: "482 Maple Street, Springfield", status: "in_progress",
    items: [
      _mk("progress_update",0.96,"Kitchen demo complete","Removed old cabinets and countertops and hauled debris to the dumpster.","2024-06-10",null,null,25.5,"demolition","kitchen",["Mike","Tony"],["Mike","Tony"],[],["demo","cleanup"],[]),
      _mk("material_purchase",0.98,"Cabinets & hardware from Home Depot","Purchased 18 base cabinet boxes, 6 uppers and mounting hardware from Home Depot for $1,284.50.","2024-06-11","Home Depot",1284.50,null,"cabinetry",null,[],["Mike"],["cabinets"],["cabinets","receipt","home depot"],[]),
      _mk("progress_update",0.9,"Electrical rough-in started","Began electrical rough-in and ran a new 20-amp circuit for the island; waiting on inspection before closing walls.","2024-06-12",null,null,null,"electrical","island",[],[],["wire"],["electrical","rough-in"],[],["Close up the island walls now that the rough-in passed inspection"]),
      _mk("client_communication",0.93,"Sent tile samples to homeowner","Texted the homeowner photos of tile samples; she prefers white subway tile, awaiting confirmation to order.","2024-06-12",null,null,null,"general",null,["Sarah"],[],[],["tile","client"],[],["Confirm the white subway tile choice with Sarah, then place the order"]),
      _mk("inspection",0.97,"Rough electrical inspection passed","Rough electrical inspection passed and the inspector signed the card; cleared to close walls.","2024-06-14",null,null,null,"inspection",null,[],[],[],["inspection","electrical"],[]),
      _mk("issue_or_delay",0.88,"Water damage behind sink wall","Discovered water-damaged, soft subfloor behind the sink wall; expected to add time and cost.",null,null,null,null,"general","sink wall",[],[],[],["water damage","subfloor"],["missing_amount"]),
      _mk("delivery",0.95,"Quartz slabs delivered","ABC Supply delivered two quartz countertop slabs, left in the garage.","2024-06-16","ABC Supply",null,null,"general","garage",[],[],[],["quartz","delivery"],[]),
      _mk("safety_incident",0.99,"Hand injury on tile saw","A crew member cut his hand on the tile saw and was taken to urgent care for stitches; he is okay.","2024-06-17",null,null,null,"general",null,["Tony"],[],[],["injury","safety"],["safety_review"]),
      _mk("change_order",0.9,"Add under-cabinet LED lighting","Client requested adding under-cabinet LED lighting; needs to be priced as extra work.",null,null,null,null,"electrical",null,[],[],[],["change order","lighting"],["missing_amount"],["Send Sarah a price for the under-cabinet LED lighting change order"])
    ]},
  { id: 2, name: "Cedar Ave Roof Replacement", client: "David Ortega",
    address: "19 Cedar Avenue, Riverton", status: "completed",
    items: [
      _mk("progress_update",0.94,"Tear-off started on north slope","Began shingle tear-off on the north slope with two crews; old shingles were badly worn.","2024-03-04",null,null,null,"roofing","north slope",[],[],["shingles"],["tear-off","roofing"],[]),
      _mk("material_purchase",0.97,"Shingles & nails from 84 Lumber","Delivery of 40 bundles of architectural shingles, underlayment and 5 boxes of coil nails from 84 Lumber for $3,410.",null,"84 Lumber",3410.00,null,"roofing",null,[],[],["shingles","nails"],["shingles","receipt"],[]),
      _mk("schedule_change",0.92,"Rain delay, tarped roof","Rain forced a stop; tarped everything and pushed completion to the following week.","2024-03-06",null,null,null,"roofing",null,[],[],[],["weather","delay"],[],["Confirm the new completion date with the homeowner"]),
      _mk("progress_update",0.9,"North and east slopes done","Weather cleared and work resumed; completed the north and east slopes.","2024-03-09",null,null,null,"roofing",null,[],[],[],["roofing"],[]),
      _mk("client_communication",0.85,"Homeowner asked about ridge vent","Homeowner called about a ridge-vent upgrade; a price will be sent.",null,null,null,null,"general",null,["David"],[],[],["client","upsell"],[],["Send David a price for the ridge-vent upgrade"]),
      _mk("inspection",0.98,"Passed final roof inspection","Passed the final roof inspection, cleaned up the site and hauled away debris.","2024-03-12",null,null,null,"inspection",null,[],[],[],["inspection","cleanup"],[])
    ]}
];

/* ---- client-side pipeline (mirrors LocalLLM.php) ---- */
window.DemoEngine = (function () {
  const PHASES = ["site_prep","demolition","foundation","framing","roofing","plumbing","electrical","hvac","insulation","drywall","painting","flooring","cabinetry","landscaping","inspection","cleanup"];
  const RULES = [
    ["safety_incident", ["injur","cut his","cut her","hurt","accident","near miss","fell","osha","first aid","urgent care","hospital"]],
    ["inspection", ["inspection","inspector","passed","failed inspection","signed the card"]],
    ["permit_or_compliance", ["permit","code compliance","variance","zoning","lien"]],
    ["change_order", ["change order","wants to add","upgrade to","approved upgrading","extra cost","add a"]],
    ["delivery", ["delivery","delivered","dropped off","arrived","dumpster"]],
    ["material_purchase", ["receipt","bought","purchased","picked up","invoice for","home depot","lowes","sherwin","ferguson"]],
    ["schedule_change", ["reschedul","pushing","moving","delayed to","postpon","rain","move to"]],
    ["labor_log", ["labor hours","crew of","on site","worked","hrs","hours","timesheet"]],
    ["client_communication", ["client","homeowner","owner","texted","emailed","called","call with"]],
    ["photo_documentation", ["photo","picture","pic of","before pictures","after pictures"]],
    ["issue_or_delay", ["problem","issue","rot","wrong","leak","mistake","delay","behind schedule"]]
  ];
  const VENDORS = ["Home Depot","Lowes","Lowe's","Sherwin Williams","Ferguson","ABC Supply","Ace Hardware","Menards","84 Lumber"];
  const MATS = ["drywall","lumber","plywood","paint","concrete","rebar","insulation","tile","shingles","pvc","copper","screws","nails","studs","cabinets","flooring","grout","wire"];

  function splitItems(text) {
    text = text.trim();
    if (!text) return [];
    let parts = /\n\s*\n/.test(text) ? text.split(/\n\s*\n/) : text.split(/\n(?=\s*(?:[-*•]\s+|\d{1,2}[\/\-.]\d{1,2}))/);
    return parts.map(p => p.replace(/^\s*[-*•]\s+/, "").trim()).filter(Boolean);
  }
  function parseAmount(s) {
    let m = s.match(/\$\s*([0-9][0-9,]*(?:\.[0-9]{1,2})?)/);
    if (m) return parseFloat(m[1].replace(/,/g, ""));
    m = s.match(/(?<![\/:\d])([0-9]{1,3}(?:,[0-9]{3})+(?:\.[0-9]{1,2})?|[0-9]+\.[0-9]{2})(?!\d)/);
    return m ? parseFloat(m[1].replace(/,/g, "")) : null;
  }
  function findDate(s) {
    let m = s.match(/\b(\d{4}-\d{2}-\d{2})\b/); if (m) return m[1];
    m = s.match(/\b(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](\d{2,4}))?\b/);
    if (m) { let y = m[3]||"2024"; if (y.length===2) y="20"+y; return `${y}-${String(m[1]).padStart(2,"0")}-${String(m[2]).padStart(2,"0")}`; }
    return null;
  }
  function findVendor(s) { for (const v of VENDORS) if (s.toLowerCase().includes(v.toLowerCase())) return v; const m = s.match(/\b(?:from|at)\s+([A-Z][A-Za-z&'.]+(?:\s[A-Z][A-Za-z&'.]+){0,2})/); return m ? m[1].trim() : null; }
  function classify(low) { for (const [cat, ws] of RULES) for (const w of ws) if (low.includes(w)) return cat; return "other"; }
  const MONTHS = ["january","february","march","april","may","june","july","august","september","october","november","december"];
  // Only trust a date that is actually written in the item's text (mirrors
  // Compliance::groundDate / the Python sibling project's src/dates.py).
  function dateIsGrounded(iso, text) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || ""); if (!m) return false;
    const mo = +m[2], day = +m[3], t = (text || "").toLowerCase();
    if (t.includes(iso.toLowerCase())) return true;
    if (new RegExp("\\b0?" + mo + "\\s*[/\\-.]\\s*0?" + day + "\\b").test(t)) return true;
    const name = MONTHS[mo - 1], word = "(?:" + name + "|" + name.slice(0, 3) + ")\\.?";
    if (new RegExp("\\b" + word + "\\s+0?" + day + "\\b").test(t)) return true;
    if (new RegExp("\\b0?" + day + "(?:st|nd|rd|th)?\\s+(?:of\\s+)?" + word).test(t)) return true;
    return false;
  }

  function organizeItem(raw) {
    const low = raw.toLowerCase();
    const cat = classify(low);
    const amount = parseAmount(raw);
    const item = Object.assign({}, {
      category: cat, category_confidence: cat==="other"?0.35:0.8,
      title: raw.split(/\s+/).slice(0,8).join(" "),
      summary: (raw.split(/(?<=[.!?])\s/)[0] || raw).slice(0,180),
      occurred_at: findDate(raw), vendor: findVendor(raw),
      amount, currency: "USD", line_items: [],
      materials: MATS.filter(m => low.includes(m)),
      labor_hours: (raw.match(/(\d+(?:\.\d+)?)\s*(?:hrs?|hours?)\b/i)||[])[1] ? parseFloat(RegExp.$1) : null,
      workers: [], phase: PHASES.find(p => p!=="general" && low.includes(p.replace("_"," "))) || null,
      location: null, people: [], follow_up_actions: [], tags: [], flags: [], compliance_notes: null
    });
    item.tags = Array.from(new Set([].concat(item.materials, item.phase?[item.phase]:[]))).slice(0,6);
    const flags = [];
    if (item.category_confidence < 0.45) flags.push("low_confidence");
    if (["material_purchase","change_order"].includes(cat) && amount===null) flags.push("missing_amount");
    if (cat==="safety_incident") { flags.push("safety_review"); item.compliance_notes = "Possible safety event — route to a human for OSHA/insurance review."; }
    if (/\b(\d{3}[-.\s]\d{3}[-.\s]\d{4}|\d{3}-\d{2}-\d{4}|\d{13,16})\b/.test(raw)) flags.push("possible_pii");
    // date grounding: drop a date that isn't written in this item's own text
    if (item.occurred_at && !dateIsGrounded(item.occurred_at, raw)) {
      item.compliance_notes = item.compliance_notes || ("Dropped a date (" + item.occurred_at + ") not written in this item — likely copied or invented. Verify before use.");
      item.occurred_at = null;
      flags.push("date_unverified");
    }
    item.flags = Array.from(new Set(flags));
    item.raw_excerpt = raw.slice(0,200);
    item.needs_review = item.flags.some(f => ["safety_review","needs_human","missing_amount","low_confidence","possible_pii","date_unverified"].includes(f));
    return item;
  }

  function summarize(items, jobMeta) {
    let spend = 0, labor = 0; const spendByCat = {}, mats = {}, phases = {}, dates = [], catCounts = {};
    const issues = [], safety = []; let review = 0;
    items.forEach(it => {
      if (it.amount != null) { spend += +it.amount; spendByCat[it.category] = (spendByCat[it.category]||0)+ +it.amount; }
      if (it.labor_hours != null) labor += +it.labor_hours;
      (it.materials||[]).forEach(m => mats[m] = (mats[m]||0)+1);
      if (it.phase) phases[it.phase] = 1;
      if (it.occurred_at) dates.push(it.occurred_at);
      catCounts[it.category] = (catCounts[it.category]||0)+1;
      if (it.category==="issue_or_delay") issues.push(it.title||it.summary);
      if (it.category==="safety_incident" || (it.flags||[]).includes("safety_review")) safety.push(it.title||it.summary);
      const REVIEW_FLAGS = ["safety_review","needs_human","missing_amount","low_confidence","possible_pii","date_unverified"];
      if (it.needs_review || (it.flags||[]).some(f => REVIEW_FLAGS.includes(f))) review++;
    });
    dates.sort();
    const cats = Object.keys(DEMO_CATEGORIES);
    const spendArr = Object.entries(spendByCat).sort((a,b)=>b[1]-a[1]).map(([c,a])=>({category:c,label:DEMO_CATEGORIES[c].label,amount:Math.round(a*100)/100}));
    const countArr = Object.entries(catCounts).sort((a,b)=>b[1]-a[1]).map(([c,n])=>({category:c,label:DEMO_CATEGORIES[c].label,count:n}));
    const highlights = [];
    if (spend>0) highlights.push("Total recorded spend: $"+spend.toLocaleString(undefined,{minimumFractionDigits:2}));
    if (labor>0) highlights.push(labor.toFixed(1)+" labor hours logged");
    if (Object.keys(phases).length) highlights.push(Object.keys(phases).length+" trade phase(s): "+Object.keys(phases).map(p=>p.replace("_"," ")).join(", "));
    if (countArr[0]) highlights.push("Most common update: "+countArr[0].label+" ("+countArr[0].count+")");
    const nextActions = [];
    items.forEach(it => {
      (it.follow_up_actions||[]).forEach(a => { if (a && String(a).trim()) nextActions.push(String(a).trim()); });
      const title = it.title || it.summary || "item";
      if ((it.flags||[]).includes("safety_review")) nextActions.push("Review safety item: "+title);
      if ((it.flags||[]).includes("missing_amount")) nextActions.push("Add the missing cost for: "+title);
    });
    const phaseList = Object.keys(phases).length ? Object.keys(phases).map(p=>p.replace("_"," ")).join(", ") : "general work";
    let narrative = `Organized ${items.length} job update${items.length===1?"":"s"} covering ${phaseList}.`;
    if (spend>0) narrative += " Recorded spend of $"+spend.toLocaleString(undefined,{minimumFractionDigits:2})+".";
    if (labor>0) narrative += " "+labor.toFixed(1)+" labor hours logged.";
    if (issues.length) narrative += ` ${issues.length} open issue${issues.length===1?"":"s"} flagged.`;
    if (safety.length) narrative += ` ⚠ ${safety.length} safety item${safety.length===1?"":"s"} need human review.`;
    return {
      job: jobMeta||{}, item_count: items.length,
      total_spend: Math.round(spend*100)/100, currency: "USD", total_labor_hours: Math.round(labor*100)/100,
      spend_by_category: spendArr, category_counts: countArr,
      materials_tally: mats, phases_touched: Object.keys(phases),
      date_range: { start: dates[0]||null, end: dates[dates.length-1]||null },
      open_issues: issues.filter(Boolean), safety_flags: safety.filter(Boolean), needs_review: review,
      timeline: buildTimeline(items), narrative, highlights,
      next_actions: Array.from(new Set(nextActions)).slice(0,12)
    };
  }
  function buildTimeline(items) {
    const withD = [], noD = [];
    items.forEach(it => { const row = {date:it.occurred_at,category:it.category,title:it.title,summary:it.summary,amount:it.amount,flags:it.flags}; (it.occurred_at?withD:noD).push(row); });
    withD.sort((a,b)=>a.date<b.date?-1:1);
    return withD.concat(noD);
  }
  function photoItem(img, idx) {
    // Offline demo: we can't run vision, so a photo becomes a documented item.
    if (img.caption && img.caption.trim()) {
      const it = organizeItem(img.caption.trim());
      it.tags = Array.from(new Set([].concat(it.tags || [], ["photo"])));
      it.compliance_notes = it.compliance_notes || "Image not analyzed (demo mode) — extracted from the caption. Add an Anthropic API key for full photo reading.";
      return it;
    }
    return {
      category: "photo_documentation", category_confidence: 0.6,
      title: "Job-site photo (" + (img.name || "photo") + ")",
      summary: "Photo added to the job. Image contents aren't analyzed in demo mode — add an Anthropic API key to read receipts, inspection cards and site photos.",
      occurred_at: null, vendor: null, amount: null, currency: "USD", line_items: [],
      materials: [], labor_hours: null, workers: [], phase: null, location: null,
      people: [], follow_up_actions: [], tags: ["photo"], flags: ["needs_human"],
      compliance_notes: "Photo pending analysis — add an Anthropic API key for automatic reading.",
      raw_excerpt: "[photo] " + (img.name || "photo"), needs_review: true
    };
  }
  function organizeStream(stream, jobMeta, images) {
    const items = splitItems(stream).map((raw,i) => { const it = organizeItem(raw); it.source_index=i; return it; });
    (images || []).forEach(img => { const it = photoItem(img, items.length); it.source_index = items.length; items.push(it); });
    return { items, summary: summarize(items, jobMeta) };
  }
  return { organizeStream, summarize };
})();
