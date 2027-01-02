package uz.yogo.line;

import android.Manifest;
import android.app.Activity;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.os.PowerManager;
import android.provider.Settings;
import android.text.InputFilter;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.view.WindowInsets;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import org.json.JSONException;
import uz.yogo.core.ApiException;

/** Bitta ekran: kod bilan ulash, keyin liniya holati */
public final class MainActivity extends Activity {
    private static final int BLUE = 0xFF0B5FE0, INK = 0xFF14161A, GREY = 0xFF6B7280;
    private final Handler ui = new Handler(Looper.getMainLooper());
    private final Runnable tick = new Runnable() { @Override public void run() { if (!Line.token(MainActivity.this).isEmpty()) draw(); ui.postDelayed(this, 5000); } };
    private LinearLayout box;

    @Override protected void onCreate(Bundle b) {
        super.onCreate(b);
        box = new LinearLayout(this); box.setOrientation(LinearLayout.VERTICAL); box.setPadding(dp(24), dp(40), dp(24), dp(24));
        ScrollView s = new ScrollView(this); s.setFillViewport(true); s.setBackgroundColor(0xFFF0F1F3); s.addView(box);
        s.setOnApplyWindowInsetsListener((v, in) -> { if (Build.VERSION.SDK_INT >= 30) { android.graphics.Insets x = in.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.ime()); v.setPadding(0, x.top, 0, x.bottom); } return in; });
        setContentView(s);
        getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR);
    }
    @Override protected void onResume() { super.onResume(); draw(); if (!Line.token(this).isEmpty()) KeepService.start(this); ui.postDelayed(tick, 2000); }
    @Override protected void onPause() { ui.removeCallbacks(tick); super.onPause(); }
    @Override public void onRequestPermissionsResult(int c, String[] p, int[] r) {
        draw(); // qayta so'rash taqiqlangan bo'lsa sozlama ochiladi
        for (String x : Line.PERMS) if (Arrays.asList(p).contains(x) && checkSelfPermission(x) != PackageManager.PERMISSION_GRANTED && !shouldShowRequestPermissionRationale(x)) { startActivity(new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName()))); return; }
    }

    private void draw() {
        boolean on = !Line.token(this).isEmpty(); if (!on && box.findViewWithTag("code") != null) return;
        box.removeAllViews(); ImageView l = new ImageView(this); l.setImageResource(R.mipmap.ic_launcher); box.addView(l, new LinearLayout.LayoutParams(dp(64), dp(64)));
        text("Yogo Liniya", 26, INK, true, 14);
        if (on) status(); else code();
    }
    private void code() {
        text("Shu telefonga kelgan qo‘ng‘iroqlar dispetcher panelida chiqadi. Panelda «Qo‘ng‘iroqlar» bo‘limida «Kod olish» ni bosib, chiqqan 8 xonali kodni kiriting.", 16, GREY, false, 8);
        EditText e = new EditText(this); e.setTag("code"); e.setHint("Kod"); e.setInputType(InputType.TYPE_CLASS_NUMBER); e.setFilters(new InputFilter[]{new InputFilter.LengthFilter(8)}); e.setTextSize(28); e.setTextColor(INK); e.setGravity(Gravity.CENTER); e.setLetterSpacing(.15f); e.setBackground(round(0xFFFFFFFF)); e.setPadding(dp(16), dp(14), dp(16), dp(14)); add(e, 20);
        Button b = button("Ulash", BLUE, 0xFFFFFFFF); b.setOnClickListener(v -> {
            if (e.length() != 8) { toast("Kod 8 ta raqamdan iborat"); return; }
            b.setEnabled(false); String c = e.getText().toString();
            new Thread(() -> { String bad = null; try { Line.pair(this, c); } catch (ApiException x) { bad = x.getMessage(); } catch (JSONException x) { bad = "Server javobi tushunarsiz"; } String m = bad; runOnUiThread(() -> { if (isDestroyed()) return; if (m != null) { b.setEnabled(true); toast(m); } else { box.removeAllViews(); draw(); KeepService.start(this); ask(); } }); }).start();
        });
    }
    private void status() {
        boolean ok = Line.granted(this), net = !Boolean.FALSE.equals(Line.online);
        text(Line.name(this), 18, INK, true, 18); text(!ok ? "Ruxsat yetishmayapti" : net ? "Ulangan. Qo‘ng‘iroqlar panelda chiqadi" : "Server bilan aloqa yo‘q, qayta urinilmoqda", 16, ok && net ? 0xFF15803D : 0xFFC62828, false, 4);
        if (!ok) { text("Raqamni ko‘rish va paneldan javob berish uchun telefon va qo‘ng‘iroqlarga ruxsat bering.", 15, GREY, false, 8); button("Ruxsat berish", BLUE, 0xFFFFFFFF).setOnClickListener(v -> ask()); }
        if (!getSystemService(PowerManager.class).isIgnoringBatteryOptimizations(getPackageName())) { text("Telefon ilovani uxlatib qo‘ymasligi uchun batareya cheklovini o‘chiring.", 15, GREY, false, 18); button("Batareya sozlamasi", 0xFFFFFFFF, INK).setOnClickListener(v -> startActivity(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS))); }
        button("Liniyadan uzish", 0xFFFDECEC, 0xFFC62828).setOnClickListener(v -> new android.app.AlertDialog.Builder(this).setMessage("Qo‘ng‘iroqlar panelda chiqmay qoladi. Uzilsinmi?").setPositiveButton("Uzish", (d, w) -> { KeepService.stop(this); Line.forget(this); draw(); }).setNegativeButton("Yo‘q", null).show());
    }
    private void ask() {
        List<String> p = new ArrayList<>(Arrays.asList(Line.PERMS)); if (Build.VERSION.SDK_INT >= 33) p.add(Manifest.permission.POST_NOTIFICATIONS);
        p.removeIf(x -> checkSelfPermission(x) == PackageManager.PERMISSION_GRANTED); if (!p.isEmpty()) requestPermissions(p.toArray(new String[0]), 1);
    }

    private int dp(int v) { return Math.round(v * getResources().getDisplayMetrics().density); }
    private GradientDrawable round(int c) { GradientDrawable g = new GradientDrawable(); g.setColor(c); g.setCornerRadius(dp(16)); return g; }
    private void add(View v, int top) { LinearLayout.LayoutParams p = new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT); p.topMargin = dp(top); box.addView(v, p); }
    private void text(String s, int size, int color, boolean bold, int top) { TextView t = new TextView(this); t.setText(s); t.setTextSize(size); t.setTextColor(color); t.setLineSpacing(0, 1.15f); if (bold) t.setTypeface(Typeface.DEFAULT_BOLD); add(t, top); }
    private Button button(String s, int bg, int fg) { Button b = new Button(this); b.setText(s); b.setAllCaps(false); b.setTextSize(17); b.setTextColor(fg); b.setBackground(round(bg)); b.setStateListAnimator(null); b.setMinHeight(dp(54)); add(b, 14); return b; }
    private void toast(String s) { Toast.makeText(this, s, Toast.LENGTH_LONG).show(); }
}
