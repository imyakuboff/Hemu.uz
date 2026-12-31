// Zulxumorning (user #18) muddati o'tib arxivlangan e'lonlarini qayta faollashtirish (+30 kun)
const { DatabaseSync } = require('node:sqlite');
const d = new DatabaseSync(process.argv[2]);
d.exec('PRAGMA busy_timeout = 5000');
const where = `user_id = 18 AND status = 'archived' AND expires_at IS NOT NULL AND expires_at < datetime('now')`;
const before = d.prepare(`SELECT COUNT(*) n FROM listings WHERE ${where}`).get().n;
const r = d.prepare(`UPDATE listings SET status = 'active', bumped_at = datetime('now'), expires_at = datetime('now', '+30 days') WHERE ${where}`).run();
const now = d.prepare(`SELECT status, COUNT(*) n, MIN(expires_at) e FROM listings WHERE user_id = 18 GROUP BY status`).all();
console.log(`::notice::tiklash: topildi ${before}, faollashtirildi ${r.changes}; hozir: ${now.map((x) => `${x.status}=${x.n} (muddat ${x.e})`).join(', ')}`);
