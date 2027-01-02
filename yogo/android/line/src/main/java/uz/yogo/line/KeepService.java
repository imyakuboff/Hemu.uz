package uz.yogo.line;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.pm.ServiceInfo;
import android.os.Build;
import android.os.IBinder;
import android.util.Log;
import java.util.concurrent.Executors;
import java.util.concurrent.ScheduledExecutorService;
import java.util.concurrent.TimeUnit;

/** Ilovani tirik saqlaydi va har daqiqada liniya ulanganini bildiradi */
public final class KeepService extends Service {
    private ScheduledExecutorService timer;

    static void start(Context c) { try { c.startForegroundService(new Intent(c, KeepService.class)); } catch (IllegalStateException e) { Log.w("YogoLine", e); } }
    static void stop(Context c) { c.stopService(new Intent(c, KeepService.class)); }

    @Override public int onStartCommand(Intent i, int flags, int id) {
        getSystemService(NotificationManager.class).createNotificationChannel(new NotificationChannel("line", "Liniya holati", NotificationManager.IMPORTANCE_LOW));
        Notification n = new Notification.Builder(this, "line").setSmallIcon(android.R.drawable.sym_call_incoming).setContentTitle("Liniya ulangan").setContentText(Line.name(this) + ": kelgan qo‘ng‘iroqlar panelda chiqadi").setOngoing(true)
            .setContentIntent(PendingIntent.getActivity(this, 0, new Intent(this, MainActivity.class), PendingIntent.FLAG_IMMUTABLE)).build();
        if (Build.VERSION.SDK_INT >= 34) startForeground(1, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE); else startForeground(1, n);
        if (timer == null) { timer = Executors.newSingleThreadScheduledExecutor(); timer.scheduleWithFixedDelay(() -> { if (Line.token(this).isEmpty() || !Line.ping(this)) stopSelf(); }, 0, 60, TimeUnit.SECONDS); }
        return START_STICKY;
    }
    @Override public void onDestroy() { if (timer != null) timer.shutdownNow(); super.onDestroy(); }
    @Override public IBinder onBind(Intent i) { return null; }
}
