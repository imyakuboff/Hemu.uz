package uz.yogo.core;

import android.content.Context;
import android.media.AudioAttributes;
import android.media.MediaPlayer;
import android.net.Uri;
import android.os.Handler;
import android.os.Looper;
import android.os.VibrationEffect;
import android.os.Vibrator;
import java.io.IOException;

/** Yangi buyurtma musiqasi: haydovchi javob berguncha yoki taklif vaqti tugaguncha aylanib chalinadi. */
public final class Ring {
    private static final Handler MAIN = new Handler(Looper.getMainLooper());
    private static final Runnable END = Ring::stop;
    private static MediaPlayer player;
    private static Vibrator vibrator;
    private static boolean on;

    private Ring() {}

    public static synchronized boolean isOn() { return on; }

    public static synchronized void start(Context c, long ms) {
        MAIN.removeCallbacks(END);
        MAIN.postDelayed(END, Math.max(1000, ms));
        if (on) return;
        on = true;
        // Budilnik ovozi: telefon jim rejimda bo'lsa ham haydovchi buyurtmani o'tkazib yubormaydi
        AudioAttributes a = new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ALARM).setContentType(AudioAttributes.CONTENT_TYPE_MUSIC).build();
        MediaPlayer p = new MediaPlayer();
        try {
            p.setAudioAttributes(a);
            p.setDataSource(c, Uri.parse("android.resource://" + c.getPackageName() + "/" + R.raw.buyurtma));
            p.setLooping(true);
            p.prepare();
            p.start();
            player = p;
        } catch (IOException | RuntimeException e) {
            p.release(); // ovoz chiqmasa ham tebranish va bildirishnoma qoladi
        }
        vibrator = c.getSystemService(Vibrator.class);
        if (vibrator != null) vibrator.vibrate(VibrationEffect.createWaveform(new long[] {0, 500, 250, 500, 900}, 0), a);
    }

    public static synchronized void stop() {
        MAIN.removeCallbacks(END);
        on = false;
        if (player != null) { player.release(); player = null; }
        if (vibrator != null) { vibrator.cancel(); vibrator = null; }
    }
}
