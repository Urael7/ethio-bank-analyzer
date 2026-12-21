# Ethio Bank Analyzer

An AI-powered financial analysis platform for Ethiopian bank annual reports.
It collects the audited annual reports of four banks, extracts the key financial
statement figures, stores them with page-level source references, visualises
them in an interactive Next.js dashboard, and answers questions through a
Laravel RAG chatbot powered by Google Gemini.

| Layer | Technology | Folder |
|---|---|---|
| Document extraction | Python 3 + PyMuPDF | `extraction/` |
| Backend, database, RAG | Laravel 12 (PHP 8.2) + MySQL/MariaDB | `backend/` |
| Frontend and charts | Next.js 15 (React 19, TypeScript, Tailwind, Recharts) | `frontend/` |
| AI | Gemini (`gemini-3.5-flash-lite` answers, `gemini-embedding-001` embeddings) | |

## 1. Data collected

Four banks, three fiscal years each. Ethiopian banks use a **July to June fiscal
year**: "FY2023/24" means 1 July 2023 to 30 June 2024.

| Bank | Ownership | FY2021/22 | FY2022/23 | FY2023/24 |
|---|---|---|---|---|
| Commercial Bank of Ethiopia (CBE) | State-owned | report | report | report |
| Awash Bank | Private | report | report | report |
| Bank of Abyssinia (BoA) | Private | report | report | report |
| Dashen Bank | Private | comparative column of FY2022/23 report* | report | report |

**11 annual report PDFs** are in `reports/`, all downloaded from the banks' official
websites (the original URLs are in `data/reports.json`). CBE, Awash and Abyssinia alone
give the 9 reports the brief requires. Dashen is a 4th bank for extra comparison.

\* Dashen's own FY2021/22 report could not be found on its website. Its FY2021/22 figures
come from the audited prior-year column printed in the FY2022/23 report, and the
dashboard marks them with an asterisk.

### Figures extracted (per bank and year)

Interest income, interest expense, net interest income, profit before tax, income tax,
net profit, total assets, loans and advances (net), customer deposits, total
liabilities, total equity. That is **132 values, each stored with its source PDF and page**.

### Ratios computed (in code, not by the AI)

Loan-to-deposit, ROA, ROE, equity-to-assets, net interest income / assets, interest
expense / deposits, effective tax rate, plus year-over-year growth. The formulas are
in `backend/app/Services/FinancialDataService.php`.

## 2. Accuracy and traceability

* **Source of truth = the audited statements.** Figures are read from the Statement of
  Financial Position and the Statement of Profit or Loss, never from press releases.
  News sites quote different "profit" figures for the same bank.
* **Automatic verification.** `python extraction/verify_metrics.py` checks that every
  figure is printed on the cited page of the PDF (133 printed numbers) and that
  the accounting identities hold:
  assets = liabilities + equity, NII = interest income - interest expense, and
  net profit = profit before tax - tax.
* **Units and currency.** CBE reports in Birr, the others in Birr '000. Every value
  keeps the number *as printed* (`reported_value`) and its unit (`reported_unit`), and
  is normalised to whole Birr (`value`) so banks can be compared. All amounts are ETB.
* **Reporting scope.** CBE's statements are consolidated; the others are bank-only.
  The `scope` column records this.
* **Click-through sources.** Every number in the dashboard's data table links to the
  original PDF opened at the exact page (`/api/reports/{id}/pdf#page=N`). Chatbot
  answers list their sources the same way.
* **Restatements.** Some banks slightly restate the prior year in the next report (for
  example, Dashen's FY2022/23 total assets are 144,640,932 in the FY2022/23 report and
  144,764,349 as a comparative in FY2023/24). The platform always uses the figure from
  that year's own report.

## 3. How the RAG chatbot works

1. **Index.** `reports:import` splits the text of all ~1,600 pages into overlapping
   chunks, each tagged with bank, fiscal year and page. `reports:embed` adds a Gemini
   embedding to each chunk.
2. **Retrieve.** For each question, hybrid search runs semantic search (cosine similarity
   on embeddings) and MySQL FULLTEXT keyword search. The results are merged, and the
   search is filtered to any banks the question names.
3. **Ground.** The prompt always includes the structured figures and computed ratios,
   each block with an ID like `[M:CBE:2023/24]`, plus the retrieved passages `[S1]..[S8]`.
   It also includes **pre-computed rankings** (e.g. net-profit growth per year, highest
   first), so "which bank is highest / grew most" answers come from code, not from the
   model doing arithmetic.
4. **Generate.** Gemini answers with strict rules: use only the given sources, cite IDs,
   state the currency and fiscal year, and say so when the reports do not contain the
   answer (`grounded: false`). Low temperature, JSON schema output.
5. **Resolve sources.** Cited IDs are mapped back to report, page and PDF link. IDs
   that were not supplied are dropped. Every question and answer is logged in `chat_logs`.

Without embeddings (or without an API key for search), retrieval falls back to keyword search.

Reliability on the free tier: if the main model is overloaded or rate-limited, the
backend retries and then falls back to `GEMINI_FALLBACK_MODELS`. `reports:embed` stays
under the free tier limits (100 embeddings and 30,000 tokens per minute: `--batch=20 --pause=17000`),
waits and retries when it is rate-limited, and stops cleanly at the daily cap of 1,000
embeddings so it can be resumed the next day.

## 4. API

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/dashboard` | All figures (with sources), ratios, growth, report list |
| GET | `/api/banks` | Banks |
| GET | `/api/reports` | Collected reports |
| GET | `/api/reports/{id}/pdf` | The original PDF (add `#page=N`) |
| GET | `/api/metrics?bank=CBE&metric=net_profit&fiscal_year=2023/24` | Filterable figures with source |
| POST | `/api/chat` `{ "question": "..." }` | RAG chatbot (rate-limited to 15/min) |

Inputs are validated (bank codes, metric names, fiscal-year format, question length),
API errors are returned as JSON, and secrets stay in `.env`.

## 5. Database

Tables: `banks`, `reports`, `financial_metrics` (unique per bank, year and metric, FK to
the source report), `document_chunks` (FULLTEXT index + embedding), and `chat_logs`.
A full dump is in **`database/ethio_bank.sql`**.

## 6. Run it locally (step by step)

No hosting is needed: everything runs on your own machine in about 10 minutes.

### What you need

| Tool | Version | Notes |
|---|---|---|
| Git | any | to clone the repo |
| PHP | 8.2+ | extensions `pdo_mysql`, `mbstring`, `zip`, `fileinfo` |
| Composer | 2.x | PHP package manager |
| MySQL or MariaDB | 8.0+ / 10.4+ | on Windows, [XAMPP](https://www.apachefriends.org) provides PHP + MariaDB |
| Node.js | 18.18+ | includes npm |
| Gemini API key | free | only for the chatbot: <https://aistudio.google.com/apikey> |

Without a Gemini key the dashboard, charts, tables and PDF links all work;
only the chatbot shows "not configured".

### Step 1 - Get the code

```bash
git clone https://github.com/Urael7/ethio-bank-analyzer.git
cd ethio-bank-analyzer
```

### Step 2 - Create the database and load the dump

Start MySQL/MariaDB first (XAMPP: click **Start** next to MySQL). Then:

```bash
mysql -u root -e "CREATE DATABASE ethio_bank CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root ethio_bank < database/ethio_bank.sql
```

The dump already contains everything the app needs: banks, reports, all extracted figures
and the text chunks. It also holds semantic-search embeddings for 980 of the 3,260 chunks:
the Gemini free tier allows only 1,000 embeddings per day. The chatbot works fully anyway,
because search is hybrid and keyword search covers every chunk. To complete the
embeddings, run `php artisan reports:embed --batch=20 --pause=17000` in `backend/`
(it is resumable: run it again on later days until it says all chunks are embedded). (XAMPP on Windows: the `mysql` command is in
`C:\xampp\mysql\bin\`. If your root user has a password, add `-p`.)

### Step 3 - Start the backend (Laravel API)

```bash
cd backend
composer install
cp .env.example .env          # Windows PowerShell: copy .env.example .env
php artisan key:generate
```

Open `backend/.env` and check/set:

```
DB_USERNAME=root
DB_PASSWORD=                  # your MySQL password, empty on a default XAMPP
GEMINI_API_KEY=your-key-here  # optional, enables the chatbot
```

Then start it and leave this terminal open:

```bash
php artisan serve             # http://127.0.0.1:8000
```

Check: <http://127.0.0.1:8000/api/banks> should return JSON with 4 banks.

### Step 4 - Start the frontend (Next.js)

In a **second** terminal:

```bash
cd frontend
npm install
npm run dev                   # http://localhost:3000
```

### Step 5 - Open the app

Go to **<http://localhost:3000>**. The dashboard loads; click **Ask AI** (or use the
chat panel on wide screens) and try one of the example questions. Every answer cites
its sources; click a source to open the original PDF at that page.

### Troubleshooting

| Problem | Fix |
|---|---|
| Dashboard shows an error / no data | The backend (Step 3) is not running, or `.env` DB settings are wrong |
| `SQLSTATE[HY000] [2002]` | MySQL/MariaDB is not started |
| `could not find driver` | enable `extension=pdo_mysql` in `php.ini` |
| `composer install` fails on zip | enable `extension=zip` in `php.ini` |
| Chatbot says "not configured" | set `GEMINI_API_KEY` in `backend/.env`, then restart `php artisan serve` |
| Chatbot says "try again in a moment" | the free Gemini tier is busy or rate-limited; wait a minute |
| Backend runs on another port | start the frontend with `BACKEND_URL=http://127.0.0.1:PORT npm run dev` |

### Rebuilding the data from scratch (optional)

Only needed if you do **not** load the dump:

```bash
cd backend
php artisan migrate
php artisan reports:import                          # banks, reports, figures, text chunks
php artisan reports:embed --batch=20 --pause=17000  # chatbot search index (~45 min on the free tier, resumable)
```

Re-running extraction (optional):

```bash
pip install -r extraction/requirements.txt
python extraction/extract_pages.py      # PDF -> data/pages/*.json (text per page)
python extraction/find_statements.py    # locate the statement pages
python extraction/verify_metrics.py     # verify data/metrics.json against the PDFs
```

## 7. Project structure

```
reports/            original annual report PDFs
data/reports.json   banks + report manifest (period, source URL)
data/metrics.json   extracted figures: [value as printed, PDF page]
data/pages/         extracted text of every page
extraction/         Python: extract, locate statements, verify
backend/            Laravel API, import/embed commands, RAG services
frontend/           Next.js dashboard + chat
database/           MySQL dump
```

## 8. Design decisions and limitations

* **Figure extraction is semi-automated.** Python extracts and locates the statement
  pages. The key figures were then recorded from those pages into `data/metrics.json`
  and machine-verified against the PDF text. Bank statement layouts differ a lot
  (multi-column, split lines), so this was more reliable than a fully automatic table parser.
* ROA and ROE use year-end balances, because the year before FY2021/22 is not in scope.
* Bank of Abyssinia shows deposits on two lines (interest-bearing and interest-free).
  Customer deposits are their sum, which matches the total in the report's notes.
* Vector search runs in PHP over MySQL-stored embeddings. That is fine at this scale
  (a few thousand chunks). A larger corpus would use a vector database (pgvector, etc.).
