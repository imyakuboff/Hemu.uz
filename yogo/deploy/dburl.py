"""YOGO_DB_URL (Supabase Session pooler manzili) → PHP va Go uchun .env qatorlari. Parol logga chiqmaydi: natija faylga yoziladi."""
import os, re, sys
from urllib.parse import quote

u = os.environ.get("DB_URL", "").strip().strip("\"'")
if not u:
    sys.exit(0)  # baza hali berilmagan
m = re.fullmatch(r"postgres(?:ql)?://([^:/@]+):(.+)@([^@/:]+):(\d+)/([^?]+)(?:\?.*)?", u)
if not m:
    sys.exit("::error::YOGO_DB_URL noto'g'ri: postgresql://... ko'rinishidagi to'liq manzil kerak")
user, pw, host, port, db = m.groups()
if "YOUR-PASSWORD" in pw.upper():
    sys.exit("::error::YOGO_DB_URL ichida [YOUR-PASSWORD] o'rniga haqiqiy parolni yozing")
if pw[0] == "[" and pw[-1] == "]":
    pw = pw[1:-1]
if not host.endswith(".pooler.supabase.com"):
    sys.exit("::error::YOGO_DB_URL: Session pooler manzili kerak (…pooler.supabase.com)")
print(f"DB_DSN=pgsql:host={host};port=5432;dbname={db};sslmode=require")  # 6543 (transaction) mos emas
print(f"DB_USER={user}\nDB_PASS={pw}")
print(f"GO_DB_DSN=postgres://{quote(user, safe='')}:{quote(pw, safe='')}@{host}:5432/{db}?sslmode=require&search_path=yogo")
