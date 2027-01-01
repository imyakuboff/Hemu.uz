package uz.yogo.core;

import android.content.Context;
import android.content.SharedPreferences;
import android.content.res.AssetFileDescriptor;
import android.location.Location;
import android.media.AudioAttributes;
import android.media.AudioFocusRequest;
import android.media.AudioManager;
import android.media.MediaPlayer;
import java.io.IOException;
import java.util.Arrays;
import java.util.List;
import java.util.Locale;
import org.json.JSONArray;
import org.json.JSONException;

/** Tezlik radari: oldindagi radarni topadi, bir marta ovoz bilan aytadi, tez ketilayotgan bo'lsa yana eslatadi. */
public final class Radar {
    /** Oldinda turgan radar. kmh 0 bo'lsa ruxsat etilgan tezlik noma'lum. */
    public static final class Hit {
        public final double lat, lng;
        public final int kmh, meters, speed;
        private final long at = System.currentTimeMillis();
        /** GPS yo'qolib qolsa belgi ekranda qotib qolmaydi */
        public boolean fresh() { return System.currentTimeMillis() - at < 12000; }
        Hit(double lat, double lng, int kmh, int meters, int speed) { this.lat = lat; this.lng = lng; this.kmh = kmh; this.meters = meters; this.speed = speed; }
        /** 3 km/soatgacha farq GPS xatosi hisoblanadi */
        public boolean fast() { return kmh > 0 && speed > kmh + 3; }
    }

    private static final List<Integer> SAID = Arrays.asList(20, 30, 40, 50, 60, 70, 80, 90, 100, 110, 120);
    /** Ekran uchun: hozir oldinda turgan radar yoki null. */
    public static volatile Hit hit;
    /** Yaqin atrofdagi hamma radar: {kenglik, uzunlik, tezlik}. */
    public static volatile double[][] all = {};
    /** Oxirgi aytilgan ovoz: "60", "0", "slow". */
    public static volatile String said = "";
    private static MediaPlayer player;

    private double[] told;
    private boolean warned;
    private double[] asked;
    private long askedAt;

    public static boolean voice(Context c) { return prefs(c).getBoolean("radar_voice", true); }
    public static void voice(Context c, boolean on) { prefs(c).edit().putBoolean("radar_voice", on).apply(); if (!on) quiet(); }
    private static SharedPreferences prefs(Context c) { return c.getSharedPreferences(LineService.PREFS, Context.MODE_PRIVATE); }

    static double[][] parse(String json) {
        try {
            JSONArray a = new JSONArray(json);
            double[][] r = new double[a.length()][];
            for (int i = 0; i < r.length; i++) { JSONArray x = a.getJSONArray(i); r[i] = new double[] {x.getDouble(0), x.getDouble(1), x.optDouble(2, 0)}; }
            return r;
        } catch (JSONException e) { return new double[0][]; }
    }

    static double meters(double la, double ln, double la2, double ln2) {
        double y = (la2 - la) * 111320, x = (ln2 - ln) * 111320 * Math.cos(Math.toRadians(la));
        return Math.hypot(x, y);
    }

    /** Yo'nalishdan necha gradus chetda (0..180). */
    static double off(double la, double ln, double la2, double ln2, double bearing) {
        double to = Math.toDegrees(Math.atan2((ln2 - ln) * Math.cos(Math.toRadians(la)), la2 - la));
        return Math.abs(((to - bearing) % 360 + 540) % 360 - 180);
    }

    /** Oldindagi eng yaqin radar. Tez ketilsa uzoqroqdan aytiladi: 25 soniya oldin, 300 dan 900 metrgacha. */
    static Hit find(double[][] l, double la, double ln, double bearing, double kmh) {
        if (kmh < 12) return null; // turib qolgan yoki piyoda: yo'nalish ishonchsiz
        double reach = Math.max(300, Math.min(900, kmh / 3.6 * 25));
        Hit best = null;
        for (double[] r : l) {
            double m = meters(la, ln, r[0], r[1]);
            if (m > reach || best != null && m >= best.meters) continue;
            // Parallel ko'cha va orqada qolgan radar hisobga olinmaydi
            double a = off(la, ln, r[0], r[1], bearing);
            if (a > 60 || m * Math.sin(Math.toRadians(a)) > Math.max(25, m * .35)) continue;
            best = new Hit(r[0], r[1], (int) r[2], (int) m, (int) Math.round(kmh));
        }
        return best;
    }

    /** Nima aytiladi: null, "60" (chegara), "0" (chegarasi noma'lum) yoki "slow". Har radar uchun bir martadan. */
    String say(Hit h, double la, double ln) {
        if (told != null && meters(la, ln, told[0], told[1]) > 1200) told = null;
        if (h == null) return null;
        // Qatnovning ikki tomonidagi juft radar bitta hisoblanadi
        boolean same = told != null && meters(h.lat, h.lng, told[0], told[1]) < 120;
        if (!same) { told = new double[] {h.lat, h.lng}; warned = false; return SAID.contains(h.kmh) ? "" + h.kmh : "0"; }
        if (!warned && h.fast() && h.meters < 250) { warned = true; return "slow"; }
        return null;
    }

    /** Har yangi nuqtada chaqiriladi. */
    public void move(Context c, Location l) {
        if (!l.hasSpeed() || l.getAccuracy() > 60) return; // tarmoqdan kelgan qo'pol nuqta
        if (!l.hasBearing()) { hit = null; return; }
        Hit h = find(all, l.getLatitude(), l.getLongitude(), l.getBearing(), l.getSpeed() * 3.6);
        hit = h;
        String s = say(h, l.getLatitude(), l.getLongitude());
        if (s != null) { said = s; if (voice(c)) speak(c, s); }
    }

    /** Ro'yxat 25 km yurilganda yoki 6 soatda yangilanadi. Internet bo'lmasa saqlangani ishlaydi. */
    public void load(Context c, Api api, Location l) {
        long now = System.currentTimeMillis();
        boolean far = asked == null || meters(asked[0], asked[1], l.getLatitude(), l.getLongitude()) > 25000;
        if (!far && now - askedAt < 6 * 3600_000L) return;
        if (now - askedAt < 60_000) return;
        askedAt = now;
        if (all.length == 0) all = parse(prefs(c).getString("radars", "[]"));
        try {
            Object r = api.call("GET", String.format(Locale.US, "/driver/radars?lat=%.5f&lng=%.5f", l.getLatitude(), l.getLongitude()), null);
            if (!(r instanceof JSONArray)) return;
            all = parse(r.toString());
            asked = new double[] {l.getLatitude(), l.getLongitude()};
            prefs(c).edit().putString("radars", r.toString()).apply();
        } catch (ApiException e) { /* bir daqiqadan keyin qayta uriniladi */ }
    }

    /** what: "60", "0" yoki "slow" */
    public static synchronized void speak(Context c, String what) {
        if (Ring.isOn()) return; // buyurtma musiqasi ustiga gapirmaydi
        quiet();
        String lang = prefs(c).getString("lang", "uz");
        if (!Arrays.asList("uz", "ru", "en").contains(lang)) lang = "uz";
        AudioAttributes a = new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ASSISTANCE_NAVIGATION_GUIDANCE).setContentType(AudioAttributes.CONTENT_TYPE_SPEECH).build();
        AudioManager am = c.getSystemService(AudioManager.class);
        AudioFocusRequest f = new AudioFocusRequest.Builder(AudioManager.AUDIOFOCUS_GAIN_TRANSIENT_MAY_DUCK).setAudioAttributes(a).build();
        MediaPlayer p = new MediaPlayer();
        try (AssetFileDescriptor d = c.getAssets().openFd("radar/" + lang + "/" + what + ".ogg")) {
            p.setAudioAttributes(a);
            p.setDataSource(d.getFileDescriptor(), d.getStartOffset(), d.getLength());
            p.setOnCompletionListener(x -> { am.abandonAudioFocusRequest(f); quiet(); });
            p.prepare();
            am.requestAudioFocus(f); // mashinadagi musiqa shu payt pasayadi
            p.start();
            player = p;
        } catch (IOException | RuntimeException e) {
            p.release();
            am.abandonAudioFocusRequest(f);
        }
    }

    static synchronized void quiet() { if (player != null) { player.release(); player = null; } }

    static void reset() { hit = null; quiet(); }
}
