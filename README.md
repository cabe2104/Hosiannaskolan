# Vi bygger upp igen – Hosiannaskolan och Nordanstigs Kristna Center

En webbplats för återuppbyggnaden efter branden i Gnarp den 30 november 2026. Både Hosiannaskolan och Nordanstigs Kristna Center (NKC) förlorade sina lokaler i branden. De är två separata organisationer med egna Swishnummer, bankgiron, hemsidor och sociala medier.

## Flikar

| Flik | Innehåll |
|---|---|
| **Dagbok** (startsida) | Inlägg från båda organisationerna, med filter. Annonserna rullar som ett bildspel överst |
| **Annonser** | Företag köper annonsplats och väljer vilken organisation de vill stödja. De betalar med Swish (QR-kod) eller får en faktura |
| **Galleri** | Före- och efterbilder med ett jämförelsereglage. Kan filtreras per organisation |
| **Hosiannaskolan** | Egna texter, gåvouppgifter, kontakt, nyheter och bilder |
| **Nordanstigs Kristna Center** | Samma upplägg, med NKC:s uppgifter |
| **Admin** (`/admin`) | Bara för godkända administratörer |

Hela sidan finns på **svenska och engelska**. Besökaren byter språk med knappen uppe till höger. Texter som administratörerna skriver har ett eget engelskt fält, och är det tomt visas svenskan.

## Administratörer

- Det finns **ingen öppen registrering**.
- Den första administratören är **huvudadministratör**. Den skapas från miljövariablerna `ADMIN_EMAIL` och `ADMIN_PASSWORD`, eller lokalt med `node scripts/create-admin.js <e-post> <lösenord>`.
- Man kan inte ansöka om konto. Bara huvudadministratören lägger till fler administratörer, under **Användare** i admin.
- Den som glömt sitt lösenord klickar på **Glömt lösenordet?** vid inloggningen och får ett mejl med en länk som gäller i en timme.
- Bara huvudadministratören kan ändra inställningar som Swishnummer, bankgiro och e-postserver. Övriga administratörer hanterar annonser, dagbok, galleri, texter och priser.

## Så fungerar annonserna

1. Företaget beställer och får en bekräftelse via e-post på det språk det använde. Administratören får en avisering.
2. När betalningen har kommit in klickar ni **Betald – publicera** under Admin → Annonser.
3. Annonsen visas i bildspelet från startdatumet och försvinner automatiskt efter slutdatumet.
4. Ett visst antal dagar före slutdatumet (7 som standard) får företaget ett mejl med en förlängningslänk.

## Kör lokalt

Kräver [Node.js](https://nodejs.org) 20 eller senare.

```
npm install
npm start          # riktig version på http://localhost:3000
npm run demo       # testversion med exempelinnehåll på http://localhost:3001
```

## Testversion på nätet (GitHub + Render)

- **GitHub** lagrar koden.
- **Render** kör koden som en webbplats. Render bygger om sidan automatiskt varje gång ny kod pushas till GitHub.

> Testversionen på Render kör nu **PHP-versionen** i mappen `php/` (samma kod som flyttas till Websupport). Se [php/README.md](php/README.md#testversion-på-render). Node-versionen i resten av repot används inte längre.

Så här publicerar du testversionen första gången:

1. Logga in på [render.com](https://render.com) med ditt GitHub-konto.
2. Välj **New → Blueprint** och sedan repot **Hosiannaskolan**. Render läser filen `render.yaml`.
3. Fyll i `ADMIN_EMAIL` och `ADMIN_PASSWORD`. Det kontot blir huvudadministratör.
4. Klicka **Apply**. Efter några minuter får du en adress, till exempel `https://efterbranden-demo.onrender.com`, som du kan dela.

I testversionen (`DEMO=1`):
- Det finns påhittade sponsorer och givare.
- Inga mejl skickas.
- En banner visar ett delat demokonto (`demo` / `hosianna-demo`). Det är en vanlig administratör, inte huvudadministratör.

Gratisnivån somnar efter 15 minuter utan besök, så första sidvisningen tar ungefär en halv minut. Allt som ändras återställs vid omstart.

## Riktig drift

För den skarpa sidan tar du bort `DEMO`. Kör sedan på en server med **beständig disk** för mappen `data/` (databas och bilder), till exempel en liten VPS eller Render med en betald disk. Kör alltid bakom HTTPS med `NODE_ENV=production`. Fyll i Swishnummer, bankgiro och e-postserver under Inställningar.
