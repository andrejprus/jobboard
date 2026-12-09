# Geography data sources and territorial mapping

JobBoard stores one country, region and settlement directory. The checked-in release includes 50 country or territory codes. [Dataset manifest](../database/data/geography/manifest.json)

## Sources and reuse

| Scope | Attribution and reuse | Changes made by JobBoard |
| --- | --- | --- |
| Lithuania | VĮ Registrų centras, Address Register, CC BY 4.0. [Raw releases](https://www.registrucentras.lt/atviri-duomenys-ir-statistika/adresu-registro-pirminiai-duomenys-raw-data) · [License record](https://data.gov.lt/datasets/1287/) | Join settlements to the county through the official municipality code. Keep the 60 municipality links in source preparation and publish ten counties. Retain the current records, case, punctuation, diacritics and declared settlement types. |
| Latvia | Valsts zemes dienests, Valsts adrešu reģistrs, CC BY 4.0. [Dataset](https://data.gov.lv/dati/dataset/varis-atvertie-dati) · [Specification](https://www.vzd.gov.lv/lv/media/9209/download) | Follow the live register parent code through parishes. Region codes are ATVK in the form `LV-<ATVK>`. Municipalities and autonomous state cities are siblings. The city Rēzekne and surrounding Rēzeknes novads are separate records. Historical entries are excluded. |
| Estonia | Haldus- ja asustusjaotus: Maa- ja Ruumiamet, extract 09.11.2026 with reference date 01.11.2026. [Dataset and reuse conditions](https://geoportaal.maaruum.ee/est/Ruumiandmed/Haldus-ja-asustusjaotus-p119.html) | Read the EHAK DBF attributes inside the official SHP archive. Join to maakond using `MKOOD`. Use the official `TYYP` classification. The Tallinn and Kohtla-Järve city municipalities are sourced from the district records' municipality fields. Save city districts and boroughs as separate types. |
| Poland | Główny Urząd Statystyczny, TERYT TERC and SIMC. The files explicitly identify their reference date as 01.01.2026. [GUS downloads](https://eteryt.stat.gov.pl/eTeryt/rejestr_teryt/udostepnianie_danych/baza_teryt/uzytkownicy_indywidualni/pobieranie/pobieranie.aspx) · [Government-published mirror](https://github.com/KGPSP/SGR-ANALIZA/tree/main/materialy_referencyjne/teryt-referencyjny-2026-07-17/csv) · [Reuse](https://bip.stat.gov.pl/kontakt/ponowne-wykorzystywanie-informacji-sektora-publicznego/) | Use TERC voivodeship codes and SIMC settlement IDs. Map names and types from SIMC, including cities, villages and distinct components of settlements. The government mirror folder's July date identifies the retrieval, while `STAN_NA` identifies the January reference date. |
| Germany | Statistisches Bundesamt (Destatis), GV100AD, 30.09.2026. Reproduction and distribution allowed with attribution. © [BKG](https://www.bkg.bund.de) (2026), [dl-de/by-2-0](https://www.govdata.de/dl-de/by-2-0), GN250 state 31.12.2024. [Destatis source](https://www.destatis.de/DE/Themen/Laender-Regionen/Regionales/Gemeindeverzeichnis/Administrativ/Archiv/GV100ADQ/GV100AD3QAktuell.html) · [BKG dataset](https://gdz.bkg.bund.de/index.php/default/open-data/geographische-namen-1-250-000-gn250.html) · [BKG data providers](https://sgx.geodatenzentrum.de/web_public/gdz/datenquellen/datenquellen_gn250.pdf) | Save the 16 Bundesländer. GV-ISys provides cities, towns and other legally independent municipalities by AGS. GN250 adds inhabited Ortsteile and other Ortslagen by NNID. A GN250 core record with the same AGS and exact official municipality name folds into its municipality record. Unincorporated area entries are excluded. Point data from GN250 uses another coordinate reference system. The published WGS84 fields come from GeoNames where a verified name and region match is available. |
| Geographic names and enrichment | GeoNames, CC BY 4.0. [Attribution and files](https://www.geonames.org/export/) · [Dumps](https://download.geonames.org/export/dump/) · [License](https://creativecommons.org/licenses/by/4.0/) | Select populated places, normalize the parent level, add extant preferred language labels and use only geographic attributes supported by the source. |
| Country display names | Unicode® CLDR 48.1. [Territory display names](https://cldr.unicode.org/translation/displaynames/countryregion-territory-names) · [Unicode License v3](https://www.unicode.org/license.txt) | Resolve 12 required display locales and a native country name. |

The manifest records download dates, available server modification dates, license links, file hashes and counts. Address Register data includes only current Lithuanian settlements, without public address point or building data. The Lithuanian source includes 103 miestai, as well as miesteliai, kaimai, viensėdžiai and named railway settlements.

## Selected regional levels

| Code | Regions | Parent and scope rule |
| --- | --- | --- |
| LT | Apskritys | Official settlement → municipality → county. The API exposes settlement → county. |
| LV | Novadi and autonomous state cities | VAR's current hierarchy, flattening parish ancestry. The seven stand-alone state cities appear as a region and an identically named settlement inside the region. |
| EE | Maakonnad | Current national EHAK admin and settlement classification. |
| PL | Województwa | TERC/SIMC jurisdiction. |
| DE | Bundesländer | Destatis/GN250 AGS jurisdiction. |
| FR | Régions | GeoNames metropolitan regions plus Guadeloupe, Martinique, Guyane, La Réunion and Mayotte, imported under France using the separately distributed dumps. Overseas collectivities outside this regional classification are outside the release. [INSEE geographic code](https://www.insee.fr/fr/information/2560452) |
| IT | Regioni | First-order regions, including the autonomous regions. |
| ES | Comunidades autónomas | First-order communities plus the autonomous cities Ceuta and Melilla. |
| PT | Distritos and autonomous regions | 18 mainland districts and the autonomous regions of Açores and Madeira. [Portuguese administrative organization](https://transparencia.gov.pt/en/municipios/portugal-e-os-municipios/organizacao-geografica-e-administrativa/) |
| NL | Provincies | 12 European provinces. The separately coded Caribbean public bodies are outside this release. |
| BE | Régions / gewesten | Brussels-Capital, Wallonia and Flanders. |
| LU | Cantons | Current GeoNames canton divisions, without the abolished districts. |
| AT | Bundesländer | Nine federal states. |
| CZ, SK | Kraje | First-order regions, including Praha as a regional unit. |
| HU | Vármegyék and Budapest | Counties plus the capital. |
| RO | Județe and București | Counties plus the capital municipality. |
| BG | Oblasti | Provinces, with Sofia City and Sofia Province kept distinct. |
| HR | Županije and Zagreb | Counties plus the city of Zagreb at county level. |
| SI | Občine | Municipality level. |
| GR | Periféreies | 13 administrative regions and the autonomous monastic territory of Mount Athos. |
| CY | Districts | Six districts under the Republic of Cyprus geographic classification. See territorial approach below. |
| MT | Local councils | Council geography as carried by the GeoNames dataset. |
| DK | Regioner | Current five regions from the GeoNames data dated 2026-12-09. |
| SE | Län | County level. |
| FI | Maakunnat | 18 mainland regions plus Åland from the separately distributed AX dataset. |
| IE | Traditional counties | GeoNames admin2 council data is rolled into the 26 historic county footprints. Galway and Cork city authorities roll into their counties. Dublin incorporates its three suburban authorities and the city. Limerick and Waterford use combined authorities. [Current 31 local authorities](https://www.localgov.ie/about-local-government/your-local-authority) · [County and authority mapping](https://assets.publishing.service.gov.uk/media/694548ba2f0261139350894e/Ireland_Toponymic_Factfile.pdf) |
| GB | England, Scotland, Wales, Northern Ireland | The four UK constituent jurisdictions. Crown Dependencies and UK Overseas Territories are separate codes outside this release. |
| NO | Fylker | 15 current counties, with crosswalks for the six counties restored in 2024. Separately coded Arctic territories are outside the release. |
| CH | Kantone / cantons / cantoni | 26 cantons. |
| IS | Sveitarfélög | Municipalities use GeoNames admin2, under the eight broad statistical regions. |
| LI | Gemeinden | 11 municipalities. |
| UA | Oblasts and equivalent units | Autonomous Republic of Crimea and the cities of Kyiv and Sevastopol have distinct branches. See territorial approach. |
| MD | Raioane and equivalent units | Districts, separately catalogued municipalities, Găgăuzia and Stînga Nistrului. |
| RS | Districts and Belgrade | Flatten GeoNames admin2 districts and Belgrade under Serbia. |
| ME | Opštine | Municipalities, including the more recently added Tuzi and Zeta. |
| AL | Qarqe | Counties. |
| BA | Entities and Brčko | Federation, Republika Srpska and Brčko District. |
| MK | Opštini | Current GeoNames active municipal units, using the City of Skopje top-level branch for capital municipality subdivisions supplied beneath it. |
| AD | Parròquies | Seven parishes. |
| MC, VA | Direct settlements | Monaco is one commune. Its quarters are settlements under that country. Vatican City has no top-level administrative subdivision in this catalogue. |
| SM | Castelli | Nine municipalities. |
| BY | Voblastsi and Minsk | Six regions and the city of Minsk. |
| RU | Federal subjects | GeoNames snapshot contains 83 active first-order regions of Russia. See territorial approach. |
| TR | İller | Provinces. |
| GE | Mkhare and equivalent units | Regions, Tbilisi and the two autonomous republic entries from GeoNames. |
| AM | Marzer and Yerevan | Provinces and capital. |
| AZ | Rayonlar and equivalent units | Districts, separately administered cities and the autonomous republic, at GeoNames' flattened first order. |
| XK | Districts | Seven GeoNames districts under the practical project code XK. |

For a GeoNames fallback region, the stable identity is its GeoName ID. An explicit crosswalk converts to an official ISO or national code where verified, including LT, EE, PL, DE, FR, IT, ES, PT, NL, NO, FI and UA. The other project codes use the country combined with the relevant upstream regional identifier. The source code and external ID are distinct fields. These codes should not be inferred by taking arbitrary parts of a GeoNames admin key.

## Territorial approach and coverage limits

BY, RU, TR, GE, AM, AZ and XK are inactive in a new import and each can be activated individually. XK is a practical GeoNames/CLDR code. It has no assigned ISO 3166-1 alpha-3 value in this release.

The directory uses jurisdictional data, without interpreting place records as a statement of political recognition. Crimea and Sevastopol are in the Ukraine branch. The Russian fallback uses only upstream RU records inside the source's 83 active regions and does not import the regions claimed from Ukraine. Abkhazia is in Georgia's source classification. Places for which the source omits a usable administrative link in Georgia, including gaps in South Ossetia coverage, remain excluded. Transnistria appears within Moldova as a distinct territorial unit. GeoNames codes the Republic of Cyprus as CY with geographic districts. The release does not add a separate code for Northern Cyprus. Serbian records outside the Serbian district crosswalk are excluded, and XK uses its own source dataset. The Armenia and Azerbaijan imports retain upstream source-country assignments and exclude unmapped entries. They do not attempt to adjudicate Nagorno-Karabakh or normalize conflict-related historic aliases.

GeoNames locality counts are gazetteer coverage at the source dates, not national legal census totals. GeoNames PPL/PPLA supply populated places with no asserted legal city status. The five official adapters use their declared settlement or municipality types. Recognized GeoNames capital class is used for national capitals in fallback countries. In a register-backed country, geography and legal type come from the register. Coordinates, population and labels are supplemented only for a matching normalized name within the source-proven region. Where a match is ambiguous or an attribute unavailable, the field is omitted. CLDR provides all twelve country display locales. More granular regional and settlement translations depend on the GeoNames alternate-language coverage, and display falls back to native names. Alternate geographic names are kept on the same record.

## Verification and release

From the repository root, `python3 tools/geography/verify.py` checks the manifest digests, coverage counters, stable IDs, hierarchy and the five national controls. Optional country arguments limit the check. The independent Lithuanian control verifies the supplied 103 names under the ten expected counties and the eight named towns under Vilniaus apskritis.

To prepare updated files, run `python3 tools/geography/prepare.py --output /path/to/empty/staging` with standard Python 3.9 or later and HTTPS access. The command can reuse already downloaded source files with `--cache /path/to/source-cache`. Use a new cache directory to fetch a new release. Review manifests and dataset changes. Use `python3 tools/geography/verify.py --data /path/to/staging` before applying an updated release.
