# Yogo — taksi va yetkazib berish

Sayt, haydovchi/kuryer, kompaniya va avtopark kabinetlari, dispetcherlik va boshqaruv paneli.

| Qism | Texnologiya | Joyi |
|---|---|---|
| API va sahifalar | PHP 8.3 | `web/` |
| Jonli xarita, buyurtma tarqatish | Go | `realtime/` |
| Baza | MySQL 8 | `sql/schema.sql` |
| Android: mijoz, haydovchi, kuryer | Kotlin, Java | `android/` |

## Lokal ishga tushirish (bitta buyruq)
Docker o'rnatilgan bo'lsa (Windows, macOS, Linux), `yogo/` papkasida:

```bash
docker compose up --build
```
Birinchi safar baza, demo ma'lumot va admin yaratiladi. Sayt: http://127.0.0.1:8080, haydovchi: `/drive`, boshqaruv: `/admin`.
Admin emaili va paroli ishga tushganda oynada chiqadi. Kirish kodi (SMS) lokalda ekranning o'zida ko'rinadi.

Telefondagi ilovani ulash: kompyuterning Wi-Fi IP manzilini bering va APK'ni shu manzil bilan yig'ing.

```bash
YOGO_HOST=192.168.1.10 docker compose up --build
```
Bunda sayt faqat shu IP'da ochiladi va tarmoqdagi hamma ko'ra oladi. Brauzer IP manzilda GPS bermaydi, shuning uchun haydovchi
kabinetini brauzerda 127.0.0.1 da, telefonda esa ilovada sinang.

## Docker'siz
1. MySQL'da `yogo` bazasi va foydalanuvchi yarating, `.env.example` dan `.env` qiling (`openssl rand -hex 32` bilan ikki sir).
2. `php web/cli.php install`, xohlasangiz `php web/cli.php demo`.
3. `OWNER_PASSWORD='...' php web/cli.php owner email@misol.uz Ism`
4. `cd web/public && PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8080 index.php`
5. `cd realtime && go build -o yogo-realtime . && ./yogo-realtime`

Sayt: `/`, haydovchi: `/drive`, boshqaruv: `/admin`.

## Android ilovalar
Uchala ilova bitta koddan yig'iladi: `client`, `driver`, `courier`. JDK 17+ va Android SDK 36 kerak.

```bash
cd android && ./gradlew assembleDebug -PyogoUrl=http://192.168.1.10:8080
```
`-PyogoUrl` berilmasa emulyator manzili (`http://10.0.2.2:8080`) olinadi. Reliz (`assembleRelease`) faqat HTTPS manzil bilan yig'iladi,
imzo `android/key.properties` dan olinadi (repoga kirmaydi). Tarjima va mashina suratlari saytnikidan olinadi.

## Testlar
- `DB_USER=... DB_PASS=... php web/tests/run.php` — faqat `yogo_test` bazasida ishlaydi va uni tozalaydi.
- `cd realtime && go test -race ./...`
- `node tests/e2e.js` — brauzerda to'liq yo'l (demo ma'lumotli lokal server kerak). Docker bilan: `DOCKER=1 ADMIN_PASS=... node tests/e2e.js`
- `cd android && ./gradlew :core:testDebugUnitTest lintDebug`; `YOGO_LIVE=http://127.0.0.1:8080 ADMIN_PASS=... ./gradlew testClientDebugUnitTest testDriverDebugUnitTest testCourierDebugUnitTest` — ilova ekranlari lokal server bilan.

## Serverda
`APP_ENV=prod`, HTTPS majburiy. nginx: `/assets/` — fayllar, `/rt/` — Go, qolgani — PHP-FPM (`web/public/index.php`).

```nginx
root /opt/yogo/web/public;
location /rt/ { proxy_pass http://127.0.0.1:8090/; proxy_buffering off; proxy_read_timeout 1h; proxy_http_version 1.1; }
location /assets/ { expires 1h; }
location / { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root/index.php; fastcgi_pass unix:/run/php/php8.3-fpm.sock; }
```
Bunda `RT_PUBLIC=https://DOMEN/rt`.

## Xarita
Xarita, yo'l va manzil qidiruvi OpenStreetMap ma'lumotida: `tile.openstreetmap.org`, `router.project-osrm.org`, `photon.komoot.io`.
Bular umumiy bepul serverlar: sinov va kichik yuklama uchun. Ko'p foydalanuvchi bilan ishga tushirishda o'z serveringiz yoki
pullik xizmat manzilini **Sozlamalar → Xaritalar**ga yozing. "© OpenStreetMap" yozuvi xaritada qolishi shart.
Xizmat javob bermasa, sayt taxminiy masofa va ichki joylar ro'yxati bilan ishlayveradi.

## Rasmlar
`web/public/assets/cars/` — shu loyiha uchun sun'iy intellektda yaratilgan suratlar; real marka yoki logotip yo'q.
