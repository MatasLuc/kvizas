# 🎄 Kalėdos #26

Šventinis kvizas: klausimai dideliame ekrane, atsakymai telefonuose, valdymas gyvai iš admin pulto.
PHP 8.1+ ir MySQL 5.7+ / MariaDB 10.3+. Jokių papildomų paketų ar nuolat veikiančių procesų.

## Įdiegimas

1. Hostingo skydelyje sukurk tuščią MySQL duomenų bazę ir vartotoją.
2. Visus failus įkelk į svetainės aplanką (pvz., `kvizas.7istorijos.lt`). Nepamiršk paslėptų `.htaccess`.
3. Naršyklėje atidaryk `install.php`, įrašyk MySQL duomenis ir spausk „Įdiegti“.
4. Prisijunk: **Matas**, PIN **1111**. Iškart pasikeisk PIN – 1111 atspėti labai lengva.
5. Ištrink `install.php`.

Aplankai `runtime` ir `uploads` turi leisti rašyti. Būtinas HTTPS – be jo telefonai neišlaiko įjungto ekrano.
Lenteles su priešdėliu `kal_` matysi per phpMyAdmin.

> `config.php` saugo `pin_key`, kuriuo šifruojami PIN. Pasidaryk jo kopiją: be rakto PIN nebeatkursi.

## Šventės vakaras

1. **Admin → Žaidimas → Sukurti žaidimą.** Pultą laikyk telefone.
2. Kompiuteryje atidaryk ekrano nuorodą iš pulto (arba `/ekranas/` prisijungęs kaip adminas) ir spausk „Pradėti rodymą“ – tai įjungia garsą ir visą ekraną.
3. Svečiai nuskaito QR arba įrašo kodą.
4. Spausk „Pradėti žaidimą“, toliau – „Toliau“.

Repeticijai pažymėk **Bandomasis žaidimas**: žais robotai, rezultatai nepateks į archyvą.

## Kaip suskirstyta

| Vieta | Kas ten |
|---|---|
| `index.php`, `assets/js/player.js` | Žaidėjo telefonas |
| `ekranas/`, `assets/js/screen.js`, `sound.js` | Didysis ekranas |
| `admin/`, `assets/js/admin.js`, `admin-live.js` | Admin pultas |
| `inc/game.php` | Žaidimo eiga, laikas, taškai |
| `inc/settings.php` | Visi nustatymai (forma pulte sukuriama pagal šį sąrašą) |
| `inc/api_player.php`, `inc/api_admin.php` | Užklausos |
| `sql/schema.sql` | Lentelės |

Sinchronizacija: serveris paskelbia tikslų klausimo pradžios laiką kelias sekundes į priekį, įrenginiai suderina laikrodžius su serveriu ir klausimą parodo patys. Telefonai kas ~0,7 s tikrina mažą `runtime/KODAS.json` failą, todėl bazė neapkraunama.

Trečiųjų šalių dalys: [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) (MIT), šriftai Nunito ir Berkshire Swash (SIL OFL 1.1).
