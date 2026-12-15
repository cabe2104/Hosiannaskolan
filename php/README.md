# PHP-versionen – för webbhotellet hos Websupport

Det här är hela webbplatsen skriven i PHP, för vanliga webbhotell. Den gör samma sak som Node-versionen i resten av repot och ser likadan ut:
- samma sidor
- samma adminpanel
- samma Swish-koder, annonser, stödmejl och språkval.

**Krav:** PHP 8.1 eller nyare med tillägget GD (för bilder). Det har nästan alla webbhotell. Någon databas behövs inte, eftersom allt sparas i en fil i mappen `data/`.

## Så flyttar ni sidan till Websupport

### 1. Skriv texterna i förväg

Texter och dagboksinlägg skrivs i mappen [`innehall/`](innehall/README.md) direkt i GitHub. De läses in automatiskt första gången sidan startar.

### 2. Ladda upp filerna

**Alternativ A, med en knapp i GitHub (rekommenderas):**

1. Hämta FTP-uppgifterna i Websupports kontrollpanel: server, användare och lösenord.
2. Gå till repot i GitHub och öppna **Settings → Secrets and variables → Actions → New repository secret**. Lägg in:
   - `FTP_SERVER`
   - `FTP_USERNAME`
   - `FTP_PASSWORD`
   - `FTP_DIR`, om webbplatsen ska ligga i en undermapp, till exempel `web/`.
3. Gå till **Actions → Publicera till webbhotellet → Run workflow**.

Samma knapp används varje gång koden eller texterna har ändrats. Data, uppladdade bilder och `config.php` på webbhotellet rörs aldrig.

**Alternativ B, för hand:**

1. Klicka på **Code → Download ZIP** i GitHub och packa upp filen.
2. Ladda upp *innehållet* i mappen `php/` till webbplatsens mapp hos Websupport, med deras filhanterare eller ett FTP-program som FileZilla.

### 3. Skapa `config.php` på webbhotellet

Kopiera `config.example.php` till `config.php` och fyll i `admin_email` och `admin_password`. Huvudadministratören skapas första gången någon besöker sidan.

När du har loggat in kan du tömma lösenordet i `config.php`. Det sparas krypterat i `data/`.

Man kan inte ansöka om konto. Huvudadministratören lägger till fler administratörer under **Användare** i admin. Den som glömt sitt lösenord klickar på **Glömt lösenordet?** vid inloggningen och får ett mejl med en länk (gäller en timme). Det kräver att e-postservern är inställd.

### 4. Öppna sidan och logga in på `/admin`

1. Under **Inställningar**, fyll i webbplatsens adress: `https://efterbranden.se`.
2. Fyll i den engelska domänen under **Engelska domäner**.
3. Fyll i e-postuppgifterna (SMTP). Klicka sedan på **Skicka testmejl till mig**.
4. Under **Organisationer**, fyll i Swishnummer och bankgiro.
5. Under **Organisationer**, kontrollera bankuppgifterna för gåvor från utlandet (visas bara på engelska).
6. Under **Paket & priser**, kontrollera frånpriserna: Baspaket 2 500 kr, Mellanpaket 10 000 kr och Stora paketet 50 000 kr.
7. Under **Inställningar → Beställningar**, fyll i vilken e-postadress som ska få mejl om nya beställningar.

### 5. Domänen efterbranden.se och en engelsk domän

Webbplatsens adress blir **efterbranden.se**. Koppla den, och en eventuell engelsk domän, till samma webbplats till samma webbplats i Websupports kontrollpanel, till exempel som alias. Skriv den engelska domänen under **Inställningar → Engelska domäner**. Besökare där får engelska från början.

## Bra att veta

- **Backup:** Allt innehåll finns i två mappar på webbhotellet:
  - `data/`: texter, inlägg, annonser och användare
  - `uploads/`: bilder och video.

  Kopiera dem då och då, eller be Websupport om deras backup. Ska sidan flyttas igen följer de två mapparna med, tillsammans med `config.php`.
- **Referensnummer:** Företag som beställer paket och privatpersoner som vill synas på sidan Sponsorer får ett eget nummer, till exempel `branden 0012`. Numret står i beställningen, i Swish-meddelandet, på bankgiro och överföring och ska stå på fakturan. I admin söker du på numret. Övriga gåvor har bara meddelandet `branden`.
- **Faktura:** Fakturor skapas i bokföringssystemet, inte på webbplatsen. Vid varje annonsbeställning mejlas företagsnamn, organisationsnummer, kontaktuppgifter och referensnummer till ekonomi (`ekonomi@nkc.be` som standard, ändras under Inställningar). Paketen är momsfria.
- **Stödmejl:** Flergångsstödjare får ett mejl automatiskt var sjätte månad. Sidan kontrollerar detta högst en gång i timmen när någon besöker den. Vill ni att det sker även när ingen besöker sidan, sätt `cron_key` i `config.php`. Lägg sedan in ett schemalagt jobb (cron) hos Websupport som anropar `https://efterbranden.se/cron?key=<cron_key>` en gång i timmen.
- **Https:** När certifikatet är på plats kan du ta bort `#` på de två raderna för https i `.htaccess`.
- **Stora filer:** Bilder får vara upp till 20 MB och video upp till 80 MB. Gränserna sätts i `.user.ini`. Om webbhotellet har lägre gränser kan Websupport höja dem.
- **Data från testversionen:** Data från Node-versionen kan läsas av PHP-versionen. Kopiera dess `db.json` till `data/` och bilderna till `uploads/`. Lösenorden fungerar som förut.

## Testversion på Render

Testversionen på Render kör den här PHP-koden i en Docker-behållare (`Dockerfile` i den här mappen, `render.yaml` i roten av repot). Websupport använder inte de filerna.

- Render bygger om testversionen automatiskt när ny kod pushas till GitHub.
- Tjänsten heter **efterbranden-demo** och får adressen `https://efterbranden-demo.onrender.com` (om namnet är ledigt visar Render den adressen under tjänstens namn).
- Den gamla Node-tjänsten **hosiannaskolan-demo** kan inte byta till PHP. Ta bort den i Render under **Settings → Delete Web Service** när den nya fungerar.
- Fyll i `ADMIN_EMAIL` och `ADMIN_PASSWORD` under **Environment** i Render. Det kontot blir huvudadministratör.
- Testversionen (`DEMO=1`) har också ett demokonto (en vanlig administratör) som visas överst på sidan, några påhittade sponsorer och givare, och skickar inga mejl.
- Gratisnivån har ingen beständig disk. Ändringar i admin försvinner när tjänsten startar om. Texter och dagboksinlägg i `innehall/` finns alltid kvar.

## Testa lokalt

```
php -S localhost:8000 dev-router.php
```
