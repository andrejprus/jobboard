"""Fill gaps in the GeoNames / national release using reviewed Unicode CLDR 48.1 identities."""

import json
import re
import xml.etree.ElementTree as ET
from pathlib import Path

from sources import LOCALES

# ISO subdivision codes and GeoNames / registry codes are different namespaces.
# Reviewed crosswalk only. Never infer a new mapping from a numeric suffix or a fuzzy match.
CODES = json.loads(Path(__file__).with_name("subdivision-codes.json").read_text(encoding="utf-8"))
ENGLISH_TYPE = re.compile(r"\b(county|council|municipality|city|state of|governorate)\b|\bdistrict$", re.I)

# Replace only known published mistakes, never arbitrary substrings or later edits.
CORRECTIONS = {
    ("AT-9", "pt"): ("Viana", "Viena"),
    ("BG-42", "de"): ("Sofia-Capital", "Sofia-Stadt"),
    ("BG-42", "es"): ("Sofia-Capital", "Sofía-Ciudad"),
    ("BG-42", "fr"): ("Sofia-Capital", "Sofia-ville"),
    ("BG-42", "pt"): ("Sofia-Capital", "Sófia (cidade)"),
    ("LT-PN", "lt"): ("Panevėžio Apskritis", "Panevėžio apskritis"),
    ("XK-10097360", "en"): ("Pristina Districte", "Pristina District"),
}
# JobBoard editorial translations for CLDR gaps and mixed-language names.
EDITORIAL = {
    ("BG-42", "lt"): "Sofijos miesto sritis",
    ("BG-42", "pt"): "Sófia (cidade)",
}
# Statistical region names (Kosovo NUTS level 3), not covered by CLDR subdivisions.
# https://peja.rks-gov.net/wp-content/uploads/2026/11/Materiali-per-seancen-e-Kuvendit-te-Komunes-se-Pejes-dt.-27.11.2026.pdf#page=23
REGIONAL_ENDONYMS = {
    "XK-10096138": "Ferizaj", "XK-10096859": "Gjakovë", "XK-10097357": "Gjilan",
    "XK-10097358": "Mitrovicë", "XK-10097359": "Pejë", "XK-10097360": "Prishtinë",
    "XK-10097361": "Prizren",
}


def regional_labels(read):
    values = {}
    if len(set(CODES.values())) != len(CODES):
        raise ValueError("Duplicate CLDR subdivision identity")
    for locale in LOCALES:
        xml = ET.fromstring(read(f"cldr-subdivisions-{locale}.xml"))
        values[locale] = {node.attrib["type"]: node.text for node in xml.findall(".//subdivision")
                          if "alt" not in node.attrib and node.text}
    for code, subdivision in CODES.items():
        if not subdivision.startswith(code[:2].lower()) or subdivision not in values["en"]:
            raise ValueError(f"Check CLDR subdivision identity for {code}")
    return values


def enrich_regions(areas, subdivisions):
    for area in areas:
        code = area["code"]
        subdivision = CODES.get(code)
        labels = area.setdefault("labels", {})
        for lang in LOCALES:
            old = labels.get(lang)
            new = EDITORIAL.get((code, lang), subdivisions[lang].get(subdivision))
            if code in REGIONAL_ENDONYMS and lang != "en":
                new = REGIONAL_ENDONYMS[code]
            # Some CLDR locales such as German borrow the English County prefix in Ireland.
            if new and lang != "en" and ENGLISH_TYPE.search(new):
                new = subdivisions["en"].get(subdivision)
                if new and ENGLISH_TYPE.search(new):
                    new = None
            if (code, lang) in CORRECTIONS:
                previous, corrected = CORRECTIONS[code, lang]
                if old == previous:
                    new = corrected
                elif old:
                    continue
            elif old and (lang == "en" or not ENGLISH_TYPE.search(old)):
                continue
            if new and (new != area["name"] or old):
                if old and old != new:
                    # Only upgrade a previously shipped bad label when it is still an exact match.
                    area.setdefault("replaced_labels", {})[lang] = old
                labels[lang] = new
            if lang != "en" and ENGLISH_TYPE.search(labels.get(lang, area["name"])):
                raise ValueError(f"Check {code} ({lang}) before publication")
        if not labels:
            del area["labels"]
