// Faqat o'qish: "Zulxumor" ismli foydalanuvchilar va ularning e'lonlari holati (telefon raqamlari chiqarilmaydi)
const { DatabaseSync } = require('node:sqlite');
const [, , file, label] = process.argv;
const d = new DatabaseSync(file, { readOnly: true });
const n = (s) => console.log(`::notice::${label}: ${s}`);
const users = d.prepare(`SELECT id, name, role, blocked, created_at FROM users WHERE lower(name) LIKE '%ulxumor%' OR lower(name) LIKE '%ulhumor%' OR name LIKE '%улхумор%' OR name LIKE '%УЛХУМОР%' OR name LIKE '%улҳумор%' OR lower(name) LIKE '%zulxum%' OR lower(name) LIKE '%zulfum%' OR name LIKE '%Зулх%' OR name LIKE '%зулх%'`).all();
const comp = d.prepare(`SELECT c.id, c.name, c.owner_id FROM companies c WHERE lower(c.name) LIKE '%ulxumor%' OR lower(c.name) LIKE '%ulhumor%' OR c.name LIKE '%улхумор%' OR c.name LIKE '%Зулх%'`).all();
n(`foydalanuvchilar: ${users.length}; kompaniyalar: ${comp.length}`);
const ids = new Set([...users.map((u) => u.id), ...comp.map((c) => c.owner_id).filter(Boolean)]);
for (const u of users) n(`user #${u.id} "${String(u.name).slice(0, 3)}…" role=${u.role} blocked=${u.blocked} since=${u.created_at}`);
for (const c of comp) n(`company #${c.id} "${String(c.name).slice(0, 3)}…" owner=#${c.owner_id}`);
for (const id of ids) {
  const st = d.prepare('SELECT status, COUNT(*) n, MAX(updated_at) last FROM listings WHERE user_id = ? GROUP BY status').all(id);
  n(`#${id} e'lonlar: ${st.map((r) => `${r.status}=${r.n} (oxirgi ${r.last})`).join(', ') || "yo'q"}`);
  const exp = d.prepare(`SELECT COUNT(*) n, MIN(expires_at) a, MAX(expires_at) b FROM listings WHERE user_id = ? AND status = 'archived' AND expires_at < datetime('now')`).get(id);
  n(`#${id} muddati o'tib arxivlangan: ${exp.n} (${exp.a} … ${exp.b})`);
  const del = d.prepare(`SELECT COUNT(*) n, MIN(deleted_at) a, MAX(deleted_at) b FROM listings WHERE user_id = ? AND status = 'deleted'`).get(id);
  n(`#${id} o'chirilgan (savatda): ${del.n} (${del.a} … ${del.b})`);
  try {
    const al = d.prepare(`SELECT action, COUNT(*) n, MAX(created_at) last FROM admin_log WHERE (target_type='listing' AND target_id IN (SELECT id FROM listings WHERE user_id = ?)) OR (target_type='user' AND target_id = ?) GROUP BY action`).all(id, id);
    n(`#${id} admin harakatlari: ${al.map((r) => `${r.action}=${r.n} (${r.last})`).join(', ') || "yo'q"}`);
  } catch (e) { n(`admin_log: ${e.message}`); }
}
