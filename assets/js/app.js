/* =====================================================================
   app.js — Job Organizer single-page app.

   Talks to the PHP API (api/*.php). If the API is unreachable — e.g. the
   page is opened as a static file or before the backend is set up — it
   transparently falls back to the bundled demo data + DemoEngine, so the
   whole experience works everywhere.
   ===================================================================== */

const APP = {
  online: false,
  demo_mode: true,
  provider: "rule-based-v1 (local)",
  categories: window.DEMO_CATEGORIES,
  guardrails: window.DEMO_GUARDRAILS,
};

/* answer key for the offline accuracy demo (mirrors SampleData::answerKey) */
const ANSWER_KEY = [
  { raw: "Home Depot 6/11 receipt $1,284.50 - 18 base cabinets and hardware.", expect: { category: "material_purchase", amount: 1284.50, vendor: "Home Depot" } },
  { raw: "Rough electrical inspection PASSED 6/14, inspector signed the card.", expect: { category: "inspection", occurred_at: "2024-06-14" } },
  { raw: "Tony cut his hand on the tile saw, took him to urgent care for stitches.", expect: { category: "safety_incident", flag: "safety_review" } },
  { raw: "Client wants to add under-cabinet LED lighting, need to price it.", expect: { category: "change_order", flag: "missing_amount" } },
  { raw: "84 Lumber delivery - 40 bundles shingles and 5 boxes nails, $3,410.", expect: { category: "material_purchase", amount: 3410.00, vendor: "84 Lumber" } },
  { raw: "Rain moved in, tarped the roof and pushed completion to next week.", expect: { category: "schedule_change" } },
  { raw: "Crew of 3 on site 7:30am to 4pm doing demo, hauled to dumpster.", expect: { category: "labor_log" } },
  { raw: "Texted Sarah photos of the tile samples, waiting to hear back.", expect: { category: "client_communication" } },
  { raw: "Quartz countertop slabs arrived from ABC Supply, 2 pieces, left in garage.", expect: { category: "delivery", vendor: "ABC Supply" } },
  { raw: "Found soft, water-damaged subfloor behind the sink wall, will add time.", expect: { category: "issue_or_delay" } },
  { raw: "Pulled the electrical permit #E-2024-1188 at city hall this morning.", expect: { category: "permit_or_compliance" } },
  { raw: "Picked up 12 sheets of Hardie board and a roll of ice-and-water shield, no receipt yet.", expect: { category: "material_purchase", flag: "missing_amount" } },
  { raw: "Swung by the site, moved some stuff around, nothing major to report.", expect: { category: "other", flag: "low_confidence" } },
];

/* image answer key for the accuracy view (mirrors SampleData::imageAnswerKey) */
const IMAGE_ANSWER_KEY = [
  { file: "assets/samples/maple_receipt.png", label: "Photographed Home Depot receipt", expect: { category: "material_purchase", amount: 1284.50, vendor: "Home Depot" } },
  { file: "assets/samples/maple_inspection_card.png", label: "Photographed electrical inspection card", expect: { category: "inspection", occurred_at: "2024-06-14" } },
  { file: "assets/samples/maple_delivery_slip.png", label: "Photographed ABC Supply delivery slip", expect: { category: "delivery", vendor: "ABC Supply" } },
  { file: "assets/samples/maple_incident_note.png", label: "Photographed site incident note", expect: { category: "safety_incident", flag: "safety_review" } },
];

/* ---- next-action completion (offline persistence in localStorage) ---- */
function actionKey(jobId, text) { return "joborg_done::" + jobId + "::" + text; }
function demoDone(jobId, text) { try { return localStorage.getItem(actionKey(jobId, text)) === "1"; } catch (e) { return false; } }
function demoSetDone(jobId, text, done) { try { done ? localStorage.setItem(actionKey(jobId, text), "1") : localStorage.removeItem(actionKey(jobId, text)); } catch (e) {} }
function demoJobActions(job) {
  const s = window.DemoEngine.summarize(job.items, {});
  return (s.next_actions || []).map((t, i) => ({ id: "d" + job.id + "_" + i, text: t, done: demoDone(job.id, t) }));
}
function demoActionStats() {
  let done = 0, total = 0;
  (window.DEMO_JOBS || []).forEach(j => demoJobActions(j).forEach(a => { total++; if (a.done) done++; }));
  return { done, total };
}

/* ---------------- tiny helpers ---------------- */
const $ = (sel, root = document) => root.querySelector(sel);
const app = () => document.getElementById("app");
function esc(s) { return String(s ?? "").replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c])); }
function money(n) { return n == null ? "—" : "$" + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function fmtDate(d) { return d || "No date"; }
function toast(msg) { const t = document.getElementById("toast"); t.textContent = msg; t.classList.add("show"); clearTimeout(t._t); t._t = setTimeout(() => t.classList.remove("show"), 2600); }

function chip(cat) {
  const c = APP.categories[cat] || { label: cat, icon: "📦", color: "#64748B" };
  return `<span class="chip" style="background:${c.color}14;color:${c.color};border-color:${c.color}44">
    <span>${c.icon}</span>${esc(c.label)}</span>`;
}
const FLAG_META = {
  safety_review: ["badge-safety", "🦺 Safety review"],
  needs_human: ["badge-review", "👤 Needs human"],
  missing_amount: ["badge-missing", "💲 Missing amount"],
  low_confidence: ["badge-review", "❓ Low confidence"],
  possible_pii: ["badge-pii", "🔒 Possible PII"],
  date_unverified: ["badge-missing", "📅 Date unverified"],
};
function flagBadges(flags) {
  return (flags || []).map(f => { const m = FLAG_META[f]; return m ? `<span class="badge ${m[0]}">${m[1]}</span>` : `<span class="badge badge-review">${esc(f)}</span>`; }).join("");
}

/* ---------------- API layer ---------------- */
async function apiGet(path) {
  const r = await fetch("api/" + path, { headers: { "Accept": "application/json" } });
  if (!r.ok) throw new Error("HTTP " + r.status);
  return r.json();
}
async function apiPost(path, body) {
  const r = await fetch("api/" + path, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
  if (!r.ok) { let e; try { e = (await r.json()).error; } catch (_) {} throw new Error(e || ("HTTP " + r.status)); }
  return r.json();
}

async function bootstrapStatus() {
  try {
    const s = await apiGet("status.php");
    APP.online = true;
    APP.demo_mode = !!s.demo_mode;
    APP.provider = s.effective_provider === "local" ? "rule-based (local)" : s.effective_provider;
    if (s.categories) APP.categories = s.categories;
    if (s.guardrails) APP.guardrails = s.guardrails;
  } catch (e) {
    APP.online = false;
    APP.demo_mode = true;
    APP.provider = "rule-based (offline demo)";
  }
  renderBanner();
}
function renderBanner() {
  const b = document.getElementById("demoBanner");
  if (APP.demo_mode) {
    b.innerHTML = `<div class="demo-banner">⚙️ <strong>Demo mode</strong> — running the rule-based engine${APP.online ? "" : " (offline / no backend)"}. Add an <strong>Anthropic API key</strong> in <span class="mono">.env</span> for full Claude-powered extraction.</div>`;
  } else {
    b.innerHTML = `<div class="demo-banner" style="background:#DCFCE7;color:#166534;border-color:#BBF7D0">✅ <strong>Live AI</strong> — powered by <strong>${esc(APP.provider)}</strong>.</div>`;
  }
}

/* =====================================================================
   ROUTER
   ===================================================================== */
function router() {
  const hash = location.hash || "#/";
  const parts = hash.replace(/^#\//, "").split("/");
  const route = parts[0] || "dashboard";
  document.querySelectorAll("nav.main a").forEach(a => a.classList.toggle("active", a.getAttribute("href") === (route === "dashboard" ? "#/" : "#/" + route)));
  window.scrollTo(0, 0);
  if (route === "" || route === "dashboard") return viewDashboard();
  if (route === "job") return viewJob(parseInt(parts[1], 10));
  if (route === "organize") return viewOrganize();
  if (route === "accuracy") return viewAccuracy();
  if (route === "about") return viewAbout();
  return viewDashboard();
}

function loading(msg = "Loading…") { app().innerHTML = `<div class="center-load"><span class="spinner"></span> ${esc(msg)}</div>`; }

/* =====================================================================
   VIEW: dashboard
   ===================================================================== */
async function viewDashboard() {
  loading();
  let jobs = [], actionStats = { done: 0, total: 0 };
  try {
    if (APP.online) {
      const resp = await apiGet("jobs.php");
      jobs = resp.jobs || [];
      actionStats = resp.action_stats || actionStats;
    } else {
      jobs = window.DEMO_JOBS.map(j => ({
        id: j.id, name: j.name, client: j.client, address: j.address, status: j.status,
        item_count: j.items.length,
        review_count: j.items.filter(i => (i.flags || []).length).length,
        total_spend: j.items.reduce((s, i) => s + (i.amount || 0), 0)
      }));
      actionStats = demoActionStats();
    }
  } catch (e) { jobs = []; }

  const totJobs = jobs.length;
  const totItems = jobs.reduce((s, j) => s + (+j.item_count || 0), 0);
  const totSpend = jobs.reduce((s, j) => s + (+j.total_spend || 0), 0);
  const totReview = jobs.reduce((s, j) => s + (+j.review_count || 0), 0);
  const actPct = actionStats.total ? Math.round(100 * actionStats.done / actionStats.total) : 0;

  let html = `
    <section class="hero">
      <h1>Turn a job's <span class="accent">messy stream</span> into clean, structured data.</h1>
      <p class="lead">Paste the pile — site notes, photo captions, receipts, schedule changes — and the AI categorizes every item, pulls out the key details, and builds a tidy timeline and summary of the job.</p>
      <div class="pill-row">
        <span class="pill">📥 Notes · Receipts · Schedules</span>
        <span class="pill">🏷️ Auto-categorized</span>
        <span class="pill">🧾 Structured JSON out</span>
        <span class="pill">🕑 Timeline &amp; summary</span>
      </div>
      <div class="flex" style="margin-top:20px">
        <a class="btn btn-primary" href="#/organize">➕ Organize a new job</a>
        <a class="btn btn-ghost" href="#/about">See how it works</a>
      </div>
    </section>

    <section class="section">
      <div class="grid cols-5">
        <div class="stat"><div class="n">${totJobs}</div><div class="l">Jobs</div></div>
        <div class="stat alt"><div class="n">${totItems}</div><div class="l">Items organized</div></div>
        <div class="stat alt"><div class="n">${money(totSpend)}</div><div class="l">Recorded spend</div></div>
        <div class="stat alt"><div class="n" style="color:${totReview ? "#D97706" : "#16A34A"}">${totReview}</div><div class="l">Need review</div></div>
        <div class="stat alt">
          <div class="n" style="color:${actionStats.total && actionStats.done === actionStats.total ? "#16A34A" : "var(--orange-600)"}">${actionStats.done}/${actionStats.total}</div>
          <div class="l">Completed next actions</div>
          <div class="stat-bar"><span style="width:${actPct}%"></span></div>
        </div>
      </div>
    </section>

    <section class="section">
      <div class="section-title"><h2>Jobs</h2><a class="btn btn-ghost btn-sm" href="#/organize">+ New</a></div>`;

  if (!jobs.length) {
    html += `<div class="card empty"><div class="big">🗂️</div><p>No jobs yet. Organize your first messy job stream.</p><a class="btn btn-primary" href="#/organize">Get started</a></div>`;
  } else {
    html += `<div class="grid cols-3">` + jobs.map(j => `
      <div class="card job-card" onclick="location.hash='#/job/${j.id}'">
        <div class="flex"><h3>${esc(j.name)}</h3><div class="spacer"></div>
          <span class="badge ${j.status === "completed" ? "badge-ok" : "badge-review"}">${j.status === "completed" ? "✓ Completed" : "● In progress"}</span></div>
        <div class="job-meta">${esc(j.client || "—")}${j.address ? " · " + esc(j.address) : ""}</div>
        <div class="job-stats">
          <span><b>${j.item_count}</b> items</span>
          <span><b>${money(j.total_spend)}</b> spend</span>
          ${(+j.review_count) ? `<span style="color:#D97706"><b>${j.review_count}</b> flagged</span>` : `<span style="color:#16A34A">✓ clean</span>`}
        </div>
      </div>`).join("") + `</div>`;
  }
  html += `</section>`;
  app().innerHTML = html;
}

/* =====================================================================
   VIEW: job detail (items / timeline / summary / JSON tabs)
   ===================================================================== */
let JOB_CACHE = null;
async function viewJob(id) {
  loading("Loading job…");
  let data;
  try {
    if (APP.online) {
      data = await apiGet("jobs.php?id=" + id);
    } else {
      const j = window.DEMO_JOBS.find(x => x.id === id);
      if (!j) { app().innerHTML = notFound(); return; }
      const summary = window.DemoEngine.summarize(j.items, { id: j.id, name: j.name, client: j.client, address: j.address });
      data = { ok: true, job: j, items: j.items, summary };
    }
  } catch (e) { app().innerHTML = notFound(); return; }

  // offline: synthesize the action checklist (with persisted done state)
  if (!data.actions) {
    data.actions = (data.summary.next_actions || []).map((t, i) => ({ id: "d" + id + "_" + i, text: t, done: demoDone(id, t) }));
  }
  JOB_CACHE = data;
  const { job, items, summary } = data;

  app().innerHTML = `
    <div class="crumb"><a href="#/">Dashboard</a> › ${esc(job.name)}</div>
    <div class="section-title">
      <div><h2 style="margin-bottom:2px">${esc(job.name)}</h2>
        <div class="job-meta">${esc(job.client || "—")}${job.address ? " · " + esc(job.address) : ""}</div></div>
      <div class="flex">
        <button class="btn btn-ghost btn-sm" onclick="downloadJSON()">⬇ JSON</button>
        <button class="btn btn-ghost btn-sm" onclick="downloadCSV()">⬇ CSV</button>
        ${APP.online ? `<button class="btn btn-danger btn-sm" onclick="deleteJob(${job.id})">🗑 Delete</button>` : ""}
      </div>
    </div>

    <div class="section">
      <div class="grid cols-4">
        <div class="stat"><div class="n">${summary.item_count}</div><div class="l">Items</div></div>
        <div class="stat alt"><div class="n">${money(summary.total_spend)}</div><div class="l">Spend</div></div>
        <div class="stat alt"><div class="n">${summary.total_labor_hours || 0}</div><div class="l">Labor hrs</div></div>
        <div class="stat alt"><div class="n" style="color:${summary.needs_review ? "#D97706" : "#16A34A"}">${summary.needs_review}</div><div class="l">Need review</div></div>
      </div>
    </div>

    ${renderSummaryCard(summary)}

    <div class="section">
      <div class="flex" style="border-bottom:2px solid var(--line);gap:0">
        ${tabBtn("items", "Items", true)}
        ${tabBtn("timeline", "Timeline")}
        ${tabBtn("actions", "Next actions")}
        ${tabBtn("json", "Raw JSON")}
      </div>
      <div id="tabBody" style="margin-top:18px"></div>
    </div>`;
  showTab("items");
}

function tabBtn(key, label, active) {
  return `<button class="btn btn-ghost btn-sm" data-tab="${key}" onclick="showTab('${key}')"
    style="border:none;border-bottom:3px solid ${active ? "var(--orange-500)" : "transparent"};border-radius:0;color:${active ? "var(--orange-700)" : "var(--ink-soft)"}">${label}</button>`;
}
function showTab(key) {
  document.querySelectorAll("[data-tab]").forEach(b => {
    const on = b.dataset.tab === key;
    b.style.borderBottom = "3px solid " + (on ? "var(--orange-500)" : "transparent");
    b.style.color = on ? "var(--orange-700)" : "var(--ink-soft)";
  });
  const { items, summary } = JOB_CACHE;
  const body = document.getElementById("tabBody");
  if (key === "items") body.innerHTML = renderItems(items);
  else if (key === "timeline") body.innerHTML = renderTimeline(summary.timeline);
  else if (key === "actions") body.innerHTML = renderActions(JOB_CACHE.actions || []);
  else if (key === "json") body.innerHTML = `<pre class="json">${esc(JSON.stringify({ job: summary.job, summary: stripTimeline(summary), items, actions: JOB_CACHE.actions || [] }, null, 2))}</pre>`;
}

function renderActions(actions) {
  if (!actions.length) return `<div class="empty"><div class="big">✅</div><p>No open next actions for this job — nothing flagged for follow-up.</p></div>`;
  const done = actions.filter(a => a.done).length;
  const pct = actions.length ? Math.round(100 * done / actions.length) : 0;
  return `
    <div class="card">
      <div class="flex" style="align-items:center;gap:14px">
        <div><b>${done} of ${actions.length}</b> completed</div>
        <div class="stat-bar" style="flex:1;max-width:320px"><span style="width:${pct}%"></span></div>
        <div class="hint">${pct}%</div>
      </div>
      <div class="checklist">
        ${actions.map(a => `
          <label class="check-row ${a.done ? "done" : ""}">
            <input type="checkbox" ${a.done ? "checked" : ""} onchange="toggleAction('${a.id}', this.checked)">
            <span class="cb"></span>
            <span class="ctext">${esc(a.text)}</span>
          </label>`).join("")}
      </div>
      <p class="hint" style="margin-top:12px">Tick an item when it's done — the dashboard's “Completed next actions” metric updates automatically.</p>
    </div>`;
}

async function toggleAction(id, checked) {
  const actions = (JOB_CACHE && JOB_CACHE.actions) || [];
  const a = actions.find(x => String(x.id) === String(id));
  if (!a) return;
  a.done = checked;
  const jobId = JOB_CACHE.job.id;
  if (APP.online && /^\d+$/.test(String(id))) {
    try { await apiPost("actions.php", { id: parseInt(id, 10), done: checked }); }
    catch (e) { toast("Could not save — check connection"); a.done = !checked; }
  } else {
    demoSetDone(jobId, a.text, checked);
  }
  showTab("actions");
  toast(checked ? "Marked done" : "Marked not done");
}
function stripTimeline(s) { const c = Object.assign({}, s); return c; }

function renderItems(items) {
  if (!items.length) return `<div class="empty">No items.</div>`;
  return `<div class="grid" style="gap:14px">` + items.map(it => {
    const cls = (it.flags || []).includes("safety_review") ? "safety" : (it.needs_review || (it.flags || []).length ? "review" : "");
    const kv = [];
    if (it.occurred_at) kv.push(["Date", it.occurred_at]);
    if (it.vendor) kv.push(["Vendor", it.vendor]);
    if (it.amount != null) kv.push(["Amount", money(it.amount)]);
    if (it.labor_hours != null) kv.push(["Labor", it.labor_hours + " hrs"]);
    if (it.phase) kv.push(["Phase", String(it.phase).replace(/_/g, " ")]);
    if (it.location) kv.push(["Location", it.location]);
    if ((it.people || []).length) kv.push(["People", it.people.join(", ")]);
    return `<div class="item ${cls}">
      <div class="item-head">
        <div><div class="t">${esc(it.title || "(untitled)")}</div></div>
        <div style="text-align:right">${chip(it.category)}<div class="hint" style="margin-top:4px">conf ${Math.round((it.category_confidence || 0) * 100)}%</div></div>
      </div>
      <div class="sum">${esc(it.summary)}</div>
      ${kv.length ? `<div class="kv">${kv.map(([k, v]) => `<span><span class="k">${k}:</span> <span class="v">${esc(v)}</span></span>`).join("")}</div>` : ""}
      ${(it.tags || []).length ? `<div class="tags">${it.tags.map(t => `<span class="tag">${esc(t)}</span>`).join("")}</div>` : ""}
      ${(it.flags || []).length ? `<div class="badges-row">${flagBadges(it.flags)}</div>` : ""}
      ${it.compliance_notes ? `<div class="hint" style="margin-top:8px;color:var(--orange-700)">⚠ ${esc(it.compliance_notes)}</div>` : ""}
    </div>`;
  }).join("") + `</div>`;
}

function renderTimeline(tl) {
  if (!tl || !tl.length) return `<div class="empty">No timeline.</div>`;
  return `<div class="card"><div class="timeline">` + tl.map(t => `
    <div class="tl-item">
      <div class="tl-date">${fmtDate(t.date)}</div>
      <div class="flex wrap" style="gap:8px"><span class="tl-title">${esc(t.title)}</span>${chip(t.category)}${t.amount != null ? `<span class="badge badge-ok">${money(t.amount)}</span>` : ""}${flagBadges(t.flags)}</div>
      <div class="tl-sum">${esc(t.summary)}</div>
    </div>`).join("") + `</div></div>`;
}

function renderSummaryCard(s) {
  const spend = (s.spend_by_category || []);
  const maxSpend = Math.max(1, ...spend.map(x => x.amount));
  const mats = Object.entries(s.materials_tally || {}).slice(0, 8);
  return `<div class="section"><div class="grid cols-2">
    <div class="card">
      <h3>📋 Job summary</h3>
      <p style="color:var(--ink-soft)">${esc(s.narrative)}</p>
      ${(s.highlights || []).length ? `<ul style="margin:8px 0 0;padding-left:18px;color:var(--ink-soft)">${s.highlights.map(h => `<li>${esc(h)}</li>`).join("")}</ul>` : ""}
      ${(s.next_actions || []).length ? `<div class="hint" style="margin-top:12px">📋 ${s.next_actions.length} next action(s) — see the <b>Next actions</b> tab to check them off.</div>` : ""}
      ${(s.safety_flags || []).length ? `<div class="disclaimer" style="background:#FEE2E2;border-color:#FECACA;color:#991B1B;margin-top:14px">🦺 <b>${s.safety_flags.length} safety item(s)</b> require human review: ${s.safety_flags.map(esc).join("; ")}</div>` : ""}
    </div>
    <div class="card">
      <h3>💰 Spend by category</h3>
      ${spend.length ? spend.map(x => `
        <div class="bar-row"><span>${chip(x.category)}</span>
          <span class="bar-track"><span class="bar-fill" style="width:${Math.round(100 * x.amount / maxSpend)}%"></span></span>
          <span class="bar-val">${money(x.amount)}</span></div>`).join("") : `<p class="hint">No spend recorded.</p>`}
      ${mats.length ? `<h3 style="margin-top:18px">🧱 Materials mentioned</h3><div class="tags">${mats.map(([m, n]) => `<span class="tag">${esc(m)}${n > 1 ? " ×" + n : ""}</span>`).join("")}</div>` : ""}
      ${(s.date_range && s.date_range.start) ? `<p class="hint" style="margin-top:14px">🗓 ${s.date_range.start} → ${s.date_range.end}</p>` : ""}
    </div>
  </div></div>`;
}

function notFound() { return `<div class="empty"><div class="big">🔍</div><p>Job not found.</p><a class="btn btn-primary" href="#/">Back to dashboard</a></div>`; }

/* ---- downloads & delete ---- */
function downloadBlob(name, text, type) {
  const blob = new Blob([text], { type }); const url = URL.createObjectURL(blob);
  const a = document.createElement("a"); a.href = url; a.download = name; a.click(); URL.revokeObjectURL(url);
}
function downloadJSON() {
  if (!JOB_CACHE) return;
  downloadBlob((JOB_CACHE.job.name || "job").replace(/\s+/g, "_") + ".json",
    JSON.stringify({ job: JOB_CACHE.job, summary: JOB_CACHE.summary, items: JOB_CACHE.items }, null, 2), "application/json");
  toast("Downloaded JSON");
}
function downloadCSV() {
  if (!JOB_CACHE) return;
  const cols = ["category", "title", "summary", "occurred_at", "vendor", "amount", "labor_hours", "phase", "flags"];
  const rows = [cols.join(",")].concat(JOB_CACHE.items.map(it => cols.map(c => {
    let v = it[c]; if (Array.isArray(v)) v = v.join("|"); if (v == null) v = "";
    return `"${String(v).replace(/"/g, '""')}"`;
  }).join(",")));
  downloadBlob((JOB_CACHE.job.name || "job").replace(/\s+/g, "_") + ".csv", rows.join("\n"), "text/csv");
  toast("Downloaded CSV");
}
async function deleteJob(id) {
  if (!confirm("Delete this job and all its items?")) return;
  try { await fetch("api/jobs.php?id=" + id, { method: "DELETE" }); toast("Job deleted"); location.hash = "#/"; }
  catch (e) { toast("Delete failed"); }
}

/* =====================================================================
   VIEW: organize
   ===================================================================== */
let ORG_IMAGES = [];
function viewOrganize() {
  ORG_IMAGES = [];
  app().innerHTML = `
    <div class="crumb"><a href="#/">Dashboard</a> › Organize</div>
    <div class="section-title"><h2>Organize a job stream</h2></div>
    <div class="grid cols-2" style="align-items:start">
      <div class="card">
        <div class="form-row">
          <label class="field"><span class="lab">Job name</span><input type="text" id="jobName" placeholder="e.g. Maple Street Kitchen Remodel"></label>
        </div>
        <div class="form-row">
          <label class="field"><span class="lab">Client (optional)</span><input type="text" id="client" placeholder="Homeowner name"></label>
          <label class="field"><span class="lab">Address (optional)</span><input type="text" id="address" placeholder="Job site address"></label>
        </div>
        <label class="field">
          <span class="lab">Paste the messy job stream</span>
          <textarea id="stream" placeholder="Paste notes, receipts, schedule changes, photo captions… one per line or separated by blank lines."></textarea>
          <span class="hint">Tip: separate entries with a blank line. Try a sample below.</span>
        </label>
        <div class="flex wrap" id="sampleBtns"></div>

        <label class="field" style="margin-top:16px">
          <span class="lab">📷 Add photos <span class="hint" style="font-weight:400">— receipts, inspection cards, or pictures of the work</span></span>
          <div class="dropzone" id="dropzone">
            <input type="file" id="imgInput" accept="image/png,image/jpeg,image/webp,image/gif" multiple hidden>
            <div class="dz-inner">
              <div class="dz-icon">📸</div>
              <div><b>Drag &amp; drop photos here</b> or <button type="button" class="btn btn-ghost btn-sm" id="browseBtn">browse files</button></div>
              <div class="hint">JPG · PNG · WebP · up to 8. With a Claude API key the AI reads each photo; in demo mode photos are logged and flagged for review.</div>
            </div>
          </div>
          <div class="thumbs" id="thumbs"></div>
        </label>

        <div class="flex" style="margin-top:14px">
          <button class="btn btn-primary" id="runBtn" onclick="runOrganize(true)">✨ Organize &amp; save</button>
          <button class="btn btn-ghost" onclick="runOrganize(false)">Preview only</button>
        </div>
      </div>
      <div id="orgResult"><div class="card empty"><div class="big">🗂️</div><p>Your organized items, timeline and summary will appear here.</p></div></div>
    </div>`;
  const box = document.getElementById("sampleBtns");
  window.DEMO_SAMPLES.forEach((s, i) => {
    const b = document.createElement("button");
    b.className = "btn btn-ghost btn-sm"; b.textContent = "📄 " + s.name;
    b.onclick = () => { document.getElementById("stream").value = s.stream; document.getElementById("jobName").value = s.name; };
    box.appendChild(b);
  });
  setupDropzone();
}

/* ---- image dropzone ---- */
function setupDropzone() {
  const dz = document.getElementById("dropzone");
  const input = document.getElementById("imgInput");
  if (!dz || !input) return;
  document.getElementById("browseBtn").onclick = () => input.click();
  input.onchange = () => { readImageFiles(input.files); input.value = ""; };
  ["dragenter", "dragover"].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.add("drag"); }));
  ["dragleave", "drop"].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.remove("drag"); }));
  dz.addEventListener("drop", e => { if (e.dataTransfer && e.dataTransfer.files) readImageFiles(e.dataTransfer.files); });
}
function readImageFiles(fileList) {
  const files = Array.from(fileList || []);
  files.forEach(f => {
    if (!/^image\//.test(f.type)) { toast("Skipped a non-image file"); return; }
    if (f.size > 6 * 1024 * 1024) { toast(esc(f.name) + " is over 6 MB — skipped"); return; }
    if (ORG_IMAGES.length >= 8) { toast("Max 8 photos"); return; }
    const reader = new FileReader();
    reader.onload = () => {
      const url = reader.result;                       // data:<mime>;base64,<data>
      const data = String(url).split("base64,")[1] || "";
      ORG_IMAGES.push({ name: f.name, mime: f.type || "image/png", data, dataUrl: url, caption: "" });
      renderThumbs();
    };
    reader.readAsDataURL(f);
  });
}
function renderThumbs() {
  const box = document.getElementById("thumbs");
  if (!box) return;
  box.innerHTML = ORG_IMAGES.map((img, i) => `
    <div class="thumb">
      <img src="${img.dataUrl}" alt="${esc(img.name)}">
      <button class="thumb-x" title="Remove" onclick="removeImage(${i})">✕</button>
      <input class="thumb-cap" placeholder="optional note…" value="${esc(img.caption)}" oninput="ORG_IMAGES[${i}].caption=this.value">
    </div>`).join("");
}
function removeImage(i) { ORG_IMAGES.splice(i, 1); renderThumbs(); }

async function runOrganize(save) {
  const stream = document.getElementById("stream").value.trim();
  const images = ORG_IMAGES.slice();
  if (!stream && !images.length) { toast("Paste a job stream or add a photo first"); return; }
  const jobName = document.getElementById("jobName").value.trim() || "Untitled Job";
  const client = document.getElementById("client").value.trim();
  const address = document.getElementById("address").value.trim();
  const res = document.getElementById("orgResult");
  const payloadImages = images.map(im => ({ name: im.name, mime: im.mime, data: im.data, caption: im.caption }));
  res.innerHTML = `<div class="card center-load"><span class="spinner"></span> Organizing${images.length ? " (reading " + images.length + " photo" + (images.length > 1 ? "s" : "") + ")" : ""}…</div>`;

  let data;
  try {
    if (APP.online) {
      const path = save ? "ingest.php" : "organize.php";
      data = await apiPost(path, { stream, job_name: jobName, client, address, save, images: payloadImages });
    } else {
      data = window.DemoEngine.organizeStream(stream, { name: jobName, client, address }, images);
      data.demo_mode = true;
    }
  } catch (e) {
    res.innerHTML = `<div class="card"><p style="color:var(--red)">Error: ${esc(e.message)}</p><p class="hint">Falling back to offline engine…</p></div>`;
    data = window.DemoEngine.organizeStream(stream, { name: jobName, client, address }, images);
  }

  const summary = data.summary;
  const savedNote = (APP.online && save && data.job_id)
    ? `<div class="disclaimer">✅ Saved as a job. <a href="#/job/${data.job_id}">Open it →</a></div>`
    : (!APP.online && save ? `<div class="disclaimer">ℹ️ Offline demo — connect the backend to save jobs to the database.</div>` : "");

  res.innerHTML = `
    ${savedNote}
    ${renderSummaryCard(summary)}
    <div class="section-title" style="margin-top:6px"><h3 style="margin:0">Organized items (${data.items.length})</h3>
      <button class="btn btn-ghost btn-sm" onclick="previewJSON()">View JSON</button></div>
    ${renderItems(data.items)}`;
  // stash for JSON view
  window._previewData = { items: data.items, summary };
}
function previewJSON() {
  const d = window._previewData; if (!d) return;
  const w = document.getElementById("orgResult");
  const pre = document.createElement("div");
  pre.innerHTML = `<div class="card" style="margin-top:16px"><h3>Structured JSON output</h3><pre class="json">${esc(JSON.stringify(d, null, 2))}</pre></div>`;
  w.appendChild(pre); pre.scrollIntoView({ behavior: "smooth" });
}

/* =====================================================================
   VIEW: accuracy
   ===================================================================== */
async function viewAccuracy() {
  loading("Running accuracy test…");
  let results, itemCount, imageKey = IMAGE_ANSWER_KEY, imageResults = {}, imageScored = false;
  try {
    if (APP.online) {
      const d = await apiGet("evaluate.php");
      results = d.results; itemCount = d.item_count;
      if (d.image_key) imageKey = d.image_key;
      imageResults = d.image_results || {}; imageScored = !!d.image_scored;
    } else {
      results = { local: scoreLocal() }; itemCount = ANSWER_KEY.length;
    }
  } catch (e) {
    results = { local: scoreLocal() }; itemCount = ANSWER_KEY.length;
  }

  const providers = Object.keys(results);
  let html = `
    <div class="crumb"><a href="#/">Dashboard</a> › Accuracy</div>
    <div class="section-title"><h2>Accuracy test</h2></div>
    <div class="card" style="margin-bottom:18px">
      <p style="color:var(--ink-soft);margin:0">Every item in a hand-written <b>answer key</b> (${itemCount} items) is run through the pipeline and scored <b>field by field</b> against the correct answer. This is the honest, measurable accuracy number — no "looks about right."</p>
    </div>
    <div class="grid cols-${Math.min(providers.length, 3)}" style="margin-bottom:20px">
      ${providers.map(p => `<div class="stat"><div class="n">${results[p].accuracy}%</div><div class="l">${p === "local" ? "Rule-based (baseline)" : esc(p)}</div><div class="hint">${results[p].correct}/${results[p].checked} fields correct</div></div>`).join("")}
    </div>`;

  if (providers.length > 1) {
    const base = results.local.accuracy; const best = Math.max(...providers.filter(p => p !== "local").map(p => results[p].accuracy));
    html += `<div class="disclaimer" style="margin-bottom:20px">📈 <b>Before → after:</b> rule-based baseline ${base}% → AI ${best}% &nbsp;(<b>+${(best - base).toFixed(1)} pts</b>). Swapping the local model for Claude is the single biggest accuracy lever.</div>`;
  } else if (APP.demo_mode) {
    html += `<div class="disclaimer" style="margin-bottom:20px">ℹ️ Showing the <b>rule-based baseline</b> only. Add an Anthropic API key to see the Claude column and the before/after lift.</div>`;
  }

  const primary = providers.includes("local") ? results.local : results[providers[0]];
  html += `<div class="card"><div class="table-scroll"><table class="data">
    <thead><tr><th>Item</th><th>Predicted category</th><th>Checked fields</th></tr></thead><tbody>
    ${primary.rows.map(r => `<tr>
      <td style="max-width:320px">${esc(r.raw)}</td>
      <td>${chip(r.category)}</td>
      <td>${Object.entries(r.fields).map(([f, v]) => `<span class="badge ${v.ok ? "badge-ok" : "badge-safety"}" title="${esc(JSON.stringify(v.got))}">${v.ok ? "✓" : "✗"} ${esc(f)}</span>`).join(" ")}</td>
    </tr>`).join("")}
  </tbody></table></div></div>`;

  html += renderImageAccuracy(imageKey, imageResults, imageScored);
  app().innerHTML = html;
}

/* image-based accuracy example: same Maple Street job, photographed */
function renderImageAccuracy(imageKey, imageResults, imageScored) {
  if (!imageKey || !imageKey.length) return "";
  const provider = Object.keys(imageResults)[0];
  const scored = imageScored && provider ? imageResults[provider] : null;
  const rowByFile = {};
  if (scored) scored.rows.forEach(r => { rowByFile[r.file] = r; });

  const expChips = exp => Object.entries(exp).map(([f, v]) =>
    `<span class="badge badge-review">${esc(f)}: ${esc(f === "category" ? (APP.categories[v] ? APP.categories[v].label : v) : v)}</span>`).join(" ");

  const cards = imageKey.map(entry => {
    const r = rowByFile[entry.file];
    let predicted = "";
    if (r) {
      predicted = `<div style="margin-top:8px"><div class="hint">Predicted</div>${chip(r.category)}
        <div class="badges-row" style="margin-top:6px">${Object.entries(r.fields).map(([f, v]) => `<span class="badge ${v.ok ? "badge-ok" : "badge-safety"}" title="got: ${esc(JSON.stringify(v.got))}">${v.ok ? "✓" : "✗"} ${esc(f)}</span>`).join(" ")}</div></div>`;
    } else {
      predicted = `<div class="hint" style="margin-top:8px">🔑 Add a Claude API key to score this photo with the vision model.</div>`;
    }
    return `<div class="item">
      <div class="flex" style="gap:14px;align-items:flex-start">
        <img class="evi-img" src="${esc(entry.file)}" alt="${esc(entry.label)}">
        <div style="flex:1">
          <div class="t">${esc(entry.label)}</div>
          <div style="margin-top:6px"><div class="hint">Expected</div>${expChips(entry.expect)}</div>
          ${predicted}
        </div>
      </div>
    </div>`;
  }).join("");

  const header = scored
    ? `<div class="disclaimer" style="margin-bottom:16px">📷 <b>Image accuracy:</b> ${scored.accuracy}% (${scored.correct}/${scored.checked} fields) — the vision model read ${imageKey.length} photographed documents and extracted the same structured fields.</div>`
    : `<div class="disclaimer" style="margin-bottom:16px">📷 <b>Image inputs — same Maple Street job, photographed.</b> Contractors snap receipts, inspection cards and site notes. These run through the <b>same</b> pipeline via the vision model. In demo mode we show the photos and the hand-written expected answers; add a Claude API key to score them live.</div>`;

  return `
    <div class="section-title" style="margin-top:28px"><h2>Accuracy on image inputs</h2></div>
    ${header}
    <div class="card"><div class="grid cols-2">${cards}</div></div>`;
}
function scoreLocal() {
  let checked = 0, correct = 0; const rows = [];
  ANSWER_KEY.forEach(entry => {
    const { items } = window.DemoEngine.organizeStream(entry.raw, {});
    const item = items[0] || {};
    const fields = {};
    for (const [f, want] of Object.entries(entry.expect)) {
      checked++; let ok = false, got;
      if (f === "flag") { got = item.flags || []; ok = got.includes(want); }
      else if (f === "amount") { got = item.amount; ok = got != null && Math.abs(got - want) < 0.01; }
      else if (f === "vendor") { got = item.vendor; ok = got && got.toLowerCase().includes(String(want).toLowerCase()); }
      else { got = item[f]; ok = String(got ?? "") === String(want); }
      if (ok) correct++;
      fields[f] = { want, got, ok };
    }
    rows.push({ raw: entry.raw, category: item.category, fields });
  });
  return { checked, correct, accuracy: checked ? Math.round(1000 * correct / checked) / 10 : 0, rows };
}

/* =====================================================================
   VIEW: about / how it works
   ===================================================================== */
function viewAbout() {
  const g = APP.guardrails;
  const cats = Object.entries(APP.categories);
  app().innerHTML = `
    <div class="crumb"><a href="#/">Dashboard</a> › How it works</div>
    <div class="section-title"><h2>How the Job Organizer works</h2></div>

    <div class="card section">
      <h3>The pipeline</h3>
      <div class="grid cols-4" style="margin-top:10px">
        ${["📥 Ingest\\nSplit the messy stream into individual items", "🧹 Process\\nClean text, normalize dates & amounts", "🧭 Retrieve\\nFind nearest category examples (RAG)", "🤖 Extract\\nLLM returns structured JSON per item", "✅ Validate\\nRepair JSON, enforce the schema", "🛡️ Guardrails\\nFlag safety, PII, missing money", "🗄️ Store\\nSave to the database", "🕑 Summarize\\nBuild timeline + job summary"].map(s => {
          const [t, d] = s.split("\\n");
          return `<div class="card" style="box-shadow:none"><div style="font-weight:700">${t}</div><div class="hint">${d}</div></div>`;
        }).join("")}
      </div>
    </div>

    <div class="section">
      <div class="section-title"><h2>Categories it detects</h2></div>
      <div class="flex wrap">${cats.map(([k]) => chip(k)).join(" ")}</div>
    </div>

    <div class="section">
      <div class="section-title"><h2>Guardrails — what it can &amp; cannot do</h2></div>
      <div class="rules">
        <div class="card col can"><h3>✅ Can do</h3><ul>${g.can_do.map(x => `<li>${esc(x)}</li>`).join("")}</ul></div>
        <div class="card col cannot"><h3>⛔ Cannot do</h3><ul>${g.cannot_do.map(x => `<li>${esc(x)}</li>`).join("")}</ul></div>
      </div>
      <div class="disclaimer">⚠ ${esc(g.disclaimer)}</div>
    </div>

    <div class="section">
      <div class="section-title"><h2>The structured output</h2></div>
      <div class="card"><p style="color:var(--ink-soft)">Every item becomes a predictable JSON object — the same shape every time — so it can flow straight into invoices, schedules, or reports:</p>
      <pre class="json">${esc(JSON.stringify(sampleShape(), null, 2))}</pre></div>
    </div>`;
}
function sampleShape() {
  return {
    category: "material_purchase", category_confidence: 0.97,
    title: "Drywall & screws from Home Depot",
    summary: "Purchased 40 sheets of 5/8\" drywall and 5 boxes of screws for $842.19.",
    occurred_at: "2024-06-14", vendor: "Home Depot", amount: 842.19, currency: "USD",
    materials: ["5/8\" drywall", "drywall screws"], phase: "drywall",
    people: ["Mike"], flags: [], compliance_notes: null
  };
}

/* ---------------- boot ---------------- */
window.addEventListener("hashchange", router);
(async function () {
  await bootstrapStatus();
  router();
})();
