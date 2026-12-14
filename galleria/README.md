# Galleria – valokuvagalleria omalle palvelimelle

Kevyt PHP-galleria jaettuun hostingiin (nano.lv / cPanel). Ei tietokantaa: tiedot tallentuvat JSON-tiedostoihin `data/`-kansioon.

- Tasattu kuvaruudukko (kuten Google Photosissa), albumikortit, kuukausiotsikot
- PhotoSwipe 5 -lightbox: pyyhkäisy, zoom, näppäimistö, kuvateksti ja päivämäärä
- Käyttöliittymä kolmella kielellä (fi / lv / en)
- Ulkoasu manalasdungeon.lv:n portfoliosivun mukaan: pellavanvaalea tausta #FBF7F0, valkoiset kortit, karmiini #9E1B32 ja kulta #C08A2E / #E4C77A. Fontit Playfair Display ja Nunito Sans ladataan omalta palvelimelta (`assets/fonts/`, SIL OFL), joten Google Fonts -pyyntöjä ei synny. Värit vaihdetaan `assets/gallery.css`-tiedoston alun muuttujista.
- Automaattiset WebP-pikkukuvat ja -näyttökuvat (GD tai Imagick), EXIF-kääntö, GPS-tiedot poistetaan näyttökuvista
- **Google Takeout -tuonti**: kansioista tulee albumit, kuvausaika, kuvateksti ja sijainti luetaan Takeoutin JSONeista, ja tuplat tunnistetaan
- **Sijainti ja kamera** tallennetaan ylläpidon tietoihin (sijainti ~100 m tarkkuudella), mutta ei koskaan julkisiin kuviin tai sivuille
- Ylläpito sivuston **passkey-kirjautumisen** takana (WebAuthn / FIDO2): galleriassa ei ole omaa ylläpitäjän salasanaa
- Valinnainen vierailijasalasana koko galleriaan (Argon2id, yrityslaskuri ja lukitus, CSRF, hunajapurkki)

**Vaatimukset:** PHP 8.0+ ja GD (tai Imagick), lisäksi exif ja fileinfo. Apache tai LiteSpeed (.htaccess).

## Asennus

1. Kopioi kansio palvelimelle, esim. `public_html/galleria/`.
2. Varmista, että PHP voi kirjoittaa kansioihin `data/`, `media/` ja `import/` (yleensä 755 riittää cPanelissa).
3. Ylläpitoon kirjaudutaan sivuston passkeyllä (`passkey/`), joten erillistä ylläpitäjän salasanaa ei aseteta.
4. Muokkaa tarvittaessa `config.php`: otsikko, alaotsikko, oletuskieli ja kuvakoot.

Galleria julkaistaan muun sivuston mukana (cPanel Git). `.gitignore` jättää kuvat, datan ja import-kansion pois versionhallinnasta, eikä julkaisu poista palvelimen tiedostoja.

## Kuvien siirto Google Photosista

1. Mene osoitteeseen **takeout.google.com**, poista kaikki valinnat ja valitse vain **Google Kuvat**. Voit rajata vientiä myös tiettyihin albumeihin. Valitse muodoksi .zip ja kooksi esim. 2 Gt.
2. Lataa zip cPanelin **File Manageriin** kansioon `galleria/import/` ja pura se siellä (*Extract*). Poista zip purkamisen jälkeen, ettei levytila lopu.
3. Avaa ylläpidosta **Tuo kansiosta** ja paina **Aloita tuonti**. Kuvat käsitellään muutama kerrallaan, ja sivun pitää olla auki tuonnin ajan.
   - Albumikansioista tulee albumit, mutta vuosikansiot ("Photos from 2023") eivät muutu albumeiksi.
   - Sama kuva voi olla sekä vuosikansiossa että albumissa. Galleriaan siitä tulee yksi kuva, joka liitetään albumiin.
   - Käsitellyt tiedostot poistetaan import-kansiosta. Virheelliset siirretään kansioon `import/_virheet/`, ja videot ohitetaan.
4. Jos vientiä on useampi zip, toista vaiheet 2–3 jokaiselle.

### Sijainti ja kamera

Tuonti ja lataus tallentavat kuvan sijainnin ja kameran `data/photos.json`-tiedostoon. Sijainti otetaan ensin Takeoutin JSONista (`geoData`, sitten `geoDataExif`) ja muuten kuvan EXIF-tiedoista. Se pyöristetään kolmeen desimaaliin (~100 m). Julkisiin näyttökuviin sijaintia ei kirjoiteta: EXIF poistetaan niistä edelleen.

**Vanhojen kuvien täydennys:** tuo sama Takeout-vienti uudelleen. Jo galleriassa olevia kuvia ei lisätä toiseen kertaan, vaan niiltä puuttuva sijainti ja kamera täydennetään (lokissa *tiedot täydennetty*). Olemassa olevaa sijaintia tai kuvatekstiä ei ylikirjoiteta.

**HEIC:** iPhonen HEIC-kuvat vaativat palvelimelle Imagickin HEIC-tuella. Ylläpidon *Asetukset*-välilehti näyttää, onko tuki olemassa. Jos ei ole, muunna kuvat JPEG:ksi ennen latausta.

## Ylläpito (`admin/`)

| Välilehti | Toiminto |
|---|---|
| Lataa | Kuvat suoraan puhelimesta tai koneelta (raahaa tai valitse), valitse albumi tai luo uusi |
| Tuo kansiosta | Takeout- tai muu kansiotuonti palvelimelta |
| Kuvat | Kuvateksti, päivämäärä, albumi, kansikuva (★), poisto; massasiirto ja -poisto |
| Albumit | Luonti, uudelleennimeäminen, poisto (kuvat säilyvät tai poistetaan) |
| Asetukset | Gallerian vierailijasalasana päälle tai pois, palvelimen tiedot, montako kuvaa sijainnilla ja kameralla |

## Rakenne

```
index.php      julkinen galleria          portti.php   salasanaportti
orig.php       alkuperäisen lataus (jos sallittu config.php:ssä)
admin/         ylläpito + api.php          assets/      CSS ja JS
lib/           PHP-kirjastot (estetty selaimelta)
data/          photos.json, albums.json, auth.json (estetty selaimelta)
media/t, l, o  pikkukuvat, näyttökuvat, alkuperäiset (o/ estetty selaimelta)
import/        tuontikansio (estetty selaimelta)
```

## Tila ja kuvamäärä

`config.php`: `media_quota_gb` (oletus 10). Kun raja täyttyy, lataus ja tuonti pysähtyvät, eikä tuontikansiosta poisteta mitään. Täyttöaste näkyy ylläpidossa.

Arvio per kuva (puhelinkuva, 12 Mpx):

| Asetus | Tila / kuva | 10 Gt riittää |
|---|---|---|
| `keep_originals => false` (oletus) | n. 0,3–0,6 Mt | n. 15 000–30 000 kuvaa |
| `keep_originals => true` | n. 3–6 Mt | n. 2 000–3 000 kuvaa |

Alkuperäiset jäävät Google Photosiin (ja Takeout-zippiin) varmuuskopioksi, joten niitä ei tarvitse säilyttää palvelimella.

**Tuonnin aikainen tila:** zip ja purettu sisältö vievät hetkellisesti kaksinkertaisen tilan. Valitse Takeoutissa zipin kooksi **1 Gt** ja käsittele zip kerrallaan: lataa, pura, poista zip, tuo ja toista.

## Huomioita

- **Varmuuskopio:** `data/`- ja `media/`-kansiot sisältävät kaiken. `media/o/` on alkuperäiset kuvat.
- **Salasanasuojaus** suojaa sivut. Kuvatiedostojen nimet ovat satunnaisia eikä kansioita voi selata, mutta suoralla kuvalinkillä kuvan voi avata ilman salasanaa.
- **Alkuperäisten lataus** (`original_download`) on oletuksena pois, koska alkuperäisissä voi olla GPS-sijainti.
- Jos tuonti katkeaa (esim. aikakatkaisu), paina *Aloita tuonti* uudelleen. Jo käsitellyt kuvat eivät tuplaannu.
- Jaetussa hostingissa kannattaa pitää `import_batch` pienenä (3–5). Jos kuvat ovat hyvin suuria ja tulee muistivirheitä, nosta PHP:n `memory_limit` cPanelin *MultiPHP INI Editorissa* (esim. 512M).
