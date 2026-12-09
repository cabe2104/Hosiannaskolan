# Hosiannaskolan – webbplats för återuppbyggnaden

En webbplats där företag köper annonsplats för att stödja återuppbyggnaden av Hosiannaskolan i Gnarp.

## Innehåll

| Sida | Vad den gör |
|---|---|
| **Start** | Berättelsen, aktiva annonsörer (logotyp + länk) och senaste dagboksinläggen |
| **Annonsera** | Företag väljer period och betalar med Swish (QR-kod visas) eller faktura (org.nr krävs) |
| **Dagbok** | Inlägg från administratörerna. Varje inlägg kan delas till Facebook och Instagram |
| **Galleri** | Före- och efterbilder med ett reglage för att jämföra |
| **Nordanstigs Kristna Center** | Egen sida med NKC-loggan, egna texter, nyheter och bilder |
| **Admin** (`/admin`) | Bara för inloggade. Hantera annonser, dagbok, galleri, texter, priser, utskick och inställningar |

### Så fungerar annonserna
1. Företaget beställer på sidan och får en bekräftelse via e-post. Ni får också ett mejl.
2. När betalningen har kommit in klickar ni **Betald – publicera** under Admin → Annonser.
3. Annonsen syns på startsidan från startdatumet till slutdatumet. Därefter försvinner den automatiskt.
4. Ett visst antal dagar före slutdatumet (7 som standard) skickas ett mejl med en länk där företaget kan förlänga. Uppgifterna är redan ifyllda och den nya perioden börjar där den gamla slutar.

Annonser kan också läggas in manuellt med valfritt start- och slutdatum.

## Starta lokalt

Kräver [Node.js](https://nodejs.org) 20 eller senare.

```
npm install
npm start
```

Öppna sedan http://localhost:3000. Gå till http://localhost:3000/admin första gången och skapa det första administratörskontot.

## Testversion (demoläge)

Med `DEMO=1` fylls sidan med exempelannonser, dagboksinlägg och bilder. En gul banner visar inloggningen till admin (användare `demo`, lösenord `hosianna-demo`). I demoläget skickas inga mejl, och det går inte att ändra e-postinställningar eller administratörer.

- Lokalt: `npm run demo` och öppna http://localhost:3001
- På nätet: på [render.com](https://render.com) väljer du **New → Blueprint** och sedan det här GitHub-repot. Filen `render.yaml` sköter resten. Gratisnivån somnar efter 15 minuter utan besök, så första sidvisningen tar ungefär en halv minut. Demodatan återställs när tjänsten startar om.

## Före publicering

1. **Inställningar → Webbplatsen:** ange den riktiga adressen (t.ex. `https://hosiannaskolan.se`), e-post och organisationsnummer.
2. **Inställningar → Betalning:** ange ert riktiga Swishnummer.
3. **Inställningar → E-post (SMTP):** fyll i uppgifterna från er e-postleverantör och tryck *Skicka testmejl*. Utan SMTP skickas inga mejl, men de sparas under *Utskick*.
4. **Priser:** justera perioderna och priserna.
5. **Texter:** skriv in era egna texter för varje sida.

## Driftsättning

Webbplatsen är en Node.js-app. Den sparar allt (databasen `data/db.json` och uppladdade bilder i `data/uploads/`) i mappen `data/`. Den mappen måste ligga på en **beständig disk** och säkerhetskopieras.

Passande alternativ är en liten VPS (t.ex. hos Glesys eller DigitalOcean) eller en tjänst som Render eller Railway med en beständig volym. Sätt följande miljövariabler:

- `NODE_ENV=production`, så att cookies bara skickas över HTTPS
- `PORT`, om värden kräver en viss port
- `DATA_DIR`, för att lägga data på en annan sökväg (valfritt)

Kör alltid sidan bakom HTTPS.

## Om delning till sociala medier

- **Facebook:** delningsknappen öppnar Facebooks delningsruta. Rubrik, text och bild hämtas automatiskt från inlägget (Open Graph).
- **Instagram:** Instagram tillåter inte delning via en länk från en webbsida. På mobilen öppnar knappen telefonens delningsmeny med bilden, så att man kan välja Instagram. På datorn laddas bilden ned och texten kopieras, så att man kan klistra in den i ett nytt inlägg.
