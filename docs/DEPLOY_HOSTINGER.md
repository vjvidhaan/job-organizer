# Deploy to Hostinger → https://vtsp.vidhaanjain.com/

This app is plain **PHP + MySQL + static HTML/JS**, so it runs on **any** Hostinger
plan (Single, Premium, Business, Cloud, or VPS) with **no build step**. Total time: ~15 minutes.

> **A note on the Hostinger "MCP":** there is no MCP that uploads website files to
> shared hosting — Hostinger's API/MCP only manages VPS, DNS and domains. Website
> files go up through **hPanel → File Manager** (or FTP/Git). This guide uses File
> Manager, which needs no credentials to leave your machine.

---

## Step 0 — Point the domain/subdomain (once)
In **hPanel → Domains**, make sure `vtsp.vidhaanjain.com` exists and points to this
hosting account. If it's a subdomain, note the document root it created
(usually `public_html/vtsp` or a dedicated `public_html` for the subdomain).
The folder that the subdomain serves is your **web root** below.

---

## Step 1 — Create the MySQL database
1. hPanel → **Databases → MySQL Databases**.
2. Create a database (e.g. `joborg`), a user, and a strong password. **Grant the user All Privileges** on that database.
3. Write down the four values Hostinger shows:
   - **Host** (often `localhost`)
   - **Database name** (e.g. `u123456789_joborg`)
   - **Username** (e.g. `u123456789_joborg`)
   - **Password**

*(You can skip the database entirely and set `DB_DRIVER=sqlite` in Step 3 — the app
will use a file database. MySQL is recommended for a real deployment.)*

---

## Step 2 — Upload the files
> ✅ **A ready-to-upload bundle is already built for you:**
> `job-organizer-dist.zip` (in the project's parent folder). It has Linux-safe
> forward-slash paths, includes the `.htaccess`/`.env.example` files, and excludes
> your secrets and local database. Just upload that zip in this step.

1. Use `job-organizer-dist.zip` — or zip the **contents** of the `job-organizer/`
   folder yourself (not the folder itself; see "Build a bundle" below).
2. hPanel → **File Manager** → open your web root (e.g. `public_html`).
3. **Upload** the zip and **Extract** it there.
4. Confirm `index.html`, `api/`, `assets/`, `config/`, `src/` sit directly in the web root.

Your web root should look like:
```
public_html/
├── index.html
├── .htaccess
├── api/  assets/  config/  data/  docs/  scripts/  sql/  src/
```

---

## Step 3 — Configure `.env`
1. In File Manager, copy `.env.example` → `.env` (right-click → Copy, then rename).
2. Edit `.env`:
   ```ini
   ANTHROPIC_API_KEY=sk-ant-...          # paste your real key here
   AI_PROVIDER=claude

   DB_DRIVER=mysql
   DB_HOST=localhost
   DB_NAME=u123456789_joborg
   DB_USER=u123456789_joborg
   DB_PASS=your-db-password

   APP_ENV=production
   APP_DEBUG=false
   ```
   > 🔒 Never commit `.env` or paste the key into chat/email. The included `.htaccess`
   > already blocks the web from serving `.env`, `*.yaml`, `*.log` and `*.sqlite`.

---

## Step 4 — Make `data/` writable
In File Manager, set permissions on the `data/` folder (and its subfolders
`cache`, `vectordb`, `embeddings`, `uploads`) to **755** (or 775). The app writes the
RAG index and response cache there.

---

## Step 5 — First load = auto-setup
Open **https://vtsp.vidhaanjain.com/**.
On the first request the app automatically:
- creates the `jobs` and `items` tables in your MySQL database, and
- seeds two sample jobs so the dashboard isn't empty.

You should see the dashboard with **2 jobs**. If the key is set correctly the top
banner is **green ("Live AI")**; otherwise it shows **"Demo mode"** (rule-based).

*(Optional explicit DB import: hPanel → phpMyAdmin → select your DB → Import → upload
`sql/schema.sql`. Not required — the app self-migrates.)*

---

## Step 6 — Smoke test
- **Organize** → click a sample → **Organize & save** → open the saved job.
- **Accuracy** → confirm you get a score (and the Claude column if the key is live).
- Download a job as **JSON** and **CSV**.

Done. 🎉

---

## Build a ready-to-upload bundle (optional helper)
From a machine with zip:
```bash
cd job-organizer
zip -r ../job-organizer-dist.zip . \
  -x ".git/*" -x "data/joborg.sqlite" -x "data/cache/*" -x "data/vectordb/*" -x ".env"
```
Upload `job-organizer-dist.zip` in Step 2. (Keep `.env.example`; create the real
`.env` on the server in Step 3.)

---

## Troubleshooting on Hostinger
| Symptom | Fix |
|---|---|
| 500 error / blank page | Temporarily set `APP_DEBUG=true` in `.env`, reload, read the message; check `data/cache/app.log`. |
| "Database connection failed" | Re-check the four MySQL values; ensure the user has privileges on that DB. Try `DB_DRIVER=sqlite` to isolate. |
| Stuck on "Demo mode" | `ANTHROPIC_API_KEY` empty or `AI_PROVIDER` not `claude`. Edit `.env`, reload. |
| Can't write RAG index | Set `data/` (and subfolders) to 755/775. |
| PHP version error (`match`/`fn`) | Set the PHP version to **8.0+** in hPanel → Advanced → PHP Configuration. |
| API calls time out | Some plans limit outbound HTTP; confirm `curl` is enabled (hPanel → PHP extensions). |
