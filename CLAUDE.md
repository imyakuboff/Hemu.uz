# HEMU.UZ — Claude uchun yo'riqnoma

Maxsus texnika, ehtiyot qismlar, ustalar va haydovchilar marketpleysi. Egasi o'zbek tilida yozadi — javoblar qisqa, o'zbekcha.

## Texnologiya
- Node 22, Express 5, `node:sqlite` (bitta SQLite fayl), tashqi framework yo'q.
- Frontend: vanilla JS SPA (`public/js`), sahifalar `public/js/pages/*.js`, marshrutlar `public/js/app.js` (ROUTES).
- 10 til: `public/js/dict.js` (format: `kalit|uz|ru|en|kk|ky|tg|tk|az|fa|ps`, har qatorda 11 ustun) va server matnlari `src/i18n.js`.
- Backend: `src/routes/*.js`, umumiy kod `src/lib/*.js`, sxema `src/db.js`, fon ishlari `src/server.js`.

## Ishlash tartibi
1. Har o'zgarish alohida branchda: `git checkout -b <nom>`.
2. Frontend o'zgarsa — `public/sw.js` 2-qatoridagi versiyani bittaga oshiring:
   `V=$(sed -n 2p public/sw.js | grep -o "[0-9]\+"); sed -i "2s/.*/const VERSION = 'mxg-v$((V+1))';/" public/sw.js`
3. Push qiling — GitHub Actions'da **"Testlar"** ishlaydi (`npm test`). Yangi funksiyaga test qo'shing (`test/features.test.js`).
4. Testlar o'tgach: `git checkout main && git merge --ff-only <nom> && git push origin main`.
5. `main` ga push bo'lishi bilan **"Serverga yuklash"** (`.github/workflows/deploy.yml`) saytni o'zi serverga yuklaydi.
   Holatini ko'rish: `gh run list --branch main --limit 3`.

## Server
- Saytga yuklash uchun parol KERAK EMAS — hammasi GitHub Secrets orqali (SSH_KEY, ADMIN_PASSWORD, SMTP va h.k.). Ularni o'qib bo'lmaydi va o'qishga urinmang.
- Ilova serverda `/opt/hemu`, port 4710. Shu serverda boshqa loyihalar ham bor (movexgo.uz va uning admin paneli, tg-voice) — ularga TEGMANG.
- Serverda nimadir tekshirish kerak bo'lsa: `diag` branchidagi "Tashxis" workflow (SSH faqat o'qish uchun). Actions loglari ochiq — IP, parol, kalitlarni hech qachon chiqarmang.

## Qoidalar
- Parol, token, kalitlarni repoga yozmang — faqat GitHub Secrets.
- Fayl o'chirish va ma'lumotlar bazasidagi o'chirishlar — faqat egasining aniq ruxsati bilan.
- Admin 2FA hozircha o'chiq (egasining qarori) — so'ramasdan yoqmang.
- Commit muallifi: `Claude <noreply@anthropic.com>`.
