"""Print lines matching key financial labels, with page numbers: python extraction/grep_lines.py STEM [maxpage]"""
import json, pathlib, re, sys
sys.stdout.reconfigure(encoding="utf-8")
ROOT = pathlib.Path(__file__).resolve().parent.parent
LABELS = r"^\s*(total assets|loans and advances|deposits? from customers|customers'? deposits?|deposits|total liabilities|total equity|total (share ?holders'?|shareholders) equity|interest income|interest expense|net interest income|fees? and commission income|net fees?|total operating income|total income|profit before (tax|income tax)|profit after tax|profit for the (year|period)|net profit|income tax expense|total operating expenses?|total expenses?|personnel|statement of)"
stem = sys.argv[1]
doc = json.loads((ROOT / "data" / "pages" / f"{stem}.json").read_text(encoding="utf-8"))
pages = sys.argv[2:]
sel = [doc["pages"][int(p)-1] for p in pages] if pages else doc["pages"]
for p in sel:
    for line in p["text"].splitlines():
        if re.search(LABELS, line, re.I) and re.search(r"\d{3}", line):
            print(f"p{p['page']}: {re.sub(r' {2,}', ' | ', line.strip())[:150]}")
