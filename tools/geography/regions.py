"""Versioned crosswalks. GeoNames codes are scoped to a country and can differ from ISO."""

COUNTRY_TYPES = {
    "FR": "region", "IT": "region", "ES": "autonomous_community", "PT": "district",
    "NL": "province", "BE": "region", "LU": "canton", "AT": "state", "CZ": "region",
    "SK": "region", "HU": "county", "RO": "county", "BG": "oblast", "HR": "county",
    "SI": "municipality", "GR": "administrative_region", "CY": "district",
    "MT": "local_council", "DK": "region", "SE": "county", "FI": "region", "IE": "county",
    "GB": "constituent_country", "NO": "county", "CH": "canton", "IS": "municipality",
    "LI": "municipality", "UA": "oblast", "MD": "district", "RS": "district",
    "ME": "municipality", "AL": "county", "BA": "entity", "MK": "municipality",
    "AD": "parish", "SM": "municipality", "BY": "oblast", "RU": "federal_subject",
    "TR": "province", "GE": "region", "AM": "province", "AZ": "district", "XK": "district",
}

# GeoNames admin1 key -> official suffix when the two coding schemes differ.
# Other codes retain their country-prefixed upstream key. See geography-sources.md.
SUFFIXES = {
    "AT": dict(zip("01 02 03 04 05 06 07 08 09".split(), "1 2 3 4 5 6 7 8 9".split())),
    "DE": dict(zip("01 02 03 04 05 06 07 08 09 10 11 12 13 14 15 16".split(),
                   "BW BY HB HH HE NI NW RP SL SH BB MV SN ST TH BE".split())),
    "FR": dict(zip("11 24 27 28 32 44 52 53 75 76 84 93 94".split(),
                   "IDF CVL BFC NOR HDF GES PDL BRE NAQ OCC ARA PAC 20R".split())),
    "IT": dict(zip("01 02 03 04 05 06 07 08 09 10 11 12 13 14 15 16 17 18 19 20".split(),
                   "65 77 78 72 45 36 62 42 25 57 67 21 75 88 82 52 32 55 23 34".split())),
    "ES": dict(zip("07 27 29 31 32 34 39 51 52 53 54 55 56 57 58 59 60".split(),
                   "IB RI MD MC NC AS CB AN AR CN CM CL CT EX GA PV VC".split())),
    "PT": dict(zip("02 03 04 05 06 07 08 09 10 11 13 14 16 17 18 19 20 21 22 23".split(),
                   "01 02 03 04 05 06 07 08 30 09 10 11 12 13 14 15 16 17 18 20".split())),
    "NL": dict(zip("01 02 03 04 05 06 07 09 10 11 15 16".split(),
                   "DR FR GE GR LI NB NH UT ZE ZH OV FL".split())),
    "NO": dict(zip("01 04 05 08 09 12 13 14 17 18 20 21 34 42 46".split(),
                   "32 33 56 15 18 03 31 11 40 55 39 50 34 42 46".split())),
    "FI": dict(zip("01 02 04 05 06 07 08 09 10 11 12 13 14 15 16 17 18 19".split(),
                   "18 19 17 06 11 16 09 02 04 15 13 08 03 12 07 14 05 10".split())),
    "UA": dict(zip("01 02 03 04 05 06 07 08 09 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27".split(),
                   "71 74 77 12 14 26 63 65 68 35 43 30 32 09 46 48 51 53 56 40 59 61 05 07 21 23 18".split())),
}
LT_CODES = dict(zip(map(str, range(1, 11)), "AL KU KL MR PN SA TA TE UT VL".split()))
DE_STATES = dict(zip(
    ("01", "02", "03", "04", "05", "06", "07", "08", "09", "10", "11", "12", "13", "14", "15", "16"),
    "SH HH NI HB NW HE RP BW BY SL BE BB MV SN ST TH".split(),
))
PL_REGIONS = dict(zip(
    (f"{number:02}" for number in range(2, 33, 2)),
    """Dolnośląskie|Kujawsko-Pomorskie|Lubelskie|Lubuskie|Łódzkie|Małopolskie|Mazowieckie|Opolskie|Podkarpackie|Podlaskie|Pomorskie|Śląskie|Świętokrzyskie|Warmińsko-Mazurskie|Wielkopolskie|Zachodniopomorskie""".split("|"),
))
PL_GEO_CODES = dict(zip("72 73 75 76 74 77 78 79 80 81 82 83 84 85 86 87".split(), PL_REGIONS))

# Historic county footprint, folding the city or suburban authorities into the same county.
IE_CODES = {
    "L.01": "CW", "U.02": "CN", "M.03": "CE", "M.04": "CO", "U.06": "DL", "C.10": "G",
    "M.11": "KY", "L.12": "KE", "L.13": "KK", "C.14": "LM", "L.15": "LS", "L.18": "LD",
    "L.19": "LH", "C.20": "MO", "L.21": "MH", "U.22": "MN", "L.23": "OY", "C.24": "RN",
    "C.25": "SO", "M.26": "TA", "L.29": "WH", "L.30": "WX", "L.31": "WW", "L.33": "D",
    "M.42": "LK", "M.44": "WD", "L.34": "D", "L.35": "D", "L.39": "D", "C.36": "G", "M.32": "CO",
}
IE_PRINCIPAL = {"D": "L.33", "G": "C.10", "CO": "M.04"}

TYPES = {
    "ES-CE": "autonomous_city", "ES-ML": "autonomous_city",
    "IT-23": "autonomous_region", "IT-32": "autonomous_region",
    "IT-36": "autonomous_region", "IT-82": "autonomous_region", "IT-88": "autonomous_region",
    "PT-20": "autonomous_region", "PT-30": "autonomous_region",
    "HU-05": "capital_city", "RO-10": "capital_municipality", "BG-42": "capital_province",
    "HR-21": "capital_city", "GR-736572": "autonomous_monastic_state",
    "UA-30": "special_status_city", "UA-40": "special_status_city", "UA-43": "autonomous_republic",
    "MD-57": "municipality", "MD-58": "municipality", "MD-62": "municipality",
    "MD-83": "district", "MD-51": "territorial_unit", "MD-51B": "territorial_unit",
    "MD-51A": "autonomous_territory",
    "GB-NIR": "province", "BA-BRC": "district", "BY-04": "capital_city",
    "GE-51": "capital_city", "GE-04": "autonomous_republic", "GE-02": "autonomous_republic",
    "AM-11": "capital_city",
}
# Geographic administrative endonyms where GeoNames defaults to English.
ENDONYMS = {
    "FR-20R": "Corse", "FR-BRE": "Bretagne", "FR-NAQ": "Nouvelle-Aquitaine", "FR-NOR": "Normandie",
    "IT-21": "Piemonte", "IT-23": "Valle d’Aosta", "IT-25": "Lombardia", "IT-32": "Trentino-Alto Adige",
    "IT-52": "Toscana", "IT-57": "Marche", "IT-75": "Puglia", "IT-77": "Basilicata",
    "IT-82": "Sicilia", "IT-88": "Sardegna",
    "ES-AN": "Andalucía", "ES-AR": "Aragón", "ES-AS": "Principado de Asturias", "ES-CN": "Canarias",
    "ES-CL": "Castilla y León", "ES-CM": "Castilla-La Mancha", "ES-CT": "Catalunya", "ES-IB": "Illes Balears",
    "ES-MC": "Región de Murcia", "ES-MD": "Comunidad de Madrid", "ES-NC": "Comunidad Foral de Navarra",
    "ES-PV": "Euskadi", "ES-VC": "Comunitat Valenciana",
    "PT-11": "Lisboa", "PT-20": "Açores", "PT-30": "Madeira",
    "NL-NB": "Noord-Brabant", "NL-NH": "Noord-Holland", "NL-ZH": "Zuid-Holland", "NL-FR": "Fryslân",
    "BE-BRU": "Région de Bruxelles-Capitale", "BE-VLG": "Vlaanderen", "BE-WAL": "Wallonie",
    "AT-2": "Kärnten", "AT-3": "Niederösterreich", "AT-4": "Oberösterreich", "AT-6": "Steiermark",
    "AT-7": "Tirol", "AT-9": "Wien",
    "DK-17": "Region Hovedstaden", "DK-18": "Region Midtjylland", "DK-19": "Region Nordjylland",
    "DK-20": "Region Sjælland", "DK-21": "Region Syddanmark",
    "CH-ZH": "Zürich", "CH-LU": "Luzern", "CH-SG": "St. Gallen", "CH-BS": "Basel-Stadt",
    "CH-GE": "Genève", "CH-GR": "Graubünden", "GB-ENG": "England", "GB-SCT": "Scotland", "GB-WLS": "Wales",
    "GB-NIR": "Northern Ireland", "IE-D": "Baile Átha Cliath",
}
