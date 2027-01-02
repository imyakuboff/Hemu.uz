package uz.yogo.line;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;

public final class BootReceiver extends BroadcastReceiver {
    @Override public void onReceive(Context c, Intent i) { if (!Line.token(c).isEmpty()) KeepService.start(c); }
}
