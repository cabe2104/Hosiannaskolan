# Texter till webbplatsen

Här skriver ni texterna och dagboksinläggen i förväg, direkt i GitHub. När webbplatsen startar första gången på webbhotellet läses allt in automatiskt.

## Så redigerar du en fil i GitHub

1. Öppna filen, till exempel `sidor/home.sv.md`.
2. Klicka på pennan uppe till höger (**Edit this file**).
3. Skriv, och klicka sedan på **Commit changes**.

## Sidor (`sidor/`)

Varje sida har en svensk fil (`.sv.md`) och en engelsk (`.en.md`).

- En rad som börjar med `# ` är en rubrik och startar ett nytt avsnitt.
- En tom rad gör ett nytt stycke.
- `**så här**` blir **fetstil**. Webbadresser blir klickbara länkar.
- Den engelska filen ska ha **samma antal avsnitt i samma ordning**. Lämnar du ett avsnitt tomt visas svenskan.
- Text mellan `<!--` och `-->` är anteckningar och syns inte på sidan.

| Fil | Sida |
|---|---|
| `home` | Startsidan: rubriken över bildspelet. Första stycket visas under bildspelet, resten ovanför dagboksinläggen |
| `info` | Startsidan: de tre numrerade rutorna |
| `gava` | Ge en gåva |
| `sponsorer` | Sponsorer: texten överst. Företagen visas automatiskt under |
| `annonser` | Annonser |
| `galleri` | Galleri |
| `hosianna` | Hosiannaskolan |
| `nkc` | Nordanstigs Kristna Center |

## Dagboksinlägg (`dagbok/`)

Ett inlägg per fil. Titta på `dagbok/exempel.sv.md` för hur det ser ut. Döp filerna så att de är lätta att hitta, till exempel `2026-12-15-rivningen.sv.md` och `2026-12-15-rivningen.en.md`.

Bilder till inläggen lägger du i `bilder/` (**Add file → Upload files**) och skriver filnamnet efter `bild:` i inlägget.

## Efter lanseringen

När webbplatsen väl är igång redigerar ni i adminpanelen. Har ni ändrat filerna här efter lanseringen kan huvudadministratören läsa in dem igen under **Admin → Inställningar → Texter från GitHub**. Då ersätts sidorna som har en fil.
