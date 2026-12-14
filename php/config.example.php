<?php
// Kopiera den här filen till config.php på webbhotellet och fyll i.
// config.php laddas aldrig upp till GitHub.
return [
    // Huvudadministratören skapas automatiskt första gången sidan besöks.
    // Ta bort lösenordet härifrån när du har loggat in (det sparas krypterat i data/).
    'admin_email' => '',
    'admin_password' => '',

    // Valfritt: en lång slumpad text. Då kan webbhotellets schemalagda jobb (cron)
    // anropa https://efterbranden.se/cron?key=<texten> en gång i timmen.
    // Utan detta kontrolleras annonserna ändå när någon besöker sidan.
    'cron_key' => '',

    // Valfritt: lägg datamappen utanför webbroten om webbhotellet tillåter det.
    // 'data_dir' => '/home/kontonamn/data',
];
