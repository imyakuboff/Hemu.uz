"""YOGO_DB_URL (Supabase Session pooler manzili) → PHP va Go uchun .env qatorlari. Parol logga chiqmaydi: natija faylga yoziladi."""
import os, re, sys
from urllib.parse import quote

raw = os.environ.get("DB_URL", "").strip() or os.environ.get("DB_ADDR", "").strip()
if not raw:
    sys.exit(0)  # baza hali berilmagan
# YOGO_DB_URL da faqat parol bo'lsa, manzil YOGO_DB_ADDR dan olinadi (ichidagi parol yoki [YOUR-PASSWORD] almashtiriladi)
addr = os.environ.get("DB_ADDR", "").strip()
if "://" not in raw and "://" in addr:
    pw_only = raw
    raw = re.sub(r"(://[^:/@\s]+:).+@", lambda m: m[1] + pw_only + "@", addr)  # manzildagi eski parol ham almashadi
elif "://" not in raw and " " not in raw:
    sys.exit("::error::YOGO_DB_URL da faqat parol bor. Supabase'dagi Session pooler manzilini o'zgartirmasdan YOGO_DB_ADDR nomi bilan qo'shing. YOGO_DB_ADDR hozir: " + ("yo'q" if not addr else f"bor, lekin ichida postgresql:// yo'q (pooler.supabase.com: {'bor' if 'pooler.supabase.com' in addr else 'YOQ'}, https: {'bor' if 'https:' in addr else 'YOQ'}, parol bilan bir xil: {'ha' if addr == raw else 'YOQ'})"))
# Atrofidagi ortiqcha matn (YOGO_DB_URL=, psql, qo'shtirnoq, qator uzilishi) tashlab yuboriladi
u = re.sub(r"[\r\n\t]+", "", raw)
m = re.search(r"postgres(?:ql)?://\s*([^:/@\s]+):(.+)@([a-z0-9.-]+)(?::(\d+))?(?:/([A-Za-z0-9_]+))?", u, re.I)
if not m:
    # Qiymat chiqarilmaydi, faqat nimasi yetishmasligi
    has = {"postgresql:// boshi": re.search(r"postgres(ql)?://", u, re.I), "@ belgisi": "@" in u, "pooler.supabase.com": "pooler.supabase.com" in u, "https:// (sayt manzili)": "https://" in u,
           "parol o'rni (foydalanuvchi:parol@)": re.search(r"//[^/@]+:[^@]+@", u), "[YOUR-PASSWORD]": "YOUR-PASSWORD" in u.upper(), "psql -h ko'rinishi": re.search(r"-h\s", raw), "bo'sh joy": " " in raw}
    sys.exit("::error::YOGO_DB_URL noto'g'ri: postgresql://... ko'rinishidagi to'liq manzil kerak. Ichida: " + ", ".join(f"{k}: {'bor' if v else 'YOQ'}" for k, v in has.items()))
user, pw, host, _, db = m.groups()
db = db or "postgres"
if "YOUR-PASSWORD" in pw.upper():
    sys.exit("::error::YOGO_DB_URL ichida [YOUR-PASSWORD] o'rniga haqiqiy parolni yozing")
if pw[0] == "[" and pw[-1] == "]":
    pw = pw[1:-1]
if not host.endswith(".pooler.supabase.com"):
    sys.exit("::error::YOGO_DB_URL: Session pooler manzili kerak (…pooler.supabase.com)")
print(f"DB_DSN=pgsql:host={host};port=5432;dbname={db};sslmode=require")  # 6543 (transaction) mos emas
print(f"DB_USER={user}\nDB_PASS={pw}")
print(f"GO_DB_DSN=postgres://{quote(user, safe='')}:{quote(pw, safe='')}@{host}:5432/{db}?sslmode=require&search_path=yogo")
