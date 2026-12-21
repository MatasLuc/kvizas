# 🎄 Kalėdos #26

Šventinis kvizas: klausimai dideliame ekrane, atsakymai telefonuose, valdymas gyvai iš admin pulto.
PHP 8.1+ ir MySQL 5.7+ / MariaDB 10.3+. Visi reikalingi paketai jau pridėti, nuolat veikiančių procesų nereikia.

## Įdiegimas

1. Hostingo skydelyje sukurk tuščią MySQL duomenų bazę ir vartotoją.
2. Visus failus įkelk į svetainės aplanką (pvz., `kvizas.7istorijos.lt`). Nepamiršk paslėptų `.htaccess`.
3. Naršyklėje atidaryk `install.php`, įrašyk MySQL duomenis ir spausk „Įdiegti“.
4. Prisijunk: **Matas**, PIN **1111**. Iškart pasikeisk PIN – 1111 atspėti labai lengva.
5. Ištrink `install.php`.

Aplankai `runtime` ir `uploads` turi leisti rašyti. Būtinas HTTPS – be jo telefonai neišlaiko įjungto ekrano.
Lenteles su priešdėliu `kal_` matysi per phpMyAdmin.

> `config.php` saugo `pin_key`, kuriuo šifruojami PIN. Pasidaryk jo kopiją: be rakto PIN nebeatkursi.

## Atnaujinimas

1. Pasidaryk `config.php` ir duomenų bazės kopiją.
2. Naujus failus įkelk ant senų. **Neliesk** `config.php`, `uploads/` ir `runtime/` – ZIP jų turinio neturi.
3. Ištrink `install.php`. Naujos lentelės susikuria pačios.

## Claude pagalbininkas (DI)

1. [platform.claude.com](https://platform.claude.com/) susikurk paskyrą, „Billing“ papildyk sąskaitą, „API keys“ sukurk raktą.
2. **Admin → 🤖 DI** įklijuok raktą. Jis patikrinamas ir saugomas užšifruotas `config.php` raktu.

Claude tik siūlo: klausimai, pakeitimai, eilė ir nustatymai įrašomi tau patvirtinus kortelę. PIN kodų jis nemato; vardus ir rezultatus perskaito tik tada, kai jų reikia prašymui. Pokalbio tekstas ir pridėtos nuotraukos siunčiami „Anthropic“. Serveris turi leisti išeinančius HTTPS ryšius į `api.anthropic.com`, o nuotraukų paieškai – į `commons.wikimedia.org` ir `upload.wikimedia.org`. „Commons“ nuotraukos vardas – `commons-NUMERIS`; autorius ir licencija: `https://commons.wikimedia.org/?curid=NUMERIS`.

## Šventės vakaras

1. **Admin → Žaidimas → Sukurti žaidimą.** Pultą laikyk telefone.
2. Kompiuteryje atidaryk ekrano nuorodą iš pulto (arba `/ekranas/` prisijungęs kaip adminas) ir spausk „Pradėti rodymą“ – tai įjungia garsą ir visą ekraną.
3. Svečiai nuskaito QR arba įrašo kodą.
4. Spausk „🔍 Patikrinti“ ir palauk, kol laukiamajame bus „✅ Paruošta“ – ekranas nuotraukas ir dainas parsisiunčia iš anksto.
5. Spausk „Pradėti žaidimą“, toliau – „Toliau“.

Repeticijai pažymėk **Bandomasis žaidimas**: žais robotai, rezultatai nepateks į archyvą.

## Kaip suskirstyta

| Vieta | Kas ten |
|---|---|
| `index.php`, `assets/js/player.js` | Žaidėjo telefonas |
| `ekranas/`, `assets/js/screen.js`, `screen-show.js`, `sound.js` | Didysis ekranas |
| `inc/show.php` | Šou: efektų, pertraukų ir užduočių sąrašai, bonusai |
| `admin/`, `assets/js/admin.js`, `admin-live.js` | Admin pultas |
| `inc/ai.php`, `inc/api_ai.php`, `assets/js/admin-ai.js` | Claude pagalbininkas |
| `inc/scene.php` | Žiemos kaimelis fone |
| `lib/` | „Anthropic“ PHP SDK (sutrumpintas) |
| `inc/game.php` | Žaidimo eiga, laikas, taškai |
| `inc/settings.php` | Visi nustatymai (forma pulte sukuriama pagal šį sąrašą) |
| `inc/api_player.php`, `inc/api_admin.php` | Užklausos |
| `sql/schema.sql` | Lentelės |

Sinchronizacija: serveris paskelbia tikslų klausimo pradžios laiką kelias sekundes į priekį, įrenginiai suderina laikrodžius su serveriu ir klausimą parodo patys. Telefonai kas ~0,7 s tikrina mažą `runtime/KODAS.json` failą, todėl bazė neapkraunama.

Trečiųjų šalių dalys: [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) (MIT), [Anthropic PHP SDK](https://github.com/anthropics/anthropic-sdk-php) ir Guzzle (licencijos – `lib/`), šriftai Nunito ir Berkshire Swash (SIL OFL 1.1).
