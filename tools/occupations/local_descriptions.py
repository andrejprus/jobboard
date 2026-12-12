"""Verify the independently authored descriptions for the local registry."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import unicodedata

DATA = Path(__file__).resolve().parents[2] / "database" / "data"
BASE = DATA / "occupations" / "translations" / "notes"
MANIFEST = BASE / "manifest.json"
LOCALES = json.loads((DATA / "system" / "locales.json").read_text(encoding="utf-8"))["locales"]
PATTERN = re.compile(r"(categories|subcategories|professions|skills|certifications|positions|industries):[a-zA-Z0-9_-]+")
REFERENCE = {
    "title": "Eurostat, NACE Rev. 2.1 – Statistical classification of economic activities in the European Union, 2026 edition",
    "url": "https://ec.europa.eu/eurostat/en/web/products-manuals-and-guidelines/w/ks-01-26-047",
    "document": "https://ec.europa.eu/eurostat/documents/3859598/24236479/KS-01-26-047-EN-N.pdf/5981f460-0e45-c41b-ef63-c62ccd77ba96",
    "sha256": "3cd7bc5d1dcc60c3e0ecaefa732ad2d30d87d009abf5b1b823632e12a8dd0cd4",
    "retrieved_at": "2026-12-12T21:09:00Z",
    "copyright": "© European Union, 2026",
    "license": "https://creativecommons.org/licenses/by/4.0/",
    "changes": "Independent summaries and translations of activity scopes, without photographs or illustrations.",
}


def check_release(files, require_all):
    indexed = {}
    seen = {lang: set() for lang in LOCALES}
    english = {}
    for filename in sorted(files, key=lambda x: (not x.startswith("en/"), x)):
        lang, name = filename.split("/")
        if lang not in seen or not re.fullmatch(r"(?:industries|directions|occupations)-[0-9]+\.tsv", name):
            raise ValueError(f"Unknown notes file: {filename}")
        content = (BASE / filename).read_bytes()
        if not content.endswith(b"\n") or b"\r" in content:
            raise ValueError(f"Expected newline-delimited UTF-8: {filename}")
        rows = {}
        for number, line in enumerate(content.decode("utf-8").splitlines(), 1):
            identity, note = line.split("\t")
            if (not PATTERN.fullmatch(identity) or identity in seen[lang] or
                    not 25 <= len(note) <= 1250 or note.strip() != note or not note.endswith(".") or
                    re.search(r"\b(?:TODO|TBD)\b|[\ufffd<>\x00-\x1f\x7f-\x9f]|https?://|  ", note, re.I) or
                    not unicodedata.is_normalized("NFC", note)):
                raise ValueError(f"Invalid notes entry at {filename}:{number}")
            if lang != "en" and note.casefold() == english[name][identity].casefold():
                raise ValueError(f"Copied source at {filename}:{number}")
            rows[identity] = note
            seen[lang].add(identity)
        if lang == "en":
            english[name] = rows
        elif list(rows) != list(english[name]):
            raise ValueError(f"Incomplete or reordered notes at {filename}")
        indexed[filename] = {"language": lang, "rows": len(rows),
                             "sha256": hashlib.sha256(content).hexdigest(), "status": "editorial"}
    if not indexed or (require_all and (not seen["en"] or any(keys != seen["en"] for keys in seen.values()))):
        raise ValueError("An active language lacks notes")
    return {"schema": 1, "source": "JobBoard", "classification_reference": REFERENCE, "files": indexed}


if __name__ == "__main__":
    cli = argparse.ArgumentParser(description=__doc__)
    action = cli.add_mutually_exclusive_group(required=True)
    action.add_argument("--check", action="store_true")
    action.add_argument("--publish", nargs="+", metavar="LOCALE/GROUP.tsv")
    opts = cli.parse_args()
    if opts.check:
        expected = check_release([p.relative_to(BASE).as_posix() for p in BASE.glob("*/*.tsv")], True)
        if json.loads(MANIFEST.read_text(encoding="utf-8")) != expected:
            raise ValueError("Description manifest is out of date")
    else:
        previous = json.loads(MANIFEST.read_text(encoding="utf-8"))["files"] if MANIFEST.exists() else {}
        expected = check_release(set(previous).union(opts.publish), False)
        MANIFEST.write_text(json.dumps(expected, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print("Verified", sum(row["rows"] for row in expected["files"].values()), "local descriptions")
