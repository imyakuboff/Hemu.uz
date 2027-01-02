package uz.yogo.line;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.telephony.TelephonyManager;

/** Telefon holati o'zgardi. Ruxsat berilgan bo'lsa Android raqamni ikkinchi xabarda qo'shib yuboradi */
public final class CallReceiver extends BroadcastReceiver {
    @Override public void onReceive(Context c, Intent i) {
        if (!TelephonyManager.ACTION_PHONE_STATE_CHANGED.equals(i.getAction())) return;
        String s = i.getStringExtra(TelephonyManager.EXTRA_STATE);
        String state = TelephonyManager.EXTRA_STATE_RINGING.equals(s) ? "ring" : TelephonyManager.EXTRA_STATE_OFFHOOK.equals(s) ? "answered" : TelephonyManager.EXTRA_STATE_IDLE.equals(s) ? "ended" : null;
        if (state == null) return;
        @SuppressWarnings("deprecation") String phone = i.getStringExtra(TelephonyManager.EXTRA_INCOMING_NUMBER);
        PendingResult r = goAsync();
        Line.send(c.getApplicationContext(), state, phone, () -> { if (r != null) r.finish(); });
    }
}
