"""Verify the offline, separately attributed translations missing from the original release."""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
import unicodedata

ROOT = Path(__file__).resolve().parents[2] / "database/data/occupations"
LOCALES = ROOT / "translations"
MANIFEST = LOCALES / "manifest.json"
ESCO = json.loads((ROOT / "esco-manifest.json").read_text(encoding="utf-8"))


def key(kind, row):
    return row["uri"].rsplit("/", 1)[1] if kind == "skills" else row["code"]


def records(kind):
    with gzip.open(ROOT / f"{kind}.jsonl.gz", "rt", encoding="utf-8") as file:
        for record in map(json.loads, file):
            if kind != "occupations" or "/occupation/" in record["uri"]:
                yield record


def register(result, path, gaps, lang, kind, field):
    raw = path.read_bytes()
    if not raw or not raw.endswith(b"\n") or b"\r" in raw:
        raise ValueError(f"Expected non-empty UTF-8 TSV with LF endings at {path}")
    lines = raw.decode("utf-8").splitlines()
    for line in lines:
        code, text = line.split("\t")
        if (code not in gaps or not text or text.strip() != text or not unicodedata.is_normalized("NFC", text)
                or "\ufffd" in text or "\x00" in text):
            raise ValueError(f"Unknown, repeated or invalid source key {code} at {path}")
        gaps.remove(code)
    result["files"][path.relative_to(LOCALES).as_posix()] = {
        "language": lang, "type": kind, "field": field, "status": "editorial",
        "rows": len(lines), "sha256": hashlib.sha256(raw).hexdigest(),
    }


def check_corrections(rows, kind, languages):
    pending = {}
    for edit in rows:
        if edit["type"] != kind:
            continue
        code, field, lang = edit["key"], edit["field"], edit["language"]
        value = edit["text"]
        identity = (code, field, lang)
        if (lang not in languages or identity in pending or field not in ("labels", "descriptions")
                or not value.strip() or value != value.strip() or not unicodedata.is_normalized("NFC", value)
                or edit["reason"] not in ("source_correction", "terminology")):
            raise ValueError(f"Unknown, empty or duplicate correction {identity}")
        pending[identity] = edit
    for concept in records(kind):
        code = key(kind, concept)
        for field in ("labels", "descriptions"):
            for lang, text in concept.get(field, {}).items():
                identity = (code, field, lang)
                edit = pending.pop(identity, None)
                if edit:
                    if (not text or text == edit["text"]
                            or hashlib.sha256(text.encode("utf-8")).hexdigest() != edit["original_sha256"]):
                        raise ValueError(f"Recheck correction for changed source {identity}")
                    text = edit["text"]
                if "_x001e_" in text.lower() or any("\x7f" <= c <= "\x9f" or c == "\ufffd" for c in text):
                    raise ValueError(f"Broken character encoding {identity}")
    if pending:
        raise ValueError(f"Corrections refer to unknown concepts: {list(pending)[:3]}")


def build(description_batches=None):
    result = {
        "schema_version": 2, "version": ESCO["version"], "source": "JobBoard",
        "dataset_sha256": hashlib.sha256("|".join(f["sha256"] for f in ESCO["files"].values()).encode()).hexdigest(),
        "files": {},
    }
    languages = set(json.loads((ROOT.parent / "system/locales.json").read_text(encoding="utf-8"))["locales"])
    corrections = (LOCALES / "corrections.jsonl").read_bytes()
    edits = list(map(json.loads, corrections.decode("utf-8").splitlines()))
    kinds = ("occupations", "skills", "isco")
    if not edits or any(change["type"] not in kinds for change in edits):
        raise ValueError("Invalid editorial corrections")
    result["corrections"] = {"rows": len(edits), "sha256": hashlib.sha256(corrections).hexdigest()}
    for kind in kinds:
        check_corrections(edits, kind, languages)
        required = {field: {lang: set() for lang in languages} for field in ("labels", "descriptions")}
        for row in records(kind):
            for field, missing in required.items():
                for lang in languages:
                    if not row.get(field, {}).get(lang, "").strip():
                        missing[lang].add(key(kind, row))
        stem = "professions" if kind == "occupations" else kind
        for field, missing in required.items():
            prefix = stem if field == "labels" else f"desc-{stem}"
            for lang, gaps in sorted(missing.items()):
                if field == "descriptions" and description_batches is not None and (kind, lang) not in description_batches:
                    continue
                paths = sorted((LOCALES / lang).glob(f"{prefix}*.tsv"))
                group = LOCALES / lang / "groups.tsv"
                if kind == "skills" and field == "labels" and group.exists():
                    paths.append(group)
                for path in paths:
                    register(result, path, gaps, lang, kind, field)
                if gaps and (field == "labels" or paths or description_batches is not None):
                    raise ValueError(f"Missing {len(gaps)} {kind} {field} in {lang}")
    return result


if __name__ == "__main__":
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("--check", action="store_true")
    cli.add_argument("--publish-descriptions", metavar="TYPE:LOCALE", action="append",
                     help="Add a complete description set to the previously published sets.")
    args = cli.parse_args()
    batches = None
    if args.publish_descriptions:
        if args.check:
            cli.error("Use --check separately to validate the entire release.")
        previous = json.loads(MANIFEST.read_text(encoding="utf-8"))
        batches = {(f["type"], f["language"]) for f in previous["files"].values() if f["field"] == "descriptions"}
        for item in args.publish_descriptions:
            kind, _, locale = item.partition(":")
            if kind not in {"occupations", "skills", "isco"} or not (LOCALES / locale).is_dir() or not locale.isalpha():
                cli.error("Expected an existing TYPE:LOCALE.")
            batches.add((kind, locale))
    body = json.dumps(build(batches), indent=2, ensure_ascii=False) + "\n"
    if args.check:
        if MANIFEST.read_text(encoding="utf-8") != body:
            raise SystemExit("The editorial translation manifest is out of date.")
    else:
        MANIFEST.write_text(body, encoding="utf-8")
    print("Verified editorial translations for", ESCO["version"])
