package uz.yogo.line;

import android.Manifest;
import android.content.Context;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.telecom.TelecomManager;
import android.util.Log;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONException;
import org.json.JSONObject;
import uz.yogo.core.Api;
import uz.yogo.core.ApiException;

/** Liniya holati: ulash kaliti, qo'ng'iroq xabarlarini tartib bilan yuborish va paneldan kelgan "javob berish" buyrug'i */
final class Line {
    static final String[] PERMS = {Manifest.permission.READ_PHONE_STATE, Manifest.permission.READ_CALL_LOG, Manifest.permission.ANSWER_PHONE_CALLS};
    static String base = BuildConfig.BASE_URL;
    /** Xabarlar navbat bilan ketadi: "tugadi" hech qachon "jiringladi"dan oldin bormaydi */
    private static final ExecutorService OUT = Executors.newSingleThreadExecutor();
    private static final ExecutorService ASK = Executors.newSingleThreadExecutor();
    private static volatile boolean ringing;
    /** Oxirgi aloqa natijasi: null - hali yo'q */
    static volatile Boolean online;

    private Line() { }

    static SharedPreferences prefs(Context c) { return c.getSharedPreferences("line", Context.MODE_PRIVATE); }
    static String token(Context c) { return prefs(c).getString("token", ""); }
    static String name(Context c) { return prefs(c).getString("name", ""); }
    static void forget(Context c) { prefs(c).edit().clear().apply(); online = null; }
    static boolean granted(Context c) { for (String p : PERMS) if (c.checkSelfPermission(p) != PackageManager.PERMISSION_GRANTED) return false; return true; }

    private static Api api(Context c) { Api a = new Api(base); a.setToken(token(c)); return a; }

    static void pair(Context c, String code) throws ApiException, JSONException {
        JSONObject r = (JSONObject) new Api(base).call("POST", "/line/pair", new JSONObject().put("code", code));
        prefs(c).edit().putString("token", r.getString("token")).putString("name", r.getString("name")).apply(); online = true;
    }

    /** Liniya tirik ekanini bildiradi. Kalit bekor qilingan bo'lsa false */
    static boolean ping(Context c) {
        try { JSONObject r = (JSONObject) api(c).call("GET", "/line", null); online = true; prefs(c).edit().putString("name", r.optString("name")).apply(); return true; }
        catch (ApiException e) { online = false; if (!"login".equals(e.code)) return true; forget(c); return false; }
    }

    static void send(Context app, String state, String phone, Runnable done) {
        if (token(app).isEmpty()) { done.run(); return; }
        if (state.equals("ring")) { if (!ringing) { ringing = true; ASK.execute(() -> waitAnswer(app)); } } else ringing = false;
        OUT.execute(() -> {
            try {
                for (int i = 0; i < 4; i++) {
                    try { api(app).call("POST", "/line/call", new JSONObject().put("state", state).put("phone", phone == null ? "" : phone)); online = true; break; }
                    catch (ApiException e) { online = false; if (!"net".equals(e.code) && !"server".equals(e.code)) break; Thread.sleep(700L * (i + 1)); }
                }
            } catch (JSONException | InterruptedException e) { Log.w("YogoLine", e); }
            finally { done.run(); }
        });
    }

    /** Telefon jiringlab turganda panelda "Javob berish" bosilganini so'rab turadi */
    private static void waitAnswer(Context app) {
        long end = System.currentTimeMillis() + 90000;
        while (ringing && System.currentTimeMillis() < end) {
            try {
                Thread.sleep(900);
                if (!ringing) return;
                if (((JSONObject) api(app).call("GET", "/line", null)).optBoolean("answer")) { answer(app); return; }
            } catch (ApiException e) { if ("login".equals(e.code)) return; } catch (InterruptedException e) { return; }
        }
    }

    @SuppressWarnings("deprecation") // o'rniga berilgan yo'l faqat standart telefon ilovasi uchun
    private static void answer(Context c) {
        if (c.checkSelfPermission(Manifest.permission.ANSWER_PHONE_CALLS) != PackageManager.PERMISSION_GRANTED) return;
        try { c.getSystemService(TelecomManager.class).acceptRingingCall(); } catch (SecurityException e) { Log.w("YogoLine", e); }
    }
}
