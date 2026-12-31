import sqlite3, re, sys
src, dst = sys.argv[1], sys.argv[2]
c = sqlite3.connect(src)
tabs = [r[0] for r in c.execute("select name from sqlite_master where type='table' and name not like 'sqlite_%' and name not like 'listings_fts%' order by rowid")]
q = lambda s: "'" + s.replace("'", "\\'") + "'"
SHORT = re.compile(r'(_at|status|kind|type|slug|phone|code|lang|currency|role|token|email|region|country|city|plan|method|state|source|key|_id)$')
out = ["<?php", "", "use Illuminate\\Database\\Migrations\\Migration;", "use Illuminate\\Database\\Schema\\Blueprint;",
       "use Illuminate\\Support\\Facades\\Schema;", "",
       "// Eski SQLite sxemasidan (src/db.js) avtomatik olingan. Jadval va ustun nomlari o'zgarmagan,",
       "// shuning uchun frontend va API javoblari bir xil qoladi.",
       "return new class extends Migration", "{", "    public function up(): void", "    {"]
for t in tabs:
    cols = list(c.execute(f"pragma table_info('{t}')"))
    pk = sorted([x for x in cols if x[5]], key=lambda x: x[5])
    idx = list(c.execute(f"pragma index_list('{t}')"))
    idxcols = set()
    for i in idx:
        for ic in c.execute(f"pragma index_info('{i[1]}')"):
            idxcols.add(ic[2])
    out.append(f"        Schema::create({q(t)}, function (Blueprint $t) {{")
    for cid, name, typ, notnull, dflt, ispk in cols:
        T = (typ or '').upper()
        if ispk and len(pk) == 1 and 'INT' in T:
            out.append(f"            $t->id({q(name)});")
            continue
        if 'INT' in T:
            m = f"bigInteger({q(name)})"
        elif any(k in T for k in ('REAL', 'FLOA', 'DOUB', 'NUM')):
            m = f"double({q(name)})"
        elif 'BLOB' in T:
            m = f"binary({q(name)})"
        else:
            short = name in idxcols or ispk or SHORT.search(name)
            m = f"string({q(name)}, 191)" if short else f"text({q(name)})"
        s = "            $t->" + m
        if not notnull:
            s += "->nullable()"
        if dflt is not None:
            d = dflt.strip()
            if d.upper() == 'CURRENT_TIMESTAMP' or d.startswith('(') or 'datetime(' in d or 'date(' in d or m.startswith('text'):
                if notnull:
                    s += "->nullable()"  # MySQL TEXT/ifoda default — ilova o'zi to'ldiradi
            elif re.fullmatch(r'-?[0-9.]+', d):
                s += f"->default({d})"
            elif d.upper() == 'NULL':
                pass
            else:
                s += f"->default({q(d.strip(chr(39)))})"
        out.append(s + ";")
    if len(pk) > 1 or (len(pk) == 1 and 'INT' not in (pk[0][2] or '').upper()):
        out.append("            $t->primary([" + ", ".join(q(x[1]) for x in pk) + "]);")
    for i in idx:
        if i[3] == 'pk':
            continue
        ics = [ic[2] for ic in c.execute(f"pragma index_info('{i[1]}')")]
        if not ics or None in ics:
            continue
        kind = 'unique' if i[2] else 'index'
        out.append(f"            $t->{kind}([" + ", ".join(q(x) for x in ics) + f"], {q((t + '_' + i[1])[:60])});")
    out.append("        });")
    out.append("")
out += ["    }", "", "    public function down(): void", "    {"]
out += [f"        Schema::dropIfExists({q(t)});" for t in reversed(tabs)]
out += ["    }", "};", ""]
open(dst, 'w').write("\n".join(out))
# Ilova to'ldiradigan standart qiymatlar (MySQL TEXT/ifoda default qo'ymaydi)
dd = {}
for t in tabs:
    for cid, name, typ, notnull, dflt, ispk in c.execute(f"pragma table_info('{t}')"):
        if dflt is None: continue
        d = dflt.strip()
        if 'datetime(' in d or d.upper() == 'CURRENT_TIMESTAMP': dd.setdefault(t, {})[name] = '@now'
        elif "date('now')" in d: dd.setdefault(t, {})[name] = '@today'
        elif d.startswith("'"): dd.setdefault(t, {})[name] = d[1:-1].replace("''", "'")
        elif d.upper() != 'NULL':
            try: dd.setdefault(t, {})[name] = int(d)
            except ValueError:
                try: dd.setdefault(t, {})[name] = float(d)
                except ValueError: print('?', t, name, d)
import json
open(sys.argv[3], 'w').write('<?php\n\n// gen_migration.py: SQLite standart qiymatlari (Db::insert to\'ldiradi)\nreturn json_decode(' + repr(json.dumps(dd)) + ', true);\n')
print(len(tabs), 'jadval')
