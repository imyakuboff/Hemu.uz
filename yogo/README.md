# Yogo — taksi va yetkazib berish

Sayt, haydovchi/kuryer, kompaniya va avtopark kabinetlari, dispetcherlik va boshqaruv paneli.

| Qism | Texnologiya | Joyi |
|---|---|---|
| API va sahifalar | PHP 8.3 | `web/` |
| Jonli xarita, buyurtma tarqatish | Go | `realtime/` |
| Baza | MySQL 8 yoki PostgreSQL 15+ (Supabase) | `sql/schema.sql`, `sql/schema.pg.sql` |
| Android: mijoz, haydovchi, kuryer | Kotlin, Java | `android/` |


### Kuryer ilovasi
`android/app/src/main/kotlin/uz/yogo/app/Courier.kt`. Pastda to'rtta bo'lim: Buyurtmalar, Pul, Muloqot, Profil.
Liniyaga chiqish va har bosqich ("Yetib keldim", "Posilkani oldim", "Topshirdim") surib tasdiqlanadi.
Eshik oldiga qoldirilgan posilka suratsiz yakunlanmaydi. Haydovchi ekranlari `Driver.kt` da, daromad, maqsad va sozlama sahifalari umumiy.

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
- Postgres'da: `TEST_DSN='pgsql:host=127.0.0.1;port=5432;dbname=yogo_test' DB_USER=postgres php web/tests/run.php`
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

Jonli server: `gethelp.uz`. `.github/workflows/yogo-deploy.yml` kodni yig'ib, `deploy/install.sh` bilan `/opt/yogo` ga o'rnatadi (PHP ichki 4720, Go 4721).
Asosiy baza serverdagi Postgres'da (`yogo`), chunki Supabase Yevropada va har so'rov ~0,1 s ga sekinlashadi. Har kecha 03:40 da `deploy/dbcopy.sh push`
Supabase'dagi nusxani yangilaydi va `/var/lib/yogo/backup` ga 14 kunlik zaxira yozadi. Supabase manzili: `YOGO_DB_URL` (yoki `YOGO_DB_URL` = parol, `YOGO_DB_ADDR` = manzil).

### Kirish kodi emailga
`RESEND_API_KEY` berilsa, kod SMS o'rniga Resend orqali emailga boradi (`MAIL_FROM`, domen Resend'da tasdiqlangan bo'lsin). Hisob emailga bog'lanadi;
telefon tasdiqlanmaydi, shuning uchun band raqam bilan kirib bo'lmaydi: admin **Mijozlar**da o'sha mijozga email biriktiradi. Lokalda `RESEND_API_KEY=test` xat yubormaydi.

## Supabase bazasi
Baza Supabase'da turishi mumkin; PHP va Go baribir serverda ishlaydi (Supabase ularni ishga tushirmaydi). Jadvallar `yogo` sxemasida,
ochiq API ularni ko'rmaydi. Supabase → Connect → **Session pooler** (5432-port) manzili va parolini serverdagi `.env` ga yozing.
Transaction pooler (6543) mos emas. Serverda `php8.3-pgsql` kerak.

```
DB_DSN=pgsql:host=POOLER_HOST;port=5432;dbname=postgres;sslmode=require
DB_USER=postgres.LOYIHA_ID
DB_PASS=PAROL
GO_DB_DSN=postgres://postgres.LOYIHA_ID:PAROL@POOLER_HOST:5432/postgres?sslmode=require&search_path=yogo
```
So'ng `php web/cli.php install` (yetishmagan jadvallarni qo'shadi) va `php web/cli.php owner ...`. Parolda maxsus belgi bo'lsa GO_DB_DSN da URL-kodlang.
Kod MySQL tilida yoziladi, `web/app/Db.php` uni Postgres'ga o'giradi; sxema o'zgarsa ikkala faylni yangilang.

## Yogo Go
Haydovchi maqsad, obuna va ulashish uchun Go yig'adi, Go ni 24 soatlik komissiyasiz ishga almashtiradi (`web/app/Go.php`). Maqsadlar o'chiq
holda keladi: **Maqsadlar va Go** bo'limida yoqiladi. Narx, Telegram kanal va Instagram **Sozlamalar → Yogo Go** da. Bot tokeni kiritilsa va bot
kanalda admin bo'lsa, Telegram a'zoligi tekshiriladi. Instagram va ulashishni tekshirib bo'lmaydi: obuna bir marta, ulashish kuniga bir marta hisoblanadi.

## Xarita
Xarita, yo'l va manzil qidiruvi OpenStreetMap ma'lumotida: `tile.openstreetmap.org`, `router.project-osrm.org`, `photon.komoot.io`.
Bular umumiy bepul serverlar: sinov va kichik yuklama uchun. Ko'p foydalanuvchi bilan ishga tushirishda o'z serveringiz yoki
pullik xizmat manzilini **Sozlamalar → Xaritalar**ga yozing. "© OpenStreetMap" yozuvi xaritada qolishi shart.
Xizmat javob bermasa, sayt taxminiy masofa va ichki joylar ro'yxati bilan ishlayveradi.

## Rasmlar
`web/public/assets/cars/` — shu loyiha uchun sun'iy intellektda yaratilgan suratlar; real marka yoki logotip yo'q.
