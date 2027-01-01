package uz.yogo.core;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.job.JobInfo;
import android.app.job.JobParameters;
import android.app.job.JobScheduler;
import android.app.job.JobService;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.media.AudioAttributes;
import android.net.Uri;
import androidx.core.app.NotificationCompat;
import org.json.JSONArray;
import org.json.JSONObject;

/** Push xabarlar. Ilova yoki liniya ochiq bo'lsa darhol, yopiq bo'lsa telefon har 15 daqiqada o'zi so'raydi. */
public final class Notices extends JobService {
    /** Bosilganda ochiladigan sahifa: "home", "notice/5" yoki "ride/12". */
    public static final String GO = "go";
    private static final String LAST = "notice_last";

    /** Ovozsiz, past va odatiy kanallar. */
    static void channels(Context c) {
        NotificationManager nm = c.getSystemService(NotificationManager.class);
        NotificationChannel offer = new NotificationChannel("offer2", "Yangi buyurtma", NotificationManager.IMPORTANCE_HIGH);
        offer.setSound(null, null); // ovozni Ring chaladi
        NotificationChannel push = new NotificationChannel("push", "Xabarlar", NotificationManager.IMPORTANCE_HIGH);
        push.setSound(Uri.parse("android.resource://" + c.getPackageName() + "/" + R.raw.xabar), new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION).build());
        nm.createNotificationChannel(new NotificationChannel("line", "Liniya", NotificationManager.IMPORTANCE_LOW));
        nm.createNotificationChannel(offer);
        nm.createNotificationChannel(push);
        nm.deleteNotificationChannel("offer"); // eski versiyadagi kanal
    }

    static NotificationCompat.Builder note(Context c, String ch, String title, String text, String go) {
        Intent i = c.getPackageManager().getLaunchIntentForPackage(c.getPackageName());
        if (i == null) i = new Intent();
        if (!go.isEmpty()) i.putExtra(GO, go);
        PendingIntent pi = PendingIntent.getActivity(c, go.hashCode(), i, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
        return new NotificationCompat.Builder(c, ch).setSmallIcon(R.drawable.ic_note).setColor(0xFF406FE5).setContentTitle(title).setContentText(text)
            .setStyle(new NotificationCompat.BigTextStyle().bigText(text)).setContentIntent(pi).setAutoCancel(true).setPriority(NotificationCompat.PRIORITY_HIGH);
    }

    static void show(Context c, String tag, int id, Notification n) { c.getSystemService(NotificationManager.class).notify(tag, id, n); }

    public static void schedule(Context c) {
        channels(c);
        JobScheduler js = c.getSystemService(JobScheduler.class);
        if (js.getPendingJob(7) == null) js.schedule(new JobInfo.Builder(7, new ComponentName(c, Notices.class)).setPeriodic(15 * 60000L).setPersisted(true).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).build());
    }

    /** Hisob almashdi: oldingi hisobning xabarlari hisobga olinmaydi. */
    public static void reset(Context c) { c.getSharedPreferences(LineService.PREFS, MODE_PRIVATE).edit().remove(LAST).apply(); }

    /** Yangi xabarlarni ekranga chiqaradi. Har biri bir marta ko'rinadi. Fon oqimida chaqiriladi. */
    public static synchronized int check(Context c) {
        SharedPreferences p = c.getSharedPreferences(LineService.PREFS, MODE_PRIVATE);
        String token = p.getString("token", "");
        if (token.isEmpty()) return 0;
        Api api = new Api(p.getString("base", ""));
        api.setToken(token);
        api.setLang(p.getString("lang", "uz"));
        JSONArray a;
        try { a = (JSONArray) api.call("GET", "/me/notices", null); } catch (ApiException | ClassCastException e) { return 0; }
        if (a == null || !token.equals(p.getString("token", ""))) return 0;
        long last = p.getLong(LAST, -1), top = Math.max(last, 0);
        int n = 0;
        boolean client = c.getPackageName().endsWith(".client"); // mijozda safar xabari safarning o'zini ochadi
        for (int i = Math.min(a.length(), last < 0 ? a.length() : 5) - 1; i >= 0; i--) {
            JSONObject x = a.optJSONObject(i);
            long id = x.optLong("id");
            if (last >= 0 && id > last && x.optInt("seen") == 0) {
                long ride = x.isNull("ride_id") ? 0 : x.optLong("ride_id");
                show(c, "push", (int) id, note(c, "push", x.optString("title"), x.isNull("text") ? "" : x.optString("text"), ride > 0 && client ? "ride/" + ride : "notice/" + id).build());
                n++;
            }
            top = Math.max(top, id);
        }
        p.edit().putLong(LAST, top).apply();
        return n;
    }

    @Override public boolean onStartJob(JobParameters j) {
        new Thread(() -> { channels(this); check(this); jobFinished(j, false); }, "yogo-push").start();
        return true;
    }

    @Override public boolean onStopJob(JobParameters j) { return true; }
}
