package uz.yogo.core;

import android.Manifest;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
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
    private final Runnable tick = new Runnable() {
        @Override public void run() {
            Location l = last;
            if (l != null) push(l); // mashina to'xtab tursa ham aloqada ko'rinsin
            bg.postDelayed(this, 20000);
        }
    };

    public static void start(Context c) { c.startForegroundService(new Intent(c, LineService.class)); }
    public static void stop(Context c) { c.stopService(new Intent(c, LineService.class)); }

    @SuppressWarnings("MissingPermission") // ruxsat pastda, checkSelfPermission bilan tekshirilgan
    @Override public int onStartCommand(Intent intent, int flags, int id) {
        if (thread != null) return START_STICKY;
        NotificationManager nm = getSystemService(NotificationManager.class);
        nm.createNotificationChannel(new NotificationChannel("line", "Liniya", NotificationManager.IMPORTANCE_LOW));
        nm.createNotificationChannel(new NotificationChannel("offer", "Yangi buyurtma", NotificationManager.IMPORTANCE_HIGH));
        if (checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) {
            stopSelf();
            return START_NOT_STICKY;
        }
        ServiceCompat.startForeground(this, 1, note("line", "Siz liniyadasiz", "Buyurtma kutilmoqda", true),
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
            if (e.equals("offer")) nm.notify(2, note("offer", "Yangi buyurtma", "Ochish uchun bosing", false));
            else if (e.equals("message")) nm.notify(3, note("offer", "Yangi xabar", "Ochish uchun bosing", false));
        });
        return START_STICKY;
    }

    private Notification note(String ch, String title, String text, boolean ongoing) {
        Intent i = getPackageManager().getLaunchIntentForPackage(getPackageName());
        PendingIntent pi = PendingIntent.getActivity(this, 0, i, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
        return new NotificationCompat.Builder(this, ch).setSmallIcon(android.R.drawable.ic_menu_mylocation).setContentTitle(title).setContentText(text)
            .setContentIntent(pi).setOngoing(ongoing).setAutoCancel(!ongoing)
            .setPriority(ongoing ? NotificationCompat.PRIORITY_LOW : NotificationCompat.PRIORITY_MAX)
            .setCategory(ongoing ? NotificationCompat.CATEGORY_SERVICE : NotificationCompat.CATEGORY_CALL).build();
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
        push(l);
    }

    @Override public void onProviderEnabled(String p) {}
    @Override public void onProviderDisabled(String p) {}
    @Override public void onStatusChanged(String p, int s, Bundle b) {} // API 29 gacha majburiy

    @Override public void onDestroy() {
        getSystemService(LocationManager.class).removeUpdates(this);
        if (live != null) live.close();
        if (thread != null) thread.quitSafely();
        last = null;
        super.onDestroy();
    }

    @Override public IBinder onBind(Intent i) { return null; }
}
