package uz.yogo.core;

import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.ServiceInfo;
import android.os.Build;
import android.os.IBinder;
import androidx.core.app.ServiceCompat;
import org.json.JSONException;
import org.json.JSONObject;

/** Mijozning buyurtmasi davom etayotganda aloqani ushlab turadi: "Haydovchi keldi" xabari ilova yopiq bo'lsa ham darhol chiqadi. */
public final class TripService extends Service {
    private Live live;
    private Thread checker;
    private volatile long ride;

    public static void start(Context c, long id) {
        try { c.startForegroundService(new Intent(c, TripService.class).putExtra("id", id)); } catch (IllegalStateException e) { /* ilova fonda: tizim ruxsat bermaydi, 15 daqiqalik tekshiruv qoladi */ }
    }
    public static void stop(Context c) { c.stopService(new Intent(c, TripService.class)); }

    @Override public int onStartCommand(Intent i, int flags, int sid) {
        Notices.channels(this);
        if (i != null) ride = i.getLongExtra("id", 0);
        ServiceCompat.startForeground(this, 4, Notices.note(this, "line", "Buyurtmangiz davom etmoqda", "Yangiliklarni shu yerda bildiramiz", "ride/" + ride).setOngoing(true).setAutoCancel(false).setSilent(true).build(),
            Build.VERSION.SDK_INT >= 29 ? ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC : 0);
        if (live != null) return START_NOT_STICKY;
        SharedPreferences p = getSharedPreferences(LineService.PREFS, MODE_PRIVATE);
        Api api = new Api(p.getString("base", ""));
        api.setToken(p.getString("token", ""));
        live = new Live(api, p.getString("rt", ""), (e, d) -> {
            if (e.equals("notice")) Notices.check(this);
            else if (e.equals("message")) Notices.show(this, null, 3, Notices.note(this, "push", "Yangi xabar", "Ochish uchun bosing", "ride/" + ride).build());
            else if (e.equals("ride") && over(d, ride)) { Notices.check(this); stopSelf(); }
        });
        // Aloqa uzilib "tugadi" hodisasi o'tib ketsa ham xizmat osilib qolmasin
        checker = new Thread(() -> {
            try {
                while (true) {
                    Thread.sleep(60000);
                    try { if (over(String.valueOf(api.call("GET", "/rides/" + ride, null)), ride)) { Notices.check(this); stopSelf(); return; } } catch (ApiException e) { if (!e.code.equals("net")) { stopSelf(); return; } }
                }
            } catch (InterruptedException e) { /* xizmat to'xtadi */ }
        }, "yogo-trip");
        checker.start();
        return START_NOT_STICKY;
    }

    /** Shu buyurtma tugadimi. */
    static boolean over(String json, long ride) {
        try {
            JSONObject x = new JSONObject(json);
            String s = x.optString("status");
            return x.optLong("id") == ride && (s.equals("done") || s.equals("cancelled") || s.equals("no_car"));
        } catch (JSONException e) { return false; }
    }

    @Override public void onTimeout(int id, int type) { stopSelf(); } // Android 15: bir kunda 6 soatgacha
    @Override public void onDestroy() { if (live != null) live.close(); if (checker != null) checker.interrupt(); super.onDestroy(); }
    @Override public IBinder onBind(Intent i) { return null; }
}
