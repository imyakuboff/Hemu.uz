package uz.yogo.line;

import static org.junit.Assert.*;
import static org.junit.Assume.assumeTrue;
import static org.robolectric.Shadows.shadowOf;

import android.app.Application;
import android.content.Intent;
import android.graphics.Bitmap;
import android.graphics.Canvas;
import android.os.Looper;
import android.telephony.TelephonyManager;
import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.TextView;
import androidx.test.core.app.ApplicationProvider;
import java.io.File;
import java.io.FileOutputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.function.BooleanSupplier;
import org.json.JSONObject;
import org.junit.Test;
import org.junit.runner.RunWith;
import org.robolectric.Robolectric;
import org.robolectric.RobolectricTestRunner;
import org.robolectric.annotation.Config;
import org.robolectric.android.controller.ActivityController;

/** YOGO_LIVE=http://127.0.0.1:8080 berilsa haqiqiy serverga qarshi: ulash → jiringladi → panel javob berdi → tugadi */
@RunWith(RobolectricTestRunner.class)
@Config(sdk = 35, qualifiers = "w400dp-h800dp-xxhdpi")
public class LineTest {
    private final String live = System.getenv("YOGO_LIVE") == null ? "" : System.getenv("YOGO_LIVE");
    private final Application app = ApplicationProvider.getApplicationContext();
    private String staff = "";

    private JSONObject admin(String m, String path, JSONObject b) throws Exception {
        HttpURLConnection c = (HttpURLConnection) new URL(live + "/api" + path).openConnection(); c.setRequestMethod(m); c.setRequestProperty("Content-Type", "application/json"); if (!staff.isEmpty()) c.setRequestProperty("Authorization", "Bearer " + staff);
        if (b != null) { c.setDoOutput(true); try (OutputStream o = c.getOutputStream()) { o.write(b.toString().getBytes()); } }
        JSONObject r = new JSONObject(new String((c.getResponseCode() < 400 ? c.getInputStream() : c.getErrorStream()).readAllBytes())); assertTrue(path + r, r.optBoolean("ok")); return r;
    }
    private static void until(String what, BooleanSupplier f) throws Exception { long end = System.currentTimeMillis() + 12000; while (!f.getAsBoolean()) { if (System.currentTimeMillis() > end) fail(what); Thread.sleep(50); shadowOf(Looper.getMainLooper()).idle(); } }
    private static View find(View v, String s) { if (v instanceof TextView t && t.getText().toString().contains(s)) return v; if (v instanceof ViewGroup g) for (int i = 0; i < g.getChildCount(); i++) { View x = find(g.getChildAt(i), s); if (x != null) return x; } return null; }
    private void shot(View v, String n) throws Exception { String d = System.getenv("YOGO_SHOTS"); if (d == null) return; v.measure(View.MeasureSpec.makeMeasureSpec(1200, View.MeasureSpec.EXACTLY), View.MeasureSpec.makeMeasureSpec(2000, View.MeasureSpec.EXACTLY)); v.layout(0, 0, 1200, 2000); Bitmap b = Bitmap.createBitmap(1200, 2000, Bitmap.Config.ARGB_8888); v.draw(new Canvas(b)); try (FileOutputStream o = new FileOutputStream(new File(d, n + ".png"))) { b.compress(Bitmap.CompressFormat.PNG, 90, o); } }
    private void phone(String state, String number) { Intent i = new Intent(TelephonyManager.ACTION_PHONE_STATE_CHANGED).putExtra(TelephonyManager.EXTRA_STATE, state); if (number != null) i.putExtra(TelephonyManager.EXTRA_INCOMING_NUMBER, number); new CallReceiver().onReceive(app, i); }
    private JSONObject last(int id) throws Exception { var l = admin("GET", "/admin/calls?days=1", null).getJSONObject("data").getJSONArray("calls"); for (int i = 0; i < l.length(); i++) if (l.getJSONObject(i).getString("line").equals("Sinov " + id)) return l.getJSONObject(i); return new JSONObject().put("status", ""); }
    private boolean is(int n, String st) { try { return last(n).getString("status").equals(st); } catch (Exception e) { throw new RuntimeException(e); } }

    @Test public void unpairedDoesNothing() { boolean[] d = {false}; Line.send(app, "ring", "1", () -> d[0] = true); assertTrue(d[0]); }

    @Test public void callReachesPanel() throws Exception {
        assumeTrue(!live.isEmpty()); Line.base = live; shadowOf(app).grantPermissions(Line.PERMS); int n = (int) (System.currentTimeMillis() % 1000000);
        staff = admin("POST", "/v1/auth/login", new JSONObject().put("email", "admin@yogo.test").put("password", System.getenv("ADMIN_PASS"))).getJSONObject("data").getString("token");
        JSONObject l = admin("POST", "/admin/lines", new JSONObject().put("name", "Sinov " + n)).getJSONObject("data");
        ActivityController<MainActivity> a = Robolectric.buildActivity(MainActivity.class).setup(); View root = a.get().findViewById(android.R.id.content); shot(root, "line-kod");
        ((EditText) root.findViewWithTag("code")).setText(l.getString("code")); find(root, "Ulash").performClick(); until("ulanmadi", () -> find(root, "Ulangan.") != null); shot(root, "line-holat");
        String num = "+99890" + String.format("%07d", n); phone(TelephonyManager.EXTRA_STATE_RINGING, null); phone(TelephonyManager.EXTRA_STATE_RINGING, num); until("jiringlamadi", () -> is(n, "ring")); until("raqam yo'q", () -> { try { return last(n).getString("phone").equals(num); } catch (Exception e) { return false; } });
        android.telecom.TelecomManager tm = app.getSystemService(android.telecom.TelecomManager.class); admin("POST", "/admin/calls/" + last(n).getInt("id") + "/answer", new JSONObject()); Thread.sleep(2000);
        phone(TelephonyManager.EXTRA_STATE_OFFHOOK, null); until("javob", () -> is(n, "answered")); phone(TelephonyManager.EXTRA_STATE_IDLE, null); until("tugadi", () -> is(n, "ended"));
        phone(TelephonyManager.EXTRA_STATE_RINGING, num); phone(TelephonyManager.EXTRA_STATE_IDLE, null); until("javobsiz", () -> is(n, "missed")); assertTrue(Line.ping(app));
    }
}
