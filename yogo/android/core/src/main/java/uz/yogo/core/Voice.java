package uz.yogo.core;

import android.content.Context;
import android.media.AudioAttributes;
import android.media.MediaPlayer;
import android.media.MediaRecorder;
import android.os.Build;
import android.os.SystemClock;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.util.ArrayDeque;
import java.util.Collections;
import java.util.HashMap;
import java.util.Map;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONException;
import org.json.JSONObject;

/** Ratsiya: ovoz yozish, yuborish va kelganlarini navbat bilan eshittirish. */
public final class Voice {
    private static final ExecutorService NET = Executors.newSingleThreadExecutor();
    private static final ArrayDeque<File> QUEUE = new ArrayDeque<>();
    private static MediaPlayer player;
    private static MediaRecorder recorder;
    private static File file;
    private static long began;

    private Voice() {}

    public static boolean auto(Context c) { return c.getSharedPreferences(LineService.PREFS, Context.MODE_PRIVATE).getBoolean("radio_auto", true); }
    public static void auto(Context c, boolean on) { c.getSharedPreferences(LineService.PREFS, Context.MODE_PRIVATE).edit().putBoolean("radio_auto", on).apply(); }

    /** Liniyada yangi gap keldi: o'ziniki bo'lmasa va ruxsat bo'lsa eshittiriladi. */
    static void incoming(Context c, Api api, String json) {
        try {
            JSONObject x = new JSONObject(json);
            if (auto(c) && x.optLong("user_id") != c.getSharedPreferences(LineService.PREFS, Context.MODE_PRIVATE).getLong("uid", 0)) play(c, api, x.getLong("id"));
        } catch (JSONException e) { /* noto'g'ri xabar: o'tkazib yuboramiz */ }
    }

    public static void play(Context c, Api api, long id) {
        NET.execute(() -> {
            File f = new File(c.getCacheDir(), "radio-" + id);
            try {
                byte[] b = api.bytes("/api/v1/driver/radio/" + id);
                try (FileOutputStream o = new FileOutputStream(f)) { o.write(b); }
                synchronized (Voice.class) { QUEUE.add(f); next(); }
            } catch (ApiException | IOException e) { f.delete(); }
        });
    }

    private static synchronized void next() {
        if (player != null || recorder != null) return;
        File f = QUEUE.poll();
        if (f == null) return;
        MediaPlayer p = new MediaPlayer();
        player = p;
        p.setAudioAttributes(new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_MEDIA).setContentType(AudioAttributes.CONTENT_TYPE_SPEECH).build());
        p.setOnCompletionListener(x -> end(x, f));
        p.setOnErrorListener((x, w, e) -> { end(x, f); return true; });
        try (FileInputStream i = new FileInputStream(f)) {
            p.setDataSource(i.getFD());
            p.prepare();
            p.start();
        } catch (IOException | RuntimeException e) { end(p, f); }
    }

    private static synchronized void end(MediaPlayer p, File f) {
        p.release();
        f.delete();
        if (player == p) { player = null; next(); }
    }

    /** Yozishni boshlaydi. Mikrofon band yoki ruxsat yo'q bo'lsa false. */
    @SuppressWarnings("deprecation")
    public static synchronized boolean start(Context c) {
        if (recorder != null) return false;
        if (player != null) { player.release(); player = null; }
        MediaRecorder r = Build.VERSION.SDK_INT >= 31 ? new MediaRecorder(c) : new MediaRecorder();
        try {
            file = new File(c.getCacheDir(), "radio-rec.m4a");
            r.setAudioSource(MediaRecorder.AudioSource.MIC);
            r.setOutputFormat(MediaRecorder.OutputFormat.MPEG_4);
            r.setAudioEncoder(MediaRecorder.AudioEncoder.AAC);
            r.setAudioSamplingRate(16000);
            r.setAudioEncodingBitRate(24000);
            r.setAudioChannels(1);
            r.setOutputFile(file.getPath());
            r.prepare();
            r.start();
            recorder = r;
            began = SystemClock.elapsedRealtime();
            return true;
        } catch (IOException | RuntimeException e) {
            r.release();
            return false;
        }
    }

    /** Yozishni tugatadi: gap uzunligi, soniya. 0 — juda qisqa, yuborilmaydi. */
    public static synchronized int stop() {
        MediaRecorder r = recorder;
        if (r == null) return 0;
        recorder = null;
        long ms = SystemClock.elapsedRealtime() - began;
        try { r.stop(); } catch (RuntimeException e) { ms = 0; } // hech narsa yozilmagan
        r.release();
        next();
        return ms < 700 ? 0 : (int) Math.max(1, Math.round(ms / 1000.0));
    }

    public static void send(Api api, boolean all, int secs) throws ApiException {
        byte[] b = new byte[(int) file.length()];
        try (java.io.DataInputStream i = new java.io.DataInputStream(new FileInputStream(file))) { i.readFully(b); } catch (IOException e) { throw new ApiException("bad_audio", "Ovoz yozilmadi"); }
        Map<String, String> f = new HashMap<>(Collections.singletonMap("secs", String.valueOf(secs)));
        if (all) f.put("all", "1");
        api.upload("/driver/radio", b, "ovoz.m4a", "audio/mp4", f);
    }
}
