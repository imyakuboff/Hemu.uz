package uz.yogo.core;

import android.Manifest;
import android.app.NotificationManager;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.content.pm.ServiceInfo;
import android.location.Location;
import android.location.LocationListener;
import android.location.LocationManager;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.HandlerThread;
import android.os.IBinder;
import androidx.core.app.NotificationCompat;
import androidx.core.app.ServiceCompat;
import org.json.JSONException;
import org.json.JSONObject;

/** Haydovchi liniyada: ekran o'chiq bo'lsa ham joylashuv yuboriladi, yangi buyurtma jiringlaydi. */
public final class LineService extends Service implements LocationListener {
    public static final String PREFS = "yogo";
    /** Oxirgi nuqta: ekrandagi xarita shundan oladi. */
    public static volatile Location last;
    /** Oxirgi yuborish natijasi: "", "fake_gps", "net"... */
    public static volatile String state = "";

    private HandlerThread thread;
    private Handler bg;
    private Api api;
    private Live live;
    private String rt = "";
    private final Radar radar = new Radar();
    private final Runnable tick = new Runnable() {
        @Override public void run() {
            Location l = last;
            if (l != null) push(l); // mashina to'xtab tursa ham aloqada ko'rinsin
            bg.postDelayed(this, 20000);
        }
    };

    /** Mijoz bekor qilsa yoki taklif boshqa haydovchiga o'tsa musiqa to'xtaydi. */
    private final Runnable watch = new Runnable() {
        @Override public void run() {
            if (Ring.isOn()) try {
                Object d = api.call("GET", "/driver", null);
                if (d instanceof JSONObject && ((JSONObject) d).isNull("offer")) Ring.stop();
            } catch (ApiException e) { /* tarmoq yo'q: vaqti tugaganda o'zi to'xtaydi */ }
            if (Ring.isOn()) bg.postDelayed(this, 3000);
            else getSystemService(NotificationManager.class).cancel(2);
        }
    };

    /** Taklifga javob berish uchun qolgan soniya. */
    static int left(String json) {
        try { return Math.max(3, Math.min(120, new JSONObject(json).optInt("left", 15))); } catch (JSONException e) { return 15; }
    }

    public static void start(Context c) { c.startForegroundService(new Intent(c, LineService.class)); }
    public static void stop(Context c) { c.stopService(new Intent(c, LineService.class)); }

    @SuppressWarnings("MissingPermission") // ruxsat pastda, checkSelfPermission bilan tekshirilgan
    @Override public int onStartCommand(Intent intent, int flags, int id) {
        if (thread != null) return START_STICKY;
        NotificationManager nm = getSystemService(NotificationManager.class);
        Notices.channels(this);
        if (checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) {
            stopSelf();
            return START_NOT_STICKY;
        }
        ServiceCompat.startForeground(this, 1, Notices.note(this, "line", "Siz liniyadasiz", "Buyurtma kutilmoqda", "").setOngoing(true).setAutoCancel(false).setPriority(NotificationCompat.PRIORITY_LOW).setCategory(NotificationCompat.CATEGORY_SERVICE).build(),
            Build.VERSION.SDK_INT >= 29 ? ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION : 0);
        SharedPreferences p = getSharedPreferences(PREFS, MODE_PRIVATE);
        api = new Api(p.getString("base", ""));
        api.setToken(p.getString("token", ""));
        rt = p.getString("rt", "");
        thread = new HandlerThread("yogo-line");
        thread.start();
        bg = new Handler(thread.getLooper());
        LocationManager lm = getSystemService(LocationManager.class);
        for (String pr : new String[] {LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER})
            if (lm.getAllProviders().contains(pr)) lm.requestLocationUpdates(pr, 3000, 5, this, thread.getLooper());
        bg.postDelayed(tick, 20000);
        live = new Live(api, rt, (e, d) -> {
            if (e.equals("offer")) {
                int left = left(d);
                Ring.start(this, left * 1000L);
                nm.notify(2, Notices.note(this, "offer2", "Yangi buyurtma!", "Qabul qilish uchun bosing", "home").setCategory(NotificationCompat.CATEGORY_CALL).setTimeoutAfter(left * 1000L).build());
                bg.removeCallbacks(watch);
                bg.postDelayed(watch, 3000);
            } else if (e.equals("notice")) Notices.check(this);
            else if (e.equals("radio")) Voice.incoming(this, api, d);
            else if (e.equals("message")) nm.notify(3, Notices.note(this, "push", "Yangi xabar", "Ochish uchun bosing", "home").build());
        });
        return START_STICKY;
    }

    @SuppressWarnings("deprecation")
    private void push(Location l) {
        boolean mock = Build.VERSION.SDK_INT >= 31 ? l.isMock() : l.isFromMockProvider();
        state = api.position(rt, l.getLatitude(), l.getLongitude(), (int) l.getBearing(), mock);
        if (state.equals("offline") || state.equals("login")) stopSelf(); // server liniyadan chiqargan
    }

    @Override public void onLocationChanged(Location l) {
        Location p = last; // GPS bor paytda tarmoqdan kelgan qo'pol nuqtani olmaymiz
        if (p != null && l.getAccuracy() > 100 && p.getAccuracy() < 50 && l.getTime() - p.getTime() < 30000) return;
        last = l;
        radar.move(this, l);
        push(l);
        radar.load(this, api, l);
    }

    @Override public void onProviderEnabled(String p) {}
    @Override public void onProviderDisabled(String p) {}
    @Override public void onStatusChanged(String p, int s, Bundle b) {} // API 29 gacha majburiy

    @Override public void onDestroy() {
        getSystemService(LocationManager.class).removeUpdates(this);
        Ring.stop();
        Radar.reset();
        if (live != null) live.close();
        if (thread != null) thread.quitSafely();
        last = null;
        super.onDestroy();
    }

    @Override public IBinder onBind(Intent i) { return null; }
}
